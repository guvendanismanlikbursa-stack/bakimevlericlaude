<?php

namespace App\Console\Commands;

use App\Mail\KurumAylikIlgiMail;
use App\Mail\KurumAylikZiyaretMail;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Support\KurumTalepBildirimi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 9 Aralık 2026 (kullanıcı kararı - üyelik satış planı B "talep kancası"): her ayın 1'inde, geçen ay aile talebi gelen
 * ön kayıtlı kuruma (sahiplenilmemiş, anlaşmasız, panel hesabı yok) "geçen ay X aile kurumunuzu sordu" maili.
 * Yalnız: e-postası geçerli ve "bildirim istemiyorum" demeyen kurum. Tek şart o ay en az 1 GERÇEK talep gelmiş olması
 * (kullanıcı kararı 9 Aralık 2026: "önceden temas" şartı kaldırıldı). Talebi olmayan kuruma mail gitmez; talep
 * uydurulmaz. Aynı ay ikinci kez gitmez.
 * 2. mail (9 Aralık 2026, kullanıcı seçimi): o ay HİÇ talep almamış ön kayıtlı kuruma, sayfası en az 5 kez gerçekten ziyaret
 * edildiyse ya da en az 1 "Ara / WhatsApp" tıklaması aldıysa, yalnız bu gerçek rakamlarla "sayfanız X kez ziyaret edildi" maili. --dene: göndermeden kime gideceğini listeler.
 */
class KurumAylikIlgiMaili extends Command
{
    protected $signature = 'kurum:aylik-ilgi-maili {--dene : Göndermeden listeler}';

    protected $description = 'Ön kayıtlı kurumlara geçen ayın aile talebi özeti ve (talepsiz olanlara) gerçek ziyaret özeti';

    public const ZIYARET_ESIGI = 5;

    public function handle(): int
    {
        // 9 Aralık 2026: gönderim günü 10'a alınınca ilk çalışma 10 Aralık'a (Kasım verisi) düştü; kullanıcının beklentisi ilk
        // gönderimin Ocak'ta olmasıydı - 2027'den önce gerçek gönderim yapılmaz (--dene ile sayım yapılabilir).
        if (! $this->option('dene') && now()->lt('2027-01-01')) {
            $this->info('İlk gönderim 10 Ocak 2027; şimdilik gönderilmedi.');

            return self::SUCCESS;
        }

        $bas = now()->subMonthNoOverflow()->startOfMonth();
        $son = $bas->copy()->endOfMonth();
        $ayAdi = $bas->locale('tr')->translatedFormat('F');
        $gonderilen = $uygun = 0;

        FacilityInterestLead::whereBetween('created_at', [$bas, $son])->get()->groupBy('facility_id')
            ->each(function ($talepler, $id) use ($ayAdi, $bas, &$gonderilen, &$uygun) {
                $f = Facility::find($id);
                if (! $f || $f->is_claimed || $f->is_broker_managed || $f->isActiveSubscriber() || $f->talep_bildirim_iptal_at
                    || ! filled($f->email) || ! filter_var($f->email, FILTER_VALIDATE_EMAIL) || KurumTalepBildirimi::panelHesabi($f)) {
                    return;
                }
                $uygun++;
                $talepler = $talepler->sortByDesc('created_at')->values();
                if ($this->option('dene')) {
                    $this->line("{$f->id} {$f->name} <{$f->email}> - {$talepler->count()} talep");

                    return;
                }
                if (! Cache::add('aylik-ilgi-maili:'.$f->id.':'.$bas->format('Y-m'), 1, now()->addDays(40))) {
                    return;
                }
                $ilk = $talepler->first();
                try {
                    Mail::to($f->email)->sendNow(new KurumAylikIlgiMail($f, $talepler, $ayAdi, $ilk->brand.'.com',
                        KurumTalepBildirimi::adres($ilk, '/kurumlar/'.$f->slug.'/sahiplen'),
                        KurumTalepBildirimi::adres($ilk, '/kurum-bildirim-iptal/'.$f->id.'/'.KurumTalepBildirimi::iptalImzasi($f->id))));
                    $gonderilen++;
                } catch (\Throwable $e) {
                    Cache::forget('aylik-ilgi-maili:'.$f->id.':'.$bas->format('Y-m'));
                    Log::warning('Kurum aylık ilgi maili gönderilemedi', ['facility' => $f->id, 'hata' => $e->getMessage()]);
                }
            });

        $this->info("{$ayAdi}: uygun kurum {$uygun}, gönderilen {$gonderilen}".($this->option('dene') ? ' (deneme, gönderilmedi)' : ''));

        $this->ziyaretMailleri($bas, $son, $ayAdi);

        return self::SUCCESS;
    }

    /** Talep almamış ön kayıtlı kurumlara gerçek ziyaret / tıklama özeti (eşik: 5 ziyaret ya da 1 tıklama). */
    private function ziyaretMailleri(\Illuminate\Support\Carbon $bas, \Illuminate\Support\Carbon $son, string $ayAdi): void
    {
        $talepli = FacilityInterestLead::whereBetween('created_at', [$bas, $son])->distinct()->pluck('facility_id')->flip();
        $olaylar = \Illuminate\Support\Facades\DB::table('facility_engagement_events')->whereBetween('created_at', [$bas, $son])
            ->whereIn('type', ['js_view', 'phone_intent', 'whatsapp_intent'])
            ->selectRaw("facility_id, sum(type = 'js_view') as ziyaret, sum(type <> 'js_view') as tiklama")->groupBy('facility_id')->get();
        $uygun = $gonderilen = 0;
        foreach ($olaylar as $o) {
            $ziyaret = (int) $o->ziyaret;
            $tiklama = (int) $o->tiklama;
            if (isset($talepli[$o->facility_id]) || ($ziyaret < self::ZIYARET_ESIGI && $tiklama < 1) || $ziyaret < 1) {
                continue;
            }
            $f = Facility::with('city', 'category')->find($o->facility_id);
            if (! $f || ! $f->is_published || $f->is_claimed || $f->is_broker_managed || $f->isActiveSubscriber() || $f->talep_bildirim_iptal_at
                || ! filled($f->email) || ! filter_var($f->email, FILTER_VALIDATE_EMAIL) || KurumTalepBildirimi::panelHesabi($f)) {
                continue;
            }
            $uygun++;
            if ($this->option('dene')) {
                $this->line("ziyaret: {$f->id} {$f->name} <{$f->email}> - {$ziyaret} ziyaret, {$tiklama} tıklama");
                continue;
            }
            $anahtar = 'aylik-ziyaret-maili:'.$f->id.':'.$bas->format('Y-m');
            if (! Cache::add($anahtar, 1, now()->addDays(40))) {
                continue;
            }
            $bolum = $f->category ? (service_section_for_scope($f->category->brand_scope)['slug'] ?? null) : null;
            $host = null;
            foreach ((array) config('brands.brands', []) as $marka) {
                if ($bolum && ($marka['default_section'] ?? null) === $bolum && ! empty($marka['domains'][0])) {
                    $host = $marka['domains'][0];
                }
            }
            $host ??= config('brands.brands.bakimevleri.domains.0');
            $adres = fn (string $yol) => app()->environment('local', 'testing') ? url($yol) : 'https://'.$host.$yol;
            try {
                Mail::to($f->email)->sendNow(new KurumAylikZiyaretMail($f, $ziyaret, $tiklama, $ayAdi, $host,
                    $adres('/kurumlar/'.$f->slug.'/sahiplen'),
                    $adres('/kurum-bildirim-iptal/'.$f->id.'/'.KurumTalepBildirimi::iptalImzasi($f->id))));
                $gonderilen++;
            } catch (\Throwable $e) {
                Cache::forget($anahtar);
                Log::warning('Kurum aylık ziyaret maili gönderilemedi', ['facility' => $f->id, 'hata' => $e->getMessage()]);
            }
        }
        $this->info("{$ayAdi} ziyaret maili: uygun kurum {$uygun}, gönderilen {$gonderilen}".($this->option('dene') ? ' (deneme, gönderilmedi)' : ''));
    }
}
