<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\BalanceController as AdminBalanceController;
use App\Http\Controllers\Admin\CityController as AdminCityController;
use App\Http\Controllers\Admin\ContactMessageController as AdminContactMessageController;
use App\Http\Controllers\Admin\WhatsappClickController as AdminWhatsappClickController;
use App\Http\Controllers\Admin\ChatController as AdminChatController;
use App\Http\Controllers\Admin\ChatSettingsController as AdminChatSettingsController;
use App\Http\Controllers\Admin\ContentPageController as AdminContentPageController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DataExtractorController as AdminDataExtractorController;
use App\Http\Controllers\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Admin\FacilityCategoryController as AdminFacilityCategoryController;
use App\Http\Controllers\Admin\FacilityClaimController as AdminFacilityClaimController;
use App\Http\Controllers\Admin\FacilityController as AdminFacilityController;
use App\Http\Controllers\Admin\FacilityInvitationController as AdminFacilityInvitationController;
use App\Http\Controllers\Admin\BrokerController as AdminBrokerController;
use App\Http\Controllers\Admin\OccupancyController as AdminOccupancyController;
use App\Http\Controllers\Admin\FacilityRegistrationController as AdminFacilityRegistrationController;
use App\Http\Controllers\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\Admin\FacilityQuestionController as AdminFacilityQuestionController;
use App\Http\Controllers\Admin\NearbySearchController as AdminNearbySearchController;
use App\Http\Controllers\Admin\OfferRequestController as AdminOfferRequestController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SiteStatsController as AdminSiteStatsController;
use App\Http\Controllers\Admin\SubscriptionPackageController as AdminSubscriptionPackageController;
use App\Http\Controllers\Admin\TrashController as AdminTrashController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\WalletTopupController as AdminWalletTopupController;
use App\Http\Controllers\Facility\AuthController as FacilityAuthController;
use App\Http\Controllers\Facility\PasswordResetController as FacilityPasswordResetController;
use App\Http\Controllers\Facility\DashboardController as FacilityDashboardController;
use App\Http\Controllers\Facility\MessageController as FacilityMessageController;
use App\Http\Controllers\Facility\NotificationController as FacilityNotificationController;
use App\Http\Controllers\Facility\ProfileController as FacilityProfileController;
use App\Http\Controllers\Facility\QuoteController as FacilityQuoteController;
use App\Http\Controllers\Facility\SubscriptionController as FacilitySubscriptionController;
use App\Http\Controllers\Facility\WalletController as FacilityWalletController;
use App\Http\Controllers\Family\AuthController as FamilyAuthController;
use App\Http\Controllers\Family\GoogleAuthController as FamilyGoogleAuthController;
use App\Http\Controllers\Family\PasswordResetController as FamilyPasswordResetController;
use App\Http\Controllers\Family\DashboardController as FamilyDashboardController;
use App\Http\Controllers\Family\EmailVerificationController as FamilyEmailVerificationController;
use App\Http\Controllers\Family\MessageController as FamilyMessageController;
use App\Http\Controllers\Family\NotificationController as FamilyNotificationController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\EngagementController;
use App\Http\Controllers\Public\FacilityClaimController;
use App\Http\Controllers\Public\FacilityRegistrationController;
use App\Http\Controllers\Public\FacilityRegistrationGoogleAuthController;
use App\Http\Controllers\Public\CronRunnerController;
use App\Http\Controllers\Public\HealthController;
use App\Http\Controllers\Public\OpsController;
use App\Http\Controllers\Public\FacilityController;
use App\Http\Controllers\Public\FaqController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\LocationGuideController;
use App\Http\Controllers\Public\OfferRequestController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\RobotsController;
use App\Http\Controllers\Public\SitemapController;
use App\Http\Controllers\Public\GoogleChatAuthController;
use App\Http\Controllers\Public\SupportChatController;
use App\Http\Controllers\Admin\FacilityReviewController as AdminFacilityReviewController;
use App\Http\Controllers\Admin\VisitRequestController as AdminVisitRequestController;
use App\Http\Controllers\Public\FacilityReviewController;
use App\Http\Controllers\Public\VisitRequestController;
use App\Http\Controllers\Public\DiscoveryController;
use App\Http\Controllers\Public\CareAdvisorController;
use App\Http\Controllers\Public\FacilityQuestionController;
use App\Http\Controllers\Public\GuideController;
use App\Http\Controllers\Public\ManifestController;
use App\Http\Controllers\Public\NearbyController;
use App\Http\Controllers\Public\PushSubscriptionController;
use App\Http\Controllers\Public\WhatsappController;
use App\Http\Controllers\Public\PriceGuideController;
use App\Http\Controllers\Public\StatsController;
use App\Http\Controllers\Facility\QuestionController as FacilityQuestionPanelController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Ortak route grubu: hem gercek domain'lerde hem de localhost'ta
| /site/{brand} prefix'i ile ayni route isimleri (brand. on ekiyle) calisir.
| ResolveBrand middleware host'a veya route param'ina bakarak markayi cozer.
|--------------------------------------------------------------------------
*/
$siteRoutes = function () {
    Route::get('/', [HomeController::class, 'index'])->middleware('static.cache')->name('home');
    Route::get('/karar-sihirbazi', [EngagementController::class, 'wizard'])->middleware('static.cache')->name('engagement.wizard');
    Route::get('/bakim-danismani', [CareAdvisorController::class, 'form'])->middleware('static.cache')->name('care-advisor.form');
    Route::get('/bakim-danismani/sonuclar', [CareAdvisorController::class, 'results'])->name('care-advisor.results');
    Route::post('/bakim-danismani/ilerleme', [CareAdvisorController::class, 'progress'])->name('care-advisor.progress');
    Route::get('/karsilastir', [EngagementController::class, 'compare'])->name('engagement.compare');
    Route::get('/favoriler', [EngagementController::class, 'favorites'])->middleware('family.auth')->name('engagement.favorites');
    // 24 Agustos 2026: Google Search Console'da bulundu - bolum belirtilmeden
    // /rehber'e giden (muhtemelen eski/dis bir baglanti) istekler 404
    // doruyordu, /rehber/{sectionSlug} zorunlu parametre bekliyor. Varsayilan
    // boluma yonlendirilir.
    Route::get('/rehber', function () {
        $brand = current_brand();
        $defaultSection = $brand['default_section'] ?? array_key_first(service_sections());

        return redirect(brand_route('location-guide.index', ['sectionSlug' => $defaultSection]));
    });
    Route::get('/rehber/{sectionSlug}', [LocationGuideController::class, 'index'])->middleware('static.cache')->name('location-guide.index');
    Route::get('/rehber/{sectionSlug}/{citySlug}/kategori/{categorySlug}/{districtSlug?}', [LocationGuideController::class, 'showCategory'])->middleware('static.cache')->name('location-guide.category');
    Route::get('/rehber/{sectionSlug}/{citySlug}/{districtSlug?}', [LocationGuideController::class, 'show'])->middleware('static.cache')->name('location-guide.show');
    // 13 Ekim 2026: kullanicinin talebi - pazar arastirmasinda ailelerin
    // genel "rehabilitasyon" degil dogrudan TANI (disleksi, otizm, vb.)
    // aradigi tespit edildi, bkz. TaniRehberiController ayni tarihli yorum.
    Route::get('/tani-rehberi/{taniSlug}/{citySlug}/{districtSlug?}', [\App\Http\Controllers\Public\TaniRehberiController::class, 'show'])->middleware('static.cache')->name('tani-rehberi.show');
    Route::get('/kurumlar', [FacilityController::class, 'index'])->middleware('throttle:public-browse')->name('facilities.index');
    // 7 Ekim 2026: kullanicinin talebi - "Özel Doktorlar" (doktorlar), 4.
    // bolum. BILEREK henuz hicbir menude linklenmiyor (sadece dogrudan
    // URL ile erisilir) - kullanici onaylamadan public hale getirilmeyecek.
    Route::get('/uzmanlar', [\App\Http\Controllers\Public\ExpertController::class, 'index'])->middleware('throttle:public-browse')->name('experts.index');
    Route::post('/uzmanlar/olay', [\App\Http\Controllers\Public\ExpertController::class, 'cardEvent'])->middleware('throttle:public-browse')->name('experts.card-event');
    // 1 Kasım 2026: gerçek ziyaretçi sayacı - sayfadaki küçük betik günde bir kez çağırır; yalnızca sayfa metnini çeken botlar çağırmaz.
    Route::post('/ziyaret', function (\Illuminate\Http\Request $request) {
        // 7 Aralık 2026: Meta/Bing sayfa tarayıcıları da ayıklanır (bkz. GirisSayaci::botMu).
        if (app()->bound('currentBrand') && ! \App\Support\GirisSayaci::botMu($request)) {
            \App\Models\SiteVisit::recordRealVisit(app('currentBrand')['slug']);
        }

        return response()->noContent();
    })->middleware('throttle:public-browse')->name('site-visit.beacon');
    // 19 Kasım 2026: çerezsiz giriş sayacı - ziyaretçi siteye dışarıdan girdiği anda bir kez (bkz. App\Support\GirisSayaci).
    Route::post('/giris-sayaci', function (\Illuminate\Http\Request $request) {
        $site = \App\Support\AnalitikPanelVerisi::host((string) (current_brand()['domains'][0] ?? ''));
        if ($site && ! session('admin_id') && ! \App\Support\GirisSayaci::botMu($request)) {
            try {
                \App\Support\GirisSayaci::kaydet($site, \App\Support\GirisSayaci::kaynak(substr((string) $request->input('r'), 0, 120)));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->noContent();
    })->middleware('throttle:public-browse')->name('giris-sayaci');
    // 15 Aralık 2026: listelerde gösterilme sayacı - ekrandaki kurum kartları, ziyaretçinin ilk gerçek hareketinde bir kez sayılır.
    Route::post('/liste-gosterim', function (\Illuminate\Http\Request $request) {
        if (! session('admin_id') && ! \App\Support\GirisSayaci::botMu($request)) {
            $idler = collect(explode(',', substr((string) $request->input('k'), 0, 600)))
                ->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->take(60)->values()->all();
            if ($idler) {
                try {
                    \Illuminate\Support\Facades\DB::table('facilities')->whereIn('id', $idler)->whereNull('deleted_at')->update([
                        'list_impressions_month' => \Illuminate\Support\Facades\DB::raw('list_impressions_month + 1'),
                        'list_impressions_total' => \Illuminate\Support\Facades\DB::raw('list_impressions_total + 1'),
                    ]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return response()->noContent();
    })->middleware('throttle:public-browse')->name('liste-gosterim');
    // 25 Ekim 2026: Doktorlar bölümü arama motoru sayfaları - il / ilçe / branş açılışları ve doktor profili.
    Route::get('/uzmanlar/{il}/{a?}/{b?}', [\App\Http\Controllers\Public\ExpertSeoController::class, 'liste'])->where(['il' => '[a-z0-9-]+', 'a' => '[a-z0-9-]+', 'b' => '[a-z0-9-]+'])->middleware('throttle:public-browse')->name('experts.landing');
    Route::get('/doktor/{slug}', [\App\Http\Controllers\Public\ExpertSeoController::class, 'doktor'])->where('slug', '[A-Za-z0-9-]+')->middleware('throttle:public-browse')->name('experts.show');
    // 7 Ekim 2026: "Organizasyon Şirketleri" - Uzmanlar ile AYNI desen,
    // BILEREK henuz hicbir menude linklenmiyor (sadece dogrudan URL ile
    // erisilir) - kullanici onaylamadan public hale getirilmeyecek.
    Route::get('/organizasyonlar', [\App\Http\Controllers\Public\OrganizationController::class, 'index'])->middleware('throttle:public-browse')->name('organizations.index');
    Route::get('/kurumlar-sayisi', [FacilityController::class, 'count'])->middleware('throttle:public-light')->name('facilities.count');
    Route::get('/kurumlar/{slug}', [FacilityController::class, 'show'])->middleware('throttle:public-browse')->name('facilities.show');
    Route::post('/kurumlar/{slug}/yorum', [FacilityReviewController::class, 'store'])->middleware('throttle:public-form')->name('reviews.store');
    Route::post('/kurumlar/{slug}/ziyaret-talebi', [VisitRequestController::class, 'store'])->middleware('throttle:public-form')->name('visit-requests.store');
    Route::post('/kurumlar/{slug}/kontenjan-sor', [VisitRequestController::class, 'storeAvailability'])->middleware('throttle:public-form')->name('visit-requests.availability');
    Route::post('/kurumlar/{slug}/favori-say', [EngagementController::class, 'toggleFavoriteCount'])->middleware('throttle:public-light')->name('facilities.favorite-count');
    Route::post('/kurumlar/{slug}/iletisim-tiklama', [EngagementController::class, 'trackContactClick'])->middleware('throttle:public-light')->name('facilities.contact-click');
    // 6 Kasım 2026: kurum sayfası gerçek ilgi ölçümü (ziyaret / arama / WhatsApp / yol tarifi), bkz. EngagementController::olay.
    Route::post('/kurumlar/{slug}/olay', [EngagementController::class, 'olay'])->middleware('throttle:public-light')->name('facilities.olay');
    Route::post('/kurumlar/{slug}/gorsel/{image}/goruntulendi', [\App\Http\Controllers\Public\FacilityImageController::class, 'markViewed'])->middleware('throttle:public-light')->name('facilities.image.viewed');
    Route::post('/teklif-talebi', [OfferRequestController::class, 'store'])->middleware('throttle:public-form')->name('offer-requests.store');
    // 20 Eylul 2026: kullanicinin talebi - on kayitli kurumlarda telefon/
    // WhatsApp yerine tek "Bilgi ve Fiyat Talep Et" formu, bkz.
    // FacilityInterestLeadController ayni tarihli yorum.
    Route::post('/kurum-ilgi-talebi', [\App\Http\Controllers\Public\FacilityInterestLeadController::class, 'store'])->middleware('throttle:public-form')->name('facility-interest-leads.store');
    Route::get('/toplu-fiyat-al', [EngagementController::class, 'bulkQuote'])->name('engagement.bulk-quote');
    // 6 Aralık 2026 (ücretsiz deneme planı): kuruma özel deneme bağlantısı + bildirim iptali, bkz. KurumDenemeController.
    Route::get('/kurum-deneme/{token}', [\App\Http\Controllers\Public\KurumDenemeController::class, 'show'])->middleware('throttle:public-light')->name('kurum-deneme.show');
    Route::post('/kurum-deneme/{token}', [\App\Http\Controllers\Public\KurumDenemeController::class, 'store'])->middleware('throttle:public-sensitive')->name('kurum-deneme.store');
    Route::get('/kurum-bildirim-iptal/{facility}/{imza}', [\App\Http\Controllers\Public\KurumDenemeController::class, 'bildirimIptal'])->middleware('throttle:public-light')->name('kurum-bildirim-iptal');
    // 9 Aralık 2026: aylık kurum maili açılma (görünmez görsel) ve "Sahiplen / Üye Ol" tıklama takibi.
    Route::get('/kurum-mail/a/{token}', [\App\Http\Controllers\Public\KurumMailTakipController::class, 'acildi'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:public-light')->name('kurum-mail.acildi');
    Route::get('/kurum-mail/t/{token}', [\App\Http\Controllers\Public\KurumMailTakipController::class, 'tikla'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:public-light')->name('kurum-mail.tikla');
    Route::get('/kurum-mail/g/{token}', [\App\Http\Controllers\Public\KurumMailTakipController::class, 'gercek'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:public-light')->name('kurum-mail.gercek');
    Route::post('/toplu-teklif-talebi', [OfferRequestController::class, 'storeBulk'])->middleware('throttle:public-form')->name('offer-requests.store-bulk');
    // 23 Ekim 2026: kullanıcının talebi - kurumun internet sitesi (bkz. KurumSitesiController).
    // 23 Ekim 2026: kullanıcının talebi - doktorun internet sitesi (bkz. DoktorSitesiController).
    // 30 Ekim 2026: kullanıcının talebi - hekim internet sitesi paketleri (bkz. HekimPaketController).
    Route::get('/hekim-site-paketleri', [\App\Http\Controllers\Public\HekimPaketController::class, 'show'])->middleware('throttle:public-browse')->name('hekim-paketleri');
    Route::get('/dr/{slug}', [\App\Http\Controllers\Public\DoktorSitesiController::class, 'show'])->middleware('throttle:public-browse')->name('doktor-sitesi.show');
    Route::post('/dr/{slug}/olay', [\App\Http\Controllers\Public\DoktorSitesiController::class, 'event'])->middleware('throttle:public-browse')->name('doktor-sitesi.olay');
    Route::post('/dr/{slug}/iletisim', [\App\Http\Controllers\Public\DoktorSitesiController::class, 'contact'])->middleware('throttle:public-form')->name('doktor-sitesi.iletisim');
    Route::get('/siteler/{slug}', [\App\Http\Controllers\Public\KurumSitesiController::class, 'show'])->middleware('throttle:public-browse')->name('kurum-sitesi.show');
    Route::post('/siteler/{slug}/iletisim', [\App\Http\Controllers\Public\KurumSitesiController::class, 'contact'])->middleware('throttle:public-form')->name('kurum-sitesi.iletisim');
    // 23 Ekim 2026: Profesyonel Site iç sayfaları ve WhatsApp/telefon tıklama sayacı.
    Route::get('/siteler/{slug}/{sayfa}', [\App\Http\Controllers\Public\KurumSitesiController::class, 'show'])->where('sayfa', 'hakkimizda|hizmetler|galeri|ekibimiz|duyurular|sss|iletisim')->middleware('throttle:public-browse')->name('kurum-sitesi.sayfa');
    Route::post('/siteler/{slug}/olay', [\App\Http\Controllers\Public\KurumSitesiController::class, 'event'])->middleware('throttle:public-browse')->name('kurum-sitesi.olay');
    // Kurumun kendi alan adındaki iç sayfalar (/hakkimizda vb.) ve sayaç (/olay) için yer tutucu adresler:
    // tanımsız adres ara katmanlara hiç uğramadan 404 olurdu. Alan adı isteğini
    // ServeFacilityWebsiteDomain karşılar; platform sitelerinde bu adresler 404 verir.
    Route::get('/{kurumSayfasi}', fn () => abort(404))->where('kurumSayfasi', 'hakkimizda|hizmetler|galeri|ekibimiz|duyurular')->name('kurum-alan-adi.sayfa');
    Route::post('/olay', fn () => abort(404))->middleware('throttle:public-browse')->name('kurum-alan-adi.olay');
    Route::get('/iletisim', [ContactController::class, 'create'])->middleware('static.cache')->name('contact.create');
    Route::post('/iletisim', [ContactController::class, 'store'])->middleware('throttle:public-form')->name('contact.store');
    // 12 Agustos 2026: kullanicinin talebi - "Hakkımızda" ozel, zengin
    // tasarimli bir sayfa olmali; genel {slug} joker route'undan ONCE
    // tanimlanmali ki ContentPage'deki eski duz metin/markdown kaydi
    // yerine bu ozel controller devreye girsin.
    Route::get('/sayfa/hakkimizda', [\App\Http\Controllers\Public\AboutController::class, 'show'])->middleware('static.cache')->name('pages.about');
    Route::get('/sayfa/{slug}', [PageController::class, 'show'])->middleware('static.cache')->name('pages.show');
    Route::get('/sss', [FaqController::class, 'index'])->middleware('static.cache')->name('faq.index');
    // 18 Ekim 2026: İyilik Hareketi üyelik programı - yayına alınana kadar
    // yalnızca admin önizlemesi (bkz. MembershipController). static.cache
    // BİLEREK yok: önizleme/yayın durumu her istekte canlı kontrol edilir.
    Route::get('/iyilik-hareketi', [\App\Http\Controllers\Public\MembershipController::class, 'show'])->name('pages.membership');
    // 25 Aralık 2026: kısa, okunur teklif linki (kurum adı + 4 haneli kod); eski uzun link de çalışır.
    Route::get('/teklif/{yol}', [\App\Http\Controllers\Public\MembershipController::class, 'offerKisa'])->where('yol', '[a-z0-9-]+-[0-9]{4}')->middleware('throttle:public-browse')->name('membership.offer.short');
    Route::get('/kurum-teklifi/{token}', [\App\Http\Controllers\Public\MembershipController::class, 'offer'])->middleware('throttle:public-browse')->name('membership.offer');
    // 22 Aralık 2026: teklif sayfasındaki "sitesi böyle görünür" düğmesi; deneme sitesi kaydı yalnız tıklanınca açılır.
    Route::get('/kurum-teklifi/{token}/ornek-site', [\App\Http\Controllers\Public\MembershipController::class, 'ornekSite'])->middleware('throttle:public-browse')->name('membership.offer.ornek-site');
    // 22 Aralık 2026: sanal tur sayfasındaki sayaç betiği (günde bir kez, botlar sayılmaz).
    Route::post('/sanal-tur-say', \App\Http\Controllers\Public\SanalTurSayacController::class)->middleware('throttle:30,1')->name('sanal-tur.say');
    // 27 Aralık 2026: turu olmayan kurumun sayfasındaki "Bu kurumu 360° gezmek istiyorum" talebi (telefon isteğe bağlı).
    Route::post('/sanal-tur-talep', [\App\Http\Controllers\Public\SanalTurTalepController::class, 'store'])->middleware('throttle:10,1')->name('sanal-tur.talep');
    // 29 Aralık 2026: kuruma giden maillerdeki "Kurumuma 360° sanal tur çektirmek istiyorum" düğmesi (imzalı, kuruma özel bağlantı).
    // Aynı gün: okunur kısa bağlantı (kurum adı + 4 haneli kod); alttaki imzalı adres eski mesajlar için kalır.
    Route::get('/tur-cekimi/{yol}', [\App\Http\Controllers\Public\SanalTurCekimController::class, 'gosterKisa'])->where('yol', '[a-z0-9-]+-[0-9]{4}')->middleware('throttle:public-browse')->name('sanal-tur.cekim.kisa');
    Route::post('/tur-cekimi/{yol}', [\App\Http\Controllers\Public\SanalTurCekimController::class, 'kaydetKisa'])->where('yol', '[a-z0-9-]+-[0-9]{4}')->middleware('throttle:10,1')->name('sanal-tur.cekim.kisa.kaydet');
    Route::get('/tur-cekimi/{facility}', [\App\Http\Controllers\Public\SanalTurCekimController::class, 'goster'])->whereNumber('facility')->middleware(['signed', 'throttle:public-browse'])->name('sanal-tur.cekim');
    Route::post('/tur-cekimi/{facility}', [\App\Http\Controllers\Public\SanalTurCekimController::class, 'kaydet'])->whereNumber('facility')->middleware(['signed', 'throttle:10,1'])->name('sanal-tur.cekim.kaydet');
    // 27 Aralık 2026: tur içi özellikler (iletişim düğmeleri + kurum notları, oda istatistiği).
    Route::get('/sanal-tur-bilgi/{slug}', [\App\Http\Controllers\Public\SanalTurEkController::class, 'bilgi'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-browse')->name('sanal-tur.bilgi');
    Route::post('/sanal-tur-olay', [\App\Http\Controllers\Public\SanalTurEkController::class, 'olay'])->middleware('throttle:30,1')->name('sanal-tur.olay');

    // 31 Aralık 2026: eski sitenin kategori/il ve fiyat adresleri + küçük simge (Search Console 404 uyarısı), bkz. EskiAdresController.
    Route::get('/favicon.ico', [\App\Http\Controllers\Public\EskiAdresController::class, 'simge'])->name('eski.simge');
    Route::get('/fiyatlar/{eski?}/{il?}', [\App\Http\Controllers\Public\EskiAdresController::class, 'fiyat'])->where(['eski' => '[a-z0-9-]+', 'il' => '[a-z0-9-]+'])->name('eski.fiyat');
    Route::get('/{eski}/{il?}', [\App\Http\Controllers\Public\EskiAdresController::class, 'kategori'])->where(['eski' => implode('|', array_keys(\App\Http\Controllers\Public\EskiAdresController::KATEGORILER)), 'il' => '[a-z0-9-]+'])->name('eski.kategori');
    Route::get('/kurum/{slug}', [\App\Http\Controllers\Public\EskiAdresController::class, 'kurum'])->where('slug', '[a-z0-9-]+')->name('eski.kurum');
    Route::permanentRedirect('/bakim-asistani', '/bakim-danismani');
    Route::get('/kurumlar/{slug}/{islem}', [\App\Http\Controllers\Public\EskiAdresController::class, 'kurumFormu'])->where('islem', \App\Http\Controllers\Public\EskiAdresController::KURUM_ISLEMLERI)->name('eski.kurum-formu');
    Route::get('/{sanal}', [\App\Http\Controllers\Public\EskiAdresController::class, 'anasayfa'])->where('sanal', 'sanal-tur-say|sanal-tur-olay|sanal-tur-talep')->name('eski.sanal-tur-formu');

    // Kesif / vitrin sayfalari
    Route::get('/dogrulanmis-kurumlar', [DiscoveryController::class, 'verified'])->middleware('static.cache')->name('discovery.verified');
    Route::get('/son-guncellenen-kurumlar', [DiscoveryController::class, 'recentlyUpdated'])->middleware('static.cache')->name('discovery.recent-updated');
    Route::get('/yeni-eklenen-kurumlar', [DiscoveryController::class, 'newlyAdded'])->middleware('static.cache')->name('discovery.new');
    Route::get('/son-sahiplenilen-kurumlar', [DiscoveryController::class, 'recentlyClaimed'])->middleware('static.cache')->name('discovery.recent-claimed');
    Route::get('/en-cok-goruntulenen-kurumlar', [DiscoveryController::class, 'mostViewed'])->middleware('static.cache')->name('discovery.most-viewed');
    Route::get('/en-cok-aranan-bolgeler', [DiscoveryController::class, 'mostSearched'])->middleware('static.cache')->name('discovery.most-searched');
    Route::get('/son-eklenen-fotograflar', [DiscoveryController::class, 'recentPhotos'])->middleware('static.cache')->name('discovery.recent-photos');

    // Ucret rehberi
    Route::get('/fiyat-rehberi', [PriceGuideController::class, 'index'])->middleware('static.cache')->name('price-guide.index');
    // 18 Kasım 2026: ülke geneli fiyat sayfaları ("kreş fiyatları", "fizik tedavi fiyatları" gibi il belirtilmeyen aramalar).
    Route::get('/fiyat-rehberi/{sectionSlug}/kategori/{categorySlug}', [PriceGuideController::class, 'nationalCategory'])->middleware('static.cache')->name('price-guide.national-category');
    Route::get('/fiyat-rehberi/{sectionSlug}', [PriceGuideController::class, 'national'])->middleware('static.cache')->name('price-guide.national');
    // 16 Aralık 2026: yıllık fiyat raporu (alıntılanabilir, tarihli özet; bkz. PriceGuideController::rapor).
    Route::get('/fiyat-raporu/{sectionSlug}', [PriceGuideController::class, 'rapor'])->middleware('static.cache')->name('price-guide.report');
    Route::get('/fiyat-rehberi/{sectionSlug}/{citySlug}/kategori/{categorySlug}/{districtSlug?}', [PriceGuideController::class, 'showCategory'])->middleware('static.cache')->name('price-guide.category');
    Route::get('/fiyat-rehberi/{sectionSlug}/{citySlug}/{districtSlug?}', [PriceGuideController::class, 'show'])->middleware('static.cache')->name('price-guide.show');

    // 30 Aralık 2026: Okul Yaşı Hesaplama (çocuk bölümü; bağlantısı yalnız çocuk bölümü listesinde).
    Route::get('/okul-yasi-hesaplama', [\App\Http\Controllers\Public\OkulYasiController::class, 'show'])->middleware('throttle:public-light')->name('school-age.calculator');

    // Turkiye istatistikleri
    Route::get('/istatistikler', [StatsController::class, 'index'])->middleware('static.cache')->name('stats.index');

    // Bakim rehberi (makaleler)
    Route::get('/bakim-rehberi', [GuideController::class, 'index'])->middleware('static.cache')->name('guides.index');

    // Yakinimdaki kurumlar (il bazli yaklasik konum eslesmesi)
    Route::post('/yakinimdaki-kurumlar', [NearbyController::class, 'locate'])->middleware('throttle:public-light')->name('nearby.locate');
    Route::post('/whatsapp-tiklama', [WhatsappController::class, 'track'])->middleware('throttle:public-light')->name('whatsapp.track');

    // Canli destek sohbeti (anonim misafir, polling tabanli - bkz. SupportChatController)
    Route::post('/destek/baslat', [SupportChatController::class, 'start'])->middleware('throttle:public-form')->name('support-chat.start');
    Route::post('/destek/{thread}/mesaj', [SupportChatController::class, 'send'])->middleware('throttle:public-form')->name('support-chat.send');
    Route::get('/destek/{thread}/mesajlar', [SupportChatController::class, 'poll'])->middleware('throttle:public-light')->name('support-chat.poll');
    Route::get('/destek/google-giris', [GoogleChatAuthController::class, 'redirect'])->middleware('throttle:public-light')->name('support-chat.google-redirect');
    Route::get('/destek/google-callback', [GoogleChatAuthController::class, 'callback'])->middleware('throttle:public-light')->name('support-chat.google-callback');

    // PWA manifest (marka bazli) + Web Push abonelikleri (session'a gore aile/kurum/admin cozumlenir)
    Route::get('/manifest.json', [ManifestController::class, 'show'])->name('manifest');
    Route::post('/push/abone-ol', [PushSubscriptionController::class, 'store'])->middleware('throttle:public-light')->name('push.subscribe');
    Route::post('/push/abonelikten-cik', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:public-light')->name('push.unsubscribe');

    // Aile sorulari
    Route::post('/kurumlar/{slug}/soru-sor', [FacilityQuestionController::class, 'store'])->middleware('throttle:public-sensitive')->name('questions.store');

    // Kurum sahiplenme basvurusu (herkese acik form, giris gerekmez)
    Route::get('/kurumlar/{slug}/sahiplen', [FacilityClaimController::class, 'create'])->name('facility-claim.create');
    Route::get('/kurum-bul', [FacilityController::class, 'kurumBul'])->middleware('throttle:public-light')->name('kurum-bul');
    Route::post('/kurumlar/{slug}/sahiplen', [FacilityClaimController::class, 'store'])->middleware('throttle:public-sensitive')->name('facility-claim.store');

    // Kurumda calisma (is) basvurusu - herkese acik form, giris gerekmez.
    // Sadece sahiplenilmis/aracilik kurumlarda (bkz. JobApplicationController::
    // abortUnlessEligible) - kurum yoksa/rehabilitasyon ise 404.
    Route::get('/kurumlar/{slug}/is-basvurusu', [\App\Http\Controllers\Public\JobApplicationController::class, 'create'])->name('job-application.create');
    Route::post('/kurumlar/{slug}/is-basvurusu', [\App\Http\Controllers\Public\JobApplicationController::class, 'store'])->middleware('throttle:public-sensitive')->name('job-application.store');

    // Kurum kendi kendine kayit basvurusu (herkese acik form, giris gerekmez)
    Route::get('/kurum-kaydi', [FacilityRegistrationController::class, 'create'])->name('facility-registration.create');
    Route::post('/kurum-kaydi', [FacilityRegistrationController::class, 'store'])->middleware('throttle:public-sensitive')->name('facility-registration.store');
    Route::get('/kurum-kaydi/google-giris', [FacilityRegistrationGoogleAuthController::class, 'redirect'])->middleware('throttle:public-light')->name('facility-registration.google-redirect');
    Route::get('/kurum-kaydi/google-callback', [FacilityRegistrationGoogleAuthController::class, 'callback'])->middleware('throttle:public-light')->name('facility-registration.google-callback');
    Route::get('/kurum-kaydi/basvuru-alindi', [FacilityRegistrationController::class, 'received'])->name('facility-registration.received');
    Route::get('/kurum-kaydi/{registration}/duzenle/{hash}', [FacilityRegistrationController::class, 'edit'])
        ->middleware('signed')->name('facility-registration.edit');
    Route::post('/kurum-kaydi/{registration}/duzenle/{hash}', [FacilityRegistrationController::class, 'update'])
        ->middleware(['signed', 'throttle:public-sensitive'])->name('facility-registration.update');

    /*
    |--------------------------------------------------------------
    | Aile paneli
    |--------------------------------------------------------------
    */
    Route::prefix('aile')->name('family.')->group(function () {
        Route::get('/kayit', [FamilyAuthController::class, 'showRegister'])->name('register');
        Route::post('/kayit', [FamilyAuthController::class, 'register'])->middleware('throttle:auth-register')->name('register.attempt');
        Route::get('/giris', [FamilyAuthController::class, 'showLogin'])->name('login');
        Route::post('/giris', [FamilyAuthController::class, 'login'])->middleware('throttle:auth-attempt')->name('login.attempt');
        Route::post('/cikis', [FamilyAuthController::class, 'logout'])->name('logout');
        Route::get('/google-giris', [FamilyGoogleAuthController::class, 'redirect'])->middleware('throttle:public-light')->name('google-redirect');
        Route::get('/google-callback', [FamilyGoogleAuthController::class, 'callback'])->middleware('throttle:public-light')->name('google-callback');
        Route::get('/google-tamamla', [FamilyGoogleAuthController::class, 'completeForm'])->name('google-complete');
        Route::post('/google-tamamla', [FamilyGoogleAuthController::class, 'completeStore'])->middleware('throttle:auth-register')->name('google-complete.store');
        Route::get('/kurum-hesabi', [FamilyAuthController::class, 'kurumHesabi'])->name('kurum-hesabi');
        Route::get('/sifremi-unuttum', [FamilyPasswordResetController::class, 'showRequest'])->name('password.request');
        Route::post('/sifremi-unuttum', [FamilyPasswordResetController::class, 'sendResetLink'])->middleware('throttle:public-sensitive')->name('password.email');
        Route::get('/sifre-sifirla/{id}/{hash}', [FamilyPasswordResetController::class, 'showReset'])
            ->middleware('signed')->name('password.reset');
        Route::post('/sifre-sifirla/{id}/{hash}', [FamilyPasswordResetController::class, 'reset'])
            ->middleware(['signed', 'throttle:public-sensitive'])->name('password.reset.update');
        Route::get('/email-dogrula/{id}/{hash}', [FamilyEmailVerificationController::class, 'verify'])
            ->middleware('signed')->name('verify-email');
        Route::get('/email-dogrulama', [FamilyEmailVerificationController::class, 'notice'])
            ->name('verify-email.notice');
        Route::post('/email-dogrulama/tekrar-gonder', [FamilyEmailVerificationController::class, 'resend'])
            ->middleware('throttle:public-sensitive')->name('verify-email.resend');

        Route::middleware('family.auth')->group(function () {
            Route::get('/panel', [FamilyDashboardController::class, 'index'])->name('dashboard');
            Route::post('/teklif/{quote}/kabul-et', [FamilyDashboardController::class, 'acceptQuote'])->name('quotes.accept');
            Route::get('/talep/{offerRequest}/mesajlar', [FamilyMessageController::class, 'index'])->name('thread');
            Route::post('/talep/{offerRequest}/mesajlar', [FamilyMessageController::class, 'store'])->name('thread.store');
            Route::get('/talep/{offerRequest}/mesajlar/yeni', [FamilyMessageController::class, 'poll'])->middleware('throttle:public-light')->name('thread.poll');
            Route::get('/bildirimler', [FamilyNotificationController::class, 'index'])->name('notifications.index');
            Route::post('/bildirimler/{notification}/okundu', [FamilyNotificationController::class, 'markRead'])->name('notifications.read');
            Route::get('/profil', [\App\Http\Controllers\Family\ProfileController::class, 'edit'])->name('profile.edit');
            Route::put('/profil', [\App\Http\Controllers\Family\ProfileController::class, 'update'])->name('profile.update');
            Route::put('/profil/bildirim-tercihleri', [\App\Http\Controllers\Family\ProfileController::class, 'updateNotifications'])->name('profile.notifications.update');
            Route::delete('/profil', [\App\Http\Controllers\Family\ProfileController::class, 'destroy'])->name('profile.destroy');
            Route::get('/bildirimler/sayi', [FamilyNotificationController::class, 'unreadCount'])->name('notifications.unread-count');
            Route::post('/kayitli-aramalar', [\App\Http\Controllers\Family\SavedSearchController::class, 'store'])->name('saved-searches.store');
            Route::delete('/kayitli-aramalar/{savedSearch}', [\App\Http\Controllers\Family\SavedSearchController::class, 'destroy'])->name('saved-searches.destroy');

            Route::get('/ziyaret-servisi', [\App\Http\Controllers\Family\VisitServiceController::class, 'index'])->name('visit-service.index');
            Route::get('/ziyaret-servisi/yeni', [\App\Http\Controllers\Family\VisitServiceController::class, 'create'])->name('visit-service.create');
            Route::post('/ziyaret-servisi', [\App\Http\Controllers\Family\VisitServiceController::class, 'store'])->middleware('throttle:public-form')->name('visit-service.store');
        });
    });

    /*
    |--------------------------------------------------------------
    | Kurum (yetkili) paneli — hesap sadece admin onayiyla acilir
    |--------------------------------------------------------------
    */
    Route::prefix('kurum-panel')->name('facility.')->group(function () {
        Route::get('/giris', [FacilityAuthController::class, 'showLogin'])->name('login');
        Route::post('/giris', [FacilityAuthController::class, 'login'])->middleware('throttle:auth-attempt')->name('login.attempt');
        Route::post('/cikis', [FacilityAuthController::class, 'logout'])->name('logout');
        Route::get('/google-giris', [\App\Http\Controllers\Facility\GoogleAuthController::class, 'redirect'])->middleware('throttle:public-light')->name('google-redirect');
        Route::get('/google-callback', [\App\Http\Controllers\Facility\GoogleAuthController::class, 'callback'])->middleware('throttle:public-light')->name('google-callback');
        Route::get('/sifremi-unuttum', [FacilityPasswordResetController::class, 'showRequest'])->name('password.request');
        Route::post('/sifremi-unuttum', [FacilityPasswordResetController::class, 'sendResetLink'])->middleware('throttle:public-sensitive')->name('password.email');
        Route::get('/sifre-sifirla/{id}/{hash}', [FacilityPasswordResetController::class, 'showReset'])
            ->middleware('signed')->name('password.reset');
        Route::post('/sifre-sifirla/{id}/{hash}', [FacilityPasswordResetController::class, 'reset'])
            ->middleware(['signed', 'throttle:public-sensitive'])->name('password.reset.update');
        Route::get('/email-dogrula/{id}/{hash}', [\App\Http\Controllers\Facility\EmailVerificationController::class, 'verify'])
            ->middleware('signed')->name('verify-email');
        Route::get('/email-dogrulama', [\App\Http\Controllers\Facility\EmailVerificationController::class, 'notice'])
            ->name('verify-email.notice');
        Route::post('/email-dogrulama/tekrar-gonder', [\App\Http\Controllers\Facility\EmailVerificationController::class, 'resend'])
            ->middleware('throttle:public-sensitive')->name('verify-email.resend');
        Route::middleware('facility.auth')->group(function () {
            Route::get('/sifre-degistir', [FacilityAuthController::class, 'showChangePassword'])->name('password.change');
            Route::post('/sifre-degistir', [FacilityAuthController::class, 'changePassword'])->name('password.update');

            Route::get('/panel', [FacilityDashboardController::class, 'index'])->name('dashboard');
            // 27 Aralık 2026: kurumun sanal turdaki oda açıklamaları (turda "kurum beyanı").
            Route::post('/sanal-tur-notlari', [\App\Http\Controllers\Facility\SanalTurNotController::class, 'store'])->name('sanal-tur.notlar');
            // 31 Aralık 2026: kurum panelinde 360° tur istatistikleri; turu olmayan kurum buradan çekim talep eder.
            Route::get('/tur-istatistikleri', [\App\Http\Controllers\Facility\TurIstatistikController::class, 'index'])->name('tur-istatistik');
            Route::post('/tur-istatistikleri/cekim-talebi', [\App\Http\Controllers\Facility\TurIstatistikController::class, 'talep'])->middleware('throttle:public-sensitive')->name('tur-istatistik.talep');
            Route::post('/talep/{offerRequest}/teklif-ver', [FacilityQuoteController::class, 'store'])->name('quotes.store');
            Route::get('/talep/{offerRequest}/mesajlar', [FacilityMessageController::class, 'index'])->name('thread');
            Route::post('/talep/{offerRequest}/mesajlar', [FacilityMessageController::class, 'store'])->name('thread.store');
            Route::get('/talep/{offerRequest}/mesajlar/yeni', [FacilityMessageController::class, 'poll'])->middleware('throttle:public-light')->name('thread.poll');

            Route::get('/profil', [FacilityProfileController::class, 'edit'])->name('profile.edit');
            Route::put('/profil', [FacilityProfileController::class, 'update'])->name('profile.update');
            Route::delete('/profil', [FacilityProfileController::class, 'destroy'])->name('profile.destroy');
            // 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi
            // uzerine yapilan spam/kotuye kullanim denetiminde bulundu -
            // anonim ucler (sahiplen, kurum-kaydi) zaten throttle:public-
            // sensitive tasiyordu, ama oturum-ici dosya yukleme ucleri
            // (profil gorseli, dekont) unutulmustu - ele gecirilmis/kotu
            // niyetli bir hesap disk alani + admin bildirim kuyrugunu
            // sinirsiz doldurabilirdi.
            Route::post('/profil/gorsel', [FacilityProfileController::class, 'uploadImage'])->middleware('throttle:public-sensitive')->name('profile.image.store');
            Route::delete('/profil/gorsel/{image}', [FacilityProfileController::class, 'deleteImage'])->name('profile.image.destroy');
            Route::post('/profil/gorsel/{image}/ana-gorsel-yap', [FacilityProfileController::class, 'setPrimaryImage'])->name('profile.image.set-primary');
            Route::post('/profil/yemek-listesi', [FacilityProfileController::class, 'uploadMenuImage'])->middleware('throttle:public-sensitive')->name('profile.menu-image.store');
            Route::delete('/profil/yemek-listesi', [FacilityProfileController::class, 'deleteMenuImage'])->name('profile.menu-image.destroy');
            Route::post('/profil/video', [FacilityProfileController::class, 'uploadVideo'])->middleware('throttle:public-sensitive')->name('profile.video.store');
            Route::delete('/profil/video', [FacilityProfileController::class, 'deleteVideo'])->name('profile.video.destroy');
            Route::put('/profil/bildirim-tercihleri', [FacilityProfileController::class, 'updateNotifications'])->name('profile.notifications.update');
            Route::put('/profil/bos-yer', [FacilityProfileController::class, 'updateVacancy'])->name('profile.vacancy.update');

            Route::get('/bakiyem', [FacilityWalletController::class, 'index'])->name('wallet.index');
            Route::post('/bakiyem', [FacilityWalletController::class, 'store'])->middleware('throttle:public-sensitive')->name('wallet.store');

            Route::get('/bildirimler', [FacilityNotificationController::class, 'index'])->name('notifications.index');
            Route::post('/bildirimler/{notification}/okundu', [FacilityNotificationController::class, 'markRead'])->name('notifications.read');
            Route::get('/bildirimler/sayi', [FacilityNotificationController::class, 'unreadCount'])->name('notifications.unread-count');

            // 23 Ekim 2026: kullanıcının talebi - "Web Sitem" (kurum sitesi düzenleme).
            Route::get('/web-sitem', [\App\Http\Controllers\Facility\WebsiteController::class, 'index'])->name('website.index');
            Route::put('/web-sitem', [\App\Http\Controllers\Facility\WebsiteController::class, 'update'])->middleware('throttle:public-sensitive')->name('website.update');
            // 30 Ekim 2026: yayındaki sitesine kurum kendi alan adını bağlar (bağlı olduğu doğrulanarak).
            Route::put('/web-sitem/alan-adi', [\App\Http\Controllers\Facility\WebsiteController::class, 'domain'])->middleware('throttle:public-sensitive')->name('website.domain');
            Route::get('/paketler', [FacilitySubscriptionController::class, 'index'])->name('packages.index');
            Route::post('/paketler/{package}', [FacilitySubscriptionController::class, 'store'])->middleware('throttle:public-sensitive')->name('packages.store');

            Route::get('/sorular', [FacilityQuestionPanelController::class, 'index'])->name('questions.index');
            Route::post('/sorular/{question}/cevapla', [FacilityQuestionPanelController::class, 'answer'])->name('questions.answer');

            // 13 Ekim 2026: kullanicinin talebi - "Karar Sihirbazi/Bakim
            // Danismani"ndan gelen talepleri sadece premium kurumlar gorsun.
            Route::get('/firsat-havuzu', [\App\Http\Controllers\Facility\CareAdvisorLeadController::class, 'index'])->name('care-advisor-leads.index');
            Route::get('/firsat-havuzu/{lead}/whatsapp', [\App\Http\Controllers\Facility\CareAdvisorLeadController::class, 'whatsapp'])->name('care-advisor-leads.whatsapp');
            // 6 Aralık 2026 (ücretsiz deneme planı): aile talepleri (deneme/üyelik kilidi), bkz. Facility\TalepController.
            Route::get('/talepler', [\App\Http\Controllers\Facility\TalepController::class, 'index'])->name('talepler.index');
            // 27 Aralık 2026 (mantık denetimi): kurum ziyaret / kontenjan talebini "arandı" olarak işaretler.
            Route::post('/ziyaret-talebi/{visitRequest}/arandi', [\App\Http\Controllers\Facility\DashboardController::class, 'markVisitContacted'])->name('visit-requests.contacted');

            Route::get('/yorumlar', [\App\Http\Controllers\Facility\ReviewController::class, 'index'])->name('reviews.index');
            Route::post('/yorumlar/{review}/cevapla', [\App\Http\Controllers\Facility\ReviewController::class, 'reply'])->name('reviews.reply');

            Route::get('/ekip', [\App\Http\Controllers\Facility\TeamController::class, 'index'])->name('team.index');
            Route::post('/ekip', [\App\Http\Controllers\Facility\TeamController::class, 'store'])->middleware('throttle:public-sensitive')->name('team.store');
            Route::delete('/ekip/{member}', [\App\Http\Controllers\Facility\TeamController::class, 'destroy'])->name('team.destroy');
        });
    });
};

// 1) Gercek domain modu (host eslesirse ResolveBrand brand'i ayarlar)
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
// 9 Kasım 2026 (Search Console verisi): eski paylaşımlı sunucudan kalan /public/... adresleri Google'da
// kayıtlı ve tıklanıyordu, VDS'de 404 veriyordu; aynı sayfanın asıl adresine kalıcı (301) yönlenir.
Route::get('/public/{yol}', function (\Illuminate\Http\Request $request, string $yol) {
    $sorgu = $request->getQueryString();

    return redirect('/'.ltrim($yol, '/').($sorgu ? '?'.$sorgu : ''), 301);
})->where('yol', '.*')->name('eski-public-yonlendirme');
Route::get('/robots.txt', RobotsController::class)->name('robots');
// 16 Aralık 2026: yapay zekâ araçları için site özeti (bkz. LlmsController).
Route::get('/llms.txt', \App\Http\Controllers\Public\LlmsController::class)->name('llms');
// cPanel cron'u dakikada bir bu URL'i curl ile tetikler (bkz. CronRunnerController).
Route::get('/_internal/cron-runner', [CronRunnerController::class, 'run'])->name('internal.cron-runner');
// Dis izleme (UptimeRobot vb.) ve deploy script'inin canliyi dogrulamasi icin - bkz. HealthController.
Route::get('/_saglik', [HealthController::class, 'check'])->name('health-check');
// 20 Ekim 2026: kurum kartı görsellerinin küçük kopyası (bkz. FacilityThumbController).
Route::get('/kucuk-resim/{width}/{path}', [\App\Http\Controllers\Public\FacilityThumbController::class, 'show'])
    ->where(['width' => '[0-9]+', 'path' => 'facilities/.+'])->name('facility.thumb');
// Deploy script'inin migrate/cache-refresh tetiklemesi icin token korumali uc - bkz. OpsController.
Route::post('/_ops/{action}', [OpsController::class, 'run'])->middleware('throttle:public-sensitive')->name('ops.run');
// 19 Agustos 2026: kullanicinin talebi - 3 domain ayni veritabanini
// paylasiyor ama dosya deposu paylasilmiyordu (bir domain'de yuklenen
// gorsel digerlerinde kirik cikiyordu). Bu 2 uc, CrossDomainImageSync
// tarafindan DIGER domainlere ayni gorseli SENKRON olarak kopyalamak/
// silmek icin cagrilir - token korumali, /_ops/{action} ile ayni desen.
Route::post('/_internal/kurum-gorseli-sync', [\App\Http\Controllers\Internal\FacilityImageSyncController::class, 'store'])->name('internal.facility-image-sync.store');
Route::post('/_internal/kurum-gorseli-sil', [\App\Http\Controllers\Internal\FacilityImageSyncController::class, 'destroy'])->name('internal.facility-image-sync.destroy');
// 1 Eylul 2026: kullanicinin bildirdigi gercek hata - Setting::set() SADECE
// kendi yerel (dosya tabanli, domain'e ozel) cache'ini temizliyordu, diger
// 2 domain eski degeri suresiz gosteriyordu (bkz. SettingCacheSyncController).
Route::post('/_internal/ayar-onbellek-temizle', [\App\Http\Controllers\Internal\SettingCacheSyncController::class, 'forget'])->name('internal.setting-cache.forget');
// Admin'in kurum/aile panelini "onlarin gozuyle" goruntulemesinden (impersonation)
// cikip kendi paneline donmesi icin - bkz. Admin\UserController::impersonateFacilityUser/
// -FamilyUser ve ImpersonationController. Bilerek facility.auth/family.auth
// disinda, tek/brand-siz bir uc - askiya alinmis/dogrulanmamis bir hesabi
// goruntulerken bile admin'in cikabilmesi gerekiyor.
Route::post('/impersonation/dur', [\App\Http\Controllers\Public\ImpersonationController::class, 'stop'])->name('impersonation.stop');

Route::middleware(['bot.kalkan', 'track.visit'])->group($siteRoutes);

// 2) Localhost test modu: /site/{brand}/... ayni route'lari "brand." on ekiyle uretir
// 24 Agustos 2026: kullanicinin bildirdigi gercek hata - bu route grubu
// UZUN SUREDIR production'da da (kosulsuz) acikti, footer'daki "Diger
// Sitelerimiz" linki (bkz. layouts/brand.blade.php) yanlislikla route('brand.home')
// kullanip buraya link veriyordu - Google bu prefix altinda TUM siteyi
// (3 markanin hepsini, birbirinin ustune binen sekilde) ikinci kez taramis,
// Search Console'da yuzlerce "kopya sayfa" ve capraz-marka sizintisi olarak
// gorunmustu. Footer linki gercek domaine duzeltildi (kok neden), burada da
// savunma amacli sadece local/testing'de acik birakildi - production'da
// bu prefix artik 404 doner, Google zamanla bu URL'leri dizin disi birakir.
if (app()->environment(['local', 'testing'])) {
    Route::prefix('site/{brand}')->name('brand.')->middleware(['bot.kalkan', 'track.visit'])->group($siteRoutes);
} else {
    // 25 Agustos 2026: kullanicinin bildirdigi gercek hata - bir onceki
    // duzeltme (yukarida) bu prefix'i production'da 404'e cevirmisti, ama
    // erisim loglari incelendiginde bu adreslerin haftalardir bakimevibul.com
    // trafiginin %25-53'unu, bakimeviara.com trafiginin %8-33'unu tasiyan,
    // GERCEKTEN CALISAN (200 donen) girisler oldugu ortaya cikti - Google
    // bunlari indekslemis, gercek kullanicilar bu adreslerden geliyordu.
    // 404 dondurmek bu trafigi ANINDA kesti. Dogru cozum kopya icerigi
    // ORTADAN KALDIRIRKEN trafigi de KORUYAN 301 yonlendirmesiydi - simdi
    // duzeltiliyor: eski /site/{brand}/... adresine gelen istek, ayni yolun
    // markanin gercek (www'siz) domaindeki karsiligina yonlendirilir, sorgu
    // dizesi korunur. Google zamanla indeksini bu yonlendirmeye gore
    // guncelleyip kopya sayfa sorununu kendiliginden temizler.
    Route::get('site/{brand}/{path?}', function (string $brand, ?string $path = null) {
        $domain = config("brands.brands.{$brand}.domains.0");
        abort_if(! $domain, 404);

        $target = 'https://'.$domain.($path ? '/'.$path : '');
        $query = request()->getQueryString();

        return redirect($target.($query ? '?'.$query : ''), 301);
    })->where('path', '.*');
}

/*
|--------------------------------------------------------------------------
| Ortak admin panel (tek panel, 3 markayi da tam yetkiyle yonetir)
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/manifest.json', [\App\Http\Controllers\Public\AdminManifestController::class, 'show'])->name('manifest');
    Route::get('/giris', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/giris', [AdminAuthController::class, 'login'])->middleware('throttle:auth-attempt')->name('login.attempt');
    Route::get('/giris/dogrula', [AdminAuthController::class, 'showVerify'])->name('login.verify');
    Route::post('/giris/dogrula', [AdminAuthController::class, 'verify'])->middleware('throttle:auth-attempt')->name('login.verify.attempt');
    Route::post('/giris/kod-yenile', [AdminAuthController::class, 'resendCode'])->middleware('throttle:public-sensitive')->name('login.verify.resend');
    Route::post('/cikis', [AdminAuthController::class, 'logout'])->name('logout');

    Route::middleware('admin.auth')->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        Route::resource('kurumlar', AdminFacilityController::class)
            ->parameters(['kurumlar' => 'facility'])
            ->names('facilities')
            ->except(['show']);
        // 23 Ekim 2026: kullanıcının talebi - her kurumun internet sitesini admin düzenler/yayına alır.
        Route::get('/kurum-siteleri', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'index'])->name('facility-websites.index');
        // 25 Ekim 2026: tek tıkla standart site (kurum) ve Doktor Siteleri listesi.
        Route::post('/kurum-siteleri/{facility}/standart', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'toggleStandard'])->name('facility-websites.toggle-standard');
        // 25 Ekim 2026: kurum ve doktor sitesi satış takibi.
        // 27 Aralık 2026: ailelerin en çok 360° tur istediği kurumlar.
        Route::get('/tur-talepleri', [\App\Http\Controllers\Admin\SanalTurTalepController::class, 'index'])->name('tur-talepleri.index');
        // 28 Aralık 2026: kurum ve ailelerin bütün etkileşimleri tek sayfada.
        Route::get('/etkilesim-takibi', [\App\Http\Controllers\Admin\EtkilesimTakibiController::class, 'index'])->name('etkilesim-takibi.index');
        // 28 Aralık 2026 (Elitokullar'dan taşındı): tur istatistikleri (turlu kurumlar listesi + kurum ayrıntısı).
        Route::get('/tur-istatistikleri', [\App\Http\Controllers\Admin\TurIstatistikController::class, 'index'])->name('tur-istatistikleri.index');
        Route::get('/tur-istatistikleri/{slug}', [\App\Http\Controllers\Admin\TurIstatistikController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('tur-istatistikleri.show');
        // 27 Aralık 2026 (Elitokullar'dan taşındı): basit 360° tur - admin kurumun bölümlerine 360° görsel yükler.
        Route::get('/kurumlar/{facility}/basit-tur', [\App\Http\Controllers\Admin\BasitTurController::class, 'index'])->name('basit-tur.index');
        Route::post('/kurumlar/{facility}/basit-tur', [\App\Http\Controllers\Admin\BasitTurController::class, 'yukle'])->name('basit-tur.yukle');
        Route::post('/kurumlar/{facility}/gezmeli-tur', [\App\Http\Controllers\Admin\BasitTurController::class, 'gezmeli'])->name('basit-tur.gezmeli');
        Route::post('/kurumlar/{facility}/gezmeli-tur/kaldir', [\App\Http\Controllers\Admin\BasitTurController::class, 'gezmeliKaldir'])->name('basit-tur.gezmeli-kaldir');
        Route::post('/kurumlar/{facility}/basit-tur/notlar', [\App\Http\Controllers\Admin\BasitTurController::class, 'notlar'])->name('basit-tur.notlar');
        Route::post('/kurumlar/{facility}/basit-tur/{bolum}/ad', [\App\Http\Controllers\Admin\BasitTurController::class, 'guncelle'])->whereNumber('bolum')->name('basit-tur.guncelle');
        Route::post('/kurumlar/{facility}/basit-tur/{bolum}/sira', [\App\Http\Controllers\Admin\BasitTurController::class, 'sira'])->whereNumber('bolum')->name('basit-tur.sira');
        Route::post('/kurumlar/{facility}/basit-tur/{bolum}/sil', [\App\Http\Controllers\Admin\BasitTurController::class, 'sil'])->whereNumber('bolum')->name('basit-tur.sil');
        Route::get('/site-satislari', [\App\Http\Controllers\Admin\SiteSaleController::class, 'index'])->name('site-sales.index');
        Route::get('/site-satislari/yeni', [\App\Http\Controllers\Admin\SiteSaleController::class, 'create'])->name('site-sales.create');
        Route::post('/site-satislari', [\App\Http\Controllers\Admin\SiteSaleController::class, 'store'])->name('site-sales.store');
        Route::get('/site-satislari/{satis}/duzenle', [\App\Http\Controllers\Admin\SiteSaleController::class, 'edit'])->name('site-sales.edit');
        Route::put('/site-satislari/{satis}', [\App\Http\Controllers\Admin\SiteSaleController::class, 'update'])->name('site-sales.update');
        Route::delete('/site-satislari/{satis}', [\App\Http\Controllers\Admin\SiteSaleController::class, 'destroy'])->name('site-sales.destroy');
        Route::get('/doktor-siteleri', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'index'])->name('expert-websites.index');
        // 29 Ekim 2026: kullanıcının talebi - demo siteyi WhatsApp'tan gönderme (bkz. SiteDemoController).
        Route::post('/doktor-siteleri/paket-fiyatlari', [\App\Http\Controllers\Admin\SiteDemoController::class, 'savePackagePrices'])->name('expert-websites.package-prices');
        Route::get('/doktor-siteleri/{expert}/demo', [\App\Http\Controllers\Admin\SiteDemoController::class, 'expert'])->name('expert-websites.demo');
        Route::post('/doktor-siteleri/{expert}/demo/yenile', [\App\Http\Controllers\Admin\SiteDemoController::class, 'renewExpert'])->name('expert-websites.demo.renew');
        Route::get('/kurum-siteleri/{facility}/demo', [\App\Http\Controllers\Admin\SiteDemoController::class, 'facility'])->name('facility-websites.demo');
        Route::post('/kurum-siteleri/{facility}/demo/yenile', [\App\Http\Controllers\Admin\SiteDemoController::class, 'renewFacility'])->name('facility-websites.demo.renew');
        Route::post('/doktor-siteleri/{expert}/standart', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'toggleStandard'])->name('expert-websites.toggle-standard');
        Route::post('/doktor-siteleri/{expert}/tasarim', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'setDesign'])->name('expert-websites.design');
        Route::post('/doktor-siteleri/{expert}/profesyonel', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'togglePro'])->name('expert-websites.toggle-pro');
        Route::post('/kurum-siteleri/fiyat', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'savePrice'])->name('facility-websites.price');
        Route::post('/kurum-siteleri/{facility}/tasarim', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'setDesign'])->name('facility-websites.design');
        Route::post('/kurum-siteleri/{facility}/profesyonel', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'togglePro'])->name('facility-websites.toggle-pro');
        Route::get('/kurumlar/{facility}/web-sitesi/onizle', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'preview'])->name('facility-websites.preview');
        Route::get('/kurumlar/{facility}/web-sitesi', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'edit'])->name('facility-websites.edit');
        Route::put('/kurumlar/{facility}/web-sitesi', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'update'])->name('facility-websites.update');
        Route::post('/kurumlar/{facility}/web-sitesi/geri-al/{revision}', [\App\Http\Controllers\Admin\FacilityWebsiteController::class, 'revert'])->name('facility-websites.revert');
        // 7 Ekim 2026: kullanicinin talebi - "Doktorlar" admin bolumu,
        // Kurumlar'daki temel islemlerin (listele/filtrele/ekle/duzenle/
        // sil) aynisi, Expert modeli icin.
        // 25 Ekim 2026: Doktorlar bölümünü yayına al / gizle (geri alınabilir).
        Route::post('/doktorlar-bolumu/yayin', [\App\Http\Controllers\Admin\ExpertController::class, 'toggleSection'])->name('experts.section-toggle');
        Route::post('/doktorlar-bolumu/yorumlar', [\App\Http\Controllers\Admin\ExpertController::class, 'toggleReviews'])->name('experts.reviews-toggle');
        // 15 Kasım 2026: bireysel fizyoterapistlerin Uzmanlar'a taşınması - tek tuşla geri alma / yeniden taşıma.
        Route::get('/fizyoterapist-tasima', [\App\Http\Controllers\Admin\FizyoterapistTasimaController::class, 'index'])->name('fizyo-tasima.index');
        Route::post('/fizyoterapist-tasima/geri-al', [\App\Http\Controllers\Admin\FizyoterapistTasimaController::class, 'geriAl'])->name('fizyo-tasima.geri-al');
        Route::post('/fizyoterapist-tasima/tasi', [\App\Http\Controllers\Admin\FizyoterapistTasimaController::class, 'tasi'])->name('fizyo-tasima.tasi');
        Route::resource('doktorlar', \App\Http\Controllers\Admin\ExpertController::class)
            ->parameters(['doktorlar' => 'expert'])
            ->names('experts')
            ->except(['show']);
        Route::post('/doktorlar/{id}/geri-yukle', [\App\Http\Controllers\Admin\ExpertController::class, 'restore'])->name('experts.restore');
        Route::post('/doktorlar/{expert}/yayin-durumu', [\App\Http\Controllers\Admin\ExpertController::class, 'togglePublish'])->name('experts.toggle-publish');
        // 23 Ekim 2026: kullanıcının talebi - doktor siteleri yalnızca adminden düzenlenir.
        Route::get('/doktorlar/{expert}/web-sitesi', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'edit'])->name('experts.website.edit');
        Route::put('/doktorlar/{expert}/web-sitesi', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'update'])->name('experts.website.update');
        Route::get('/doktorlar/{expert}/web-sitesi/onizle', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'preview'])->name('experts.website.preview');
        Route::post('/doktorlar/{expert}/web-sitesi/geri-al/{revision}', [\App\Http\Controllers\Admin\ExpertWebsiteController::class, 'revert'])->name('experts.website.revert');
        // 7 Ekim 2026: "Organizasyon Şirketleri" admin bolumu - Doktorlar ile
        // BIREBIR AYNI desen, Organization modeli icin.
        Route::resource('organizasyonlar', \App\Http\Controllers\Admin\OrganizationController::class)
            ->parameters(['organizasyonlar' => 'organization'])
            ->names('organizations')
            ->except(['show']);
        Route::post('/organizasyonlar/{id}/geri-yukle', [\App\Http\Controllers\Admin\OrganizationController::class, 'restore'])->name('organizations.restore');
        Route::post('/organizasyonlar/{organization}/yayin-durumu', [\App\Http\Controllers\Admin\OrganizationController::class, 'togglePublish'])->name('organizations.toggle-publish');
        Route::delete('/kurumlar/gorsel/{image}', [AdminFacilityController::class, 'deleteImage'])->name('facilities.image.destroy');
        Route::post('/kurumlar/gorsel/{image}/ana-gorsel-yap', [AdminFacilityController::class, 'setPrimaryImage'])->name('facilities.image.set-primary');
        Route::delete('/kurumlar/{facility}/video', [AdminFacilityController::class, 'deleteVideo'])->name('facilities.video.destroy');
        Route::post('/kurumlar/{facility}/bakiye-duzenle', [AdminBalanceController::class, 'adjust'])->name('facilities.balance.adjust');
        Route::put('/kurumlar/{facility}/bakiye-gecmisi/{balanceLog}', [AdminBalanceController::class, 'updateLog'])->name('facilities.balance-log.update');
        Route::delete('/kurumlar/{facility}/bakiye-gecmisi/{balanceLog}', [AdminBalanceController::class, 'destroyLog'])->name('facilities.balance-log.destroy');
        // 15 Aralık 2026: kuruma talepten bağımsız serbest mail.
        Route::post('/kurumlar/{facility}/mesaj-mail', [\App\Http\Controllers\Admin\KurumMesajController::class, 'mail'])->name('facilities.mesaj.mail');
        Route::post('/kurumlar/{facility}/onaya-kaldir', [AdminFacilityController::class, 'revertToPreRegistered'])->name('facilities.revert');
        Route::post('/kurumlar/{facility}/kaydi-sifirla', [AdminFacilityController::class, 'resetRegistration'])->name('facilities.reset-registration');
        Route::post('/kurumlar/{facility}/yerinde-sahiplendir', [AdminFacilityController::class, 'instantClaim'])->name('facilities.instant-claim');
        Route::post('/kurumlar/{facility}/panelde-gor', [AdminFacilityController::class, 'impersonate'])->name('facilities.impersonate');

        Route::get('/abone-kurumlar', [AdminFacilityController::class, 'subscriptions'])->name('facilities.subscriptions.index');
        Route::post('/kurumlar/{facility}/abone-yap', [AdminFacilityController::class, 'subscriptionEnable'])->name('facilities.subscription.enable');
        Route::post('/kurumlar/{facility}/abone-odeme-al', [AdminFacilityController::class, 'subscriptionExtend'])->name('facilities.subscription.extend');
        Route::post('/kurumlar/{facility}/abone-iptal', [AdminFacilityController::class, 'subscriptionCancel'])->name('facilities.subscription.cancel');

        Route::get('/kurum-davetleri', [AdminFacilityInvitationController::class, 'index'])->name('invitations.index');
        Route::get('/kurum-davetleri/hizli-gonderim', [AdminFacilityInvitationController::class, 'quickSend'])->name('invitations.quick-send');
        Route::get('/kurum-davetleri/{facility}/whatsapp-ac', [AdminFacilityInvitationController::class, 'openWhatsapp'])->name('invitations.whatsapp');
        Route::post('/kurum-davetleri/{facility}/durum', [AdminFacilityInvitationController::class, 'updateStatus'])->name('invitations.update-status');
        // 22 Aralık 2026: sabit hatlı kuruma "WhatsApp'ınız var mı" sorusunun sonucu.
        Route::get('/kurum-davetleri/{facility}/whatsapp-dene', [AdminFacilityInvitationController::class, 'whatsappDene'])->name('invitations.whatsapp-dene');
        Route::post('/kurum-davetleri/{facility}/whatsapp-sorgu', [AdminFacilityInvitationController::class, 'whatsappSorgu'])->name('invitations.whatsapp-sorgu');
        Route::get('/kurum-davetleri/{facility}/teklif-linki', [AdminFacilityInvitationController::class, 'offerLink'])->name('invitations.offer-link');

        Route::get('/aile-anketleri', [\App\Http\Controllers\Admin\FamilyNeedSurveyController::class, 'index'])->name('family-need-surveys.index');
        Route::get('/aile-anketleri/yeni', [\App\Http\Controllers\Admin\FamilyNeedSurveyController::class, 'create'])->name('family-need-surveys.create');
        Route::post('/aile-anketleri', [\App\Http\Controllers\Admin\FamilyNeedSurveyController::class, 'store'])->name('family-need-surveys.store');
        Route::delete('/aile-anketleri/{familyNeedSurvey}', [\App\Http\Controllers\Admin\FamilyNeedSurveyController::class, 'destroy'])->name('family-need-surveys.destroy');
        Route::get('/aile-anketleri/{familyNeedSurvey}/kurum/{facility}/whatsapp-ac', [\App\Http\Controllers\Admin\FamilyNeedSurveyController::class, 'whatsapp'])->name('family-need-surveys.whatsapp');

        Route::get('/pusula-anketleri', [\App\Http\Controllers\Admin\CareAdvisorLeadController::class, 'index'])->name('care-advisor-leads.index');
        Route::get('/pusula-anketleri/{careAdvisorLead}', [\App\Http\Controllers\Admin\CareAdvisorLeadController::class, 'show'])->name('care-advisor-leads.show');
        Route::put('/pusula-anketleri/{careAdvisorLead}', [\App\Http\Controllers\Admin\CareAdvisorLeadController::class, 'update'])->name('care-advisor-leads.update');
        Route::delete('/pusula-anketleri/{careAdvisorLead}', [\App\Http\Controllers\Admin\CareAdvisorLeadController::class, 'destroy'])->name('care-advisor-leads.destroy');

        Route::get('/aracilik/kurumlar', [AdminBrokerController::class, 'facilities'])->name('broker.facilities');
        Route::post('/aracilik/kurumlar/{facility}/degistir', [AdminBrokerController::class, 'toggleFacility'])->name('broker.facilities.toggle');
        Route::get('/aracilik/kurumlar/{facility}/panele-atla', [AdminBrokerController::class, 'quickJump'])->name('broker.facilities.quick-jump');
        Route::get('/aracilik/yonlendirmeler', [AdminBrokerController::class, 'referrals'])->name('broker.referrals');
        Route::post('/aracilik/yonlendirmeler', [AdminBrokerController::class, 'storeReferral'])->name('broker.referrals.store');
        Route::post('/aracilik/yonlendirmeler/{referral}', [AdminBrokerController::class, 'updateReferral'])->name('broker.referrals.update');
        Route::delete('/aracilik/yonlendirmeler/{referral}', [AdminBrokerController::class, 'destroyReferral'])->name('broker.referrals.destroy');

        // 20 Eylul 2026: kullanicinin talebi - on kayitli kurumlardaki "Bilgi
        // ve Fiyat Talep Et" formundan gelen kayitlarin listesi.
        Route::get('/kurum-ilgi-talepleri', [\App\Http\Controllers\Admin\FacilityInterestLeadController::class, 'index'])->name('facility-interest-leads.index');
        Route::put('/kurum-ilgi-talepleri/{facilityInterestLead}', [\App\Http\Controllers\Admin\FacilityInterestLeadController::class, 'update'])->name('facility-interest-leads.update');
        // 6 Aralık 2026 (ücretsiz deneme planı): kuruma ilk temas - WhatsApp'tan gönder (+mail) / İşlem yapıldı (+mail).
        Route::post('/kurum-ilgi-talepleri/{facilityInterestLead}/whatsapp', [\App\Http\Controllers\Admin\FacilityInterestLeadController::class, 'whatsapp'])->name('facility-interest-leads.whatsapp');
        Route::post('/kurum-ilgi-talepleri/{facilityInterestLead}/islem-yapildi', [\App\Http\Controllers\Admin\FacilityInterestLeadController::class, 'islemYapildi'])->name('facility-interest-leads.islem');
        // 6 Aralık 2026: deneme sürecinde ödeme yapan kurumu yönetici "deneme"den "üye"ye geçirir (kullanıcı talebi).
        Route::post('/kurum-ilgi-talepleri/kurum/{facility}/uye-yap', [\App\Http\Controllers\Admin\FacilityInterestLeadController::class, 'uyeYap'])->name('facility-interest-leads.uye-yap');

        // 30 Eylul 2026: kullanicinin talebi - "ilgi ve talep ayni sey" -
        // Teklif Talebi + Kurum Ilgi Talebi artik TEK bir admin ekraninda
        // (bkz. Admin\FeeInfoRequestController ayni tarihli yorum). Eski
        // iki ayri sayfa/route hala calisir kalir (geriye donuk uyumluluk,
        // eski linkler kirilmasin), ama admin menusunde artik SADECE bu
        // birlesik sayfaya link veriliyor.
        Route::get('/ucret-bilgi-talepleri', [\App\Http\Controllers\Admin\FeeInfoRequestController::class, 'index'])->name('fee-info-requests.index');
        Route::post('/ucret-bilgi-talepleri/{type}/{id}/whatsapp', [\App\Http\Controllers\Admin\FeeInfoRequestController::class, 'sendWhatsapp'])->name('fee-info-requests.whatsapp');
        Route::post('/ucret-bilgi-talepleri/{type}/{id}/islem-yapildi', [\App\Http\Controllers\Admin\FeeInfoRequestController::class, 'markHandled'])->name('fee-info-requests.mark-handled');
        Route::delete('/ucret-bilgi-talepleri/{type}/{id}', [\App\Http\Controllers\Admin\FeeInfoRequestController::class, 'destroy'])->name('fee-info-requests.destroy');

        Route::get('/doluluk-durumu', [AdminOccupancyController::class, 'index'])->name('occupancy.index');
        Route::post('/doluluk-durumu/{facility}', [AdminOccupancyController::class, 'update'])->name('occupancy.update');

        Route::get('/is-basvurulari', [\App\Http\Controllers\Admin\JobApplicationController::class, 'index'])->name('job-applications.index');
        Route::post('/is-basvurulari/{jobApplication}/iletildi', [\App\Http\Controllers\Admin\JobApplicationController::class, 'markForwarded'])->name('job-applications.mark-forwarded');
        Route::delete('/is-basvurulari/{jobApplication}', [\App\Http\Controllers\Admin\JobApplicationController::class, 'destroy'])->name('job-applications.destroy');

        Route::get('/sahiplenme-basvurulari', [AdminFacilityClaimController::class, 'index'])->name('claims.index');
        Route::get('/sahiplenme-basvurulari/{claim}', [AdminFacilityClaimController::class, 'show'])->name('claims.show');
        Route::post('/sahiplenme-basvurulari/{claim}/onayla', [AdminFacilityClaimController::class, 'approve'])->name('claims.approve');
        Route::post('/sahiplenme-basvurulari/{claim}/reddet', [AdminFacilityClaimController::class, 'reject'])->name('claims.reject');
        Route::post('/sahiplenme-basvurulari/{claim}/belge-yukle', [AdminFacilityClaimController::class, 'uploadDocument'])->name('claims.upload-document');

        Route::get('/kurum-kayit-basvurulari', [AdminFacilityRegistrationController::class, 'index'])->name('registrations.index');
        Route::get('/kurum-kayit-basvurulari/{registration}', [AdminFacilityRegistrationController::class, 'show'])->name('registrations.show');
        Route::post('/kurum-kayit-basvurulari/{registration}/onayla', [AdminFacilityRegistrationController::class, 'approve'])->name('registrations.approve');
        Route::post('/kurum-kayit-basvurulari/{registration}/revize-iste', [AdminFacilityRegistrationController::class, 'requestRevision'])->name('registrations.request-revision');
        Route::post('/kurum-kayit-basvurulari/{registration}/reddet', [AdminFacilityRegistrationController::class, 'reject'])->name('registrations.reject');
        Route::delete('/kurum-kayit-basvurulari/{registration}', [AdminFacilityRegistrationController::class, 'destroy'])->name('registrations.destroy');

        Route::get('/ayarlar', [AdminSettingController::class, 'edit'])->name('settings.edit');
        Route::put('/ayarlar', [AdminSettingController::class, 'update'])->name('settings.update');
        Route::put('/ayarlar/bildirimler', [AdminSettingController::class, 'updateNotifications'])->name('settings.notifications.update');
        Route::get('/bakiye-yuklemeleri', [AdminWalletTopupController::class, 'index'])->name('topups.index');
        Route::post('/bakiye-yuklemeleri/{topup}/onayla', [AdminWalletTopupController::class, 'approve'])->name('topups.approve');
        Route::post('/bakiye-yuklemeleri/{topup}/reddet', [AdminWalletTopupController::class, 'reject'])->name('topups.reject');

        Route::get('/veri-cekici', [AdminDataExtractorController::class, 'index'])->name('data-extractor.index');
        Route::get('/veri-cekici/mahalleler', [AdminDataExtractorController::class, 'neighborhoods'])->name('data-extractor.neighborhoods');
        Route::post('/veri-cekici/import', [AdminDataExtractorController::class, 'import'])->name('data-extractor.import');
        Route::post('/veri-cekici/calistir', [AdminDataExtractorController::class, 'run'])->name('data-extractor.run');
        Route::get('/veri-cekici/satir/{row}', [AdminDataExtractorController::class, 'showRow'])->name('data-extractor.rows.show');
        Route::put('/veri-cekici/satir/{row}', [AdminDataExtractorController::class, 'updateRow'])->name('data-extractor.rows.update');
        Route::post('/veri-cekici/satir/{row}/otomatik-doldur', [AdminDataExtractorController::class, 'autofill'])->name('data-extractor.rows.autofill');
        Route::post('/veri-cekici/satir/{row}/onayla', [AdminDataExtractorController::class, 'approve'])->name('data-extractor.rows.approve');
        Route::delete('/veri-cekici/satir/{row}', [AdminDataExtractorController::class, 'destroyRow'])->name('data-extractor.rows.destroy');

        Route::get('/teklif-talepleri', [AdminOfferRequestController::class, 'index'])->name('offer-requests.index');
        Route::put('/teklif-talepleri/{offerRequest}', [AdminOfferRequestController::class, 'update'])->name('offer-requests.update');
        Route::get('/teklif-talepleri/{offerRequest}/mesajlar', [AdminOfferRequestController::class, 'showMessages'])->name('offer-requests.messages');
        Route::post('/teklif-talepleri/{offerRequest}/aile-durumu', [AdminOfferRequestController::class, 'suspendFamily'])->name('offer-requests.suspend-family');
        Route::post('/teklif-talepleri/{offerRequest}/kurum-durumu', [AdminOfferRequestController::class, 'suspendFacility'])->name('offer-requests.suspend-facility');

        Route::get('/yorumlar', [AdminFacilityReviewController::class, 'index'])->name('reviews.index');
        Route::post('/kurumlar/{facility}/yorum-ekle', [AdminFacilityReviewController::class, 'store'])->name('reviews.store-for-facility');
        Route::put('/yorumlar/{review}', [AdminFacilityReviewController::class, 'update'])->name('reviews.update');
        Route::delete('/yorumlar/{review}', [AdminFacilityReviewController::class, 'destroy'])->name('reviews.destroy');

        Route::get('/ziyaret-talepleri', [AdminVisitRequestController::class, 'index'])->name('visit-requests.index');
        Route::put('/ziyaret-talepleri/{visitRequest}', [AdminVisitRequestController::class, 'update'])->name('visit-requests.update');
        Route::delete('/ziyaret-talepleri/{visitRequest}', [AdminVisitRequestController::class, 'destroy'])->name('visit-requests.destroy');

        Route::get('/bakim-takip-ziyaretleri', [\App\Http\Controllers\Admin\VisitServiceController::class, 'index'])->name('visit-service.index');
        Route::get('/bakim-takip-ziyaretleri/{visitServiceRequest}', [\App\Http\Controllers\Admin\VisitServiceController::class, 'show'])->name('visit-service.show');
        Route::put('/bakim-takip-ziyaretleri/{visitServiceRequest}/durum', [\App\Http\Controllers\Admin\VisitServiceController::class, 'updateStatus'])->name('visit-service.update-status');
        Route::post('/bakim-takip-ziyaretleri/{visitServiceRequest}/rapor', [\App\Http\Controllers\Admin\VisitServiceController::class, 'storeReport'])->name('visit-service.store-report');
        Route::delete('/bakim-takip-ziyaretleri/rapor/{report}', [\App\Http\Controllers\Admin\VisitServiceController::class, 'destroyReport'])->name('visit-service.destroy-report');

        Route::get('/mesajlar', [AdminContactMessageController::class, 'index'])->name('contact-messages.index');
        Route::patch('/mesajlar/{contactMessage}/okundu', [AdminContactMessageController::class, 'markRead'])->name('contact-messages.read');
        Route::post('/mesajlar/{contactMessage}/cevapla', [AdminContactMessageController::class, 'reply'])->name('contact-messages.reply');
        Route::delete('/mesajlar/{contactMessage}', [AdminContactMessageController::class, 'destroy'])->name('contact-messages.destroy');

        Route::get('/whatsapp-tiklamalari', [AdminWhatsappClickController::class, 'index'])->name('whatsapp-clicks.index');
        Route::delete('/whatsapp-tiklamalari/{whatsappClick}', [AdminWhatsappClickController::class, 'destroy'])->name('whatsapp-clicks.destroy');

        Route::get('/canli-sohbet', [AdminChatController::class, 'index'])->name('chat.index');
        Route::get('/canli-sohbet-istatistik', [AdminChatController::class, 'stats'])->name('chat.stats');
        Route::get('/canli-sohbet/{thread}', [AdminChatController::class, 'show'])->name('chat.show');
        Route::post('/canli-sohbet/{thread}/yanitla', [AdminChatController::class, 'reply'])->name('chat.reply');
        Route::get('/canli-sohbet/{thread}/mesajlar', [AdminChatController::class, 'poll'])->name('chat.poll');
        Route::post('/canli-sohbet/{thread}/kapat', [AdminChatController::class, 'close'])->name('chat.close');
        // 15 Aralık 2026: sohbetten gelen talebi bölgedeki kurumlara ilet.
        Route::post('/canli-sohbet/{thread}/ilet', [AdminChatController::class, 'ilet'])->name('chat.ilet');
        // 19 Kasım 2026: rahatsız eden ziyaretçiyi engelle / engeli kaldır.
        Route::post('/canli-sohbet/{thread}/engelle', [AdminChatController::class, 'block'])->name('chat.block');
        Route::delete('/canli-sohbet/{thread}/engelle', [AdminChatController::class, 'unblock'])->name('chat.unblock');
        Route::delete('/canli-sohbet/{thread}', [AdminChatController::class, 'destroy'])->name('chat.destroy');
        Route::get('/canli-sohbet-ayarlari', [AdminChatSettingsController::class, 'edit'])->name('chat-settings.edit');
        Route::put('/canli-sohbet-ayarlari', [AdminChatSettingsController::class, 'update'])->name('chat-settings.update');

        Route::get('/sehirler', [AdminCityController::class, 'index'])->name('cities.index');
        Route::post('/sehirler', [AdminCityController::class, 'store'])->name('cities.store');
        Route::delete('/sehirler/{city}', [AdminCityController::class, 'destroy'])->name('cities.destroy');

        Route::get('/belge/{type}/{id}', [AdminDocumentController::class, 'show'])->where(['type' => 'claim|topup', 'id' => '[0-9]+'])->name('documents.show');

        Route::get('/kullanicilar/aileler', [AdminUserController::class, 'families'])->name('users.families');
        Route::post('/kullanicilar/aileler/{familyUser}/durum', [AdminUserController::class, 'toggleFamilyStatus'])->name('users.families.toggle-status');
        Route::post('/kullanicilar/aileler/{familyUser}/giris-yap', [AdminUserController::class, 'impersonateFamilyUser'])->name('users.families.impersonate');
        Route::get('/kullanicilar/kurum-yetkilileri', [AdminUserController::class, 'facilityUsers'])->name('users.facility-users');
        Route::post('/kullanicilar/kurum-yetkilileri/{facilityUser}/durum', [AdminUserController::class, 'toggleFacilityUserStatus'])->name('users.facility-users.toggle-status');
        Route::post('/kullanicilar/kurum-yetkilileri/{facilityUser}/sifre-sifirla', [AdminUserController::class, 'resetFacilityUserPassword'])->name('users.facility-users.reset-password');
        Route::post('/kullanicilar/kurum-yetkilileri/{facilityUser}/giris-yap', [AdminUserController::class, 'impersonateFacilityUser'])->name('users.facility-users.impersonate');
        Route::delete('/kullanicilar/kurum-yetkilileri/{facilityUser}', [AdminUserController::class, 'destroyFacilityUser'])->name('users.facility-users.destroy');

        Route::get('/kategoriler', [AdminFacilityCategoryController::class, 'index'])->name('categories.index');
        Route::post('/kategoriler', [AdminFacilityCategoryController::class, 'store'])->name('categories.store');
        Route::put('/kategoriler/{category}/segment-esikleri', [AdminFacilityCategoryController::class, 'updatePriceTiers'])->name('categories.price-tiers.update');
        Route::delete('/kategoriler/{category}', [AdminFacilityCategoryController::class, 'destroy'])->name('categories.destroy');
        Route::post('/kategoriler/{category}/gorunurluk', [AdminFacilityCategoryController::class, 'toggleVisibility'])->name('categories.visibility');

        Route::get('/sayfalar', [AdminContentPageController::class, 'index'])->name('content-pages.index');
        Route::post('/sayfalar', [AdminContentPageController::class, 'store'])->name('content-pages.store');
        Route::put('/sayfalar/{contentPage}', [AdminContentPageController::class, 'update'])->name('content-pages.update');
        Route::delete('/sayfalar/{contentPage}', [AdminContentPageController::class, 'destroy'])->name('content-pages.destroy');

        Route::get('/sss', [AdminFaqController::class, 'index'])->name('faqs.index');
        Route::post('/sss', [AdminFaqController::class, 'store'])->name('faqs.store');
        Route::put('/sss/{faq}', [AdminFaqController::class, 'update'])->name('faqs.update');
        Route::delete('/sss/{faq}', [AdminFaqController::class, 'destroy'])->name('faqs.destroy');

        Route::get('/paketler', [AdminSubscriptionPackageController::class, 'index'])->name('packages.index');
        Route::post('/uyelik-programi/yayin', [AdminSubscriptionPackageController::class, 'toggleProgram'])->name('membership.toggle');
        Route::post('/uyelik-programi/seffaflik', [AdminSubscriptionPackageController::class, 'updateImpact'])->name('membership.impact');
        Route::post('/paketler', [AdminSubscriptionPackageController::class, 'store'])->name('packages.store');
        Route::put('/paketler/{package}', [AdminSubscriptionPackageController::class, 'update'])->name('packages.update');
        Route::delete('/paketler/{package}', [AdminSubscriptionPackageController::class, 'destroy'])->name('packages.destroy');

        Route::get('/cop-kutusu', [AdminTrashController::class, 'index'])->name('trash.index');
        Route::post('/cop-kutusu/{type}/{id}/geri-yukle', [AdminTrashController::class, 'restore'])->name('trash.restore');
        Route::delete('/cop-kutusu/{type}/{id}/kalici-sil', [AdminTrashController::class, 'forceDestroy'])->name('trash.force-destroy');

        Route::get('/islem-gunlugu', [AdminAuditLogController::class, 'index'])->name('audit-log.index');

        Route::get('/hesap-silme-talepleri', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'index'])->name('account-deletions.index');
        Route::post('/hesap-silme-talepleri/{accountDeletionRequest}/onayla', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'approve'])->name('account-deletions.approve');
        Route::post('/hesap-silme-talepleri/{accountDeletionRequest}/reddet', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'reject'])->name('account-deletions.reject');

        Route::get('/hatalar', [\App\Http\Controllers\Admin\PlatformErrorController::class, 'index'])->name('platform-errors.index');
        Route::post('/hatalar/{platformError}/coz', [\App\Http\Controllers\Admin\PlatformErrorController::class, 'resolve'])->name('platform-errors.resolve');
        Route::delete('/hatalar/{platformError}', [\App\Http\Controllers\Admin\PlatformErrorController::class, 'destroy'])->name('platform-errors.destroy');

        Route::get('/satis-firsatlari', [\App\Http\Controllers\Admin\SalesOpportunitiesController::class, 'index'])->name('sales-opportunities.index');

        // 1 Kasım 2026: bot engelleme (Site İstatistikleri sayfasından, mobil dahil).
        Route::post('/bot-engel', [\App\Http\Controllers\Admin\BotEngelController::class, 'store'])->name('bot-engel.store');
        Route::post('/bot-engel/{id}/kaldir', [\App\Http\Controllers\Admin\BotEngelController::class, 'destroy'])->whereNumber('id')->name('bot-engel.destroy');

        Route::get('/veri-denetimi', [\App\Http\Controllers\Admin\DataQualityController::class, 'index'])->name('data-quality.index');
        Route::post('/veri-denetimi/kategori-duzelt', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixMiscategory'])->name('data-quality.fix-miscategory');
        Route::post('/veri-denetimi/telefon-duzelt', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixPhoneType'])->name('data-quality.fix-phone-type');
        Route::post('/veri-denetimi/ilce-duzelt', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixDistrict'])->name('data-quality.fix-district');
        Route::post('/veri-denetimi/isim-duzelt', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixNameCleanup'])->name('data-quality.fix-name-cleanup');
        Route::post('/veri-denetimi/sahiplik-duzelt', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixOwnership'])->name('data-quality.fix-ownership');
        Route::post('/veri-denetimi/izmir-mukerrer-sil', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixIzmirOct1Duplicates'])->name('data-quality.fix-izmir-oct1-duplicates');
        Route::post('/veri-denetimi/antalya-ekim6-mukerrer-sil', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixAntalyaOct6Duplicates'])->name('data-quality.fix-antalya-oct6-duplicates');
        Route::post('/veri-denetimi/bursa-istanbul-mukerrer-sil', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixBursaIstanbulOct1Duplicates'])->name('data-quality.fix-bursa-istanbul-oct1-duplicates');
        Route::post('/veri-denetimi/adres-il-uyumsuzluk-sil', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixAddressCityMismatch'])->name('data-quality.fix-address-city-mismatch');
        Route::post('/veri-denetimi/devlet-kurumu-isaretle', [\App\Http\Controllers\Admin\DataQualityController::class, 'fixGovernmentName'])->name('data-quality.fix-government-name');

        Route::get('/aile-sorulari', [AdminFacilityQuestionController::class, 'index'])->name('questions.index');
        Route::delete('/aile-sorulari/{question}', [AdminFacilityQuestionController::class, 'destroy'])->name('questions.destroy');

        Route::get('/site-istatistikleri', [AdminSiteStatsController::class, 'index'])->name('site-stats.index');
        // 7 Aralık 2026: kullanıcının talebi - sitede şu an kaç kişi var (GA4 gerçek zamanlı), istatistik sayfası her dakika çağırır.
        Route::get('/site-istatistikleri/anlik', [AdminSiteStatsController::class, 'anlik'])->name('site-stats.anlik');
        Route::get('/aileler/{familyUser}', [AdminSiteStatsController::class, 'showFamily'])->name('family-users.show');
        Route::get('/yakin-arama-kayitlari', [AdminNearbySearchController::class, 'index'])->name('nearby-searches.index');
        Route::get('/kurum-mailleri', [\App\Http\Controllers\Admin\KurumMailController::class, 'index'])->name('kurum-mailleri.index');

        // 17 Agustos 2026: kullanicinin talebi - bkz. ScheduledJobMonitor yorumu.
        Route::get('/zamanlanan-gorevler', [\App\Http\Controllers\Admin\ScheduledJobController::class, 'index'])->name('scheduled-jobs.index');

        // 27 Eylul 2026: kullanicinin talebi - CRM'e girecek pazarlamaci
        // hesaplarini (telefon+sifre) sadece admin olusturur/yonetir.
        Route::get('/pazarlamacilar', [\App\Http\Controllers\Admin\MarketerController::class, 'index'])->name('marketers.index');
        Route::post('/pazarlamacilar', [\App\Http\Controllers\Admin\MarketerController::class, 'store'])->name('marketers.store');
        Route::post('/pazarlamacilar/{marketer}/durum', [\App\Http\Controllers\Admin\MarketerController::class, 'toggleActive'])->name('marketers.toggle-active');
        Route::post('/pazarlamacilar/{marketer}/sifre-sifirla', [\App\Http\Controllers\Admin\MarketerController::class, 'resetPassword'])->name('marketers.reset-password');
        Route::post('/pazarlamacilar/{marketer}/kapsam', [\App\Http\Controllers\Admin\MarketerController::class, 'updateScope'])->name('marketers.update-scope');
        Route::delete('/pazarlamacilar/{marketer}', [\App\Http\Controllers\Admin\MarketerController::class, 'destroy'])->name('marketers.destroy');
        Route::get('/pazarlamaci-gorusmeleri', [\App\Http\Controllers\Admin\MarketerController::class, 'conversations'])->name('marketers.conversations');
        Route::get('/pazarlamaci-hunisi', [\App\Http\Controllers\Admin\MarketerController::class, 'funnel'])->name('marketers.funnel');
        // 30 Ekim 2026: kullanıcının talebi - adminin kendi ayrıntılı CRM'i (bkz. Admin\CrmController).
        Route::get('/crm', [\App\Http\Controllers\Admin\CrmController::class, 'index'])->name('crm.index');
        Route::get('/crm/doktorlar', [\App\Http\Controllers\Admin\CrmController::class, 'doctors'])->name('crm.doctors');
        Route::get('/crm/teklif-takibi', [\App\Http\Controllers\Admin\CrmController::class, 'teklifTakibi'])->name('crm.offers');
        Route::post('/crm/rehber', [\App\Http\Controllers\Admin\CrmController::class, 'saveGuide'])->name('crm.guide');
        Route::post('/crm/kurum/{facility}/not', [\App\Http\Controllers\Admin\CrmController::class, 'storeNote'])->name('crm.store-note');
        Route::get('/crm/kurum/{facility}/teklif-sayfasi', [\App\Http\Controllers\Admin\CrmController::class, 'offerPage'])->name('crm.offer-page');
        // 24 Kasım 2026: kullanıcının talebi - ilk aramada satışı kapatmak için kuruma özel arama kartı.
        Route::get('/crm/kurum/{facility}/arama-karti', [\App\Http\Controllers\Admin\CrmController::class, 'aramaKarti'])->name('crm.call-card');
        Route::post('/crm/kurum/{facility}/sahip-profili', [\App\Http\Controllers\Admin\CrmController::class, 'sahipProfili'])->name('crm.owner-profile');
        Route::post('/crm/doktor/{expert}/not', [\App\Http\Controllers\Admin\CrmController::class, 'storeDoctorNote'])->name('crm.doctors.store-note');
        // 2 Kasım 2026: görüşme kaydı silme (tek kayıt kalmışsa silinemez).
        Route::post('/crm/kurum/{facility}/not/{note}/sil', [\App\Http\Controllers\Admin\CrmController::class, 'destroyNote'])->whereNumber('note')->name('crm.destroy-note');
        Route::post('/crm/doktor/{expert}/not/{note}/sil', [\App\Http\Controllers\Admin\CrmController::class, 'destroyDoctorNote'])->whereNumber('note')->name('crm.doctors.destroy-note');
        // 2 Kasım 2026: site hizmet sözleşmesini WhatsApp'tan gönderme (geçmişe kanıt kaydı düşer).
        Route::post('/crm/kurum/{facility}/sozlesme', [\App\Http\Controllers\Admin\CrmController::class, 'sendContract'])->name('crm.contract');
        Route::post('/crm/doktor/{expert}/sozlesme', [\App\Http\Controllers\Admin\CrmController::class, 'sendDoctorContract'])->name('crm.doctors.contract');

        Route::get('/bildirimler', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/bildirimler/{notification}/okundu', [\App\Http\Controllers\Admin\NotificationController::class, 'markRead'])->name('notifications.read');
        Route::delete('/bildirimler/{notification}', [\App\Http\Controllers\Admin\NotificationController::class, 'destroy'])->name('notifications.destroy');
        Route::get('/bildirimler/sayi', [\App\Http\Controllers\Admin\NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::post('/kurumlar/{facility}/abone-yap-ve-panel-ac', [AdminFacilityController::class, 'subscribeWithPanelAccount'])->name('facilities.subscription.enable-with-account');
    });
});

/*
|--------------------------------------------------------------------------
| Pazarlamaci CRM paneli (admin/kurum/aile'den bagimsiz, telefon+sifre)
|--------------------------------------------------------------------------
*/
Route::prefix('pazarlamaci')->name('marketer.')->group(function () {
    Route::get('/manifest.json', [\App\Http\Controllers\Public\MarketerManifestController::class, 'show'])->name('manifest');
    Route::get('/giris', [\App\Http\Controllers\Marketer\AuthController::class, 'showLogin'])->name('login');
    Route::post('/giris', [\App\Http\Controllers\Marketer\AuthController::class, 'login'])->middleware('throttle:auth-attempt')->name('login.attempt');
    Route::post('/cikis', [\App\Http\Controllers\Marketer\AuthController::class, 'logout'])->name('logout');

    Route::middleware('marketer.auth')->group(function () {
        Route::get('/crm', [\App\Http\Controllers\Marketer\CrmController::class, 'index'])->name('crm.index');
        // 25 Ekim 2026: kullanıcının talebi - CRM'de doktorlar.
        Route::get('/crm/doktorlar', [\App\Http\Controllers\Marketer\DoctorCrmController::class, 'index'])->name('crm.doctors');
        Route::post('/crm/doktorlar/{expert}/not', [\App\Http\Controllers\Marketer\DoctorCrmController::class, 'storeNote'])->name('crm.doctors.store-note');
        Route::post('/crm/doktorlar/{expert}/admine-bildir', [\App\Http\Controllers\Marketer\DoctorCrmController::class, 'notifyAdmin'])->name('crm.doctors.notify-admin');
        Route::post('/crm/{facility}/not', [\App\Http\Controllers\Marketer\CrmController::class, 'storeNote'])->name('crm.store-note');
        Route::post('/crm/{facility}/admine-bildir', [\App\Http\Controllers\Marketer\CrmController::class, 'notifyAdmin'])->name('crm.notify-admin');
        Route::get('/crm/{facility}/teklif-sayfasi', [\App\Http\Controllers\Marketer\CrmController::class, 'offerPage'])->name('crm.offer-page');
    });
});

// 30 Ekim 2026: kullanıcının talebi - kurumun yazdığı alan adının sunucumuza bağlı
// olduğunu doğrulamak için (bkz. AlanAdiDogrulamaController). Henüz tanımlanmamış
// alan adından gelebileceği için marka çözümlemesi uygulanmaz.
Route::get('/alan-adi-dogrulama/{kod}', [\App\Http\Controllers\Public\AlanAdiDogrulamaController::class, 'show'])
    ->where('kod', '[A-Za-z0-9]{16,64}')
    ->withoutMiddleware([\App\Http\Middleware\ResolveBrand::class])
    ->middleware('throttle:public-browse')
    ->name('alan-adi-dogrulama');
