<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\OfferRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

// 30 Eylul 2026: kullanicinin talebi - "ilgi ve talep ayni sey, neden iki
// ayri sayfa/isim var". Teklif Talebi (OfferRequest) ve Kurum Ilgi Talebi
// (FacilityInterestLead) ARKA PLANDA hala iki ayri tablo (davranislari
// farkli: biri gercek mesajlasma/teklif surecine bagli, digeri sadece
// satis amacli bir kayit) ama ADMIN GOZUNDE artik TEK bir "Ücret ve Bilgi
// Talepleri" listesi olarak birlesiyor. Sahipli kurumlarin talepleri
// (zaten dogrudan kurumun kendi paneline dusuyor) burada SADECE
// goruntulenir, aksiyon (WhatsApp gonder / sil) alinamaz.
class FeeInfoRequestController extends Controller
{
    /** @var \Illuminate\Support\Collection asıl talep id → benzer kurum kopyaları */
    private $kopyalar;

    private ?array $cepsizKurumlar = null;

    // 10 Aralık 2026 (kullanıcı isteği): filtreler birlikte çalışır ve veritabanında uygulanır (eski 500 kayıt sınırı
    // kalktı); sekmeler kısayol olarak kalır, sekme sayıları diğer filtrelere göre hesaplanır.
    private const SEKMELER = ['tumu', 'bekleyen', 'islem_yapildi', 'gercek', 'benzer', 'anlasmali', 'on_kayitli', 'sahipli'];

    public function index(Request $request)
    {
        $scope = in_array($request->query('scope'), self::SEKMELER, true) ? $request->query('scope') : 'tumu';
        $f = $this->filtreler($request);

        // Seçilen sekme + filtrelere uyan kayıtların yalnız id/tarihleri çekilir, sayfadaki 30 kayıt sonra tam yüklenir.
        // 22 Aralık 2026 (kullanıcı kararı): aile üyesinin henüz işlem yapılmamış talebi listenin en üstünde (öncelikli dönüş).
        $oncelik = fn ($r) => $r->family_user_id && ! $r->sent_to_facility_at ? 1 : 0;
        $anahtarlar = $this->sorgu('teklif', $f, $scope)?->get(['id', 'created_at', 'family_user_id', 'sent_to_facility_at'])->map(fn ($r) => ['tur' => 'teklif', 'id' => $r->id, 'created_at' => $r->created_at, 'oncelik' => $oncelik($r)]) ?? collect();
        $anahtarlar = $anahtarlar->concat($this->sorgu('ilgi', $f, $scope)?->get(['id', 'created_at', 'family_user_id', 'sent_to_facility_at'])->map(fn ($r) => ['tur' => 'ilgi', 'id' => $r->id, 'created_at' => $r->created_at, 'oncelik' => $oncelik($r)]) ?? collect())
            ->sortByDesc(fn ($r) => $r['oncelik'].'-'.str_pad((string) ($r['created_at']?->timestamp ?? 0), 12, '0', STR_PAD_LEFT).'-'.str_pad((string) $r['id'], 10, '0', STR_PAD_LEFT))
            ->values();

        $sayilar = [];
        foreach (self::SEKMELER as $sekme) {
            $sayilar[$sekme] = (int) ($this->sorgu('teklif', $f, $sekme)?->count() ?? 0) + (int) ($this->sorgu('ilgi', $f, $sekme)?->count() ?? 0);
        }

        $perPage = 30;
        $page = max(1, (int) $request->query('page', 1));
        $sayfa = $anahtarlar->forPage($page, $perPage)->values();

        $teklifler = OfferRequest::with('facility.city')->withCount('messages')->whereIn('id', $sayfa->where('tur', 'teklif')->pluck('id'))->get()->keyBy('id');
        $ilgiler = FacilityInterestLead::with('facility.city', 'benzerKaynak.facility')->whereIn('id', $sayfa->where('tur', 'ilgi')->pluck('id'))->get()->keyBy('id');
        // 7 Aralık 2026: asıl talebin hangi benzer kurumlara kopyalandığı (bkz. KurumTalepBildirimi::benzerKurumlaraKopyala).
        $this->kopyalar = FacilityInterestLead::with('facility:id,name')->whereIn('benzer_kaynak_id', $ilgiler->keys())->get()->groupBy('benzer_kaynak_id');

        $satirlar = $sayfa->map(fn ($k) => $k['tur'] === 'teklif'
            ? (isset($teklifler[$k['id']]) ? $this->normalizeOffer($teklifler[$k['id']]) : null)
            : (isset($ilgiler[$k['id']]) ? $this->normalizeLead($ilgiler[$k['id']]) : null))
            ->filter()->values();

        $items = new LengthAwarePaginator($satirlar, $anahtarlar->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        // İl listesi: yalnız talep gelmiş kurumların illeri.
        $talepKurumlari = OfferRequest::whereNotNull('facility_id')->distinct()->pluck('facility_id')
            ->concat(FacilityInterestLead::distinct()->pluck('facility_id'))->unique();
        $iller = City::whereIn('id', Facility::whereIn('id', $talepKurumlari)->distinct()->pluck('city_id'))->orderBy('name')->get(['id', 'name']);

        return view('admin.fee-info-requests.index', [
            'items' => $items, 'scope' => $scope, 'sayilar' => $sayilar, 'f' => $f, 'iller' => $iller,
            'ilTablosu' => $this->ilTablosu(),
            'filtreVar' => collect($f)->filter(fn ($v) => filled($v))->isNotEmpty(),
        ] + FacilityInterestLeadController::denemeOzeti());
    }

    /**
     * 24 Aralık 2026 (kullanıcı isteği): illere göre talep sayıları, sayfa her açıldığında canlı hesaplanır.
     * Gerçek talep = aile talebi + teklif talebi; benzer kurum kopyaları ayrı sütunda sayılır.
     * Bekleyen = kuruma henüz iletilmemiş, sahipli olmayan kurumdaki talep (sekmedeki "Bekleyen" ile aynı kural).
     */
    private function ilTablosu(): array
    {
        $otuz = now()->subDays(30);
        $yedi = now()->subDays(7);
        $bekleyenKosul = 'f.deleted_at IS NULL AND t.sent_to_facility_at IS NULL AND (f.is_broker_managed = 1 OR f.is_claimed = 0)';

        $satirlar = [];
        $ekle = function ($sonuc) use (&$satirlar) {
            foreach ($sonuc as $r) {
                $id = (int) $r->city_id;
                $satirlar[$id] ??= ['gercek' => 0, 'benzer' => 0, 'g30' => 0, 'g7' => 0, 'bekleyen' => 0];
                foreach (['gercek', 'benzer', 'g30', 'g7', 'bekleyen'] as $k) {
                    $satirlar[$id][$k] += (int) $r->$k;
                }
            }
        };

        $ekle(\DB::table('facility_interest_leads as t')->join('facilities as f', 'f.id', '=', 't.facility_id')
            ->whereNull('f.deleted_at')->groupBy('f.city_id')
            ->selectRaw('f.city_id,
                SUM(t.benzer_kaynak_id IS NULL) as gercek,
                SUM(t.benzer_kaynak_id IS NOT NULL) as benzer,
                SUM(t.benzer_kaynak_id IS NULL AND t.created_at >= ?) as g30,
                SUM(t.benzer_kaynak_id IS NULL AND t.created_at >= ?) as g7,
                SUM('.$bekleyenKosul.') as bekleyen', [$otuz, $yedi])->get());

        $ekle(\DB::table('offer_requests as t')->join('facilities as f', 'f.id', '=', 't.facility_id')
            ->whereNull('f.deleted_at')->whereNull('t.deleted_at')->groupBy('f.city_id')
            ->selectRaw('f.city_id,
                COUNT(*) as gercek, 0 as benzer,
                SUM(t.created_at >= ?) as g30,
                SUM(t.created_at >= ?) as g7,
                SUM('.$bekleyenKosul.') as bekleyen', [$otuz, $yedi])->get());

        $adlar = City::whereIn('id', array_keys($satirlar))->pluck('name', 'id');
        $liste = collect($satirlar)->map(fn ($v, $id) => $v + ['id' => $id, 'ad' => $adlar[$id] ?? 'İl belirtilmemiş'])
            ->sortBy([['gercek', 'desc'], ['benzer', 'desc'], ['ad', 'asc']])->values();

        $toplam = ['gercek' => 0, 'benzer' => 0, 'g30' => 0, 'g7' => 0, 'bekleyen' => 0];
        foreach ($liste as $r) {
            foreach ($toplam as $k => $_) {
                $toplam[$k] += $r[$k];
            }
        }

        return ['satirlar' => $liste, 'toplam' => $toplam];
    }

    private function filtreler(Request $request): array
    {
        $secim = fn (string $ad, array $izinli) => in_array($request->query($ad), $izinli, true) ? $request->query($ad) : null;
        $tarih = fn (string $ad) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($ad)) ? $request->query($ad) : null;

        return [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100) ?: null,
            'il' => ctype_digit((string) $request->query('il')) ? (int) $request->query('il') : null,
            'tarih' => $secim('tarih', ['bugun', '7', '30', 'bu_ay', 'gecen_ay', 'ozel']),
            'bas' => $tarih('bas'),
            'bit' => $tarih('bit'),
            'islem' => $secim('islem', ['bekleyen', 'yapildi']),
            'kurum' => $secim('kurum', ['anlasmali', 'on_kayitli', 'sahipli']),
            'talep' => $secim('talep', ['gercek', 'benzer', 'teklif']),
            'kaynak' => $secim('kaynak', ['form', 'arama', 'whatsapp', 'soru']),
            'durum' => $secim('durum', ['uye', 'deneme', 'mail_yok', 'tel_yok']),
        ];
    }

    /** Bir tablonun filtrelenmiş sorgusu; o tabloda hiçbir kayıt eşleşemezse null. */
    private function sorgu(string $tur, array $f, string $scope)
    {
        $teklif = $tur === 'teklif';
        // Teklif talebinin "kaynağı" her zaman formdur, "benzer kopyası" ve kurum maili kavramı yoktur.
        if ($teklif && (in_array($f['kaynak'], ['arama', 'whatsapp', 'soru'], true) || $f['talep'] === 'benzer' || $scope === 'benzer' || $f['durum'] === 'mail_yok')) {
            return null;
        }
        if (! $teklif && $f['talep'] === 'teklif') {
            return null;
        }

        $q = $teklif ? OfferRequest::query()->whereNotNull('facility_id') : FacilityInterestLead::query();

        // Kurum koşulları (silinmiş kurumun talebi listede hiç görünmez - eski davranış).
        $kurumDurumu = function ($fq, string $durum) {
            match ($durum) {
                'anlasmali' => $fq->where('is_broker_managed', true),
                'sahipli' => $fq->where('is_broker_managed', false)->where('is_claimed', true),
                'on_kayitli' => $fq->where('is_broker_managed', false)->where('is_claimed', false),
                'sahipli_degil' => $fq->where(fn ($w) => $w->where('is_broker_managed', true)->orWhere('is_claimed', false)),
            };
        };
        $q->whereHas('facility', function ($fq) use ($f, $scope, $kurumDurumu) {
            if ($f['il']) {
                $fq->where('city_id', $f['il']);
            }
            if ($f['kurum']) {
                $kurumDurumu($fq, $f['kurum']);
            }
            if (in_array($scope, ['anlasmali', 'on_kayitli', 'sahipli'], true)) {
                $kurumDurumu($fq, $scope);
            }
            if ($scope === 'bekleyen' || $f['islem'] === 'bekleyen' || $f['durum'] === 'mail_yok') {
                $kurumDurumu($fq, $f['durum'] === 'mail_yok' ? 'on_kayitli' : 'sahipli_degil');
            }
            if ($f['durum'] === 'uye') {
                $fq->where('is_subscribed', true)->whereDate('subscription_paid_until', '>=', now()->toDateString());
            } elseif ($f['durum'] === 'deneme') {
                $fq->whereNotNull('trial_started_at')->where('trial_ends_at', '>', now());
            } elseif ($f['durum'] === 'tel_yok') {
                $fq->whereIn('id', $this->cepTelefonuOlmayanKurumlar());
            }
        });

        if ($scope === 'bekleyen' || $f['islem'] === 'bekleyen') {
            $q->whereNull('sent_to_facility_at');
        }
        if ($scope === 'islem_yapildi' || $f['islem'] === 'yapildi') {
            $q->whereNotNull('sent_to_facility_at');
        }
        if (! $teklif) {
            if ($scope === 'gercek' || $f['talep'] === 'gercek') {
                $q->whereNull('benzer_kaynak_id');
            }
            if ($scope === 'benzer' || $f['talep'] === 'benzer') {
                $q->whereNotNull('benzer_kaynak_id');
            }
            if ($f['kaynak'] === 'form') {
                $q->where(fn ($w) => $w->whereNull('source')->orWhereNotIn('source', ['arama', 'whatsapp', 'soru']));
            } elseif ($f['kaynak']) {
                $q->where('source', $f['kaynak']);
            }
            if ($f['durum'] === 'mail_yok') {
                $q->whereNull('kurum_mail_at')->whereNull('kurum_ozet_at');
            }
        }

        if ($f['q']) {
            $ara = '%'.addcslashes($f['q'], '%_\\').'%';
            $rakam = preg_replace('/\D+/', '', $f['q']);
            $q->where(function ($w) use ($ara, $rakam) {
                $w->where('full_name', 'like', $ara)->orWhere('phone', 'like', $ara)->orWhere('email', 'like', $ara)
                    ->orWhere('message', 'like', $ara)
                    ->orWhereHas('facility', fn ($fq) => $fq->where('name', 'like', $ara));
                // Telefon boşluklu/tireli kayıtlı olabilir: yalnız rakamlarla da eşleştir (son 7+ hane).
                if (strlen($rakam) >= 7) {
                    $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') like ?", ['%'.substr($rakam, -10).'%']);
                }
            });
        }

        [$bas, $bit] = $this->tarihAraligi($f);
        if ($bas) {
            $q->where('created_at', '>=', $bas);
        }
        if ($bit) {
            $q->where('created_at', '<=', $bit);
        }

        return $q;
    }

    private function tarihAraligi(array $f): array
    {
        return match ($f['tarih']) {
            'bugun' => [now()->startOfDay(), null],
            '7' => [now()->subDays(7), null],
            '30' => [now()->subDays(30), null],
            'bu_ay' => [now()->startOfMonth(), null],
            'gecen_ay' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'ozel' => [$f['bas'] ? Carbon::parse($f['bas'])->startOfDay() : null, $f['bit'] ? Carbon::parse($f['bit'])->endOfDay() : null],
            default => [null, null],
        };
    }

    /** Talep gelmiş kurumlardan cep telefonu olmayanlar (sabit hat / geçersiz) - WhatsApp gönderilemeyenler. */
    private function cepTelefonuOlmayanKurumlar(): array
    {
        return $this->cepsizKurumlar ??= Facility::whereIn('id', OfferRequest::whereNotNull('facility_id')->distinct()->pluck('facility_id')
            ->concat(FacilityInterestLead::distinct()->pluck('facility_id'))->unique())
            ->get(['id', 'phone', 'whatsapp_phone'])
            ->filter(fn ($k) => kayit_whatsapp_numarasi($k) === '')
            ->pluck('id')->all();
    }

    public function sendWhatsapp(Request $request, string $type, int $id)
    {
        [$model, $facility] = $this->findRecord($type, $id);
        if (! $model || ! $facility) {
            return back()->with('error', 'Kayıt bulunamadı.');
        }
        abort_if($facility->is_claimed && ! $facility->is_broker_managed, 403, 'Sahipli kurum talepleri buradan yönetilemez.');

        // 7 Aralık 2026: ön kayıtlı kurumun talebinde ailenin bilgisi WhatsApp'a YAZILMAZ; kuruma özel ücretsiz deneme
        // bağlantısı gider ve aynı anda kurumun mailine bildirim düşer (6 Aralık kullanıcı kararı). Anlaşmalı kurum ve
        // teklif talepleri eskisi gibi.
        if ($type === 'ilgi' && ! $facility->is_broker_managed) {
            return app(FacilityInterestLeadController::class)->whatsapp($model);
        }

        $mesaj = $this->whatsappMessage($model, $facility);
        $url = facility_whatsapp_url_with_message($facility, $mesaj);
        if (! $url) {
            return back()->with('error', 'Kurumun geçerli bir cep telefonu numarası yok, WhatsApp gönderilemedi.');
        }

        // 5 Ekim 2026: kullanicinin bildirdigi gercek hata - "WhatsApp
        // Gonder" sent_to_facility_at'i dolduruyordu ama status HICBIR
        // ZAMAN degismiyordu, bu yuzden dashboard'daki "yeni talep/ilgi"
        // sayaci (bkz. Admin\DashboardController) islem yapilmis kayitlari
        // da SURESIZ "yeni" sayiyordu - admin kacini gercekten islediğini
        // ayirt edemiyordu, uyari HICBIR ZAMAN azalmiyordu. Gonderim aninda
        // durum da "islendi" olarak guncellenir. Iki tablo FARKLI status
        // sozlugu kullaniyor (OfferRequest Ingilizce: new/contacted/closed,
        // FacilityInterestLead Turkce: yeni/...) - her biri kendi sozluguyle
        // guncellenir.
        $model->update([
            'sent_to_facility_at' => now(),
            'status' => $type === 'teklif' ? 'contacted' : 'iletisime_gecildi',
        ]);
        log_admin_event('fee_info_request_sent_whatsapp', $model, ['type' => $type]);

        return redirect($url);
    }

    // 5 Ekim 2026: kullanicinin talebi - "İşlem Yapıldı" sekmesi/butonu
    // olmali. WhatsApp butonu SADECE cep telefonlu kurumlarda gorunuyor -
    // sabit hatli/telefonsuz kurumlarin talepleri telefonla/baska yoldan
    // isleniyor olsa bile hicbir zaman "yeni"den cikamiyordu, dashboard'daki
    // uyari o kurumlar icin SURESIZ kalirdi. Bu, WhatsApp gondermeden de
    // (telefonla arandi, zaten biliniyordu vb.) admin'in talebi elle
    // "islendi" isaretlemesini saglar - ayni status gecisini (ve ayni
    // sent_to_facility_at alanini, "Durum" kolonundaki "islendi" rozeti
    // icin) kullanir, sadece WhatsApp linki acmaz.
    public function markHandled(string $type, int $id)
    {
        [$model, $facility] = $this->findRecord($type, $id);
        if (! $model) {
            return back()->with('error', 'Kayıt bulunamadı.');
        }
        abort_if($facility && $facility->is_claimed && ! $facility->is_broker_managed, 403, 'Sahipli kurum talepleri buradan yönetilemez.');

        // 7 Aralık 2026: ön kayıtlı kurumun talebinde "İşlem yapıldı" kurumun mailine bildirim de gönderir (6 Aralık kararı).
        if ($type === 'ilgi' && $facility && ! $facility->is_broker_managed) {
            return app(FacilityInterestLeadController::class)->islemYapildi($model);
        }

        $model->update([
            'sent_to_facility_at' => $model->sent_to_facility_at ?? now(),
            'status' => $type === 'teklif' ? 'contacted' : 'iletisime_gecildi',
        ]);
        log_admin_event('fee_info_request_marked_handled', $model, ['type' => $type]);

        return back()->with('success', 'Talep işlendi olarak işaretlendi.');
    }

    public function destroy(string $type, int $id)
    {
        [$model, $facility] = $this->findRecord($type, $id);
        if (! $model) {
            return back()->with('error', 'Kayıt bulunamadı.');
        }
        abort_if($facility && $facility->is_claimed && ! $facility->is_broker_managed, 403, 'Sahipli kurum talepleri buradan silinemez.');

        $model->delete();

        return back()->with('success', 'Talep silindi.');
    }

    private function findRecord(string $type, int $id): array
    {
        if ($type === 'teklif') {
            $model = OfferRequest::with('facility')->find($id);
        } elseif ($type === 'ilgi') {
            $model = FacilityInterestLead::with('facility')->find($id);
        } else {
            $model = null;
        }

        return [$model, $model?->facility];
    }

    private function normalizeOffer(OfferRequest $r): ?array
    {
        if (! $r->facility) {
            return null;
        }

        return [
            'tur' => 'teklif',
            'id' => $r->id,
            'aile_uyesi' => (bool) $r->family_user_id,
            'kurum' => $r->facility,
            'kurum_durumu' => $this->kurumDurumu($r->facility),
            'full_name' => $r->full_name,
            'phone' => $r->phone,
            'email' => $r->email,
            'message' => $r->message,
            'created_at' => $r->created_at,
            'sent_to_facility_at' => $r->sent_to_facility_at,
            'benzer' => false,
            // 5 Kasım 2026: yazışma incelemesi yalnızca üye aile + en az bir mesaj varsa anlamlı.
            'yazisma_var' => $r->family_user_id && ($r->messages_count ?? 0) > 0,
        ];
    }

    private function normalizeLead(FacilityInterestLead $l): ?array
    {
        if (! $l->facility) {
            return null;
        }

        return [
            'tur' => 'ilgi',
            'id' => $l->id,
            'aile_uyesi' => (bool) $l->family_user_id,
            'kurum' => $l->facility,
            'kurum_durumu' => $this->kurumDurumu($l->facility),
            'full_name' => $l->full_name,
            'phone' => $l->phone,
            'email' => $l->email,
            'message' => $l->message,
            'created_at' => $l->created_at,
            'sent_to_facility_at' => $l->sent_to_facility_at,
            'lead' => $l,
            'benzer' => (bool) $l->benzer_kaynak_id,
            'asil_kurum' => $l->benzerKaynak?->facility?->name,
            'kopya_kurumlar' => ($this->kopyalar[$l->id] ?? collect())->map(fn ($k) => $k->facility?->name)->filter()->values()->all(),
        ];
    }

    private function kurumDurumu(\App\Models\Facility $facility): string
    {
        if ($facility->is_broker_managed) {
            return 'anlasmali';
        }

        return $facility->is_claimed ? 'sahipli' : 'on_kayitli';
    }

    private function whatsappMessage($model, \App\Models\Facility $facility): string
    {
        $tur = $facility->is_broker_managed ? 'Anlaşmalı kurum' : 'Ön kayıtlı kurum';
        $satirlar = [
            "Merhaba, \"{$facility->name}\" için bakimevleri.com üzerinden yeni bir ücret/bilgi talebi geldi. ({$tur})",
            'Ad Soyad: '.$model->full_name,
            'Telefon: '.$model->phone,
        ];
        // 14 Aralık 2026 (kullanıcı kararı): formda alınan tüm bilgiler kuruma iletilir.
        if ($model->email) {
            $satirlar[] = 'E-posta: '.$model->email;
        }
        foreach (['care_for' => 'Kimin için', 'patient_name' => 'Bakım alacak kişi', 'patient_age' => 'Yaşı', 'needed_from' => 'Ne zaman'] as $alan => $etiket) {
            if (filled($model->{$alan} ?? null)) {
                $deger = $model->{$alan} instanceof \DateTimeInterface ? $model->{$alan}->format('d.m.Y') : $model->{$alan};
                $satirlar[] = $etiket.': '.$deger;
            }
        }
        if (($model->budget_min ?? null) || ($model->budget_max ?? null)) {
            $satirlar[] = 'Bütçe: '.trim(($model->budget_min ? number_format((float) $model->budget_min, 0, ',', '.').' ₺' : '').(($model->budget_max ?? null) ? ' - '.number_format((float) $model->budget_max, 0, ',', '.').' ₺' : ''), ' -');
        }
        if ($model->message) {
            $satirlar[] = 'Mesaj: '.$model->message;
        }
        $satirlar[] = 'Talep tarihi: '.$model->created_at?->format('d.m.Y H:i');

        return implode("\n", $satirlar);
    }
}
