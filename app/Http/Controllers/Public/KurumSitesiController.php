<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\FacilityInterestLead;
use App\Models\FacilityUser;
use App\Models\FacilityWebsite;
use App\Models\OfferRequest;
use App\Services\OfferRequestNotificationService;
use Illuminate\Http\Request;

// 23 Ekim 2026: kullanıcının talebi - kurumun internet sitesi.
// Adres: bakimevleri.com/siteler/{slug}; alan adı tanımlanıp site yayına
// alınmışsa o adrese kalıcı yönlendirilir (alan adından açılışı
// ServeFacilityWebsiteDomain ara katmanı yapar). Yayında olmayan site
// yalnızca kurumun kendi yetkilisi ve admin tarafından önizlenebilir.
// "Profesyonel Site" paketinde çok sayfalı premium şablon kullanılır;
// önizlemede ?tasarim=pro ile paketi olmayan kurum da bu şablonu görebilir.
class KurumSitesiController extends Controller
{
    /** 15 Aralık 2026: "Sıcak Yuva" tasarımındaki ziyaret formunun saat seçenekleri. */
    public const ZIYARET_SAATLERI = ['Sabah (09:00-12:00)', 'Öğle (12:00-14:00)', 'Öğleden sonra (14:00-18:00)'];

    public function show(Request $request)
    {
        $site = $this->findBySlug((string) $request->route('slug'));
        $preview = $this->canPreview($site);

        if (! $site->isLive() && ! $preview) {
            abort(404);
        }
        $onizleme = $request->boolean('onizleme');
        if ($site->isLive() && $site->custom_domain && ! $onizleme) {
            $sayfa = (string) $request->route('sayfa');

            return redirect()->away($site->publicUrl().($sayfa !== '' ? '/'.$sayfa : ''), 301);
        }

        return $this->render($request, $site, ! $site->isLive(), $preview, '/siteler/'.$site->slug, (string) $request->route('sayfa'));
    }

    /**
     * Alan adından gelen istek (bkz. ServeFacilityWebsiteDomain).
     */
    public function showForDomain(Request $request, FacilityWebsite $site, string $sayfa = '')
    {
        return $this->render($request, $site, false, false, '', $sayfa);
    }

    public function contact(Request $request, OfferRequestNotificationService $notifier)
    {
        $site = $this->findBySlug((string) $request->route('slug'));
        abort_unless($site->isLive() || $this->canPreview($site), 404);

        $geri = route('kurum-sitesi.show', ['slug' => $site->slug]);
        if ($request->input('kaynak') === 'iletisim') {
            $geri .= '/iletisim';
        }
        // 29 Ekim 2026: demo linkiyle bakan kişinin formu gerçek talep oluşturmaz.
        if (! $site->isLive() && ! $this->isOwnerOrAdmin($site)) {
            return redirect($geri.'#iletisim')->with('kurum_sitesi_basarili', 'Bu bir demo sitedir; iletişim formu site yayına alınınca çalışır.');
        }

        return $this->handleContact($request, $site, $notifier, $geri);
    }

    public function contactForDomain(Request $request, FacilityWebsite $site, OfferRequestNotificationService $notifier)
    {
        return $this->handleContact($request, $site, $notifier, $request->input('kaynak') === 'iletisim' ? '/iletisim' : '/');
    }

    /**
     * WhatsApp / telefon tıklamasını sayar (sayfadaki betik gönderir).
     */
    public function event(Request $request)
    {
        $site = $this->findBySlug((string) $request->route('slug'));

        return $this->recordEvent($request, $site);
    }

    public function eventForDomain(Request $request, FacilityWebsite $site)
    {
        return $this->recordEvent($request, $site);
    }

    private function recordEvent(Request $request, FacilityWebsite $site)
    {
        $tur = (string) $request->input('tur');
        if ($site->isLive() && in_array($tur, ['whatsapp', 'arama'], true) && ! $this->isBot($request)) {
            $site->recordStat($tur);
        }

        return response()->noContent();
    }

    private function handleContact(Request $request, FacilityWebsite $site, OfferRequestNotificationService $notifier, string $back)
    {
        // Honeypot (bkz. partials/honeypot.blade.php).
        $request->validate(['website' => 'max:0']);
        $data = $request->validate([
            'full_name' => 'required|string|max:120',
            'phone' => 'required|string|max:30',
            'message' => 'nullable|string|max:2000',
            // 15 Aralık 2026: "Sıcak Yuva" tasarımındaki ziyaret planlama alanları (isteğe bağlı).
            'ziyaret_gunu' => 'nullable|date|after_or_equal:today|before_or_equal:'.now()->addMonths(3)->toDateString(),
            'ziyaret_saati' => ['nullable', 'string', \Illuminate\Validation\Rule::in(self::ZIYARET_SAATLERI)],
        ], [
            'ziyaret_gunu.after_or_equal' => 'Ziyaret günü bugünden önce olamaz.',
            'ziyaret_gunu.before_or_equal' => 'Ziyaret günü en fazla 3 ay sonrası olabilir.',
        ]);
        $facility = $site->facility;
        $ziyaret = '';
        if (! empty($data['ziyaret_gunu']) || ! empty($data['ziyaret_saati'])) {
            $ziyaret = 'Ziyaret isteği: '.trim((! empty($data['ziyaret_gunu']) ? \Illuminate\Support\Carbon::parse($data['ziyaret_gunu'])->locale('tr')->translatedFormat('j F Y l') : '')
                .(! empty($data['ziyaret_saati']) ? ', '.$data['ziyaret_saati'] : ''), ', ');
        }
        $data['message'] = trim($ziyaret."\n".trim((string) ($data['message'] ?? '')));
        $message = trim($data['message']."\n\n(Kurumun internet sitesindeki iletişim formundan gönderildi.)");

        // Talep, panel hesabı olan kurumda kurum paneline (doğrudan talep)
        // düşer; olmayan kurumda admin "İlgi ve Ücret Talebi" listesine.
        if ($facility->is_claimed || $facility->is_broker_managed) {
            $offer = OfferRequest::create([
                'facility_id' => $facility->id,
                'city_id' => $facility->city_id,
                'facility_category_id' => $facility->facility_category_id,
                'brand' => 'bakimevleri',
                'full_name' => $data['full_name'],
                'phone' => $data['phone'],
                'message' => $message,
            ]);
            $notifier->notify($offer);
        } else {
            FacilityInterestLead::create([
                'facility_id' => $facility->id,
                'brand' => 'bakimevleri',
                'full_name' => $data['full_name'],
                'phone' => $data['phone'],
                'message' => $message,
            ]);
        }
        if ($site->isLive()) {
            $site->recordStat('form');
        }

        // 23 Ekim 2026: kullanıcının talebi - form, kurumun WhatsApp (cep)
        // hattına yönlendirir; mesaj hazır yazılı gelir. Talep yukarıda yine
        // kaydedilir. Cep hattı yoksa eskisi gibi teşekkür mesajı gösterilir.
        $wa = classify_phone_type($facility->phone) === 'mobile' ? normalize_whatsapp_number($facility->phone) : '';
        if ($wa) {
            $metin = 'Merhaba, internet sitenizden yazıyorum.'."\nAdım: ".$data['full_name']."\nTelefonum: ".$data['phone']
                .(trim((string) ($data['message'] ?? '')) !== '' ? "\n".trim($data['message']) : '');

            return redirect()->away('https://wa.me/'.$wa.'?text='.rawurlencode($metin));
        }

        return redirect($back.'#iletisim')->with('kurum_sitesi_basarili', 'Mesajınız kuruma iletildi, en kısa sürede sizi arayacaklar.');
    }

    private function findBySlug(string $slug): FacilityWebsite
    {
        $site = FacilityWebsite::where('slug', $slug)->first();
        abort_unless($site && $site->facility, 404);

        return $site;
    }

    private function canPreview(FacilityWebsite $site): bool
    {
        // 29 Ekim 2026: geçerli demo linkiyle gelen ziyaretçi de önizler (bkz. HasDemoLink).
        return $this->isOwnerOrAdmin($site) || $site->demoAccess(request());
    }

    private function isOwnerOrAdmin(FacilityWebsite $site): bool
    {
        if (session('admin_id')) {
            return true;
        }
        $userId = session('facility_user_id');

        return $userId && (int) FacilityUser::whereKey($userId)->value('facility_id') === (int) $site->facility_id;
    }

    private function isBot(Request $request): bool
    {
        return (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|python|headless/i', (string) $request->userAgent());
    }

    private function render(Request $request, FacilityWebsite $site, bool $isPreview, bool $canPreview, string $base, string $sayfa)
    {
        $facility = $site->facility->load(['city', 'category', 'images', 'googleReviews', 'approvedReviews']);
        // Gerçek fotoğraf yoksa örnek görseller "temsili" notuyla gösterilir.
        [$gallery, $temsili] = FacilityWebsite::siteGallery($facility);
        $hero = $gallery->firstWhere('id', $site->hero_image_id)
            ?? $gallery->firstWhere('is_primary', true)
            ?? $gallery->first();
        // 28 Ekim 2026: TTB kılavuzu - sağlık kuruluşu sitelerinde hasta yorumu gösterilmez.
        $reviews = $facility->hidesPatientReviews() ? collect() : FacilityWebsite::siteReviews($facility);
        $whatsapp = classify_phone_type($facility->phone) === 'mobile' ? normalize_whatsapp_number($facility->phone) : '';

        // Profesyonel şablon: paket etkinse, ya da önizlemede ?tasarim=pro ile.
        // 25 Ekim 2026: ?tasarim=hareketli - yeni hareketli Profesyonel tasarımın deneme önizlemesi (yalnızca admin/kurum önizlemesi).
        $hareketli = $canPreview && $request->input('tasarim') === 'hareketli';
        $demoPro = $canPreview && in_array($request->input('tasarim'), ['pro', 'klasik', 'hareketli', 'sicak', 'sicak_yesil'], true);
        $standartZorla = $canPreview && $request->input('tasarim') === 'standart';
        $pro = ($site->isPro() && ! $standartZorla) || $demoPro;
        // Admin'in siteye seçtiği Profesyonel tasarım; önizlemede ?tasarim=pro klasiği, ?tasarim=hareketli hareketliyi gösterir.
        $hareketliDemo = $hareketli;
        $hareketli = $pro && ($hareketliDemo || ($site->pro_tasarim === 'hareketli' && ! ($canPreview && $request->input('tasarim') === 'klasik')));
        // 15 Aralık 2026: "Sıcak Yuva" tasarımı. Admin seçtiyse (pro_tasarim=sicak) yayında da açılır;
        // önizlemede ?tasarim=sicak ile denenir, ?renk= ile 8 renkten biri gösterilir (demo renk seçici).
        $istenenTasarim = $canPreview ? (string) $request->input('tasarim') : '';
        $sicakTasarim = $pro && (in_array($istenenTasarim, ['sicak', 'sicak_yesil'], true)
            || ($site->pro_tasarim === 'sicak' && ! in_array($istenenTasarim, ['pro', 'klasik', 'hareketli'], true)));
        $sicakRenk = $site->sicakRenkAnahtari($canPreview ? ($istenenTasarim === 'sicak_yesil' ? 'yesil' : (string) $request->input('renk')) : null);
        if ($sayfa !== '' && ! $pro) {
            return redirect($base === '' ? '/' : $base.($isPreview ? '?onizleme=1' : ''));
        }

        $ortak = [
            'site' => $site,
            'facility' => $facility,
            'gallery' => $gallery,
            'hero' => $hero,
            'temsili' => $temsili,
            'reviews' => $reviews,
            'isPreview' => $isPreview,
            'whatsapp' => $whatsapp,
        ];

        // Kurumun kendi ve adminin bakışları sayılmaz.
        if (! $isPreview && ! $canPreview && ! $this->isBot($request)) {
            $site->recordStat('ziyaret');
        }

        if (! $pro) {
            return response()->view('themes._shared.kurum-sitesi.show', $ortak + [
                'renk' => $site->themeColors(),
                'formAction' => $base === '' ? '/iletisim' : route('kurum-sitesi.iletisim', ['slug' => $site->slug], false),
            ])->header('X-Robots-Tag', $isPreview ? 'noindex, nofollow' : 'index, follow');
        }

        $sayfalar = $this->proPages($site, $facility, $gallery, $reviews, $sicakTasarim);
        if ($sayfa !== '' && ! isset($sayfalar[$sayfa])) {
            abort(404);
        }
        $sorgu = $hareketliDemo ? '?onizleme=1&tasarim=hareketli' : ($demoPro ? '?onizleme=1&tasarim='.$request->input('tasarim') : (($isPreview || $request->boolean('onizleme')) ? '?onizleme=1' : ''));

        if ($sicakTasarim) {
            if ($canPreview && $request->filled('renk') && isset(FacilityWebsite::SICAK_RENKLER[$request->input('renk')])) {
                $sorgu .= ($sorgu === '' ? '?' : '&').'renk='.$sicakRenk;
            }

            return response()->view('themes._shared.kurum-sitesi.pro.sicak', $ortak + [
                'sicakRenk' => $sicakRenk,
                'sayfa' => $sayfa,
                'sayfalar' => $sayfalar,
                'link' => fn (string $s = '') => ($base === '' ? '/'.$s : $base.($s !== '' ? '/'.$s : '')).$sorgu,
                'formAction' => ($base === '' ? '' : $base).'/iletisim',
                'olayAdresi' => ($base === '' ? '' : $base).'/olay',
                'demoPro' => $demoPro,
            ])->header('X-Robots-Tag', $isPreview || $demoPro ? 'noindex, nofollow' : 'index, follow');
        }

        return response()->view('themes._shared.kurum-sitesi.pro.sayfa', $ortak + [
            'renk' => $site->proColors(),
            'sayfa' => $sayfa,
            'sayfalar' => $sayfalar,
            'link' => fn (string $s = '') => ($base === '' ? '/'.$s : $base.($s !== '' ? '/'.$s : '')).$sorgu,
            'formAction' => ($base === '' ? '' : $base).'/iletisim',
            'olayAdresi' => ($base === '' ? '' : $base).'/olay',
            'demoPro' => $demoPro,
            'hareketli' => $hareketli,
            'hareketliDemo' => $hareketliDemo,
        ])->header('X-Robots-Tag', $isPreview ? 'noindex, nofollow' : 'index, follow');
    }

    /**
     * İçeriği olan iç sayfalar (menüde yalnızca bunlar çıkar).
     *
     * @return array<string, string>
     */
    /** 25 Ekim 2026: site haritası için - Profesyonel sitede içeriği olan iç sayfaların adresleri. */
    public function sayfaListesi(FacilityWebsite $site): array
    {
        if (! $site->isPro() || ! $site->facility) {
            return [];
        }
        $facility = $site->facility->load(['city', 'category', 'images', 'googleReviews', 'approvedReviews']);
        [$gallery] = FacilityWebsite::siteGallery($facility);

        return array_keys($this->proPages($site, $facility, $gallery, FacilityWebsite::siteReviews($facility), $site->pro_tasarim === 'sicak'));
    }

    private function proPages(FacilityWebsite $site, $facility, $gallery, $reviews, bool $sicak = false): array
    {
        $var = [
            // 15 Aralık 2026: Sıcak Yuva'da yalnızca kurumun/adminin yazdığı tanıtım yazısı kullanılır.
            'hakkimizda' => $site->sectionEnabled('hakkimizda') && trim($sicak ? (string) $site->about_text : $site->aboutText()) !== '',
            'hizmetler' => $site->sectionEnabled('hizmetler') && collect($facility->services ?? [])->filter()->isNotEmpty(),
            'galeri' => $site->sectionEnabled('galeri') && $gallery->isNotEmpty(),
            'ekibimiz' => (bool) $site->listOf('team'),
            'duyurular' => (bool) $site->listOf('announcements'),
            'sss' => (bool) $site->listOf('faqs'),
            'iletisim' => true,
        ];

        return array_filter(FacilityWebsite::PRO_PAGES, fn ($k) => $var[$k] ?? false, ARRAY_FILTER_USE_KEY);
    }
}
