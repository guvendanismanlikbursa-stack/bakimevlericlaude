<?php

namespace App\Console\Commands;

use App\Mail\KurumAylikIlgiMail;
use App\Mail\KurumAylikZiyaretMail;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\KurumMailKaydi;
use App\Support\KurumTalepBildirimi;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * 9 Aralık 2026 (kullanıcı kararları) - her ayın 10'unda, geçen ayın verisiyle ön kayıtlı kurumlara (sahiplenilmemiş,
 * anlaşmasız, üye olmayan, panel hesabı yok, e-postası geçerli, "bildirim istemiyorum" demeyen) aylık mail:
 *  - o ay talep geldiyse: "geçen ay X aile kurumunuzu sordu" (talep özeti),
 *  - talep gelmediyse: "kurumunuz sitemizde X kez görüntülendi" (ziyaret özeti) - eşik yok, hepsine.
 * İkisinde de rakamlar sitenin sayaçlarından: kurum sayfası görüntülenmesi (geçen ay - yoksa bugüne kadar), kurumun ilinde
 * ve bölümünde yapılan arama, sitedeki toplam arama. İfade "arama yapıldı / görüntülendi" - "aile aradı" denmez.
 * Gönderim gün içine yayılır: zamanlayıcı 10:00-18:00 arası 5 dakikada bir çalıştırır, her çalışmada kalan maillerin
 * 18:00'e kadar bitecek payı gönderilir. Her mail kurum_mail_kayitlari'na yazılır (açılma / tıklama takibi);
 * aynı kuruma aynı ay ikinci kez gitmez. --dene: göndermeden sayar. --hepsi: yaymadan kalanların hepsini gönderir.
 * 9 Aralık 2026 (kullanıcı kararı): Gmail günlük gönderim sınırı (~500) yüzünden günde en fazla GUNLUK_SINIR mail;
 * kalanlar ertesi gün aynı saatlerde devam eder (zamanlayıcı ayın 10'undan ay sonuna kadar her gün çalışır).
 */
class KurumAylikIlgiMaili extends Command
{
    protected $signature = 'kurum:aylik-ilgi-maili {--dene : Göndermeden sayar} {--hepsi : Yaymadan kalanların hepsini gönderir}';

    protected $description = 'Ön kayıtlı kurumlara aylık talep / görüntülenme özeti (10:00-18:00 arasına yayılarak)';

    public const BITIS_SAATI = '18:00';

    public const ARALIK_DAKIKA = 5;

    /** Günde en fazla gönderilecek aylık mail (Gmail sınırına pay bırakır: sitenin normal mailleri için ~100). */
    public const GUNLUK_SINIR = 400;

    public function handle(): int
    {
        $bas = now()->subMonthNoOverflow()->startOfMonth();
        $son = $bas->copy()->endOfMonth();
        $ay = $bas->format('Y-m');
        $ayAdi = $bas->locale('tr')->translatedFormat('F');

        $adaylar = $this->adaylar($bas, $son, $ay);
        $ilgi = $adaylar->where('tur', 'aylik_ilgi')->count();
        if ($this->option('dene')) {
            $this->info("{$ayAdi}: gönderilecek {$adaylar->count()} mail (talep özeti {$ilgi}, görüntülenme özeti ".($adaylar->count() - $ilgi).') (deneme, gönderilmedi)');

            return self::SUCCESS;
        }

        $kalanTur = max(1, (int) floor(now()->diffInMinutes(now()->copy()->setTimeFromTimeString(self::BITIS_SAATI), false) / self::ARALIK_DAKIKA) + 1);
        $sinir = (int) config('platform.aylik_mail_gunluk_sinir', self::GUNLUK_SINIR);
        $bugunKalan = max(0, $sinir - KurumMailKaydi::where('created_at', '>=', now()->startOfDay())->count());
        $parti = $this->option('hepsi') ? $adaylar->count() : (int) ceil(min($adaylar->count(), $bugunKalan) / $kalanTur);
        $istatistik = $this->istatistikler($bas, $son);
        $gonderilen = 0;
        foreach ($adaylar->take($parti) as $a) {
            $gonderilen += $this->gonder($a, $ay, $ayAdi, $istatistik) ? 1 : 0;
        }
        $this->info("{$ayAdi}: kalan {$adaylar->count()}, bugün kalan hak {$bugunKalan}, bu partide gönderilen {$gonderilen}");

        return self::SUCCESS;
    }

    /** Bu ay henüz mail gitmemiş uygun kurumlar: ['tur' => aylik_ilgi|aylik_ziyaret, 'f' => Facility, 'talepler' => Collection]. */
    private function adaylar(Carbon $bas, Carbon $son, string $ay): Collection
    {
        $talepler = FacilityInterestLead::whereBetween('created_at', [$bas, $son])->get()->groupBy('facility_id');
        $gidenler = KurumMailKaydi::aylik()->where('ay', $ay)->pluck('facility_id')->flip();
        $hesapli = \App\Models\FacilityUser::where('status', 'active')->pluck('facility_id')->flip();

        return Facility::published()->with('city', 'category')
            ->where('is_claimed', false)->where('is_broker_managed', false)->whereNull('talep_bildirim_iptal_at')
            ->whereNotNull('email')->where('email', 'like', '%@%')
            ->orderBy('id')->get()
            ->filter(fn (Facility $f) => ! isset($gidenler[$f->id]) && ! isset($hesapli[$f->id]) && ! $f->isActiveSubscriber()
                && filter_var($f->email, FILTER_VALIDATE_EMAIL))
            ->map(fn (Facility $f) => isset($talepler[$f->id])
                ? ['tur' => 'aylik_ilgi', 'f' => $f, 'talepler' => $talepler[$f->id]->sortByDesc('created_at')->values()]
                : ['tur' => 'aylik_ziyaret', 'f' => $f, 'talepler' => collect()])
            ->sortBy(fn ($a) => $a['tur'] === 'aylik_ilgi' ? 0 : 1)->values();
    }

    /** Geçen ayın arama sayıları: [marka => toplam], [marka|il => toplam]. */
    private function istatistikler(Carbon $bas, Carbon $son): array
    {
        $satirlar = DB::table('search_queries')->whereBetween('search_date', [$bas->toDateString(), $son->toDateString()])
            ->selectRaw('brand, city_id, sum(count) as t')->groupBy('brand', 'city_id')->get();
        $marka = $il = [];
        foreach ($satirlar as $s) {
            $marka[$s->brand] = ($marka[$s->brand] ?? 0) + (int) $s->t;
            if ($s->city_id) {
                $il[$s->brand.'|'.$s->city_id] = ($il[$s->brand.'|'.$s->city_id] ?? 0) + (int) $s->t;
            }
        }

        return ['marka' => $marka, 'il' => $il];
    }

    private function gonder(array $a, string $ay, string $ayAdi, array $istatistik): bool
    {
        /** @var Facility $f */
        $f = $a['f'];
        $bolum = $f->category ? service_section_for_scope($f->category->brand_scope) : null;
        $markaSlug = 'bakimevleri';
        foreach ((array) config('brands.brands', []) as $slug => $m) {
            if ($bolum && ($m['default_section'] ?? null) === ($bolum['slug'] ?? null)) {
                $markaSlug = $slug;
            }
        }
        $host = config("brands.brands.{$markaSlug}.domains.0", 'bakimevleri.com');
        $adres = fn (string $yol) => app()->environment('local', 'testing') ? url($yol) : 'https://'.$host.$yol;
        $gecenAy = $f->gecen_ay_goruntulenme;
        $rakamlar = [
            'goruntulenme' => $gecenAy !== null ? (int) $gecenAy : $f->lifetimeDisplayViewsCount(),
            'goruntulenme_gecen_ay' => $gecenAy !== null,
            // 15 Aralık 2026: listelerde gösterilme (biten ayın saklanan sayısı; sayım başlamadan önceki aylar için yok).
            'liste_gosterim' => (int) ($f->gecen_ay_liste_gosterim ?? 0),
            'il_arama' => (int) ($istatistik['il'][$markaSlug.'|'.$f->city_id] ?? 0),
            'site_arama' => (int) ($istatistik['marka'][$markaSlug] ?? 0),
            'il_adi' => $f->city->name ?? null,
            'bolum_adi' => $bolum['title'] ?? null,
            'tiklama' => (int) DB::table('facility_engagement_events')->where('facility_id', $f->id)
                ->whereIn('type', ['phone_intent', 'whatsapp_intent'])->whereBetween('created_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])->count(),
        ];
        $kayit = KurumMailKaydi::create(['facility_id' => $f->id, 'tur' => $a['tur'], 'ay' => $ay, 'email' => $f->email,
            'token' => Str::random(32), 'talep_sayisi' => $a['talepler']->count(), 'ziyaret_sayisi' => $rakamlar['goruntulenme']]);
        $tikla = $adres('/kurum-mail/t/'.$kayit->token);
        $iptal = $adres('/kurum-bildirim-iptal/'.$f->id.'/'.KurumTalepBildirimi::iptalImzasi($f->id));
        $piksel = $adres('/kurum-mail/a/'.$kayit->token);
        try {
            $mail = $a['tur'] === 'aylik_ilgi'
                ? new KurumAylikIlgiMail($f, $a['talepler'], $ayAdi, $host, $tikla, $iptal, $piksel, $rakamlar)
                : new KurumAylikZiyaretMail($f, $rakamlar, $ayAdi, $host, $tikla, $iptal, $piksel);
            Mail::to($f->email)->sendNow($mail);
            $kayit->update(['gonderildi_at' => now()]);

            return true;
        } catch (\Throwable $e) {
            $kayit->update(['hata' => mb_substr($e->getMessage(), 0, 250)]);
            Log::warning('Kurum aylık maili gönderilemedi', ['facility' => $f->id, 'tur' => $a['tur'], 'hata' => $e->getMessage()]);

            return false;
        }
    }
}
