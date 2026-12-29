<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BalanceLog;
use App\Models\City;
use App\Models\DataImportBatch;
use App\Models\DataImportRow;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityClaim;
use App\Models\FacilityImage;
use App\Models\FacilityReview;
use App\Models\FacilityUser;
use App\Models\FamilyUser;
use App\Models\PlatformNotification;
use App\Models\Message;
use App\Models\OfferRequest;
use App\Models\Quote;
use App\Models\FacilityQuestion;
use App\Models\VisitRequest;
use App\Mail\FacilityClaimApprovedMail;
use App\Mail\FacilityEmailVerificationMail;
use App\Mail\FacilityStaffInvitedMail;
use App\Mail\FacilityWelcomeMail;
use App\Mail\FamilyEmailVerificationMail;
use App\Mail\FamilyWelcomeMail;
use App\Mail\NotificationMail;
use App\Models\FacilityDailyStat;
use App\Models\WalletTopup;
use App\Services\FacilityImportImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class PlatformFeatureTest extends TestCase
{
    use RefreshDatabase;

    private City $city;
    private FacilityCategory $elderlyCategory;
    private FacilityCategory $childCategory;
    private FacilityCategory $rehabCategory;
    private Facility $elderlyFacility;
    private Facility $childFacility;
    private Facility $rehabFacility;
    private Facility $rehabFacilityClaimed;
    private FamilyUser $family;
    private FacilityUser $facilityUser;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->city = City::firstOrCreate(['slug' => 'istanbul'], ['name' => 'Istanbul']);
        $this->elderlyCategory = FacilityCategory::create(['name' => 'Yasli Bakim Evi', 'slug' => 'yasli-bakim-evi', 'brand_scope' => 'yasli-bakim']);
        $this->childCategory = FacilityCategory::create(['name' => 'Ozel Egitim Merkezi', 'slug' => 'ozel-egitim-merkezi', 'brand_scope' => 'ozel-egitim']);
        $this->rehabCategory = FacilityCategory::create(['name' => 'Fizik Tedavi', 'slug' => 'fizik-tedavi', 'brand_scope' => 'fizik-tedavi']);

        $this->elderlyFacility = $this->facility('Yasli Kurum', $this->elderlyCategory, true);
        $this->childFacility = $this->facility('Cocuk Kurum', $this->childCategory, true);
        $this->rehabFacility = $this->facility('Rehab Kurum', $this->rehabCategory, false);
        $this->rehabFacilityClaimed = $this->facility('Rehab Kurum Onayli', $this->rehabCategory, true);

        $this->family = FamilyUser::create([
            'registered_brand' => 'bakimevibul',
            'name' => 'Demo Aile',
            'email' => 'aile@test.local',
            'phone' => '05550000000',
            'password' => Hash::make('Aile12345!'),
            // 3 Agustos 2026: 21 Temmuz 2026'da eklenen blockIfUnverified()/
            // hasVerifiedEmail() korumalari (teklif talebi + teklif kabul +
            // kurum panel girisi) dogrulanmamis bu fixture'i sessizce
            // engelliyordu - offer_requests hic olusmuyor, quote hic kabul
            // edilmiyordu, testler yanlislikla "bildirim/akis calismiyor"
            // gibi gorunuyordu. Gercek kullanicilar dogrulanmis e-postayla
            // panele erisir; fixture da bunu yansitmali.
            'email_verified_at' => now(),
        ]);

        $this->facilityUser = FacilityUser::create([
            'facility_id' => $this->childFacility->id,
            'name' => 'Demo Kurum',
            'email' => 'kurum@test.local',
            'phone' => '05551111111',
            'password' => Hash::make('Kurum12345!'),
            'must_change_password' => false,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->admin = Admin::create([
            'name' => 'Admin',
            'email' => 'admin@test.local',
            'password' => Hash::make('Admin12345!'),
            'role' => 'superadmin',
        ]);
    }

    public function test_public_sites_and_auth_panels_open(): void
    {
        $this->get('/')->assertOk()->assertSee('bakimevibul.com');
        $this->get('/site/bakimeviara/')->assertOk()->assertSee('bakimeviara.com');
        $this->get('/site/bakimevleri/')->assertOk()->assertSee('bakimevleri.com');
        $this->get('/admin/giris')->assertOk()->assertSee('Ortak Admin Panel');
    }

    public function test_homepage_includes_engagement_script_so_favorite_button_works(): void
    {
        // 2 Eylul 2026: kullanicinin bildirdigi gercek hata - anasayfadaki
        // kurum kartlarindaki favori/karsilastir/toplu-fiyat butonlari
        // (facility-card.blade.php) goze gorunuyordu ama tiklamak hicbir sey
        // yapmiyordu, cunku bu butonlari calistiran engagement-script.blade.php
        // sadece /kurumlar ve kurum detay sayfasina dahil ediliyordu, anasayfaya
        // hic eklenmemisti (bkz. bakimevleri/home.blade.php ayni tarihli
        // yorum). Bu test 3 markanin da anasayfasinda scriptin GERCEKTEN
        // yuklendigini dogrular.
        $this->get('/site/bakimevleri/')->assertOk()->assertSee('isFamilyLoggedIn', false);
        $this->get('/site/bakimevibul/')->assertOk()->assertSee('isFamilyLoggedIn', false);
        $this->get('/site/bakimeviara/')->assertOk()->assertSee('isFamilyLoggedIn', false);
    }

    public function test_admin_correct_password_requires_2fa_code_before_dashboard_access(): void
    {
        // 30 Temmuz 2026: kullanici talebiyle 2FA GECICI olarak devre disi
        // birakildi (bkz. Admin\AuthController::login() ayni tarihli yorum) -
        // login() artik dogrudan admin_id set edip /admin'e yonlendiriyor,
        // /admin/giris/dogrula adimina hic ugramiyor. Kod/route'lar
        // dokunulmadan duruyor, 2FA tekrar acildiginda bu test de geri
        // aktif edilmeli.
        $this->markTestSkipped('2FA kullanici talebiyle gecici olarak devre disi (bkz. Admin\\AuthController::login() 30 Temmuz 2026 yorumu).');

        $this->post('/admin/giris', ['email' => 'admin@test.local', 'password' => 'Admin12345!'])
            ->assertRedirect('/admin/giris/dogrula');

        $this->assertNull(session('admin_id'));
        $this->assertNotNull(session('admin_2fa_pending_id'));

        $this->admin->refresh();
        $this->assertNotNull($this->admin->two_factor_code);
        $this->assertNotNull($this->admin->two_factor_expires_at);
    }

    public function test_admin_can_complete_login_with_correct_2fa_code(): void
    {
        $this->markTestSkipped('2FA kullanici talebiyle gecici olarak devre disi (bkz. Admin\\AuthController::login() 30 Temmuz 2026 yorumu).');

        $this->post('/admin/giris', ['email' => 'admin@test.local', 'password' => 'Admin12345!']);
        $this->admin->refresh();

        // Kod hash'lenerek saklandigi icin dogrudan DB'den okunamaz;
        // sendLoginCode() private oldugundan Reflection ile gercek kodu
        // yakalamak yerine, bilinen bir kodu manuel set edip test ediyoruz.
        $this->admin->update(['two_factor_code' => Hash::make('123456'), 'two_factor_expires_at' => now()->addMinutes(10)]);

        $this->post('/admin/giris/dogrula', ['code' => '123456'])
            ->assertRedirect('/admin');

        $this->assertSame($this->admin->id, session('admin_id'));
        $this->assertNull(session('admin_2fa_pending_id'));

        $this->admin->refresh();
        $this->assertNull($this->admin->two_factor_code);
    }

    public function test_admin_2fa_rejects_wrong_code(): void
    {
        $this->markTestSkipped('2FA kullanici talebiyle gecici olarak devre disi (bkz. Admin\\AuthController::login() 30 Temmuz 2026 yorumu).');

        $this->post('/admin/giris', ['email' => 'admin@test.local', 'password' => 'Admin12345!']);
        $this->admin->update(['two_factor_code' => Hash::make('123456'), 'two_factor_expires_at' => now()->addMinutes(10)]);

        $this->post('/admin/giris/dogrula', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertNull(session('admin_id'));
    }

    public function test_admin_2fa_rejects_expired_code(): void
    {
        $this->markTestSkipped('2FA kullanici talebiyle gecici olarak devre disi (bkz. Admin\\AuthController::login() 30 Temmuz 2026 yorumu).');

        $this->post('/admin/giris', ['email' => 'admin@test.local', 'password' => 'Admin12345!']);
        $this->admin->update(['two_factor_code' => Hash::make('123456'), 'two_factor_expires_at' => now()->subMinute()]);

        $this->post('/admin/giris/dogrula', ['code' => '123456'])
            ->assertSessionHasErrors('code');

        $this->assertNull(session('admin_id'));
    }

    public function test_family_account_is_global_and_dashboard_shows_requests_from_every_brand(): void
    {
        // 1 Eylul 2026: bu test eskiden panelin BILEREK marka-bazli
        // filtrelendigini dogruluyordu - kullanicinin sordugu gercek soru
        // uzerine bunun bir hata oldugu ortaya cikti (bkz.
        // Family\DashboardController ayni tarihli yorum). Aile TEK hesapla
        // 3 markadan da talep olusturabilir; panel artik HANGI markadan
        // acilirsa acilsin TUM talepleri birlikte gosterir.
        OfferRequest::create($this->offerData('bakimevibul', $this->elderlyCategory, 'Bul Talep'));
        OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Ara Talep'));

        $this->withSession(['family_user_id' => $this->family->id, 'family_user_name' => $this->family->name])
            ->get('/site/bakimevibul/aile/panel')
            ->assertOk()
            ->assertSee('Aile Paneli')
            ->assertSee('Toplam Talep')
            ->assertSee('Gelen Teklif')
            ->assertSee('Yasli Bakim Evi')
            ->assertSee('Ara Talep');

        $this->withSession(['family_user_id' => $this->family->id, 'family_user_name' => $this->family->name])
            ->get('/site/bakimeviara/aile/panel')
            ->assertOk()
            ->assertSee('Aile Paneli')
            ->assertSee('Ozel Egitim Merkezi')
            ->assertSee('Bul Talep');
    }

    public function test_family_can_view_and_update_profile_page(): void
    {
        // 12 Temmuz 2026'da panel denetiminde bulundu: aile hesabinin kendi
        // bilgilerini (ad/telefon/sifre) duzenleyebilecegi hicbir sayfa yoktu.
        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevibul/aile/profil')
            ->assertOk()
            ->assertSee('Hesap Bilgilerim')
            ->assertSee($this->family->email);

        $this->withSession(['family_user_id' => $this->family->id])
            ->put('/site/bakimevibul/aile/profil', [
                'name' => 'Guncellenmis Isim',
                'phone' => '05559998877',
            ])
            ->assertRedirect();

        $this->family->refresh();
        $this->assertSame('Guncellenmis Isim', $this->family->name);
        $this->assertSame('05559998877', $this->family->phone);
    }

    public function test_family_can_change_password_via_profile_page(): void
    {
        $this->withSession(['family_user_id' => $this->family->id])
            ->put('/site/bakimevibul/aile/profil', [
                'name' => $this->family->name,
                'phone' => $this->family->phone,
                'password' => 'YeniSifre123!',
                'password_confirmation' => 'YeniSifre123!',
            ])
            ->assertRedirect();

        $this->family->refresh();
        $this->assertTrue(Hash::check('YeniSifre123!', $this->family->password));
    }

    public function test_logout_is_reachable_from_a_non_panel_page_while_logged_in(): void
    {
        // 12 Temmuz 2026'da panel denetiminde bulundu: "Cikis Yap" sadece
        // dashboard sayfasinin icindeydi - baska bir sayfaya gecen bir
        // kullanicinin cikis yapmanin yolu yoktu.
        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevibul/kurumlar')
            ->assertOk()
            ->assertSee('Çıkış Yap', false);
    }

    public function test_facility_dashboard_links_to_notifications_and_password_change(): void
    {
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/panel')
            ->assertOk()
            ->assertSee('/site/bakimeviara/kurum-panel/bildirimler', false)
            ->assertSee('/site/bakimeviara/kurum-panel/sifre-degistir', false);
    }

    public function test_facility_panel_shows_all_missing_fields_without_truncation(): void
    {
        // 31 Agustos 2026: kullanicinin talebi - "butun eksik alanlari
        // gostermelisin butun kurum panellerinde". Eskiden profil sayfasi
        // ilk 6, dashboard ilk 3 eksik alani gosterip gerisini "ve N eksik
        // daha" diye kirpiyordu. Kasitli olarak COK eksik birakilmis bir
        // kurumla (7'den fazla eksik alan) hicbirinin kirpilmadigini dogrular.
        $minimalFacility = Facility::create([
            'name' => 'Minimal Rehab Kurum', 'slug' => 'minimal-rehab-kurum',
            'city_id' => $this->city->id, 'facility_category_id' => $this->rehabCategory->id,
            'is_published' => true, 'is_claimed' => false, 'balance' => 0,
        ]);
        $minimalUser = FacilityUser::create([
            'facility_id' => $minimalFacility->id, 'name' => 'Minimal Yetkili',
            'email' => 'minimal-yetkili@test.local', 'phone' => '05550001122',
            'password' => Hash::make('Kurum12345!'), 'must_change_password' => false,
            'status' => 'active', 'email_verified_at' => now(),
        ]);

        $expectedMissing = ['Ilce bilgisi', 'Acik adres', 'Telefon', 'Detayli aciklama', 'Kapasite', 'Fiyat araligi', 'Hizmet/ozellik secimi', 'Galeri gorselleri', 'Yetkili dogrulamasi'];
        $this->assertGreaterThan(6, count($expectedMissing), 'Bu test icin en az 7 eksik alan gerekiyor.');

        $dashboard = $this->withSession(['facility_user_id' => $minimalUser->id])
            ->get('/site/bakimevleri/kurum-panel/panel')->assertOk()->getContent();
        $profile = $this->withSession(['facility_user_id' => $minimalUser->id])
            ->get('/site/bakimevleri/kurum-panel/profil')->assertOk()->getContent();

        foreach ($expectedMissing as $label) {
            $this->assertStringContainsString($label, $dashboard, "\"{$label}\" dashboard'da gorunmuyor (kirpilmis olabilir).");
            $this->assertStringContainsString($label, $profile, "\"{$label}\" profil sayfasinda gorunmuyor (kirpilmis olabilir).");
        }
        $this->assertStringNotContainsString('eksik daha', $dashboard);
    }

    public function test_each_site_accepts_all_three_main_service_sections(): void
    {
        $this->get('/site/bakimevibul/?bolum=yasli-bakim')
            ->assertOk()
            ->assertSeeText('Yaşlı Bakım')
            ->assertSeeText('Çocuk')
            ->assertSeeText('Rehabilitasyon');

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevibul/teklif-talebi', [
                'city_id' => $this->city->id,
                'facility_category_id' => $this->childCategory->id,
                'full_name' => 'Cocuk Kapsam',
                'phone' => '05550000000',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('offer_requests', [
            'brand' => 'bakimevibul',
            'facility_category_id' => $this->childCategory->id,
        ]);
    }

    public function test_offer_quote_accept_and_messages_end_to_end(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Cocuk Talep'));

        $this->withSession(['facility_user_id' => $this->facilityUser->id, 'facility_user_name' => $this->facilityUser->name])
            ->post('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/teklif-ver', [
                'price' => 12000,
                'price_period' => 'monthly',
                'message' => 'Uygunuz.',
            ])
            ->assertRedirect();

        $quote = Quote::where('offer_request_id', $request->id)->firstOrFail();
        $this->assertSame($this->childFacility->id, $quote->facility_id);

        $this->withSession(['family_user_id' => $this->family->id, 'family_user_name' => $this->family->name])
            ->post('/site/bakimeviara/aile/teklif/'.$quote->id.'/kabul-et')
            ->assertRedirect();

        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertSame($quote->id, $request->fresh()->accepted_quote_id);

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimeviara/aile/talep/'.$request->id.'/mesajlar', ['body' => 'Merhaba'])
            ->assertRedirect();

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/mesajlar', ['body' => 'Merhaba, sizi arayalim.'])
            ->assertRedirect();

        $this->assertSame(2, Message::where('offer_request_id', $request->id)->count());
    }

    public function test_facility_cannot_quote_request_from_another_brand(): void
    {
        $request = OfferRequest::create($this->offerData('bakimevleri', $this->rehabCategory, 'Rehab Talep'));

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimevleri/kurum-panel/talep/'.$request->id.'/teklif-ver', [
                'price' => 9000,
                'price_period' => 'monthly',
            ])
            ->assertForbidden();
    }

    public function test_panels_are_hidden_and_require_valid_registered_users(): void
    {
        $this->get('/site/bakimevleri/')
            ->assertOk()
            ->assertSee('Aile Girişi')
            ->assertSee('Kurum Girişi')
            ->assertDontSee('Aile Panelim')
            ->assertDontSee('Kurum Panelim');

        $this->get('/site/bakimevleri/aile/panel')
            ->assertRedirect('/site/bakimevleri/aile/giris');

        $this->get('/site/bakimevleri/kurum-panel/panel')
            ->assertRedirect('/site/bakimevleri/kurum-panel/giris');

        $this->withSession(['family_user_id' => 999999, 'family_user_name' => 'Silinmis Aile'])
            ->get('/site/bakimevleri/aile/panel')
            ->assertRedirect('/site/bakimevleri/aile/giris');

        $inactive = FacilityUser::create([
            'facility_id' => $this->elderlyFacility->id,
            'name' => 'Pasif Kurum',
            'email' => 'pasif@test.local',
            'phone' => '05553333333',
            'password' => Hash::make('Kurum12345!'),
            'must_change_password' => false,
            'status' => 'pending',
        ]);

        $this->withSession(['facility_user_id' => $inactive->id, 'facility_user_name' => $inactive->name])
            ->get('/site/bakimevleri/kurum-panel/panel')
            ->assertRedirect('/site/bakimevleri/kurum-panel/giris');
    }

    public function test_engagement_pages_open_and_facility_actions_are_visible(): void
    {
        $this->get('/site/bakimevibul/karar-sihirbazi?bolum=yasli-bakim')
            ->assertOk()
            ->assertSee('name="city"', false)
            ->assertSee('/site/bakimevibul/kurumlar', false);

        $this->get('/site/bakimeviara/karar-sihirbazi?bolum=cocuk')
            ->assertOk()
            ->assertSee('name="service"', false);

        $this->get('/site/bakimevleri/karsilastir')
            ->assertOk()
            ->assertSee('board-empty', false);

        // Favoriler sayfasi artik sadece giris yapmis ailelere acik.
        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevleri/favoriler')
            ->assertOk()
            ->assertSee('board-favorites', false);

        $this->get('/site/bakimevleri/kurumlar?bolum=rehabilitasyon')
            ->assertOk()
            ->assertSee('js-engagement-toggle', false)
            ->assertSee('data-mode="compare"', false)
            ->assertSee('data-mode="favorites"', false);
    }

    public function test_location_guide_and_map_panel_open(): void
    {
        $this->get('/site/bakimeviara/rehber/rehabilitasyon/istanbul')
            ->assertOk()
            ->assertSee('İl / ilçe rehberi')
            ->assertSee('Rehabilitasyon');

        $this->get('/site/bakimevleri/kurumlar?bolum=rehabilitasyon&city=istanbul')
            ->assertOk()
            ->assertSee('Konum görünümü')
            ->assertSee('istanbul', false);

        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)
            ->assertOk()
            ->assertSee('Detaylı kontrol listesi');   // 2 Aralık 2026: "sorulacak aksiyonlar" kutusu kaldırıldı (kullanıcı onayı)
    }

    public function test_reviews_and_visit_requests_can_be_created_and_managed(): void
    {
        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/ziyaret-talebi', [
            'full_name' => 'Ziyaret Talep',
            'phone' => '05555555555',
            'email' => 'ziyaret@test.local',
            'preferred_day' => 'Hafta içi',
            'preferred_time' => 'Sabah',
            'message' => 'Kurum ziyareti istiyoruz.',
        ])->assertRedirect();

        $visit = VisitRequest::firstOrFail();
        $this->assertSame('new', $visit->status);

        OfferRequest::create(array_merge(
            $this->offerData('bakimevleri', $this->rehabCategory, 'Rehab icin bilgi'),
            ['facility_id' => $this->rehabFacilityClaimed->id]
        ));

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/yorum', [
                'rating' => 5,
                'body' => 'Kurumla gorustuk, bilgi aldik.',
            ])->assertRedirect();

        $review = FacilityReview::firstOrFail();
        $this->assertSame('pending', $review->status);
        $this->assertSame($this->family->id, $review->family_user_id);
        $this->assertSame($this->family->name, $review->reviewer_name);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/yorumlar')
            ->assertOk()
            ->assertSee('Yorumlar');

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/yorumlar/'.$review->id, ['status' => 'approved'])
            ->assertRedirect();

        $this->assertSame('approved', $review->fresh()->status);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/ziyaret-talepleri')
            ->assertOk()
            ->assertSee('Ziyaret Talepleri');

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/ziyaret-talepleri/'.$visit->id, ['status' => 'contacted'])
            ->assertRedirect();

        $this->assertSame('contacted', $visit->fresh()->status);

        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug)
            ->assertOk()
            ->assertDontSee('Veri kalite skoru')   // 2 Aralık 2026: iç skor ailelere gösterilmez (kullanıcı onayı)
            ->assertSee('Sitemizdeki Aile Yorumları')
            ->assertSee('Ziyaret / randevu talebi');
    }

    public function test_unclaimed_facility_blocks_offer_visit_question_and_review_requests(): void
    {
        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/ziyaret-talebi', [
            'full_name' => 'Ziyaret Talep',
            'phone' => '05555555555',
        ])->assertNotFound();

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/kontenjan-sor', [
            'full_name' => 'Soran',
            'phone' => '05555555556',
        ])->assertNotFound();

        // 17 Aralık 2026: misafir soru gönderebilir ama ad soyad + telefon zorunlu; eksikse kaydedilmez ('soru' hata bölmesi).
        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/soru-sor', [
            'question' => 'Boş yer var mı?',
        ])->assertSessionHasErrorsIn('soru', ['full_name']);
        $this->assertSame(0, \App\Models\FacilityQuestion::where('facility_id', $this->rehabFacility->id)->count());

        $this->post('/site/bakimevleri/teklif-talebi', [
            'facility_id' => $this->rehabFacility->id,
            'full_name' => 'Talep Eden',
            'phone' => '05555555557',
        ])->assertNotFound();

        // 15 Aralık 2026 (kullanıcı kararı): ön kayıtlı kuruma yorum artık açık, ama e-postası doğrulanmamış hesap yazamaz.
        $this->family->update(['email_verified_at' => null]);
        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/yorum', [
                'rating' => 5,
                'body' => 'Yorum.',
            ])->assertSessionHasErrors('review');

        $this->assertSame(0, VisitRequest::count());
        $this->assertSame(0, FacilityReview::count());
        $this->assertSame(0, OfferRequest::count());

        // 13 Agustos 2026: "data-mode=compare" genel metnini tum sayfada aramak
        // yanlisti - ayni kategoride bulunan sahiplenilmis "Rehab Kurum Onayli"
        // (bkz. rehabFacilityClaimed) "Benzer Kurumlar" bolumunde MESRU sekilde
        // kendi Karsilastir butonuyla goruntuleniyor. Asil kontrol edilmesi
        // gereken, SADECE rehabFacility'nin KENDI butonunun gizli olmasi.
        // 20 Eylul 2026'dan itibaren (bkz. facilities/show.blade.php ayni
        // tarihli yorum) "Bu kurum henüz sahiplenilmedi" basligi kaldirildi,
        // sahiplenilmemis/anlasmasiz kurumda artik SADECE "Bilgi ve Fiyat
        // Talep Et" formu (FacilityInterestLeadController) gorunur.
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)
            ->assertOk()
            ->assertDontSee('data-mode="compare" data-id="'.$this->rehabFacility->id.'"', false)
            ->assertDontSee('Ücret / Teklif Bilgisi Al')
            ->assertSee('Bilgi ve Fiyat Talep Et');
    }

    // 22 Aralık 2026 (kullanıcı kararı): giriş yapmış ailenin ilgi talebi hesabına bağlanır, formu dolu gelir ve panelinde görünür;
    // misafir talebi kimseye bağlanmaz.
    public function test_logged_in_family_interest_lead_is_linked_and_listed_in_panel(): void
    {
        $f = $this->rehabFacility;
        $sayfa = '/site/bakimevleri/kurumlar/'.$f->slug;
        $this->withSession(['family_user_id' => $this->family->id])->get($sayfa)->assertOk()
            ->assertSee('value="Demo Aile"', false)->assertSee('value="05550000000"', false);
        $this->flushSession();
        $this->get($sayfa)->assertOk()->assertDontSee('value="Demo Aile"', false)->assertSee('talebiniz öncelikli işlensin', false);

        $this->withSession(['family_user_id' => $this->family->id])->from($sayfa)
            ->post('/site/bakimevleri/kurum-ilgi-talebi', ['facility_id' => $f->id, 'full_name' => 'Demo Aile', 'phone' => '0555 000 00 00', 'benzer_kurumlar' => '0'])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'öncelikli işleme alındı'));
        $lead = \App\Models\FacilityInterestLead::where('full_name', 'Demo Aile')->firstOrFail();
        $this->assertSame($this->family->id, $lead->family_user_id);

        $this->flushSession();
        $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', ['facility_id' => $f->id, 'full_name' => 'Misafir Veli', 'phone' => '0555 999 88 77', 'benzer_kurumlar' => '0'])
            ->assertRedirect();
        $this->assertNull(\App\Models\FacilityInterestLead::where('full_name', 'Misafir Veli')->firstOrFail()->family_user_id);

        $this->withSession(['family_user_id' => $this->family->id])->get('/site/bakimevibul/aile/panel')->assertOk()
            ->assertSee('Bilgi ve Fiyat Taleplerim')->assertSee($f->name)->assertDontSee('Henüz teklif talebiniz yok');

        // Admin listesinde aile üyesinin işlem bekleyen talebi rozetli ve misafir talebinden önce (daha yeni olsa bile) görünür.
        $html = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')->assertOk()->assertSee('⭐ Aile üyesi', false)->getContent();
        $this->assertLessThan(strpos($html, 'Misafir Veli'), strpos($html, 'Demo Aile'));
    }

    // 22 Aralık 2026 (kullanıcı kararı): giriş yapmış ailenin bilgileri sahipli kurumdaki teklif/ziyaret formlarında dolu gelir
    // ("Kontenjan Sor" bölümü 30 Eylül 2026'dan beri kapalı).
    public function test_logged_in_family_info_prefills_offer_visit_and_availability_forms(): void
    {
        $sayfa = '/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug;
        $html = $this->withSession(['family_user_id' => $this->family->id])->get($sayfa)->assertOk()->getContent();
        foreach (['offer-full-name', 'visit-full-name'] as $id) {
            $this->assertMatchesRegularExpression('/id="'.$id.'"[^>]*value="Demo Aile"/', $html, $id);
        }
        foreach (['offer-phone', 'visit-phone'] as $id) {
            $this->assertMatchesRegularExpression('/id="'.$id.'"[^>]*value="05550000000"/', $html, $id);
        }
        $this->flushSession();
        $this->get($sayfa)->assertOk()->assertDontSee('value="Demo Aile"', false);
    }

    // 28 Ekim 2026: bir veli ilgi formunu 37 kez gönderdi - aynı oturumda aynı kuruma tek talep,
    // kişiye "talebiniz alındı" kutusu, bildirim yanıttan sonra ve yalnızca bir kez.
    public function test_interest_lead_is_created_once_per_session_and_shows_sent_box(): void
    {
        $f = $this->rehabFacility;
        $sayfa = '/site/bakimevleri/kurumlar/'.$f->slug;
        $this->get($sayfa)->assertOk()->assertSee('data-ilgi-formu', false)->assertSee('Gönderiliyor', false);
        $veri = ['facility_id' => $f->id, 'full_name' => 'Tekrar Veli', 'phone' => '0555 111 22 33'];
        $sayac = fn () => \App\Models\FacilityInterestLead::where('full_name', 'Tekrar Veli')->count();
        $bildirim = fn () => \App\Models\PlatformNotification::where('type', 'facility_interest_lead')->count();

        $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', $veri)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, $sayac());
        $ilkBildirim = $bildirim();
        $this->assertGreaterThan(0, $ilkBildirim);

        foreach (range(1, 3) as $i) {
            $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', $veri)->assertRedirect()->assertSessionHas('success');
        }
        $this->assertSame(1, $sayac());
        $this->assertSame($ilkBildirim, $bildirim());
        $this->get($sayfa)->assertOk()->assertSee('Talebiniz alındı', false)->assertDontSee('data-ilgi-formu', false);

        // Oturum değişse bile aynı telefonla 24 saat içinde aynı kuruma ikinci kayıt açılmaz.
        $this->flushSession();
        $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', ['phone' => '05551112233'] + $veri)->assertRedirect();
        $this->assertSame(1, $sayac());
        // Farklı kişi normal şekilde gönderebilir.
        $this->flushSession();
        $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', ['full_name' => 'Baska Veli', 'phone' => '05009998877'] + $veri)->assertRedirect();
        $this->assertTrue(\App\Models\FacilityInterestLead::where('full_name', 'Baska Veli')->exists());
    }

    public function test_broker_managed_unclaimed_facility_accepts_offer_visit_and_question_requests(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - anlasmali
        // (is_broker_managed) ama henuz sahiplenilmemis bir kurumda sayfa
        // hala "Bu kurum henüz sahiplenilmedi" diyordu ve "Ücret Bilgisi
        // İste"/"Ziyaret Talebi"/"Kontenjan Sor"/"Soru Sor" formlari HIC
        // gorunmuyordu - aile platform uzerinden yapilandirilmis hicbir
        // talep gonderemiyordu. Facility::scopeAcceptsFamilyRequests()
        // (is_claimed VEYA is_broker_managed) hem sayfa gorunumunu hem
        // sunucu tarafi kabulu duzeltti.
        $this->rehabFacility->update(['is_broker_managed' => true]);

        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)
            ->assertOk()
            ->assertDontSee('Bu kurum henüz sahiplenilmedi')
            ->assertSee('Ücret / Teklif Bilgisi Al');

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/ziyaret-talebi', [
            'full_name' => 'Ziyaret Talep',
            'phone' => '05555555555',
        ])->assertRedirect();
        $this->assertSame(1, VisitRequest::where('type', 'ziyaret')->count());

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/kontenjan-sor', [
            'full_name' => 'Soran',
            'phone' => '05555555556',
        ])->assertRedirect();
        $this->assertSame(1, VisitRequest::where('type', 'kontenjan')->count());

        $this->withSession(['family_user_id' => $this->family->id])->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/soru-sor', [
            'question' => 'Boş yer var mı?',
        ])->assertRedirect();
        $this->assertSame(1, \App\Models\FacilityQuestion::where('facility_id', $this->rehabFacility->id)->count());

        $this->post('/site/bakimevleri/teklif-talebi', [
            'facility_id' => $this->rehabFacility->id,
            'full_name' => 'Talep Eden',
            'phone' => '05555555557',
        ])->assertRedirect();

        $adminNotifCount = \App\Models\PlatformNotification::where('notifiable_type', \App\Models\Admin::class)
            ->whereIn('type', ['broker_visit_request', 'broker_new_question'])->count();
        $this->assertSame(3, $adminNotifCount);
    }

    public function test_review_requires_login_and_prior_offer_request_even_for_claimed_facility(): void
    {
        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/yorum', [
            'rating' => 5,
            'body' => 'Giris yapmadan yorum.',
        ])->assertSessionHasErrors('review');

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/yorum', [
                'rating' => 5,
                'body' => 'Teklif talebi olmadan yorum.',
            ])->assertSessionHasErrors('review');

        $this->assertSame(0, FacilityReview::count());
    }

    // 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
    // yapilan spam/kotuye kullanim denetiminde bulundu - ayni aile hesabi
    // ayni kuruma sinirsiz sayida tekrar yorum birakabiliyordu (bkz.
    // Public\FacilityReviewController::store).
    // 17 Ekim 2026: denetim bulgusu - yeni aile yorumu admine bildirilmiyordu.
    public function test_new_facility_review_notifies_admins(): void
    {
        Mail::fake();
        OfferRequest::create(array_merge(
            $this->offerData('bakimevleri', $this->rehabCategory, 'Rehab icin bilgi'),
            ['facility_id' => $this->rehabFacilityClaimed->id]
        ));

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/yorum', [
                'rating' => 4,
                'body' => 'Guzel bir kurum.',
            ])->assertRedirect();

        $this->assertTrue(PlatformNotification::where('notifiable_type', Admin::class)
            ->where('notifiable_id', $this->admin->id)->where('type', 'review_submitted')->exists());
    }

    // 17 Ekim 2026: denetim bulgusu - abonelik bitince kuruma haber verilmiyordu.
    public function test_expiring_subscription_notifies_facility_once_at_three_days(): void
    {
        Mail::fake();
        $facility = $this->childFacility;
        $facility->update(['is_subscribed' => true, 'is_broker_managed' => false, 'subscription_paid_until' => now()->addDays(3)->toDateString()]);

        $this->artisan('subscriptions:notify-expiring')->assertSuccessful();
        $this->assertSame(1, PlatformNotification::where('notifiable_type', FacilityUser::class)
            ->where('notifiable_id', $this->facilityUser->id)->where('type', 'subscription_expiring')->count());

        // 2 gün kala tekrar gönderilmez.
        $facility->update(['subscription_paid_until' => now()->addDays(2)->toDateString()]);
        $this->artisan('subscriptions:notify-expiring')->assertSuccessful();
        $this->assertSame(1, PlatformNotification::where('type', 'subscription_expiring')->count());

        // Bittiğinin ertesi günü ikinci (son) bildirim.
        $facility->update(['subscription_paid_until' => now()->subDay()->toDateString()]);
        $this->artisan('subscriptions:notify-expiring')->assertSuccessful();
        $this->assertSame(1, PlatformNotification::where('notifiable_id', $this->facilityUser->id)->where('type', 'subscription_expired')->count());
    }

    public function test_facility_review_rejects_duplicate_submission_from_same_family(): void
    {
        OfferRequest::create(array_merge(
            $this->offerData('bakimevleri', $this->rehabCategory, 'Rehab icin bilgi'),
            ['facility_id' => $this->rehabFacilityClaimed->id]
        ));

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/yorum', [
                'rating' => 5,
                'body' => 'Ilk yorumum.',
            ])->assertRedirect();

        $this->assertSame(1, FacilityReview::count());

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/yorum', [
                'rating' => 1,
                'body' => 'Ikinci (tekrar) yorumum.',
            ])->assertSessionHasErrors('review');

        $this->assertSame(1, FacilityReview::count());
    }

    // 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
    // yapilan denetimde bulundu - hicbir herkese acik formda bot korumasi
    // yoktu. honeypot alani (bkz. partials/honeypot.blade.php) doldurulmus
    // gelirse form sessizce (bot icin gorunmez sekilde) reddedilir.
    public function test_contact_form_honeypot_blocks_bot_submission(): void
    {
        $this->post('/site/bakimevleri/iletisim', [
            'name' => 'Bot Basvurusu',
            'email' => 'bot@example.com',
            'message' => 'Otomatik doldurulmus form.',
            'website' => 'http://spam-site.example',
        ])->assertSessionHasErrors('website');

        $this->assertSame(0, \App\Models\ContactMessage::count());

        $this->post('/site/bakimevleri/iletisim', [
            'name' => 'Gercek Kullanici',
            'email' => 'gercek@example.com',
            'message' => 'Gercek bir mesaj.',
        ])->assertRedirect();

        $this->assertSame(1, \App\Models\ContactMessage::count());
    }

    // 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
    // yapilan bicimlendirme denetiminde bulundu - number_format() argumansiz
    // cagrildiginda PHP varsayilani (Ingilizce virgul/nokta) kullaniyordu,
    // 1000'i gecen "goruntulenme" sayaclarinda "1,234" gibi yanlis formatli
    // gorunuyordu (olmasi gereken "1.234"). facility-card.blade.php dahil
    // ~14 dosyada duzeltildi, bu test en cok kullanilan kart bilesenini korur.
    public function test_facility_card_shows_turkish_formatted_view_count(): void
    {
        $this->rehabFacilityClaimed->update(['views_count' => 1234]);

        $response = $this->get('/site/bakimevleri/kurumlar?bolum=rehabilitasyon');

        // 2 Aralık 2026 (kart sadeleştirme, kullanıcı onayı): görüntülenme sayıları karttan kaldırıldı (iki ayrı rakam
        // çelişkili görünüyordu); kurum sayfasındaki performans bölümünde duruyor.
        $response->assertOk()
            ->assertDontSee('kez görüntülendi')
            ->assertDontSee('1,234');
    }

    public function test_sitemap_and_profile_quality_surfaces_are_visible(): void
    {
        // Sitemap artik marka basina uretilir (Host header'a gore); her marka
        // sadece kendi gercek alan adiyla uretilmis URL'leri icermeli.
        // 12 Agustos 2026: kullanicinin talebi - 3 marka artik birbiriyle
        // cakismayan 3 ayri bolume sahip (kopya icerik riskini onlemek
        // icin), bu yuzden sitemap de SADECE markanin kendi bolumunu
        // icerir; bakimevleri artik yasli-bakim'in evi (rehabilitasyon
        // degil) - bkz. config/brands.php.
        $this->get('http://bakimevleri.com/sitemap.xml')
            ->assertOk()
            ->assertHeader('content-type', 'application/xml; charset=UTF-8')
            // 17 Ekim 2026: bakimevleri'nin varsayılan bölümü yasli-bakim'den
            // cocuk'a takas edildi (bkz. config/brands.php), test güncellendi.
            ->assertSee('bakimevleri.com/rehber/cocuk/istanbul', false)
            ->assertSee('bakimevleri.com/kurumlar/'.$this->childFacility->slug, false)
            ->assertDontSee('bakimevleri.com/rehber/rehabilitasyon/', false)
            ->assertDontSee('bakimevibul.com', false);

        // 2 Aralık 2026 (URL denetimi): "?bolum=" kopyaları haritada yok; kurum sayfası tarihi şablon değişikliğinden eski olamaz.
        $harita = $this->get('http://bakimevleri.com/sitemap.xml')->getContent();
        $this->assertStringNotContainsString('<loc>https://bakimevleri.com?bolum=cocuk</loc>', $harita);
        $this->assertStringNotContainsString('/kurumlar?bolum=cocuk</loc>', $harita);
        preg_match('#/kurumlar/'.preg_quote($this->childFacility->slug, '#').'</loc>\s*<lastmod>([^<]+)#', $harita, $m);
        $this->assertNotEmpty($m);
        $this->assertTrue(\Illuminate\Support\Carbon::parse($m[1])->gte(\Illuminate\Support\Carbon::parse('2026-12-02 12:00:00', 'Europe/Istanbul')));
        // Ana sayfanın "?bolum=<kendi bölümü>" sürümünün asıl adresi parametresiz ana sayfa
        $this->get('http://bakimevleri.com/?bolum=cocuk')->assertOk()->assertSee('<link rel="canonical" href="https://bakimevleri.com">', false);

        $this->get('http://bakimevleri.com/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: http://bakimevleri.com/sitemap.xml', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar')
            ->assertOk()
            // 17 Ekim 2026: liste karta çevrilince 'Profil Kalitesi' tablo başlığı kalktı, puan kartta gösteriliyor.
            ->assertSee('/100');

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/profil')
            ->assertOk()
            ->assertSee('Profil kalite puanı')
            ->assertSee('alan tamamlandı');

        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevibul/aile/panel')
            ->assertOk()
            ->assertSee('Karar Merkezi')
            ->assertSee('Karsilastirma')
            ->assertSee('Favori listeniz');
    }
    // 21 Ekim 2026: Doktorlar/Organizasyonlar arama kutusu her tuşta sayfayı
    // yeniliyordu; artık liste arka planda yenileniyor. Sayfa açılmalı,
    // arama doğru süzmeli ve tam sayfa yenileme (oninput submit) kalmamalı.
    public function test_admin_expert_and_organization_live_search(): void
    {
        \App\Models\Expert::create(['name' => 'Ayşe Aramaca', 'slug' => 'ayse-aramaca', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'is_published' => true]);
        \App\Models\Expert::create(['name' => 'Mehmet Gorunmez', 'slug' => 'mehmet-gorunmez', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'is_published' => true]);
        \App\Models\Organization::create(['name' => 'Neşe Organizasyon', 'slug' => 'nese-org', 'service_type' => 'Düğün', 'service_type_label' => 'Düğün', 'city_id' => $this->city->id, 'is_published' => true]);
        \App\Models\Organization::create(['name' => 'Baska Firma', 'slug' => 'baska-firma', 'service_type' => 'Düğün', 'service_type_label' => 'Düğün', 'city_id' => $this->city->id, 'is_published' => true]);

        $r = $this->withSession(['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name])
            ->get(route('admin.experts.index', ['q' => 'Aramaca']));
        $r->assertOk()->assertSee('Ayşe Aramaca')->assertDontSee('Mehmet Gorunmez')
          ->assertSee('data-live-results', false)->assertSee('data-live-search', false)
          ->assertDontSee('oninput="this.form.submit()"', false);

        $r = $this->withSession(['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name])
            ->get(route('admin.organizations.index', ['q' => 'Neşe']));
        $r->assertOk()->assertSee('Neşe Organizasyon')->assertDontSee('Baska Firma')
          ->assertSee('data-live-results', false)->assertSee('data-live-count', false)
          ->assertDontSee('oninput="this.form.submit()"', false);
    }

    // 28 Ekim 2026: aramalar büyük/küçük harften etkilenmemeli - Türkçe I/ı/İ/i dahil.
    public function test_searches_ignore_case_including_turkish_dotted_i(): void
    {
        $this->elderlyFacility->update(['name' => 'Işık Huzurevi']);
        \App\Models\Expert::create(['name' => 'İlkay Işıl', 'slug' => 'ilkay-isil', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'is_published' => true]);
        \App\Models\Expert::create(['name' => 'Mehmet Gorunmez', 'slug' => 'mehmet-gorunmez', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'is_published' => true]);
        $admin = ['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name];

        foreach (['IŞIK', 'ışık', 'Işık', 'işik'] as $q) {
            $this->withSession($admin)->get(route('admin.facilities.index', ['q' => $q]))->assertOk()
                ->assertSee('Işık Huzurevi')->assertDontSee('Cocuk Kurum');
            $this->assertSame(['Işık Huzurevi'], Facility::query()->whereTrLike('name', $q)->pluck('name')->all(), $q);
        }
        foreach (['İLKAY IŞIL', 'ilkay ışıl', 'ILKAY', 'işıl'] as $q) {
            $this->withSession($admin)->get(route('admin.experts.index', ['q' => $q]))->assertOk()
                ->assertSee('İlkay Işıl')->assertDontSee('Mehmet Gorunmez');
        }
        $this->assertSame(0, Facility::query()->whereTrLike('name', 'yok böyle')->count());
    }

    public function test_admin_can_create_update_and_delete_facility(): void
    {
        $payload = [
            'name' => 'Yeni Kurum',
            'city_id' => $this->city->id,
            'facility_category_id' => $this->elderlyCategory->id,
            'district' => 'Merkez',
            'address' => 'Adres',
            'phone' => '02120000000',
            'description' => 'Aciklama',
            'capacity' => 20,
            'price_min' => 1000,
            'price_max' => 2000,
            'services_raw' => 'bakim, doktor',
            'is_published' => '1',
        ];

        $this->withSession(['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name])
            ->post('/admin/kurumlar', $payload)
            ->assertRedirect();

        $facility = Facility::where('name', 'Yeni Kurum')->firstOrFail();

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$facility->id, array_merge($payload, ['name' => 'Yeni Kurum Guncel']))
            ->assertRedirect();

        $this->assertDatabaseHas('facilities', ['id' => $facility->id, 'name' => 'Yeni Kurum Guncel']);

        Storage::fake('public');
        Storage::disk('public')->put('facilities/yeni-kurum.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='));
        FacilityImage::create(['facility_id' => $facility->id, 'path' => 'facilities/yeni-kurum.png', 'sort_order' => 0]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kurumlar/'.$facility->id)
            ->assertRedirect();

        $this->assertSoftDeleted('facilities', ['id' => $facility->id]);
        $archivedFiles = Storage::disk('public')->allFiles('silinenler');
        $this->assertNotEmpty(preg_grep('/kurum\.json$/', $archivedFiles));
        $this->assertNotEmpty(preg_grep('/gorseller\/yeni-kurum\.png$/', $archivedFiles));
    }

    public function test_import_image_pool_attaches_section_gallery_images(): void
    {
        Storage::fake('public');

        $pool = storage_path('framework/testing/import-images/orn.cocuk');
        if (! is_dir($pool)) {
            mkdir($pool, 0777, true);
        }
        file_put_contents($pool.'/cocuk-demo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='));

        config(['platform.import_image_pool_path' => dirname($pool), 'platform.import_image_count' => 1]);

        $attached = app(FacilityImportImageService::class)->attachRandomImages($this->childFacility, $this->childCategory);

        $this->assertSame(1, $attached);
        $image = $this->childFacility->images()->firstOrFail();
        $this->assertStringStartsWith('facilities/demo/'.$this->childCategory->id.'/', $image->path);
        Storage::disk('public')->assertExists($image->path);
    }

    public function test_import_image_pool_finds_images_nested_in_subfolders(): void
    {
        // Gercek gorsel havuzu klasorleri (orn. "kurum gorselleri/bakimevi/1/…")
        // dosyalari bir alt klasore dagitiyor; havuz taramasi sadece ust
        // seviyeye bakarsa hicbir gorsel bulunamaz. Bu, tam da o duruma
        // dair bir regresyon testi.
        Storage::fake('public');

        $pool = storage_path('framework/testing/nested-images/orn.yasli-bakim/alt-klasor');
        if (! is_dir($pool)) {
            mkdir($pool, 0777, true);
        }
        file_put_contents($pool.'/nested-demo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='));

        config(['platform.import_image_pool_path' => dirname(dirname($pool)), 'platform.import_image_count' => 1]);

        $attached = app(FacilityImportImageService::class)->attachRandomImages($this->elderlyFacility, $this->elderlyCategory);

        $this->assertSame(1, $attached);
    }




    public function test_admin_reviews_autofills_and_approves_extracted_rows(): void
    {
        Storage::fake('public');

        $pool = storage_path('framework/testing/approval-images/orn.rehabilitasyon');
        if (! is_dir($pool)) {
            mkdir($pool, 0777, true);
        }
        for ($i = 1; $i <= 5; $i++) {
            file_put_contents($pool.'/rehab-'.$i.'.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='));
        }
        config(['platform.import_image_pool_path' => dirname($pool), 'platform.import_image_count' => 5]);

        $batch = DataImportBatch::create([
            'source' => 'google_maps_veri_cekici_auto',
            'admin_id' => $this->admin->id,
            'city_id' => $this->city->id,
            'facility_category_id' => $this->rehabCategory->id,
            'file_name' => 'otomatik: fizik tedavi test',
            'total_rows' => 1,
            'status' => 'pending_review',
        ]);

        $row = DataImportRow::create([
            'data_import_batch_id' => $batch->id,
            'row_number' => 1,
            'status' => 'pending_review',
            'name' => 'Veri Cekici Rehab Merkezi',
            'phone' => '02240000001',
            'payload' => [
                'name' => 'Veri Cekici Rehab Merkezi',
                'category' => 'Fizik Tedavi',
                'address' => 'Test adres',
                'district' => 'Merkez',
                'phone' => '02240000001',
                'email' => 'rehab@test.local',
                'rating' => '4,7',
            ],
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/veri-cekici/satir/'.$row->id.'/otomatik-doldur')
            ->assertRedirect();

        $this->assertSame('enriched', $row->fresh()->status);
        $this->assertNotEmpty($row->fresh()->payload['description'] ?? null);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/veri-cekici/satir/'.$row->id.'/onayla', ['is_published' => 1])
            ->assertRedirect();

        $facility = Facility::where('name', 'Veri Cekici Rehab Merkezi')->firstOrFail();
        $this->assertFalse($facility->is_claimed);
        $this->assertSame('google_maps_veri_cekici', $facility->source);
        $this->assertSame(5, $facility->images()->count());
        $this->assertDatabaseHas('rehab_facility_details', ['facility_id' => $facility->id]);

        $this->get('/site/bakimevleri/kurumlar?bolum=rehabilitasyon&pre_registered=1')
            ->assertOk()
            ->assertSee('Veri Cekici Rehab Merkezi')
            ->assertDontSee('Sahiplen'); // 29 Aralık 2026: kuruma görünen metinde sahiplen yok

        // 12 Agustos 2026: kullanicinin talebi - 3 marka artik birbiriyle
        // cakismayan 3 ayri varsayilan bolume sahip (bkz. config/brands.php);
        // bakimevleri'nin varsayilani rehabilitasyon'dan yasli-bakim'a
        // tasindi, bu yuzden burada da bolum acikca belirtiliyor.
        // 22 Eylul 2026: kullanicinin talebi - "Ön Kayıtlı Kurumlar" basligi
        // (sr-only dahil) kaldirildi, bolum artik notr "Kurumlar" basligini kullanir.
        $this->get('/site/bakimevleri?bolum=rehabilitasyon')
            ->assertOk()
            ->assertSee('Kurumlar')
            ->assertSee('Veri Cekici Rehab Merkezi');
    }

    public function test_onay_silinmis_kurumun_adresini_tekrar_kullanmaz(): void
    {
        // 26 Aralık 2026: çöpteki kurumun adresi doluyken aktarım "Duplicate entry" hatası veriyordu.
        $silinen = $this->facility('Altin Cocuk Anaokulu', $this->rehabCategory, false);
        $this->assertSame('altin-cocuk-anaokulu', $silinen->slug);
        $silinen->delete();

        $batch = DataImportBatch::create([
            'source' => 'google_maps_veri_cekici_auto', 'admin_id' => $this->admin->id, 'city_id' => $this->city->id,
            'facility_category_id' => $this->rehabCategory->id, 'file_name' => 'otomatik: cop adres testi',
            'total_rows' => 1, 'status' => 'pending_review',
        ]);
        $row = DataImportRow::create([
            'data_import_batch_id' => $batch->id, 'row_number' => 1, 'status' => 'pending_review',
            'name' => 'Altin Cocuk Anaokulu', 'phone' => '02240000777',
            'payload' => ['name' => 'Altin Cocuk Anaokulu', 'address' => 'Yeni adres', 'district' => 'Merkez', 'phone' => '02240000777'],
        ]);

        $yeni = app(\App\Services\DataImportRowApprovalService::class)->approve($row);
        $this->assertSame('altin-cocuk-anaokulu-1', $yeni->slug);
    }

    public function test_admin_can_edit_extracted_row_before_approval(): void
    {
        $batch = DataImportBatch::create([
            'source' => 'google_maps_veri_cekici_auto',
            'admin_id' => $this->admin->id,
            'city_id' => $this->city->id,
            'facility_category_id' => $this->rehabCategory->id,
            'file_name' => 'otomatik: duzenleme testi',
            'total_rows' => 1,
            'status' => 'pending_review',
        ]);

        $row = DataImportRow::create([
            'data_import_batch_id' => $batch->id,
            'row_number' => 1,
            'status' => 'pending_review',
            'name' => 'Eski Isim Merkezi',
            'phone' => '02240000002',
            'payload' => [
                'name' => 'Eski Isim Merkezi',
                'address' => 'Eski adres',
                'district' => 'Merkez',
                'phone' => '02240000002',
            ],
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/veri-cekici/satir/'.$row->id)
            ->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee('name="price_min"', false)
            ->assertSee('name="price_max"', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/veri-cekici/satir/'.$row->id, [
                'name' => 'Duzeltilmis Isim Merkezi',
                'address' => 'Yeni adres 12',
                'district' => 'Merkez',
                'phone' => '02240000009',
                'email' => 'duzeltilmis@test.local',
                'price_min' => 5000,
                'price_max' => 9000,
                'rating' => '4,5',
                'description' => 'Admin tarafindan duzeltilen aciklama.',
            ])
            ->assertRedirect();

        $row->refresh();
        $this->assertSame('Duzeltilmis Isim Merkezi', $row->name);
        $this->assertSame('02240000009', $row->phone);
        $this->assertSame('pending_review', $row->status);
        $this->assertSame('Yeni adres 12', $row->payload['address']);
        $this->assertSame('9000', (string) $row->payload['price_max']);

        // price_min doluyken price_max daha kucukse reddedilmeli, diger alanlar da kaydedilmemeli.
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/veri-cekici/satir/'.$row->id, [
                'name' => 'Bu Kaydedilmemeli',
                'price_min' => 9000,
                'price_max' => 1000,
            ])
            ->assertSessionHasErrors('price_max');

        $this->assertSame('Duzeltilmis Isim Merkezi', $row->fresh()->name);
    }

    public function test_data_extractor_row_approval_rejects_near_duplicate_facility(): void
    {
        // Ayni telefon (farkli bicimde yazilmis) ve ayni isim (farkli
        // bosluk/buyuk-kucuk harfle) baska bir ilce/kategori aramasindan
        // tekrar gelirse onaylanmamali — "ayni kurumun birden fazla kaydi
        // asla olmamali" garantisi.
        $existing = $this->facility('Ata Huzurevi', $this->elderlyCategory, false);
        $existing->update(['phone' => '02121234567', 'district' => 'Kadikoy']);

        $batch = DataImportBatch::create([
            'source' => 'google_maps_veri_cekici_auto',
            'admin_id' => $this->admin->id,
            'city_id' => $this->city->id,
            'facility_category_id' => $this->elderlyCategory->id,
            'file_name' => 'otomatik: mukerrer test',
            'total_rows' => 1,
            'status' => 'pending_review',
        ]);

        // Ayni telefon, sadece format farkli (bosluk/tire), ayni isim farkli bosluklu.
        $duplicateRow = DataImportRow::create([
            'data_import_batch_id' => $batch->id,
            'row_number' => 1,
            'status' => 'pending_review',
            'name' => 'ATA  Huzurevi',
            'phone' => '0212 123 45 67',
            'payload' => [
                'name' => 'ATA  Huzurevi',
                'address' => 'Farkli arama sonucu adresi',
                'district' => 'Kadikoy',
                'phone' => '0212 123 45 67',
            ],
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/veri-cekici/satir/'.$duplicateRow->id.'/onayla', ['is_published' => 1])
            ->assertRedirect();

        // Reddedilmeli: ayni isimde/telefonda ikinci bir Facility olusmamali.
        $this->assertSame(1, Facility::where('phone', '02121234567')->count());
        $this->assertSame('skipped', $duplicateRow->fresh()->status);
    }

    // 18 Ekim 2026: mahalle önerileri artık ham sorguyla parça parça okunuyor
    // (canlıda 13.877 kurumda sayfa 500 veriyordu); sonuç aynı kalmalı.
    public function test_data_extractor_neighborhood_map_includes_trashed_and_parses_mahalle(): void
    {
        \Illuminate\Support\Facades\Cache::forget('vc:neighborhood_map:v1');
        $active = $this->facility('Mahalle Test Aktif', $this->rehabCategory, true);
        $active->update(['district' => 'Nilüfer', 'address' => 'Fethiye Mah. Ataturk Cad. No:1, Nilüfer']);
        $trashed = $this->facility('Mahalle Test Silinmis', $this->rehabCategory, true);
        $trashed->update(['district' => 'Nilüfer', 'address' => 'Görükle Mahallesi 5. Sok, Nilüfer']);
        $trashed->delete();

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/veri-cekici')->assertOk();

        $map = \Illuminate\Support\Facades\Cache::get('vc:neighborhood_map:v1');
        $this->assertContains('Fethiye', $map['Nilüfer']);
        $this->assertContains('Görükle', $map['Nilüfer']);
    }

    public function test_admin_data_extractor_page_is_available(): void
    {
        $this->withSession(['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name])
            ->get('/admin/veri-cekici')
            ->assertOk()
            ->assertSee('Veri Cekici')
            ->assertSee('Excel Import')
            ->assertSee('Canli API')
            ->assertSee('Devre disi');
    }


    public function test_room_type_prices_fill_room_types_detail_field_when_not_separately_entered(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - "Oda tipleri"
        // detay alani (ayri bir metin/secim alani) bos birakilmisken, hemen
        // altindaki "Oda Tipine Göre Fiyat Aralığı" tablosunda GERÇEK
        // fiyatlar girilmis olabiliyordu - aile icin celiskili gorunuyordu.
        // Admin ayrica metin GIRMEDIYSE, fiyati girilmis oda tiplerinin
        // isimlerinden otomatik bir ozet uretilmeli.
        $this->elderlyFacility->roomTypes()->create(['room_type' => 'tek_kisilik', 'price_min' => 70000, 'price_max' => 70000, 'sort_order' => 1]);
        $this->elderlyFacility->roomTypes()->create(['room_type' => 'paylasimli', 'price_min' => 40000, 'price_max' => 50000, 'sort_order' => 2]);

        $response = $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)->assertOk();
        $response->assertSee('Tek Kişilik Oda, Paylaşımlı Oda');
    }

    public function test_capacity_and_checked_features_fill_matching_detail_fields_when_not_separately_entered(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi devam eden gercek hata -
        // "Kapasite" (facility.capacity, sayfada AYRICA gosteriliyor) ve
        // "Hemşire/doktor desteği"/"Demans/Alzheimer bakımı" (yukaridaki
        // "Özellikleri" onay kutusu listesinde ZATEN isaretli olabilen
        // ozelliklerle ayni anlama geliyor) icin ayni celiski gecerliydi -
        // baska yerde ZATEN girilmis/isaretlenmisken, ayri detay metni hic
        // girilmediyse "Belirtilmedi" gosteriyordu.
        $this->elderlyFacility->update([
            'capacity' => 170,
            'services' => ['7/24 hemşire', 'Alzheimer bakımı'],
        ]);

        $response = $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)->assertOk();
        $html = $response->getContent();

        // "Özellikleri" onay kutusu izgarasinda bu metinler zaten HER ZAMAN
        // basiliyor (isaretli olsun olmasin), o yuzden assertSee tek basina
        // kanit degil - burada spesifik olarak "Yaşlı Bakım Detayları"
        // blogundaki her etiketten SONRAKI deger kismini kontrol ediyoruz.
        $this->assertDetailFieldValue($html, 'Kapasite', '170 kişi');
        $this->assertDetailFieldValue($html, 'Hemşire/doktor desteği', '7/24 hemşire');
        $this->assertDetailFieldValue($html, 'Demans/Alzheimer bakımı', 'Alzheimer bakımı');
    }

    private function assertDetailFieldValue(string $html, string $label, string $expectedValue): void
    {
        $labelPos = strpos($html, '>'.$label.'<');
        $this->assertNotFalse($labelPos, "'{$label}' etiketi sayfada bulunamadi.");
        $after = substr($html, $labelPos, 400);
        $this->assertStringNotContainsString('>Belirtilmedi<', substr($after, 0, strpos($after, '</div>', strlen($label)) ?: 400), "'{$label}' hala 'Belirtilmedi' gosteriyor.");
        $this->assertStringContainsString($expectedValue, $after, "'{$label}' beklenen degeri ('{$expectedValue}') gostermiyor.");
    }

    public function test_facility_profile_saves_filter_features_and_section_details(): void
    {
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->put('/site/bakimeviara/kurum-panel/profil', [
                'name' => $this->childFacility->name,
                'city_id' => $this->city->id,
                'district' => 'Kadikoy',
                'address' => 'Cocuk kurum adresi',
                'phone' => '02121112233',
                'description' => 'Cocuk bakimi ve ozel egitim alaninda detayli kurum aciklamasi.',
                'capacity' => 36,
                'price_min' => 10000,
                'price_max' => 18000,
                'services' => ['Yaş grubu', 'Oyun alanı', 'Rehberlik servisi'],
                'services_raw' => 'Drama atölyesi',
                'section_details' => [
                    'yas-araligi' => '3-6 yaş',
                    'sinif-mevcudu' => '12 öğrenci',
                    'egitim-programi' => 'Montessori destekli karma program',
                ],
            ])->assertRedirect();

        $facility = $this->childFacility->fresh();
        $this->assertContains('Yaş grubu', $facility->services);
        $this->assertContains('Drama atölyesi', $facility->services);

        $details = \App\Models\ChildFacilityDetail::where('facility_id', $facility->id)->firstOrFail()->details;
        $this->assertSame('3-6 yaş', $details['yas-araligi']);
        $this->assertSame('12 öğrenci', $details['sinif-mevcudu']);
        $this->assertSame('Montessori destekli karma program', $details['egitim-programi']);

        // 2 Aralık 2026 (kullanıcı onayı, 31 Ağustos kararının yerine): genel sayfada yalnız kurumda OLAN özellikler ve
        // doldurulmuş detay alanları görünür; "—" ve "Belirtilmedi" yok. Yaş biçimi tek tip ("3–6 yaş").
        $response = $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)->assertOk();
        $content = $response->getContent();
        foreach (['Yaş grubu', 'Drama atölyesi'] as $feature) {
            $this->assertStringContainsString($feature, $content, "\"{$feature}\" ozelligi sayfada gorunmuyor.");
        }
        foreach (['Yaş aralığı', 'Sınıf mevcudu', 'Eğitim programı', '3–6 yaş', '12 öğrenci', 'Montessori destekli karma program'] as $metin) {
            $this->assertStringContainsString($metin, $content, "\"{$metin}\" sayfada gorunmuyor.");
        }
        $this->assertStringNotContainsString('Belirtilmedi', $content);
    }

    public function test_facility_can_update_general_vacancy_status_and_it_shows_publicly(): void
    {
        // childFacility -> ozel-egitim brand_scope, gender-split DEGIL.
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->put('/site/bakimeviara/kurum-panel/profil/bos-yer', ['vacancy_general' => '1'])
            ->assertRedirect();

        $this->childFacility->refresh();
        $this->assertTrue($this->childFacility->vacancy_general);
        $this->assertNotNull($this->childFacility->vacancy_updated_at);
        $this->assertNull($this->childFacility->vacancy_male);

        $response = $this->get('/site/bakimeviara/kurumlar/'.$this->childFacility->slug)->assertOk();
        $response->assertSee('Boş Yer');
        $this->assertStringContainsString('text-green-700">Var</div>', $response->getContent());

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->put('/site/bakimeviara/kurum-panel/profil/bos-yer', ['vacancy_general' => '0'])
            ->assertRedirect();

        $response = $this->get('/site/bakimeviara/kurumlar/'.$this->childFacility->slug)->assertOk();
        $this->assertStringContainsString('text-red-600">Yok</div>', $response->getContent());
    }

    public function test_facility_can_update_gender_split_vacancy_status_and_it_shows_publicly(): void
    {
        // elderlyFacility -> yasli-bakim brand_scope, Bay/Bayan ayri gosterilmeli.
        $elderlyUser = FacilityUser::create([
            'facility_id' => $this->elderlyFacility->id,
            'name' => 'Yasli Kurum Yetkilisi',
            'email' => 'yasli-kurum@test.local',
            'phone' => '05552222222',
            'password' => Hash::make('Kurum12345!'),
            'must_change_password' => false,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->withSession(['facility_user_id' => $elderlyUser->id])
            ->put('/site/bakimevibul/kurum-panel/profil/bos-yer', [
                'vacancy_male' => '0',
                'vacancy_female' => '1',
            ])->assertRedirect();

        $this->elderlyFacility->refresh();
        $this->assertFalse($this->elderlyFacility->vacancy_male);
        $this->assertTrue($this->elderlyFacility->vacancy_female);
        $this->assertNull($this->elderlyFacility->vacancy_general);

        $this->get('/site/bakimevibul/kurumlar/'.$this->elderlyFacility->slug)
            ->assertOk()
            ->assertSee('Bay için Yer')
            ->assertSee('Bayan için Yer');
    }

    public function test_facility_gallery_accepts_max_ten_images(): void
    {
        Storage::fake('public');

        $images = [];
        for ($i = 1; $i <= 10; $i++) {
            $images[] = $this->fakePngUpload('galeri-'.$i.'.png');
        }

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/profil/gorsel', ['images' => $images])
            ->assertRedirect();

        $this->assertSame(10, $this->childFacility->images()->count());

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/profil/gorsel', ['images' => [$this->fakePngUpload('fazla.png')]])
            ->assertSessionHasErrors('images');

        $this->assertSame(10, $this->childFacility->images()->count());

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/profil')
            ->assertOk()
            ->assertSee('Kurum Galerisi')
            ->assertSee('10/10 görsel yüklü')
            ->assertSee('10 görsel limiti doldu');

        // 2 Aralık 2026: gerçek fotoğrafı olan kurumda galeri sayfanın en üstünde, başlık satırı yok (kullanıcının talebi).
        $sayfa = $this->get('/site/bakimeviara/kurumlar/'.$this->childFacility->slug)->assertOk()->getContent();
        $this->assertStringContainsString('id="ps-gallery-'.$this->childFacility->id.'"', $sayfa);
        $this->assertSame(10, substr_count($sayfa, 'data-image-id='));
        $this->assertLessThan(strpos($sayfa, '<h1'), strpos($sayfa, 'id="ps-gallery-'.$this->childFacility->id.'"'));
    }

    public function test_claim_and_wallet_upload_flows_accept_real_png_files(): void
    {
        // Claim belgesi ve dekont 'local' diskine yaziliyor (bkz.
        // Public\FacilityClaimController / Facility\WalletController), 'public'
        // diskine degil - sadece 'public' fake'lemek gercek dosya sistemine
        // yazmaya calisip test ortaminda "dosya bulunamadi" hatasi veriyordu.
        Storage::fake('public');
        Storage::fake('local');
        Mail::fake();

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Yetkili',
            'applicant_email' => 'yetkili@test.local',
            'applicant_phone' => '05552222222',
            'document' => $this->fakePngUpload('ruhsat.png'),
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $claim = FacilityClaim::firstOrFail();
        Storage::disk('local')->assertExists($claim->document_path);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertRedirect();

        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertTrue($this->rehabFacility->fresh()->is_claimed);

        $user = FacilityUser::where('email', 'yetkili@test.local')->firstOrFail();

        Mail::assertSent(FacilityEmailVerificationMail::class, fn ($mail) => $mail->user->email === $user->email);

        $verificationUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'brand.facility.verify-email',
            now()->addMinutes(60),
            ['brand' => 'bakimevleri', 'id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->withSession(['facility_user_id' => $user->id])->get($verificationUrl)->assertRedirect();

        $this->assertNotNull($user->fresh()->email_verified_at);

        // 9 Aralık 2026 (kullanıcı kararı): bakiye yükleme kaldırıldı - eski adrese doğrudan gönderim de Paketler'e yönlenir,
        // bakiye talebi oluşmaz.
        $this->withSession(['facility_user_id' => $user->id])
            ->post('/site/bakimevleri/kurum-panel/bakiyem', [
                'amount' => 500,
                'receipt' => $this->fakePngUpload('dekont.png'),
            ])
            ->assertRedirect();
        $this->assertSame(0, WalletTopup::count());
        $this->assertSame(0.0, (float) $this->rehabFacility->fresh()->balance);
    }

    public function test_facility_claim_approval_requires_email_verification_before_panel_access(): void
    {
        Mail::fake();

        $claim = FacilityClaim::create([
            'facility_id' => $this->rehabFacility->id,
            'brand' => 'bakimevleri',
            'applicant_name' => 'Yetkili',
            'applicant_email' => 'dogrulama@test.local',
            'applicant_phone' => '05552222222',
            'document_path' => 'claims/ruhsat.png',
            'status' => 'pending',
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertRedirect();

        $user = FacilityUser::where('email', 'dogrulama@test.local')->firstOrFail();
        $this->assertNull($user->email_verified_at);

        // Admin, kurumun kendi markasiyla ilgisiz bir istekten (admin paneli)
        // onayladigi icin, mailin marka adi/linki mevcut request baglamindan
        // degil DOGRUDAN basvurunun kendi $claim->brand alanindan gelmeli.
        Mail::assertSent(FacilityEmailVerificationMail::class, function ($mail) {
            return $mail->user->email === 'dogrulama@test.local'
                && $mail->brandName === 'bakimevleri.com'
                && str_contains($mail->verificationUrl, 'bakimevleri');
        });

        Mail::assertSent(FacilityClaimApprovedMail::class, fn ($mail) => str_contains($mail->loginUrl, 'bakimevleri'));

        // must_change_password=true oldugu icin (bkz. FacilityClaimController::
        // approve()), giris sonrasi ONCE sifre degistirme ekranina duser -
        // bkz. Facility\AuthController::login() 30 Temmuz 2026 yorumu:
        // "sifre degistirme, e-posta dogrulamasindan ONCE kontrol edilir".
        $this->assertTrue($user->must_change_password);
        $user->update(['password' => Hash::make('Kurum12345!')]);

        $this->post('/site/bakimevleri/kurum-panel/giris', [
            'login' => 'dogrulama@test.local',
            'password' => 'Kurum12345!',
        ])->assertRedirect('/site/bakimevleri/kurum-panel/sifre-degistir');
    }

    public function test_nearby_facilities_use_real_coordinates_when_available(): void
    {
        // Istanbul merkez civari koordinat.
        $this->childFacility->update(['lat' => 41.0082, 'lng' => 28.9784]);
        // Koordinatsiz kurum (rehabFacility) mesafe hesabina hic girmemeli.

        $this->get('/site/bakimeviara/kurumlar?bolum=cocuk&lat=41.01&lng=28.98')
            ->assertOk()
            ->assertSee('Size En Yakın Kurumlar', false)
            ->assertSee($this->childFacility->name);
    }

    public function test_nearby_locate_endpoint_appends_coordinates_when_facilities_have_lat_lng(): void
    {
        $this->childFacility->update(['lat' => 41.0082, 'lng' => 28.9784]);

        $response = $this->postJson('/site/bakimeviara/yakinimdaki-kurumlar', [
            'lat' => 41.01,
            'lng' => 28.98,
        ]);

        $response->assertOk();
        $this->assertTrue($response->json('ok'));
        $this->assertStringContainsString('lat=', $response->json('redirect_url'));
    }

    // 10 Aralık 2026: kreş sayfalarındaki "Size en yakın kreşleri gösterin" düğmesi bölümü gönderir, kullanıcı kreş bölümüne gider.
    public function test_nearby_locate_bolum_ile_kres_bolumune_yonlendirir(): void
    {
        $this->childFacility->update(['lat' => 41.0082, 'lng' => 28.9784]);
        $url = $this->postJson('/site/bakimevleri/yakinimdaki-kurumlar', ['lat' => 41.01, 'lng' => 28.98, 'bolum' => 'cocuk'])->assertOk()->json('redirect_url');
        $this->assertStringContainsString('bolum=cocuk', $url);
        $this->assertStringContainsString('lat=', $url);
        // Geçersiz bölüm yok sayılır
        $this->assertStringNotContainsString('bolum=', $this->postJson('/site/bakimevleri/yakinimdaki-kurumlar', ['lat' => 41.01, 'lng' => 28.98, 'bolum' => 'olmayan'])->json('redirect_url'));
        // Gündüz bakımevi kategorisinin fiyat sayfası başlığında "Gündüz Bakımevi"
        $kat = \App\Models\FacilityCategory::firstOrCreate(['slug' => 'cocuk-bakim-merkezi'], ['name' => 'Çocuk Bakım Merkezi', 'brand_scope' => 'cocuk-bakim']);
        $this->childFacility->forceFill(['facility_category_id' => $kat->id])->save();
        \Illuminate\Support\Facades\Cache::flush();
        $html = $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/'.$this->childFacility->city->slug.'/kategori/cocuk-bakim-merkezi')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<title>[^<]*Gündüz Bakımevi Fiyatları/u', $html);
        // Kreş rehber (il) sayfasında da düğme var
        $this->get('/site/bakimevleri/rehber/cocuk/'.$this->childFacility->city->slug)->assertOk()->assertSee('Size En Yakın Kreşleri Gösterin');
    }

    public function test_search_filters_are_logged_and_aggregated_on_most_searched_page(): void
    {
        $this->get('/site/bakimeviara/kurumlar?bolum=cocuk&city=istanbul&category='.$this->childCategory->slug)->assertOk();
        $this->get('/site/bakimeviara/kurumlar?bolum=cocuk&city=istanbul&category='.$this->childCategory->slug)->assertOk();

        $this->assertSame(1, \App\Models\SearchQuery::count());
        $this->assertSame(2, \App\Models\SearchQuery::first()->count);

        $this->get('/site/bakimeviara/en-cok-aranan-bolgeler')
            ->assertOk()
            ->assertSee('En Çok Aranan Bölgeler')
            ->assertSee($this->city->name)
            ->assertSee('2 arama', false);
    }

    public function test_turkiye_map_is_rendered_on_stats_page(): void
    {
        $this->get('/site/bakimevleri/istatistikler')
            ->assertOk()
            ->assertSee('js-turkiye-harita', false)
            ->assertSee('<g id="istanbul">', false)
            ->assertSee('<g id="izmir"', false);
    }

    public function test_facility_claim_records_applicant_distance_when_location_shared(): void
    {
        Storage::fake('public');

        // rehabFacility'yi Istanbul merkezine, basvuruyu da hemen yakinina koyuyoruz.
        $this->rehabFacility->update(['lat' => 41.0082, 'lng' => 28.9784]);

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Yetkili',
            'applicant_email' => 'konumlu@test.local',
            'applicant_phone' => '05552223344',
            'document' => $this->fakePngUpload('ruhsat2.png'),
            'lat' => 41.01,
            'lng' => 28.98,
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $claim = FacilityClaim::where('applicant_email', 'konumlu@test.local')->firstOrFail();

        $this->assertNotNull($claim->applicant_city_name);
        $this->assertNotNull($claim->distance_km);
        $this->assertLessThan(5, $claim->distance_km);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/sahiplenme-basvurulari/'.$claim->id)
            ->assertOk()
            ->assertSee('km');
    }

    public function test_facility_claim_still_succeeds_without_location(): void
    {
        Storage::fake('public');

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Yetkili',
            'applicant_email' => 'konumsuz@test.local',
            'applicant_phone' => '05552223355',
            'document' => $this->fakePngUpload('ruhsat3.png'),
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $claim = FacilityClaim::where('applicant_email', 'konumsuz@test.local')->firstOrFail();
        $this->assertNull($claim->applicant_city_name);
        $this->assertNull($claim->distance_km);
    }

    public function test_whatsapp_click_is_tracked_and_visible_in_admin(): void
    {
        $this->postJson('/site/bakimeviara/whatsapp-tiklama', [
            'page_url' => 'http://localhost:8000/site/bakimeviara/',
            'lat' => 41.01,
            'lng' => 28.98,
        ])->assertOk()->assertJson(['ok' => true]);

        $this->assertSame(1, \App\Models\WhatsappClick::count());
        $click = \App\Models\WhatsappClick::first();
        $this->assertSame('bakimeviara', $click->brand);
        $this->assertNotNull($click->city_name);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/whatsapp-tiklamalari')
            ->assertOk()
            ->assertSee('WhatsApp Tıklamaları')
            ->assertSee($click->city_name);
    }

    public function test_facility_registration_revision_form_can_actually_be_resubmitted(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan denetimde
        // bulunan gercek hata - facility-register-edit.blade.php'de KVKK
        // onay kutusu hic yoktu ama sunucu tarafi validateData() 'consent'
        // alanini ZORUNLU tutuyordu - admin "duzeltme iste" dedigi HER
        // basvuru, kullanici ne yaparsa yapsin KALICI olarak takili
        // kaliyordu. Bu test, checkbox eklendikten sonra formun GERCEKTEN
        // basariyla tekrar gonderilebildigini dogrular.
        $registration = \App\Models\FacilityRegistration::create([
            'brand' => 'bakimevleri',
            'name' => 'Duzeltme Testi Kurumu',
            'facility_category_id' => $this->elderlyCategory->id,
            'city_id' => $this->city->id,
            'district' => 'Merkez',
            'applicant_name' => 'Basvuru Sahibi',
            'applicant_email' => 'duzeltmetest@test.local',
            'applicant_phone' => '05551112200',
            'status' => 'revision_requested',
            'admin_note' => 'Adres eksik, lütfen tamamlayın.',
        ]);

        $editUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'facility-registration.edit',
            now()->addDay(),
            ['registration' => $registration->id, 'hash' => sha1($registration->applicant_email)]
        );

        $this->get($editUrl)->assertOk()->assertSee('name="consent"', false);

        $this->post($editUrl, [
            'name' => 'Duzeltme Testi Kurumu',
            'facility_category_id' => $this->elderlyCategory->id,
            'city_id' => $this->city->id,
            'district' => 'Merkez',
            'address' => 'Tamamlanmis adres',
            'applicant_name' => 'Basvuru Sahibi',
            'applicant_email' => 'duzeltmetest@test.local',
            'applicant_phone' => '05551112200',
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $registration->refresh();
        $this->assertSame('pending', $registration->status);
        $this->assertSame('Tamamlanmis adres', $registration->address);
        $this->assertNotNull($registration->consent_accepted_at);
    }

    public function test_facility_google_login_with_temporary_password_still_forces_password_change(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - normal
        // (e-posta/sifre) giriste must_change_password kontrol ediliyordu,
        // Google ile giris yolunda hic yoktu - admin onayiyla acilan,
        // duz metin gecici sifre gonderilen bir hesap, sahibi Google ile
        // giris yaparsa bu sifreyi asla degistirmiyordu.
        $this->facilityUser->update(['must_change_password' => true]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-facility-temp-pass',
            'name' => 'Demo Kurum',
            'email' => $this->facilityUser->email,
        ]));

        $this->get('/site/bakimevibul/kurum-panel/google-callback')
            ->assertRedirect('/site/bakimevibul/kurum-panel/sifre-degistir');

        $this->assertSame($this->facilityUser->id, session('facility_user_id'));
    }

    // 24 Ekim 2026: hata #255 - Google profil fotoğrafı adresi 255 karakterden uzunsa giriş patlıyordu.
    public function test_facility_google_login_accepts_very_long_avatar_url(): void
    {
        $uzun = 'https://lh3.googleusercontent.com/a-/'.str_repeat('A', 1400).'=s96-c';
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-uzun-avatar',
            'name' => 'Demo Kurum',
            'email' => $this->facilityUser->email,
            'avatar' => $uzun,
        ]));

        $this->get('/site/bakimevibul/kurum-panel/google-callback')->assertRedirect();
        $this->assertSame($this->facilityUser->id, session('facility_user_id'));
        $this->assertSame($uzun, $this->facilityUser->fresh()->avatar_url);
    }

    public function test_price_tier_filter_uses_facilitys_own_category_thresholds(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - Facility::
        // priceTier() (kurum kartindaki rozet) kategori bazinda ozel esik
        // kullanirken, arama filtresi hala TEK global esik kullaniyordu -
        // rozet ile filtre sonucu celisebiliyordu. Burada elderlyCategory'ye
        // ozel, DUSUK bir "standart_min" esigi (5000) tanimlanip, global
        // varsayilanla (15000) "Ekonomik" sayilacak bir fiyatin (10000),
        // bu kategoriye ozel esikle artik "Standart" sayildigini ve filtre
        // sonucunun buna GORE degistigini dogruluyoruz.
        $this->elderlyCategory->update(['price_tier_standart_min' => 5000, 'price_tier_premium_min' => 20000, 'price_tier_ultra_min' => 40000]);
        $this->elderlyFacility->update(['price_min' => 10000]);

        $this->assertSame('standart', $this->elderlyFacility->fresh()->priceTier()['key']);

        // Global esikle "ekonomik" filtresi bu kurumu YAKALAMAMALI (kendi
        // kategori esigine gore artik standart).
        $this->get('/site/bakimevleri/kurumlar?bolum=yasli-bakim&price_tier=ekonomik')
            ->assertOk()
            ->assertDontSee($this->elderlyFacility->name);

        // "standart" filtresi ONU YAKALAMALI.
        $this->get('/site/bakimevleri/kurumlar?bolum=yasli-bakim&price_tier=standart')
            ->assertOk()
            ->assertSee($this->elderlyFacility->name);
    }

    public function test_admin_can_update_whatsapp_settings_and_button_reflects_them(): void
    {
        $bankFields = [];
        foreach (array_keys(config('brands.brands')) as $slug) {
            $bankFields["bank_name_{$slug}"] = 'Test Banka';
            $bankFields["bank_account_holder_{$slug}"] = 'Test AŞ';
            $bankFields["bank_iban_{$slug}"] = 'TR000000000000000000000000';
        }

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/ayarlar', array_merge($bankFields, [
                'quote_price' => 250,
                'price_tier_standart_min' => 15000,
                'price_tier_premium_min' => 30000,
                'price_tier_ultra_min' => 50000,
                'whatsapp_number' => '905001234567',
                'whatsapp_message' => 'TESTMESAJI12345 {marka}',
                'facility_invitation_message' => 'Test davet mesaji {marka}',
            ]))->assertRedirect();

        $this->assertSame('905001234567', \App\Models\Setting::get('whatsapp_number'));

        $this->get('/site/bakimeviara/')
            ->assertOk()
            ->assertSee('905001234567', false)
            ->assertSee('TESTMESAJI12345', false);
    }

    public function test_pre_registered_facility_full_lifecycle_to_claimed(): void
    {
        Storage::fake('public');
        Mail::fake();

        // 1) Veri cekiciden gelmis gibi bir on kayitli kurum.
        $preRegistered = Facility::create([
            'name' => 'Uskudar Ornek Huzurevi',
            'slug' => 'uskudar-ornek-huzurevi',
            'city_id' => $this->city->id,
            'facility_category_id' => $this->elderlyCategory->id,
            'district' => 'Uskudar',
            'address' => 'Test adres',
            'phone' => '02161112233',
            'description' => 'Google Maps veri cekiciden on kayit.',
            'capacity' => 20,
            'price_min' => null,
            'price_max' => null,
            'services' => ['bakim'],
            'is_published' => true,
            'is_featured' => false,
            'is_claimed' => false,
            'source' => 'google_maps_veri_cekici',
            'free_quote_credits' => 0,
            'balance' => 0,
        ]);

        // 2) Ana sayfada/listede gorunmeli - 22 Eylul 2026'dan itibaren
        // "Ön Kayıtlı" etiketi hicbir yerde gosterilmiyor (kullanicinin
        // talebi - kafa karistirici/itici bulundu), kurum digerleriyle
        // aynı sekilde, ozel bir etiket olmadan listelenir.
        $listing = $this->get('/site/bakimevibul/kurumlar?bolum=yasli-bakim');
        $listing->assertOk()
            ->assertSee('Uskudar Ornek Huzurevi')
            ->assertDontSee('Ön Kayıtlı', false);

        // 3) Admin panelinde "Sahiplenilmemiş" filtresinde gorunmeli, "Onaylı Kurumlar" filtresinde gorunmemeli.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=pre_registered')
            ->assertOk()
            ->assertSee('Uskudar Ornek Huzurevi');

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=claimed')
            ->assertOk()
            ->assertDontSee('Uskudar Ornek Huzurevi');

        // 4) Sahiplenme basvurusu formu acilmali (on kayitli oldugu icin 404 vermemeli).
        $this->get('/site/bakimevibul/kurumlar/uskudar-ornek-huzurevi/sahiplen')
            ->assertOk()
            ->assertSee('Üye Ol')->assertDontSee('Sahiplen');

        // 5) Basvuru gonderilir.
        $this->post('/site/bakimevibul/kurumlar/uskudar-ornek-huzurevi/sahiplen', [
            'applicant_name' => 'Yetkili Kisi',
            'applicant_email' => 'yetkili.uskudar@test.local',
            'applicant_phone' => '05551119922',
            'document' => $this->fakePngUpload('ruhsat-uskudar.png'),
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $claim = FacilityClaim::where('applicant_email', 'yetkili.uskudar@test.local')->firstOrFail();
        $this->assertSame('pending', $claim->status);

        // 6) Admin basvuruyu onaylar.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertRedirect();

        // 7) Tek seferlik sifre e-postasi kuyruga alinmis olmali.
        Mail::assertSent(FacilityClaimApprovedMail::class, function ($mail) {
            return $mail->hasTo('yetkili.uskudar@test.local');
        });

        $facilityUser = FacilityUser::where('email', 'yetkili.uskudar@test.local')->firstOrFail();
        $this->assertTrue($facilityUser->must_change_password);

        // 8) Kurum artik sahiplenilmis olmali.
        $preRegistered->refresh();
        $this->assertTrue($preRegistered->is_claimed);
        $this->assertSame('approved', $claim->fresh()->status);

        // 9) Admin panelinde artik "Onaylı Kurumlar" filtresinde gorunmeli, "Sahiplenilmemiş" filtresinde gorunmemeli.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=claimed')
            ->assertOk()
            ->assertSee('Uskudar Ornek Huzurevi')
            ->assertSee('Sahiplenilmiş', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=pre_registered')
            ->assertOk()
            ->assertDontSee('Uskudar Ornek Huzurevi');

        // 10) Ana sayfada/listede artik "Onaylı" etiketi gorunmeli.
        // Not: sayfada her zaman "On Kayitli Kurumlar" filtre linki bulundugu icin
        // sayfa-genelinde assertDontSee('On Kayitli') kullanilmiyor; asil kontrol
        // bu kurumun karti icin dogru ("Onaylı") etiketin gorunmesidir.
        $updatedListing = $this->get('/site/bakimevibul/kurumlar?bolum=yasli-bakim');
        $updatedListing->assertOk()
            ->assertSee('Uskudar Ornek Huzurevi')
            ->assertSee('ÖNERİLEN', false);   // 2 Aralık 2026: sahiplenilmiş kurumun kartında durum köşe rozetinde (kart sadeleştirme)
    }

    public function test_facility_card_shows_google_attribution_for_scraped_rating(): void
    {
        // Veri cekiciden gelen (Google Maps kaynakli) bir puan: kartta "(Google)"
        // etiketiyle gosterilmeli — aksi halde ziyaretci bunun platform
        // yorumlarindan mi yoksa Google'dan mi geldigini ayirt edemez.
        $this->childFacility->update([
            'rating' => 4.6,
            'source' => 'google_maps_veri_cekici',
        ]);

        $this->get('/site/bakimeviara/kurumlar?bolum=cocuk')
            ->assertOk()
            ->assertSee('4.6', false)
            ->assertSee('(Google)', false);

        // Puani olmayan (0) bir kurum icin sahte "★ 0.0" gosterilmemeli.
        $this->rehabFacility->update(['rating' => 0, 'source' => null]);

        $this->get('/site/bakimevleri/kurumlar?bolum=rehabilitasyon')
            ->assertOk()
            ->assertDontSee('★ 0.0', false);
    }

    public function test_approved_facility_card_shows_incele_fiyat_al_karsilastir_toplu_fiyat_al(): void
    {
        $this->get('/site/bakimeviara/kurumlar?bolum=cocuk')
            ->assertOk()
            ->assertSee('İncele')
            ->assertSee('Fiyat Al')
            ->assertSee('Karşılaştır')
            ->assertSee('Toplu Fiyat Al')
            ->assertSee('data-mode="bulk-quote"', false)
            ->assertSee('#teklif-talebi', false);
    }

    public function test_facility_gets_notified_when_new_offer_request_is_created(): void
    {
        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimeviara/teklif-talebi', [
                'facility_id' => $this->childFacility->id,
                'full_name' => 'Bildirim Testi',
                'phone' => '05551230000',
            ])->assertRedirect();

        $notification = PlatformNotification::where('notifiable_type', FacilityUser::class)
            ->where('notifiable_id', $this->facilityUser->id)
            ->where('type', 'offer_request')
            ->first();

        $this->assertNotNull($notification);
    }

    public function test_broker_managed_unclaimed_facility_offer_request_notifies_admin_not_nobody(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan detayli
        // denetimde bulunan gercek hata - anlasmali-ama-sahiplenilmemis bir
        // kurumun FacilityUser hesabi olmadigi icin, dogrudan teklif talebi
        // eskiden HICBIR YERE (ne kurum hesabina ne admin'e) bildirilmiyordu.
        $this->rehabFacility->update(['is_broker_managed' => true]);

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/teklif-talebi', [
                'facility_id' => $this->rehabFacility->id,
                'full_name' => 'Anlasmali Kurum Talebi',
                'phone' => '05551239999',
            ])->assertRedirect();

        $adminNotif = PlatformNotification::where('notifiable_type', \App\Models\Admin::class)
            ->where('type', 'broker_offer_request')->first();
        $this->assertNotNull($adminNotif);
    }

    public function test_offer_request_to_broker_managed_unclaimed_facility_is_created_immediately_as_guest(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan detayli
        // denetimde bulunan gercek hata - giris yapmadan anlasmali-ama-
        // sahiplenilmemis bir kuruma teklif isteyen aile kayit olunca,
        // pendingOfferRequestIsStillValid() SADECE is_claimed kontrol
        // ettigi icin talep sessizce OLUSMUYORDU.
        // 30 Eylul 2026: OfferRequestController::store() artik giris sarti
        // aramiyor (bkz. ayni tarihli yorum) - misafir talebi ARTIK
        // DOGRUDAN olusturuluyor, "kayit olunca olusur" ara adimi tamamen
        // kalkti. Bu test artik sadece dogrudan olusumu dogruluyor.
        $this->rehabFacility->update(['is_broker_managed' => true]);

        $this->post('/site/bakimevleri/teklif-talebi', [
            'facility_id' => $this->rehabFacility->id,
            'full_name' => 'Kayitsiz Anlasmali Talep',
            'phone' => '05551238888',
        ])->assertRedirect();

        $this->assertSame(1, OfferRequest::where('full_name', 'Kayitsiz Anlasmali Talep')->count());
    }

    public function test_admin_offer_request_facility_suspend_does_not_bulk_reactivate_intentionally_banned_users(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan denetimde
        // bulunan gercek hata - bu ekran TUM yetkili hesaplarina AYNI
        // status'u topluca yaziyordu; "aktiflestir" yonu ayrim yapmadan
        // hepsini 'active' yapiyordu - kurumun BASKA bir yetkilisi
        // gecmiste kotuye kullanim nedeniyle KASITLI banlanmis olsa bile.
        // TrashController::restore() ile ayni kokten/ayni tarihli
        // duzeltmeyle tutarli olarak, artik SADECE askiya alinabilir.
        $bannedUser = FacilityUser::create([
            'facility_id' => $this->childFacility->id,
            'name' => 'Kasitli Banli Yetkili',
            'email' => 'banli-yetkili@test.local',
            'password' => Hash::make('Kurum12345!'),
            'must_change_password' => false,
            'status' => 'suspended',
            'email_verified_at' => now(),
        ]);

        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Askiya alma testi') + ['facility_id' => $this->childFacility->id]);

        // Kurumun HALA aktif bir yetkilisi (facilityUser fixture'i) var -
        // "Askıya Al" butonuna basilinca hem o hem banli olan suspended olur.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.offer-requests.suspend-facility', $request))
            ->assertRedirect();

        $this->assertSame('suspended', $this->facilityUser->fresh()->status);
        $this->assertSame('suspended', $bannedUser->fresh()->status);

        // Artik hicbir aktif yetkili yok - "Aktiflestir" tiklanmaya
        // calisilinca (ayni route, kosul artik 'active' donmuyor) ARTIK
        // toplu aktiflestirme YAPILMAMALI, banli kullanici sessizce geri
        // acilmamali.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.offer-requests.suspend-facility', $request))
            ->assertRedirect();

        $this->assertSame('suspended', $this->facilityUser->fresh()->status);
        $this->assertSame('suspended', $bannedUser->fresh()->status, 'Kasitli banlanmis hesap yanlislikla geri acilmamali.');
    }

    public function test_broadcast_offer_request_to_broker_managed_claimed_facility_notifies_admin_not_facility(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan ikinci denetimde
        // bulunan gercek hata - is_claimed ve is_broker_managed BIRBIRINDEN
        // BAGIMSIZ (zaten sahiplenilmis bir kurum sonradan anlasmali
        // isaretlenebilir, bkz. Admin\BrokerController::toggleFacility()).
        // Yayin (broadcast) talebinde eslesen boyle bir kurumun KENDI
        // hesabina degil, admin'e gitmesi gerekir.
        $this->childFacility->update(['is_broker_managed' => true]);

        OfferRequest::create([
            'brand' => 'bakimeviara',
            'city_id' => $this->city->id,
            'facility_category_id' => $this->childCategory->id,
            'full_name' => 'Yayin Talebi Anlasmali',
            'phone' => '05551237777',
            'message' => 'Test',
        ]);
        $notifier = app(\App\Services\OfferRequestNotificationService::class);
        $notifier->notify(OfferRequest::where('full_name', 'Yayin Talebi Anlasmali')->firstOrFail());

        $facilityNotif = PlatformNotification::where('notifiable_type', FacilityUser::class)
            ->where('notifiable_id', $this->facilityUser->id)->where('type', 'offer_request')->first();
        $this->assertNull($facilityNotif, 'Anlasmali kurumun kendi hesabina bildirim gitmemeli.');

        $adminNotif = PlatformNotification::where('notifiable_type', \App\Models\Admin::class)
            ->where('type', 'broker_offer_request')->first();
        $this->assertNotNull($adminNotif, 'Anlasmali kurum icin admin bildirimi gitmeli.');
    }

    public function test_remind_unanswered_questions_redirects_broker_managed_facility_to_admin(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan denetimde
        // bulunan gercek hata - Public\FacilityQuestionController::store()
        // anlasmali kurumlarda ILK soru bildirimini kasitli olarak
        // kurumdan gizleyip admin'e yonlendiriyordu, ama bu hatirlatma
        // komutu ayni kurala uymuyordu - kurumdan gizlenen bir soru 48
        // saat sonra bu hatirlatmayla dolayli olarak kuruma sizabiliyordu.
        $this->childFacility->update(['is_broker_managed' => true]);
        $question = $this->childFacility->questions()->create([
            'brand' => 'bakimeviara',
            'asker_name' => 'Test Aile',
            'question' => 'Boş yer var mı?',
            'status' => 'pending',
        ]);
        // 'created_at' fillable degil (bkz. FacilityQuestion model) - mass
        // assignment sessizce yoksayardi, forceFill ile elle geriye alinir.
        $question->forceFill(['created_at' => now()->subHours(49)])->save();

        $this->artisan('questions:remind-unanswered')->assertSuccessful();

        $facilityNotif = PlatformNotification::where('notifiable_type', FacilityUser::class)
            ->where('notifiable_id', $this->facilityUser->id)->where('type', 'question_reminder')->first();
        $this->assertNull($facilityNotif, 'Anlasmali kurumun kendi hesabina hatirlatma gitmemeli.');

        $adminNotif = PlatformNotification::where('notifiable_type', \App\Models\Admin::class)
            ->where('type', 'broker_question_reminder')->first();
        $this->assertNotNull($adminNotif, 'Anlasmali kurum icin admin hatirlatmasi gitmeli.');
        $this->assertNotNull($question->fresh()->reminder_sent_at);
    }

    public function test_faq_and_package_screens_have_working_edit_forms(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan denetimde
        // bulunan gercek eksik - update() route'lari zaten calisir
        // durumdaydi ama ekranlarda hic "Duzenle" yoktu.
        $faq = \App\Models\Faq::create(['brand' => 'bakimeviara', 'question' => 'Eski Soru', 'answer' => 'Eski Cevap', 'sort_order' => 0, 'is_active' => true]);
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/sss?edit='.$faq->id)
            ->assertOk()
            ->assertSee('value="Eski Soru"', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/sss/'.$faq->id, ['question' => 'Yeni Soru', 'answer' => 'Yeni Cevap', 'is_active' => '1'])
            ->assertRedirect();
        $this->assertSame('Yeni Soru', $faq->fresh()->question);

        $package = \App\Models\SubscriptionPackage::create(['name' => 'Eski Paket', 'price' => 100, 'bonus_quote_credits' => 5, 'sort_order' => 0, 'is_active' => true]);
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/paketler?edit='.$package->id)
            ->assertOk()
            ->assertSee('value="Eski Paket"', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/paketler/'.$package->id, ['name' => 'Yeni Paket', 'price' => 200, 'is_active' => '1'])
            ->assertRedirect();
        $this->assertSame('Yeni Paket', $package->fresh()->name);
    }

    public function test_admin_sees_offer_request_form_details_and_quoted_price(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Ihtiyac detayi mesaji'));
        $request->update(['patient_name' => 'Ayse Yenge', 'care_for' => 'anne-baba']);

        Quote::create([
            'offer_request_id' => $request->id,
            'facility_id' => $this->childFacility->id,
            'facility_user_id' => $this->facilityUser->id,
            'price' => 15750,
            'price_period' => 'monthly',
            'status' => 'pending',
        ]);

        $response = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/teklif-talepleri');
        $response->assertOk()
            ->assertSee('Ayse Yenge')
            ->assertSee('anne-baba')
            ->assertSee('15.750 TL', false)
            ->assertSee($this->childFacility->name);
    }

    public function test_admin_facilities_index_filters_by_city_district_and_category(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar')
            ->assertOk()
            ->assertSee($this->elderlyFacility->name)
            ->assertSee($this->childFacility->name)
            ->assertSee('name="city"', false)
            ->assertSee('name="district"', false)
            ->assertSee('name="category"', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?category='.$this->childCategory->slug)
            ->assertOk()
            ->assertSee($this->childFacility->name)
            ->assertDontSee($this->elderlyFacility->name);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?city='.$this->city->slug.'&district=Merkez')
            ->assertOk()
            ->assertSee($this->childFacility->name)
            ->assertSee($this->elderlyFacility->name);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?city='.$this->city->slug.'&district=Baska-Bir-Ilce')
            ->assertOk()
            ->assertDontSee($this->childFacility->name)
            ->assertDontSee($this->elderlyFacility->name);

        // "On Kayitli Kurumlar" ekraninda ayni filtreler status ile birlikte calisir.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=pre_registered&category='.$this->rehabCategory->slug)
            ->assertOk()
            ->assertSee($this->rehabFacility->name);
    }

    public function test_bulk_quote_request_creates_shared_batch_and_notifies_each_facility(): void
    {
        // 30 Eylul 2026: OfferRequestController::storeBulk() artik giris
        // sarti aramiyor (bkz. ayni tarihli yorum) - misafir talebi ARTIK
        // DOGRUDAN olusturuluyor, "kayit olunca olusur" ara adimi tamamen
        // kalkti.
        $this->post('/site/bakimeviara/toplu-teklif-talebi', [
            'facility_ids' => [$this->childFacility->id, $this->elderlyFacility->id],
            'full_name' => 'Toplu Talep Eden',
            'phone' => '05559998877',
        ])->assertRedirect();

        $requests = OfferRequest::where('full_name', 'Toplu Talep Eden')->get();
        $this->assertCount(2, $requests);
        $this->assertNotNull($requests->first()->batch_id);
        $this->assertSame(1, $requests->pluck('batch_id')->unique()->count());
        $this->assertEqualsCanonicalizing(
            [$this->childFacility->id, $this->elderlyFacility->id],
            $requests->pluck('facility_id')->all()
        );

        $notification = PlatformNotification::where('notifiable_type', FacilityUser::class)
            ->where('notifiable_id', $this->facilityUser->id)
            ->where('type', 'offer_request')
            ->first();
        $this->assertNotNull($notification);
    }

    public function test_bulk_quote_rejects_more_than_five_facilities(): void
    {
        $extra = collect(range(1, 5))->map(fn ($i) => $this->facility('Ekstra Kurum '.$i, $this->childCategory, true));
        $ids = $extra->pluck('id')->push($this->childFacility->id)->all();

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimeviara/toplu-teklif-talebi', [
                'facility_ids' => $ids,
                'full_name' => 'Cok Kurum Secen',
                'phone' => '05550001122',
            ])->assertSessionHasErrors('facility_ids');
    }

    private function facility(string $name, FacilityCategory $category, bool $claimed): Facility
    {
        return Facility::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'city_id' => $this->city->id,
            'facility_category_id' => $category->id,
            'district' => 'Merkez',
            'address' => 'Adres',
            'phone' => '02120000000',
            'description' => 'Aciklama',
            'capacity' => 20,
            'price_min' => 1000,
            'price_max' => 2000,
            'services' => ['bakim'],
            'is_published' => true,
            'is_featured' => false,
            'is_claimed' => $claimed,
            'claimed_at' => $claimed ? now() : null,
            'free_quote_credits' => $claimed ? 5 : 0,
            'balance' => 0,
        ]);
    }

    private function offerData(string $brand, FacilityCategory $category, string $message): array
    {
        return [
            'brand' => $brand,
            'family_user_id' => $this->family->id,
            'city_id' => $this->city->id,
            'facility_category_id' => $category->id,
            'full_name' => $this->family->name,
            'phone' => $this->family->phone,
            'email' => $this->family->email,
            'message' => $message,
            'status' => 'new',
        ];
    }

    public function test_facility_listing_page_does_not_n_plus_one_query(): void
    {
        // 12 Temmuz 2026'da kod incelemesinde bulundu: FacilityController::index()
        // ->with(['city','category','images']) eksikti, facility-card.blade.php
        // (city/category/images'e erisiyor) sayfadaki HER kart icin 3 ayri sorgu
        // tetikliyordu (9 kartlik bir sayfada +27 sorgu). Duzeltildi; bu test
        // sorgu sayisinin kart adediyle BIRLIKTE artmadigini kalici olarak korur.
        for ($i = 0; $i < 9; $i++) {
            $this->facility("N1 Test Kurum {$i}", $this->elderlyCategory, true);
        }

        $queryCount = 0;
        \Illuminate\Support\Facades\DB::listen(function () use (&$queryCount) {
            $queryCount++;
        });

        $this->get('/site/bakimevleri/kurumlar?bolum=yasli-bakim')->assertOk();

        // Eager loading olmadan (city+category+images, 10 kart icin) 30'un
        // uzerinde sorgu olurdu; duzeltmeyle sayfa basina sabit, dusuk bir
        // sorgu sayisinda kalmali - kart adedinden BAGIMSIZ.
        $this->assertLessThan(25, $queryCount, "Beklenenden fazla sorgu ({$queryCount}) - N+1 geri gelmis olabilir.");
    }

    public function test_admin_message_review_screen_shows_thread_hidden_from_main_list(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Sikayet konusu talep'));

        Message::create([
            'offer_request_id' => $request->id,
            'sender_type' => 'family',
            'sender_id' => $this->family->id,
            'body' => 'Kurumdan hala cevap alamadim.',
        ]);
        Message::create([
            'offer_request_id' => $request->id,
            'sender_type' => 'facility',
            'sender_id' => $this->childFacility->id,
            'body' => 'Merhaba, hemen donus yapiyoruz.',
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/teklif-talepleri')
            ->assertOk()
            ->assertDontSee('Kurumdan hala cevap alamadim.')
            ->assertSee('Yazışmayı İncele');

        $this->withSession(['admin_id' => $this->admin->id])
            ->get("/admin/teklif-talepleri/{$request->id}/mesajlar")
            ->assertOk()
            ->assertSee('Kurumdan hala cevap alamadim.')
            ->assertSee('Merhaba, hemen donus yapiyoruz.');
    }

    public function test_admin_list_hides_message_review_link_for_guest_or_unmessaged_requests(): void
    {
        // 5 Kasım 2026: misafir (hesapsız) talepte ya da hiç yazışma yokken
        // inceleme bağlantısı gösterilmez.
        $guest = $this->offerData('bakimeviara', $this->childCategory, 'Misafir talep');
        $guest['family_user_id'] = null;
        OfferRequest::create($guest);
        OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Mesajsiz uye talebi'));

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/teklif-talepleri')
            ->assertOk()
            ->assertDontSee('Yazışmayı İncele')
            ->assertDontSee('Şikayet / Mesajları İncele');
    }

    public function test_admin_can_suspend_and_reactivate_family_account_from_complaint_review(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Sikayet talebi'));

        $this->assertSame('active', $this->family->fresh()->status);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post("/admin/teklif-talepleri/{$request->id}/aile-durumu")
            ->assertRedirect();

        $this->assertSame('suspended', $this->family->fresh()->status);

        $this->withSession(['family_user_id' => $this->family->id, 'family_user_name' => $this->family->name])
            ->get('/site/bakimeviara/aile/panel')
            ->assertRedirect('/site/bakimeviara/aile/giris');

        $this->post('/site/bakimeviara/aile/giris', [
            'email' => $this->family->email,
            'password' => 'Aile12345!',
        ])->assertSessionHasErrors('email');

        $this->withSession(['admin_id' => $this->admin->id])
            ->post("/admin/teklif-talepleri/{$request->id}/aile-durumu")
            ->assertRedirect();

        $this->assertSame('active', $this->family->fresh()->status);

        $this->post('/site/bakimeviara/aile/giris', [
            'email' => $this->family->email,
            'password' => 'Aile12345!',
        ])->assertRedirect();
    }

    public function test_family_login_shows_favorite_hint_when_redirected_from_heart_icon(): void
    {
        // 1 Eylul 2026: kullanicinin talebi - giris yapmamis bir kullanici
        // favori (kalp) ikonuna basinca, hicbir aciklama olmadan sessizce
        // giris sayfasina dusuyordu (bkz. engagement-script.blade.php'deki
        // ayni tarihli yorum). ?favori=1 ile gelince, sayfanin zaten var
        // olan genel bildirim kartinda kisa bir aciklama gorunmeli.
        $this->get('/site/bakimeviara/aile/giris?favori=1')
            ->assertOk()
            ->assertSee('favorilere eklemek için önce giriş yapmalısınız');

        $this->get('/site/bakimeviara/aile/giris')
            ->assertOk()
            ->assertDontSee('favorilere eklemek için önce giriş yapmalısınız');
    }

    public function test_admin_can_suspend_facility_account_from_complaint_review(): void
    {
        // 1 Eylul 2026: kullanicinin talebi uzerine yapilan denetimde
        // bulunan gercek hata - bu test eskiden "askiya al -> tekrar
        // tikla -> otomatik aktiflesir" davranisini dogruluyordu, ama tam
        // bu kural, kurumun BASKA bir yetkilisi kotuye kullanim nedeniyle
        // KASITLI banlanmissa o hesabi da sessizce geri aciyordu (bkz.
        // OfferRequestController::suspendFacility() ayni tarihli yorum,
        // TrashController::restore()'daki AYNI kokten daha once yapilmis
        // duzeltmeyle tutarli). Bu ekran artik SADECE askiya alir;
        // aktiflestirme bilerek Kullanicilar ekranina birakildi.
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Sikayet talebi'));
        $request->update(['facility_id' => $this->childFacility->id]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post("/admin/teklif-talepleri/{$request->id}/kurum-durumu")
            ->assertRedirect();

        $this->assertSame('suspended', $this->facilityUser->fresh()->status);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/panel')
            ->assertRedirect('/site/bakimeviara/kurum-panel/giris');

        // Tekrar tiklanirsa (zaten aktif yetkili yoksa) ARTIK otomatik
        // aktiflestirmez - kasitli banlanmis olabilecek hesap suspended
        // kalmaya devam eder.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post("/admin/teklif-talepleri/{$request->id}/kurum-durumu")
            ->assertRedirect();

        $this->assertSame('suspended', $this->facilityUser->fresh()->status);

        // Gercek aktiflestirme Kullanicilar ekranindan yapilir.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post("/admin/kullanicilar/kurum-yetkilileri/{$this->facilityUser->id}/durum")
            ->assertRedirect();

        $this->assertSame('active', $this->facilityUser->fresh()->status);
    }

    public function test_family_registration_sends_verification_and_welcome_mail(): void
    {
        Mail::fake();

        $this->post('/site/bakimevibul/aile/kayit', [
            'name' => 'Yeni Aile',
            'email' => 'yeniaile@test.local',
            'phone' => '05559990000',
            'signup_city' => $this->city->name,
            'age' => '42',
            'password' => 'Sifre12345!',
            'password_confirmation' => 'Sifre12345!',
            'consent' => '1',
        ])->assertRedirect();

        $family = FamilyUser::where('email', 'yeniaile@test.local')->firstOrFail();
        $this->assertSame($this->city->name, $family->signup_city_name);
        $this->assertSame(42, $family->age);

        Mail::assertSent(FamilyEmailVerificationMail::class, fn ($mail) => $mail->family->is($family));
        Mail::assertSent(FamilyWelcomeMail::class, fn ($mail) => $mail->family->is($family));
    }

    public function test_quote_submission_notifies_family_in_app_and_by_mail(): void
    {
        Mail::fake();

        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Bildirim Talep'));
        $request->update(['family_user_id' => $this->family->id]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id, 'facility_user_name' => $this->facilityUser->name])
            ->post('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/teklif-ver', [
                'price' => 9500,
                'price_period' => 'monthly',
                'message' => 'Musait yerimiz var.',
            ])
            ->assertRedirect();

        $notification = PlatformNotification::where('notifiable_type', FamilyUser::class)
            ->where('notifiable_id', $this->family->id)
            ->where('type', 'quote_received')
            ->first();
        $this->assertNotNull($notification);

        Mail::assertSent(NotificationMail::class, fn ($mail) => $mail->title === $notification->title);
    }

    public function test_guide_page_content_is_deterministic_and_varies_by_input(): void
    {
        $brand = config('brands.brands.bakimevibul');

        $first = guide_page_content($brand, 'İstanbul', null, 'Huzurevi', 12);
        $second = guide_page_content($brand, 'İstanbul', null, 'Huzurevi', 12);
        $this->assertSame($first['intro'], $second['intro'], 'Ayni girdi her zaman ayni metni uretmeli (deterministik secim).');

        $differentCategory = guide_page_content($brand, 'İstanbul', null, 'Kreş ve Anaokulu', 12);
        $this->assertNotSame($first['intro'], $differentCategory['intro'], 'Farkli kategori en azindan sayaç/kategori metnini degistirmeli.');

        $differentCount = guide_page_content($brand, 'İstanbul', null, 'Huzurevi', 99);
        $this->assertStringContainsString('12', $first['intro']);
        $this->assertStringContainsString('99', $differentCount['intro']);
    }

    public function test_location_guide_renders_dynamic_guide_intro_and_category_description(): void
    {
        $response = $this->get('/site/bakimevibul/rehber/yasli-bakim/'.$this->city->slug.'/kategori/'.$this->elderlyCategory->slug);
        $response->assertOk();

        // guide_page_content() ciktisi (marka sesi + gercek kurum sayisi enjekte
        // edilmis paragraf) artik sayfada olmali - eskiden sadece 9 sabit
        // (marka x bolum) varyanttan biri gorunuyordu, coğrafya/kategoriye gore
        // hic degismiyordu.
        $brand = config('brands.brands.bakimevibul');   // 2 Aralık 2026: yaşlı bakım sayfası sahip sitede (bakimevibul) açılır
        $facilityCount = Facility::published()->where('facility_category_id', $this->elderlyCategory->id)->where('city_id', $this->city->id)->count();
        $expectedIntro = guide_page_content($brand, $this->city->name, null, $this->elderlyCategory->name, $facilityCount)['intro'];

        $response->assertSee($expectedIntro);   // 2 Aralık 2026: kaçışlı ara (bakimevibul şablonunda kesme işareti var)
        $response->assertSee($this->elderlyCategory->seo_description, false);
    }

    public function test_price_guide_supports_city_district_category_route(): void
    {
        // districts_for_city() gercek Turkiye il/ilce listesine (config/turkiye.php)
        // gore calisiyor - test fixture'indaki "Istanbul" (ASCII) bu listede
        // eslesmiyor, bu yuzden gercek yazimla ("İstanbul") ayri bir city
        // olusturup gercek bir ilcesiyle (Adalar) test ediyoruz.
        $realCity = City::firstOrCreate(['slug' => 'istanbul-gercek'], ['name' => 'İstanbul']);
        $this->facility('Adalar Cocuk Merkezi', $this->childCategory, true)->update(['city_id' => $realCity->id, 'district' => 'Adalar']);

        $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/'.$realCity->slug.'/kategori/'.$this->childCategory->slug.'/adalar')
            ->assertOk();
    }

    public function test_guest_can_start_chat_send_message_and_poll_for_reply(): void
    {
        \App\Models\ChatWorkingHour::query()->update(['is_active' => true, 'open_time' => '00:00:00', 'close_time' => '23:59:59']);
        Mail::fake();

        $start = $this->postJson('/site/bakimeviara/destek/baslat', [
            'intent' => 'sohbet',
            'operator_gender_preference' => 'kadin',
            'guest_name' => 'Ayşe',
            'guest_age' => 47,
            'guest_phone' => '0532 111 22 33',
            'looking_for' => 'huzurevi',
            'guest_city' => 'İstanbul',
        ])->assertOk()->json();

        $this->assertNotEmpty($start['guest_token']);
        $this->assertTrue($start['is_online']);
        $threadId = $start['thread_id'];

        // Test istemcisi hep yerel/ozel IP (127.0.0.1) kullandigi icin
        // sehir tespiti burada calismaz (IpGeoLookupService bunu bilerek
        // atlar - bkz. ayri test_ip_geo_lookup_service_* testleri).
        $this->assertDatabaseHas('chat_threads', [
            'id' => $threadId,
            'guest_name' => 'Ayşe',
            'guest_age' => 47,
        ]);

        $send = $this->postJson("/site/bakimeviara/destek/{$threadId}/mesaj", [
            'guest_token' => $start['guest_token'],
            'body' => 'Annem icin huzurevi ariyorum.',
        ])->assertOk()->json();

        $this->assertSame('Annem icin huzurevi ariyorum.', $send['message']['body']);
        $this->assertSame('yasli-bakim', $send['suggested_section']['slug']);

        // Yeni thread acildiginda admin(ler)e bildirim gitmis olmali
        $this->assertDatabaseHas('platform_notifications', [
            'notifiable_type' => \App\Models\Admin::class,
            'notifiable_id' => $this->admin->id,
            'type' => 'chat_message',
        ]);

        // Admin yanitlar
        \App\Models\ChatMessage::create([
            'chat_thread_id' => $threadId, 'sender_type' => 'admin', 'sender_admin_id' => $this->admin->id,
            'body' => 'Merhaba, size nasil yardimci olabilirim?',
        ]);

        $poll = $this->getJson("/site/bakimeviara/destek/{$threadId}/mesajlar?after_id={$send['message']['id']}&guest_token={$start['guest_token']}")
            ->assertOk()->json();

        $this->assertCount(1, $poll['messages']);
        $this->assertSame('admin', $poll['messages'][0]['sender_type']);
    }

    public function test_chat_thread_is_isolated_per_brand(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);
        $start = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'sohbet'] + $this->sohbetKimlik())->assertOk()->json();

        // Ayni thread'e baska bir marka uzerinden erisim 403 vermeli.
        $this->postJson("/site/bakimevleri/destek/{$start['thread_id']}/mesaj", [
            'guest_token' => $start['guest_token'],
            'body' => 'Deneme',
        ])->assertForbidden();
    }

    public function test_chat_send_rejects_wrong_guest_token(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);
        $start = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'sohbet'] + $this->sohbetKimlik())->assertOk()->json();

        $this->postJson("/site/bakimeviara/destek/{$start['thread_id']}/mesaj", [
            'guest_token' => 'yanlis-token',
            'body' => 'Deneme',
        ])->assertForbidden();
    }

    public function test_chat_shows_offline_message_outside_working_hours(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);
        \App\Models\ChatWorkingHour::query()->update(['is_active' => false]);
        \App\Models\Setting::set('chat_offline_message', 'Test cevrimdisi mesaji.');

        $start = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'sohbet'] + $this->sohbetKimlik())->assertOk()->json();

        $this->assertFalse($start['is_online']);
        $this->assertSame('Test cevrimdisi mesaji.', $start['offline_message']);
    }

    public function test_admin_can_view_and_reply_to_chat_thread(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);
        $start = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'temsilci'] + $this->sohbetKimlik())->assertOk()->json();
        $this->postJson("/site/bakimeviara/destek/{$start['thread_id']}/mesaj", [
            'guest_token' => $start['guest_token'],
            'body' => 'Yardim lazim, fiyat bilgisi istiyorum.',
        ])->assertOk();

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/canli-sohbet')
            ->assertOk()
            ->assertSee('Yardim lazim, fiyat bilgisi istiyorum.', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post("/admin/canli-sohbet/{$start['thread_id']}/yanitla", ['body' => 'Merhaba, yardimci oluyorum.'])
            ->assertRedirect();

        $this->assertDatabaseHas('chat_messages', [
            'chat_thread_id' => $start['thread_id'],
            'sender_type' => 'admin',
            'sender_admin_id' => $this->admin->id,
            'body' => 'Merhaba, yardimci oluyorum.',
        ]);
    }

    // 17 Kasım 2026: canlı sohbette WhatsApp tarzı tikler (iletildi/okundu, iki yönlü) + Genel Bakış görsel bildirimi.
    public function test_canli_sohbet_tikleri_ve_genel_bakis_bildirimi(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);
        $start = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'temsilci', 'guest_name' => 'Fatma'] + $this->sohbetKimlik())->assertOk()->json();
        $tid = $start['thread_id'];
        $tok = $start['guest_token'];
        $mesaj = $this->postJson("/site/bakimeviara/destek/{$tid}/mesaj", ['guest_token' => $tok, 'body' => 'Fiyat bilgisi alabilir miyim?'])->assertOk()->json('message');

        // Admin henüz görmedi: Genel Bakış'ta yeşil sohbet kutusu, bildirim sayacında sohbet bilgisi.
        $admin = $this->withSession(['admin_id' => $this->admin->id]);
        $admin->get('/admin')->assertOk()->assertSee('okunmamış canlı sohbet var', false)->assertSee('Fiyat bilgisi alabilir miyim?', false);
        $sayi = $admin->getJson('/admin/bildirimler/sayi')->assertOk()->json();
        $this->assertSame(1, $sayi['sohbet_okunmamis']);
        $this->assertSame($mesaj['id'], $sayi['sohbet_son']['id']);
        $this->assertSame('Fatma', $sayi['sohbet_son']['ad']);

        // Admin paneli açıkken misafir mesajı "iletildi" (gri ✓✓), henüz "okundu" değil.
        $durum = $this->getJson("/site/bakimeviara/destek/{$tid}/mesajlar?after_id={$mesaj['id']}&guest_token={$tok}")->json('alindi');
        $this->assertSame(['iletilen' => $mesaj['id'], 'okunan' => 0], $durum);

        // Admin sohbeti açtı → okundu (mavi ✓✓).
        $admin->get("/admin/canli-sohbet/{$tid}")->assertOk();
        $durum = $this->getJson("/site/bakimeviara/destek/{$tid}/mesajlar?after_id={$mesaj['id']}&guest_token={$tok}")->json('alindi');
        $this->assertSame($mesaj['id'], $durum['okunan']);

        // Admin yanıtı: misafir penceresi kapalıyken çekerse yalnız iletildi, açıkken okundu.
        $admin->post("/admin/canli-sohbet/{$tid}/yanitla", ['body' => 'Tabii, yardımcı olayım.'])->assertRedirect();
        $yanitId = \App\Models\ChatMessage::where('chat_thread_id', $tid)->where('sender_type', 'admin')->value('id');
        $this->assertSame(['iletilen' => 0, 'okunan' => 0], $admin->getJson("/admin/canli-sohbet/{$tid}/mesajlar?after_id={$yanitId}")->json('alindi'));
        $this->getJson("/site/bakimeviara/destek/{$tid}/mesajlar?after_id=0&guest_token={$tok}&acik=0")->assertOk();
        $this->assertSame(['iletilen' => $yanitId, 'okunan' => 0], $admin->getJson("/admin/canli-sohbet/{$tid}/mesajlar?after_id={$yanitId}")->json('alindi'));
        $this->getJson("/site/bakimeviara/destek/{$tid}/mesajlar?after_id=0&guest_token={$tok}&acik=1")->assertOk();
        $this->assertSame(['iletilen' => $yanitId, 'okunan' => $yanitId], $admin->getJson("/admin/canli-sohbet/{$tid}/mesajlar?after_id={$yanitId}")->json('alindi'));
        $admin->get("/admin/canli-sohbet/{$tid}")->assertOk()->assertSee('title="Okundu"', false);
    }

    /** 19 Kasım 2026: sohbet başlatmak için zorunlu bilgiler (telefon, ne aradığı, şehir). */
    private function sohbetKimlik(string $telefon = '05321112233'): array
    {
        return ['guest_name' => 'Ziyaretçi', 'guest_age' => 40, 'guest_phone' => $telefon, 'looking_for' => 'huzurevi', 'guest_city' => 'İstanbul'];
    }

    // 19 Kasım 2026: kullanıcının talebi - telefon zorunlu, kısa mesaj bildirim göndermez, admin engelleyebilir.
    public function test_sohbet_telefon_zorunlu_kisa_mesaj_bildirimsiz_ve_engelleme(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);

        // Telefonsuz / geçersiz telefonla sohbet açılmaz.
        $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'temsilci'])->assertStatus(422)->assertJson(['kimlik_gerekli' => true]);
        $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'temsilci'] + $this->sohbetKimlik('12345'))->assertStatus(422);

        $start = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'temsilci'] + $this->sohbetKimlik('+90 532 111 22 33'))->assertOk()->json();
        $tid = $start['thread_id'];
        $tok = $start['guest_token'];
        $this->assertDatabaseHas('chat_threads', ['id' => $tid, 'guest_phone' => '05321112233', 'looking_for' => 'huzurevi', 'city_name' => 'İstanbul', 'unread_by_admin' => false]);

        // Kısa mesaj: bildirim yok, okunmamış sayılmaz, ana listede değil "kısa" listesinde.
        $this->postJson("/site/bakimeviara/destek/{$tid}/mesaj", ['guest_token' => $tok, 'body' => 'slm nbr'])->assertOk();
        $this->assertDatabaseMissing('platform_notifications', ['notifiable_id' => $this->admin->id, 'type' => 'chat_message']);
        $admin = $this->withSession(['admin_id' => $this->admin->id]);
        $admin->get('/admin/canli-sohbet')->assertOk()->assertDontSee('slm nbr', false);
        $admin->get('/admin/canli-sohbet?kisa=1&status=all')->assertOk()->assertSee('slm nbr', false);

        // Yeterince yazınca bildirim gider ve ana listeye geçer.
        $this->postJson("/site/bakimeviara/destek/{$tid}/mesaj", ['guest_token' => $tok, 'body' => 'Babam için huzurevi bakıyorum'])->assertOk();
        $this->assertDatabaseHas('platform_notifications', ['notifiable_id' => $this->admin->id, 'type' => 'chat_message']);
        $this->assertDatabaseHas('chat_threads', ['id' => $tid, 'bildirildi' => true, 'unread_by_admin' => true]);
        $admin->get('/admin/canli-sohbet')->assertOk()->assertSee('05321112233', false);

        // Aynı tarayıcı telefonu yeniden yazmadan başka konuda devam edebilir.
        $this->postJson('/site/bakimeviara/destek/baslat', ['guest_token' => $tok, 'intent' => 'sohbet'])->assertOk();

        // Engelle: aynı tarayıcı da, aynı telefonla başka tarayıcı da sohbet açamaz/mesaj gönderemez.
        $admin->post("/admin/canli-sohbet/{$tid}/engelle")->assertRedirect();
        $this->postJson("/site/bakimeviara/destek/{$tid}/mesaj", ['guest_token' => $tok, 'body' => 'tekrar yazıyorum'])->assertStatus(403)->assertJson(['engelli' => true]);
        $this->postJson('/site/bakimeviara/destek/baslat', ['guest_token' => $tok, 'intent' => 'temsilci'])->assertStatus(403);
        $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'temsilci'] + $this->sohbetKimlik('05321112233'))->assertStatus(403);
        $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'temsilci'] + $this->sohbetKimlik('05329998877'))->assertOk();
        $admin->get("/admin/canli-sohbet/{$tid}")->assertOk()->assertSee('Engeli kaldır', false);

        // Engeli kaldır.
        $admin->delete("/admin/canli-sohbet/{$tid}/engelle")->assertRedirect();
        $this->postJson('/site/bakimeviara/destek/baslat', ['guest_token' => $tok, 'intent' => 'temsilci'])->assertOk();
    }

    // 19 Kasım 2026: çerezsiz giriş sayacı - kaynağa göre saatlik sayım, botlar sayılmaz.
    public function test_cerezsiz_giris_sayaci(): void
    {
        $this->post('/site/bakimeviara/giris-sayaci', ['r' => 'www.google.com.tr'])->assertNoContent();
        $this->post('/site/bakimeviara/giris-sayaci', ['r' => 'www.google.com'])->assertNoContent();
        $this->post('/site/bakimeviara/giris-sayaci', ['r' => ''])->assertNoContent();
        $this->post('/site/bakimeviara/giris-sayaci', ['r' => 'l.facebook.com'])->assertNoContent();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->post('/site/bakimeviara/giris-sayaci', ['r' => 'www.google.com']);
        // 7 Aralık 2026: Meta/Facebook ve Bing sayfa tarayıcıları (normal Chrome kimliğiyle gelseler de) sayılmaz.
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36';
        $this->withHeader('User-Agent', $chrome)->withServerVariables(['REMOTE_ADDR' => '173.252.87.36'])->post('/site/bakimeviara/giris-sayaci', ['r' => '']);
        $this->withHeader('User-Agent', $chrome)->withServerVariables(['REMOTE_ADDR' => '157.55.39.58'])->post('/site/bakimeviara/giris-sayaci', ['r' => '']);
        // Veri merkezi tarayıcısı sahte google.com kaynağıyla (Chiron) - arama motoru girişi sayılmaz.
        $this->withHeader('User-Agent', $chrome)->withServerVariables(['REMOTE_ADDR' => '195.64.124.214'])->post('/site/bakimeviara/giris-sayaci', ['r' => 'www.google.com']);
        $this->withHeader('User-Agent', 'meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)')->post('/site/bakimeviara/giris-sayaci', ['r' => '']);
        $this->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 (compatible; GoogleOther)')->post('/site/bakimeviara/giris-sayaci', ['r' => '']);

        $s = \App\Support\GirisSayaci::aralik(now()->format('YmdH'), now()->format('YmdH'));
        $this->assertSame(['toplam' => 4, 'arama' => 2, 'dogrudan' => 1, 'diger' => 1], $s['bakimeviara.com']);
        $this->assertSame('arama', \App\Support\GirisSayaci::kaynak('yandex.com.tr'));
        $this->assertSame('diger', \App\Support\GirisSayaci::kaynak('chatgpt.com'));
        $this->get('/site/bakimeviara')->assertSee('giris-sayaci', false);
    }

    public function test_ip_geo_lookup_service_returns_city_for_public_ip(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'success', 'city' => 'Bursa'])]);

        $service = new \App\Services\IpGeoLookupService();

        $this->assertSame('Bursa', $service->cityFromIp('8.8.8.8'));
    }

    public function test_ip_geo_lookup_service_skips_private_and_local_ips(): void
    {
        $service = new \App\Services\IpGeoLookupService();

        $this->assertNull($service->cityFromIp('127.0.0.1'));
        $this->assertNull($service->cityFromIp('192.168.1.5'));
        $this->assertNull($service->cityFromIp(null));
    }

    public function test_switching_chat_intent_creates_separate_thread_with_own_history(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);
        // Once "sohbet" niyetiyle baslayip mesaj yazar
        $sohbet = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'sohbet'] + $this->sohbetKimlik())->assertOk()->json();
        $this->postJson("/site/bakimeviara/destek/{$sohbet['thread_id']}/mesaj", [
            'guest_token' => $sohbet['guest_token'],
            'body' => 'Sohbet mesaji',
        ])->assertOk();

        // Ayni misafir (ayni guest_token) "dertlesme" niyetine gecer
        $dertlesme = $this->postJson('/site/bakimeviara/destek/baslat', [
            'guest_token' => $sohbet['guest_token'],
            'intent' => 'dertlesme',
        ])->assertOk()->json();

        // Farkli bir thread olmali, ve sohbet mesaji burada GORUNMEMELI
        $this->assertNotSame($sohbet['thread_id'], $dertlesme['thread_id']);
        $this->assertSame($sohbet['guest_token'], $dertlesme['guest_token']);
        $this->assertEmpty($dertlesme['messages']);

        $this->postJson("/site/bakimeviara/destek/{$dertlesme['thread_id']}/mesaj", [
            'guest_token' => $dertlesme['guest_token'],
            'body' => 'Dertlesme mesaji',
        ])->assertOk();

        // "sohbet"e geri donunce hala sadece kendi mesaji gorunmeli
        $resumeSohbet = $this->postJson('/site/bakimeviara/destek/baslat', [
            'guest_token' => $sohbet['guest_token'],
            'intent' => 'sohbet',
        ])->assertOk()->json();

        $this->assertSame($sohbet['thread_id'], $resumeSohbet['thread_id']);
        $this->assertCount(1, $resumeSohbet['messages']);
        $this->assertSame('Sohbet mesaji', $resumeSohbet['messages'][0]['body']);
    }

    public function test_admin_sees_sibling_threads_for_same_guest(): void
    {
        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);
        $sohbet = $this->postJson('/site/bakimeviara/destek/baslat', ['intent' => 'sohbet'] + $this->sohbetKimlik())->assertOk()->json();
        $dertlesme = $this->postJson('/site/bakimeviara/destek/baslat', [
            'guest_token' => $sohbet['guest_token'],
            'intent' => 'dertlesme',
        ])->assertOk()->json();

        $this->withSession(['admin_id' => $this->admin->id])
            ->get("/admin/canli-sohbet/{$sohbet['thread_id']}")
            ->assertOk()
            ->assertSee(route('admin.chat.show', $dertlesme['thread_id']), false);
    }

    public function test_detect_chat_section_matches_keywords_and_ignores_unrelated_text(): void
    {
        $this->assertSame('yasli-bakim', detect_chat_section('Annem icin huzurevi ariyorum')['slug']);
        $this->assertSame('cocuk', detect_chat_section('3 yasindaki cocugum icin kres bakiyorum')['slug']);
        $this->assertSame('rehabilitasyon', detect_chat_section('Felc sonrasi fizik tedavi lazim')['slug']);
        $this->assertNull(detect_chat_section('Merhaba nasilsiniz'));
    }

    public function test_family_google_login_signs_in_existing_account_by_email(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-existing-1',
            'name' => 'Demo Aile',
            'email' => $this->family->email,
            'avatar' => 'https://example.com/avatar.jpg',
        ]));

        $this->get('/site/bakimevibul/aile/google-callback')
            ->assertRedirect('/site/bakimevibul/aile/panel');

        $this->assertSame($this->family->id, session('family_user_id'));
        $this->family->refresh();
        $this->assertSame('g-existing-1', $this->family->google_id);
        $this->assertSame('https://example.com/avatar.jpg', $this->family->avatar_url);
    }

    public function test_family_google_signup_requires_phone_and_consent_then_creates_account(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-new-1',
            'name' => 'Yeni Google Aile',
            'email' => 'yeni-google-aile@test.local',
            'avatar' => 'https://example.com/new-avatar.jpg',
        ]));

        $this->get('/site/bakimevibul/aile/google-callback')
            ->assertRedirect('/site/bakimevibul/aile/google-tamamla');

        $this->assertNull(session('family_user_id'));
        $this->assertIsArray(session('family_google_pending'));

        $this->get('/site/bakimevibul/aile/google-tamamla')->assertOk()->assertSee('Yeni Google Aile');

        $this->post('/site/bakimevibul/aile/google-tamamla', [
            'phone' => '05551234567',
            'signup_city' => $this->city->name,
            'age' => '35',
            'consent' => '1',
        ])->assertRedirect('/site/bakimevibul/aile/panel');

        $family = FamilyUser::where('email', 'yeni-google-aile@test.local')->firstOrFail();
        $this->assertSame('g-new-1', $family->google_id);
        $this->assertSame('https://example.com/new-avatar.jpg', $family->avatar_url);
        $this->assertSame('05551234567', $family->phone);
        $this->assertNotNull($family->consent_accepted_at);
        $this->assertNotNull($family->email_verified_at);
        $this->assertSame($family->id, session('family_user_id'));
        $this->assertNull(session('family_google_pending'));
    }

    // 18 Kasım 2026: şehir ve yaş zorunlu - eksikse hesap açılmaz.
    public function test_aile_kaydi_sehir_ve_yas_olmadan_reddedilir(): void
    {
        $this->post('/site/bakimevibul/aile/kayit', [
            'name' => 'Eksik Aile', 'email' => 'eksik@test.local', 'phone' => '05559990001',
            'password' => 'Sifre12345!', 'password_confirmation' => 'Sifre12345!', 'consent' => '1',
            'signup_city' => 'Olmayan Şehir', 'age' => '12',
        ])->assertSessionHasErrors(['signup_city', 'age']);
        $this->post('/site/bakimevibul/aile/kayit', [
            'name' => 'Eksik Aile', 'email' => 'eksik@test.local', 'phone' => '05559990001',
            'password' => 'Sifre12345!', 'password_confirmation' => 'Sifre12345!', 'consent' => '1',
        ])->assertSessionHasErrors(['signup_city', 'age']);
        $this->assertNull(FamilyUser::where('email', 'eksik@test.local')->first());
        $this->get('/site/bakimevibul/aile/kayit')->assertOk()->assertSee('name="signup_city"', false)->assertSee('name="age"', false);
    }

    public function test_family_google_signup_without_consent_is_rejected(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-new-2',
            'name' => 'Rizasiz Aile',
            'email' => 'rizasiz-aile@test.local',
        ]));

        $this->get('/site/bakimevibul/aile/google-callback');

        $this->post('/site/bakimevibul/aile/google-tamamla', [
            'phone' => '05551234567',
        ])->assertSessionHasErrors('consent');

        $this->assertNull(FamilyUser::where('email', 'rizasiz-aile@test.local')->first());
    }

    public function test_facility_google_login_signs_in_existing_active_account_by_email(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-facility-1',
            'name' => 'Demo Kurum',
            'email' => $this->facilityUser->email,
            'avatar' => 'https://example.com/facility-avatar.jpg',
        ]));

        $this->get('/site/bakimevibul/kurum-panel/google-callback')
            ->assertRedirect('/site/bakimevibul/kurum-panel/panel');

        $this->assertSame($this->facilityUser->id, session('facility_user_id'));
        $this->facilityUser->refresh();
        $this->assertSame('g-facility-1', $this->facilityUser->google_id);
        $this->assertSame('https://example.com/facility-avatar.jpg', $this->facilityUser->avatar_url);
    }

    public function test_facility_google_login_rejects_unmatched_email_without_creating_account(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-facility-unknown',
            'name' => 'Bilinmeyen Kurum',
            'email' => 'kayitsiz-kurum@test.local',
        ]));

        $this->get('/site/bakimevibul/kurum-panel/google-callback')
            ->assertRedirect('/site/bakimevibul/kurum-panel/giris');

        $this->assertNull(session('facility_user_id'));
        $this->assertNull(FacilityUser::where('email', 'kayitsiz-kurum@test.local')->first());
    }

    public function test_facility_google_login_rejects_suspended_account(): void
    {
        $this->facilityUser->update(['status' => 'suspended']);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-facility-suspended',
            'name' => 'Askidaki Kurum',
            'email' => $this->facilityUser->email,
        ]));

        $this->get('/site/bakimevibul/kurum-panel/google-callback')
            ->assertRedirect('/site/bakimevibul/kurum-panel/giris');

        $this->assertNull(session('facility_user_id'));
    }

    public function test_facility_registration_google_prefill_redirects_with_name_and_email(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'g-facility-1',
            'name' => 'Kurum Yetkilisi',
            'email' => 'yetkili@test.local',
        ]));

        $response = $this->get('/site/bakimevibul/kurum-kaydi/google-callback');
        $response->assertRedirect();
        $this->assertStringContainsString('/site/bakimevibul/kurum-kaydi?', $response->headers->get('Location'));
        $this->assertStringContainsString('applicant_google_name=Kurum', $response->headers->get('Location'));
        $this->assertStringContainsString('applicant_google_email=yetkili%40test.local', $response->headers->get('Location'));
    }

    public function test_health_check_endpoint_reports_ok(): void
    {
        // 22 Eylul 2026: bkz. test_health_check_ignores_never_run_jobs_but_
        // fails_on_truly_overdue_ones ayni tarihli yorum - tam paket
        // calisirken baska bir testten kalintili bir "gecikmis" ScheduledJobRun
        // satiri sizip bu testi arada 503'e dusurebiliyordu. Ayni acik
        // temizlik burada da uygulanir.
        \App\Models\ScheduledJobRun::query()->delete();

        $this->get('/_saglik')
            ->assertOk()
            ->assertJson(['status' => 'ok'])
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.socialite', 'ok');
    }

    public function test_ops_endpoint_is_disabled_without_secret_configured(): void
    {
        config(['platform.ops_secret' => '']);

        $this->postJson('/_ops/migrate', [], ['Authorization' => 'Bearer anything'])
            ->assertForbidden();
    }

    public function test_ops_endpoint_rejects_wrong_secret(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);

        $this->postJson('/_ops/migrate', [], ['Authorization' => 'Bearer yanlis-sifre'])
            ->assertForbidden();
    }

    public function test_ops_endpoint_rejects_unknown_action_even_with_correct_secret(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);

        $this->postJson('/_ops/rm-rf', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertNotFound();
    }

    public function test_ops_endpoint_runs_cache_refresh_with_correct_secret(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);

        $this->postJson('/_ops/cache-refresh', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk();
    }

    public function test_ops_endpoint_runs_package_discover_with_correct_secret(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);

        $this->postJson('/_ops/package-discover', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk();
    }

    public function test_admin_can_set_ministry_verification_badge_and_it_shows_on_card_and_detail(): void
    {
        $payload = [
            'name' => $this->elderlyFacility->name,
            'city_id' => $this->elderlyFacility->city_id,
            'facility_category_id' => $this->elderlyFacility->facility_category_id,
            'ministry_verification' => 'verified',
            // Gercek admin formunda checkbox onceden isaretli geldigi icin
            // (bkz. form.blade.php @checked(...)) normal bir kaydetmede bu
            // her zaman gonderilir; yoksa update() is_published'i false'a ceker.
            'is_published' => '1',
        ];

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->elderlyFacility->id, $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('facilities', [
            'id' => $this->elderlyFacility->id,
            'ministry_verification' => 'verified',
        ]);

        $this->get('/site/bakimevleri/kurumlar?bolum=yasli-bakim')
            ->assertSee('Bakanlık: Doğrulandı (Özel)');

        $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)
            ->assertSee('Bakanlık: Doğrulandı (Özel)');
    }

    public function test_family_unread_notification_count_endpoint(): void
    {
        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevibul/aile/bildirimler/sayi')
            ->assertOk()
            ->assertJson(['count' => 0]);

        PlatformNotification::create([
            'notifiable_type' => FamilyUser::class,
            'notifiable_id' => $this->family->id,
            'type' => 'quote_received',
            'title' => 'Yeni teklif',
        ]);

        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevibul/aile/bildirimler/sayi')
            ->assertOk()
            ->assertJson(['count' => 1]);
    }

    public function test_facility_unread_notification_count_endpoint(): void
    {
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimevibul/kurum-panel/bildirimler/sayi')
            ->assertOk()
            ->assertJson(['count' => 0]);

        PlatformNotification::create([
            'notifiable_type' => FacilityUser::class,
            'notifiable_id' => $this->facilityUser->id,
            'type' => 'offer_request',
            'title' => 'Yeni talep',
        ]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimevibul/kurum-panel/bildirimler/sayi')
            ->assertOk()
            ->assertJson(['count' => 1]);
    }

    public function test_family_dashboard_includes_notification_reminder_script_but_public_pages_dont(): void
    {
        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevibul/aile/panel')
            ->assertOk()
            ->assertSee('js-notify-reminder-wrap', false);

        $this->flushSession();

        $this->get('/site/bakimevibul/')
            ->assertOk()
            ->assertDontSee('js-notify-reminder-wrap', false);
    }

    public function test_analytics_scripts_only_render_when_ids_configured(): void
    {
        config(['services.google_analytics.id' => null, 'services.meta_pixel.id' => null]);
        $this->get('/site/bakimevibul/')
            ->assertOk()
            ->assertDontSee('googletagmanager.com/gtag', false)
            ->assertDontSee('fbevents.js', false);

        \Illuminate\Support\Facades\Cache::flush();
        config(['services.google_analytics.id' => 'G-TEST123', 'services.meta_pixel.id' => '123456789']);
        $this->get('/site/bakimevibul/')
            ->assertOk()
            ->assertSee('googletagmanager.com/gtag/js?id=G-TEST123', false)
            ->assertSee('fbevents.js', false)
            ->assertSee("fbq('init', \"123456789\")", false);
    }

    public function test_ops_endpoint_runs_log_tail_with_correct_secret(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);

        $this->postJson('/_ops/log-tail', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk();
    }

    public function test_ops_endpoint_runs_sentry_test_with_correct_secret(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);

        // DSN test ortaminda bos - komut basarisiz donse bile (gonderecek DSN
        // yok) uc nokta cokmemeli, sadece komutun ciktisini dondurmeli.
        $this->postJson('/_ops/sentry-test', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk();
    }

    public function test_ops_endpoint_reports_queue_status_with_correct_secret(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);

        $this->postJson('/_ops/queue-status', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk()
            ->assertSee('bekleyen=0');
    }

    public function test_ops_endpoint_runs_queue_work_and_processes_pending_jobs(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre', 'queue.default' => 'database']);

        // 3 Agustos 2026: notify_user() artik mail'i sendNow ile senkron
        // gonderdigi icin (kuyruga hic girmiyor) is kuyrugunu doldurmuyor -
        // /_ops/queue-work'un GERCEKTEN bekleyen bir isi isleyip
        // dusurdugunu test etmek icin dogrudan bir dummy is kuyruklaniyor.
        dispatch(function () {
            \Illuminate\Support\Facades\Log::info('queue-work testi: dummy is calisti');
        });
        $this->assertDatabaseCount('jobs', 1);

        $this->postJson('/_ops/queue-work', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_ops_endpoint_queue_test_dispatches_a_real_queued_job(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre', 'queue.default' => 'database']);

        $this->postJson('/_ops/queue-test', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk()
            ->assertSee('bekleyen=1');

        $this->assertDatabaseCount('jobs', 1);
    }

    // 12 Agustos 2026: kullanicinin talebi uzerine eklenen yeni ozellikler
    // icin testler (yorum cevaplama, ekip yonetimi, bildirim tercihleri,
    // mesajlasma polling, yorum daveti, gunluk performans anlik goruntusu).

    public function test_facility_owner_can_reply_to_approved_review_and_it_shows_publicly(): void
    {
        $review = FacilityReview::create([
            'facility_id' => $this->childFacility->id,
            'family_user_id' => $this->family->id,
            'brand' => 'bakimeviara',
            'reviewer_name' => $this->family->name,
            'rating' => 5,
            'body' => 'Harika bir kurum.',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/yorumlar')
            ->assertOk()
            ->assertSee('Harika bir kurum.');

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/yorumlar/'.$review->id.'/cevapla', [
                'facility_reply' => 'Teşekkür ederiz!',
            ])->assertRedirect();

        $this->assertSame('Teşekkür ederiz!', $review->fresh()->facility_reply);
        $this->assertNotNull($review->fresh()->facility_replied_at);

        $this->get('/site/bakimeviara/kurumlar/'.$this->childFacility->slug)
            ->assertOk()
            ->assertSee('Kurum Yanıtı')
            ->assertSee('Teşekkür ederiz!');
    }

    public function test_facility_cannot_reply_to_another_facilitys_review(): void
    {
        $review = FacilityReview::create([
            'facility_id' => $this->elderlyFacility->id,
            'family_user_id' => $this->family->id,
            'brand' => 'bakimevleri',
            'reviewer_name' => $this->family->name,
            'rating' => 4,
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        // $this->facilityUser childFacility'ye ait, elderlyFacility'ye degil.
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimevleri/kurum-panel/yorumlar/'.$review->id.'/cevapla', [
                'facility_reply' => 'Yetkisiz cevap',
            ])->assertForbidden();

        $this->assertNull($review->fresh()->facility_reply);
    }

    public function test_facility_owner_can_add_and_remove_staff_member(): void
    {
        Mail::fake();

        $this->assertSame('owner', $this->facilityUser->role);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/ekip', [
                'name' => 'Yeni Personel',
                'email' => 'personel@test.local',
            ])->assertRedirect();

        $staff = FacilityUser::where('email', 'personel@test.local')->firstOrFail();
        $this->assertSame('staff', $staff->role);
        $this->assertSame($this->childFacility->id, $staff->facility_id);
        $this->assertTrue($staff->must_change_password);

        Mail::assertSent(FacilityStaffInvitedMail::class, fn ($mail) => $mail->hasTo('personel@test.local'));

        // FacilityUserAuth middleware'i e-posta dogrulanmamis her istegi
        // dogrulama sayfasina yonlendirir (bkz. o middleware) - burada rol
        // bazli yetki mantigini test ettigimiz icin (e-posta dogrulama
        // akisini degil) personeli elle dogrulanmis sayiyoruz.
        $staff->update(['email_verified_at' => now()]);

        // Personel ekip yonetimi ekranina giremez (sadece owner).
        $this->withSession(['facility_user_id' => $staff->id])
            ->get('/site/bakimeviara/kurum-panel/ekip')
            ->assertForbidden();

        // Ama panelin geri kalanina (dashboard) erisebilir.
        $this->withSession(['facility_user_id' => $staff->id])
            ->get('/site/bakimeviara/kurum-panel/panel')
            ->assertOk();

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->delete('/site/bakimeviara/kurum-panel/ekip/'.$staff->id)
            ->assertRedirect();

        $this->assertNull(FacilityUser::find($staff->id));
    }

    public function test_staff_cannot_manage_team(): void
    {
        $staff = FacilityUser::create([
            'facility_id' => $this->childFacility->id,
            'role' => 'staff',
            'name' => 'Personel',
            'email' => 'personel2@test.local',
            'password' => Hash::make('Personel12345!'),
            'must_change_password' => false,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->withSession(['facility_user_id' => $staff->id])
            ->post('/site/bakimeviara/kurum-panel/ekip', ['name' => 'X', 'email' => 'x@test.local'])
            ->assertForbidden();
    }

    public function test_push_unsubscribe_requires_ownership_and_cannot_delete_others_subscription(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi denetimde bulunan gercek
        // hata - store() ile FARKLI olarak destroy() hicbir oturum/sahiplik
        // kontrolu yapmiyordu. endpoint degerini bilen HERHANGI bir istemci
        // (oturum acik olsun olmasin) baskasinin aboneligini silebiliyordu.
        $subscription = \App\Models\PushSubscription::create([
            'subscribable_type' => FamilyUser::class,
            'subscribable_id' => $this->family->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/test-endpoint-123',
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/test-endpoint-123'),
            'public_key' => 'test-public-key',
            'auth_token' => 'test-auth-token',
            'content_encoding' => 'aes128gcm',
        ]);

        // Oturum acmadan (veya baska bir aile olarak) silme denemesi
        // reddedilmeli, kayit YERINDE kalmali.
        $this->post('/site/bakimeviara/push/abonelikten-cik', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/test-endpoint-123',
        ])->assertStatus(401);
        $this->assertDatabaseHas('push_subscriptions', ['id' => $subscription->id]);

        // Gercek sahibi kendi aboneligini basariyla silebilmeli.
        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimeviara/push/abonelikten-cik', [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/test-endpoint-123',
            ])->assertOk();
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $subscription->id]);
    }

    public function test_family_can_disable_email_channel_for_a_notification_type(): void
    {
        Mail::fake();

        $this->withSession(['family_user_id' => $this->family->id])
            ->put('/site/bakimeviara/aile/profil/bildirim-tercihleri', [
                'notifications' => ['quotes' => ['push' => '1']], // email alani gonderilmedi = checkbox isaretsiz
            ])->assertRedirect();

        $this->family->refresh();
        $this->assertFalse($this->family->notification_preferences['quote_received']['email']);
        $this->assertTrue($this->family->notification_preferences['quote_received']['push']);

        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Tercih Testi'));
        $request->update(['family_user_id' => $this->family->id]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/teklif-ver', [
                'price' => 9000,
                'price_period' => 'monthly',
            ]);

        // Uygulama-ici bildirim yine olusmali, sadece e-posta kanali susturulmali.
        $this->assertDatabaseHas('platform_notifications', [
            'notifiable_type' => FamilyUser::class,
            'notifiable_id' => $this->family->id,
            'type' => 'quote_received',
        ]);
        // 18 Ekim 2026: sahipli kurum teklif verince adminlere de e-posta gider
        // (owner_activity) - susturulması gereken yalnızca AİLEYE giden e-posta.
        Mail::assertNotSent(NotificationMail::class, fn ($mail) => $mail->hasTo($this->family->email));
    }

    public function test_facility_message_poll_returns_only_messages_after_given_id(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Poll Testi'));
        $request->update(['facility_id' => $this->childFacility->id]);

        $first = Message::create(['offer_request_id' => $request->id, 'sender_type' => 'family', 'sender_id' => $this->family->id, 'body' => 'Birinci mesaj']);
        $second = Message::create(['offer_request_id' => $request->id, 'sender_type' => 'family', 'sender_id' => $this->family->id, 'body' => 'İkinci mesaj']);

        $response = $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->getJson('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/mesajlar/yeni?after_id='.$first->id);

        $response->assertOk();
        $this->assertCount(1, $response->json('messages'));
        $this->assertSame('İkinci mesaj', $response->json('messages.0.body'));
        $this->assertSame($second->id, $response->json('messages.0.id'));
    }

    public function test_facility_message_store_returns_json_message_when_ajax_requested(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'AJAX Testi'));
        $request->update(['facility_id' => $this->childFacility->id]);

        $response = $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->postJson('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/mesajlar', ['body' => 'Merhaba']);

        $response->assertOk();
        $this->assertSame('Merhaba', $response->json('message.body'));
        $this->assertSame('facility', $response->json('message.sender_type'));
    }

    public function test_facility_message_containing_phone_number_is_blocked_before_quote_accepted(): void
    {
        // 2 Eylul 2026: kullanicinin talebi - "aileler beni devre disi
        // birakmasin". Teklif kabul edilmeden once telefon/e-posta/WhatsApp
        // paylasimi engellenmeli (bkz. message_contains_contact_info()
        // helpers.php), Airbnb/Upwork'un kullandigi ayni yontem.
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Telefon Testi'));
        $request->update(['facility_id' => $this->childFacility->id]);

        $response = $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->postJson('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/mesajlar', [
                'body' => 'Beni 0532 123 45 67 numaramdan arayabilirsiniz',
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('messages', ['offer_request_id' => $request->id]);
    }

    public function test_family_message_containing_phone_number_is_blocked_before_quote_accepted(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Aile Telefon Testi'));
        $request->update(['facility_id' => $this->childFacility->id, 'family_user_id' => $this->family->id]);

        $response = $this->withSession(['family_user_id' => $this->family->id])
            ->postJson('/site/bakimeviara/aile/talep/'.$request->id.'/mesajlar', [
                'body' => 'whatsapp: 0532 123 45 67',
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('messages', ['offer_request_id' => $request->id]);
    }

    public function test_message_containing_phone_number_is_allowed_after_quote_accepted(): void
    {
        // Kabulden sonra kisitlama kalkar - o noktada zaten kurum
        // sozlesmesindeki koruma suresi maddesi (Sistem Kaydi) devrede.
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Kabul Sonrasi Testi'));
        $request->update(['facility_id' => $this->childFacility->id, 'family_user_id' => $this->family->id]);
        $quote = Quote::create([
            'offer_request_id' => $request->id,
            'facility_id' => $this->childFacility->id,
            'facility_user_id' => $this->facilityUser->id,
            'price' => 5000,
            'price_period' => 'monthly',
            'status' => 'accepted',
        ]);
        $request->update(['accepted_quote_id' => $quote->id]);

        $response = $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->postJson('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/mesajlar', [
                'body' => 'Beni 0532 123 45 67 numaramdan arayabilirsiniz',
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('messages', ['offer_request_id' => $request->id, 'body' => 'Beni 0532 123 45 67 numaramdan arayabilirsiniz']);
    }

    public function test_message_without_contact_info_is_never_blocked(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Normal Mesaj Testi'));
        $request->update(['facility_id' => $this->childFacility->id]);

        $response = $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->postJson('/site/bakimeviara/kurum-panel/talep/'.$request->id.'/mesajlar', [
                'body' => 'Merhaba, aylık ücretimiz 15000 TL, 15.09.2026 tarihinde başlayabiliriz.',
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('messages', ['offer_request_id' => $request->id]);
    }

    public function test_review_invitation_command_notifies_eligible_family_only_once(): void
    {
        Mail::fake();

        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Davet Testi'));
        $quote = Quote::create([
            'offer_request_id' => $request->id,
            'facility_id' => $this->childFacility->id,
            'facility_user_id' => $this->facilityUser->id,
            'price' => 5000,
            'price_period' => 'monthly',
            'status' => 'accepted',
        ]);

        // Eloquent update() 'updated_at'i otomatik simdiki zamana cektigi
        // icin (3 gunluk esigi test edebilmek amaciyla) DB::table ile
        // dogrudan gecmis bir tarih yaziyoruz.
        DB::table('offer_requests')->where('id', $request->id)->update([
            'accepted_quote_id' => $quote->id,
            'family_user_id' => $this->family->id,
            'updated_at' => now()->subDays(5),
        ]);

        $this->artisan('reviews:invite-families')->assertSuccessful();

        $this->assertDatabaseHas('platform_notifications', [
            'notifiable_type' => FamilyUser::class,
            'notifiable_id' => $this->family->id,
            'type' => 'review_invite',
        ]);
        $this->assertNotNull($request->fresh()->review_invited_at);

        $countBefore = PlatformNotification::count();
        $this->artisan('reviews:invite-families');
        $this->assertSame($countBefore, PlatformNotification::count(), 'Ayni talebe ikinci kez davet gitmemeli.');
    }

    public function test_review_invitation_command_skips_family_that_already_reviewed(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Zaten Yorumlu'));
        $quote = Quote::create([
            'offer_request_id' => $request->id,
            'facility_id' => $this->childFacility->id,
            'facility_user_id' => $this->facilityUser->id,
            'price' => 5000,
            'price_period' => 'monthly',
            'status' => 'accepted',
        ]);
        DB::table('offer_requests')->where('id', $request->id)->update([
            'accepted_quote_id' => $quote->id,
            'family_user_id' => $this->family->id,
            'updated_at' => now()->subDays(5),
        ]);

        FacilityReview::create([
            'facility_id' => $this->childFacility->id,
            'family_user_id' => $this->family->id,
            'brand' => 'bakimeviara',
            'reviewer_name' => $this->family->name,
            'rating' => 5,
            'status' => 'pending',
        ]);

        $this->artisan('reviews:invite-families');

        $this->assertDatabaseMissing('platform_notifications', [
            'notifiable_type' => FamilyUser::class,
            'notifiable_id' => $this->family->id,
            'type' => 'review_invite',
        ]);
        $this->assertNotNull($request->fresh()->review_invited_at);
    }

    public function test_snapshot_command_records_daily_stats_only_for_claimed_facilities(): void
    {
        $this->childFacility->update(['views_count' => 42, 'favorites_count' => 3]);

        $this->artisan('facility:snapshot-daily-stats')->assertSuccessful();

        // 'date' sutunu sqlite'da tam datetime string olarak saklanabiliyor
        // (ör. "2026-08-12 00:00:00") - assertDatabaseHas'in tam metin
        // eslesmesi yerine model uzerinden (cast'lenmis) dogruluyoruz.
        $stat = FacilityDailyStat::where('facility_id', $this->childFacility->id)
            ->whereDate('date', now()->toDateString())
            ->first();

        $this->assertNotNull($stat);
        $this->assertSame(42, $stat->views_count);
        $this->assertSame(3, $stat->favorites_count);

        $this->assertDatabaseMissing('facility_daily_stats', ['facility_id' => $this->rehabFacility->id]);
    }

    public function test_facility_dashboard_shows_performance_trend_with_lead_value(): void
    {
        FacilityDailyStat::create([
            'facility_id' => $this->childFacility->id,
            'date' => now()->subDays(10)->toDateString(),
            'views_count' => 10,
            'favorites_count' => 0,
            'offer_requests_count' => 1,
            'quotes_sent_count' => 1,
            'quotes_accepted_count' => 0,
        ]);
        FacilityDailyStat::create([
            'facility_id' => $this->childFacility->id,
            'date' => now()->toDateString(),
            'views_count' => 25,
            'favorites_count' => 1,
            'offer_requests_count' => 2,
            'quotes_sent_count' => 2,
            'quotes_accepted_count' => 1,
        ]);

        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Deger Testi'));
        Quote::create([
            'offer_request_id' => $request->id,
            'facility_id' => $this->childFacility->id,
            'facility_user_id' => $this->facilityUser->id,
            'price' => 7500,
            'price_period' => 'monthly',
            'status' => 'accepted',
        ]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/panel')
            ->assertOk()
            ->assertSee('Performans Trendi')
            ->assertSee('7.500')
            ->assertSee('Bu ay kabul edilen tekliflerin toplam değeri');
    }

    public function test_marking_a_gallery_image_as_viewed_increments_its_counter_and_shows_on_dashboard(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/gorsel-test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='));
        $image = FacilityImage::create(['facility_id' => $this->childFacility->id, 'path' => 'facilities/gorsel-test.png', 'sort_order' => 0]);

        $this->postJson('/site/bakimeviara/kurumlar/'.$this->childFacility->slug.'/gorsel/'.$image->id.'/goruntulendi')
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(1, $image->fresh()->views_count);

        // Baska bir kuruma ait gorsel icin 404 donmeli (kurum-gorsel eslesmesi kontrolu).
        $this->postJson('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug.'/gorsel/'.$image->id.'/goruntulendi')
            ->assertNotFound();

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/panel')
            ->assertOk()
            ->assertSee('En Çok İlgi Gören Görselleriniz')
            ->assertSee('1 görüntülenme');
    }

    public function test_admin_facilities_filter_form_has_no_duplicate_status_field(): void
    {
        $response = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurumlar?status=claimed');

        $response->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'name="status"'));
    }

    public function test_admin_facilities_status_filter_separates_pre_registered_broker_managed_and_claimed(): void
    {
        // 3 Eylul 2026: kullanicinin talebi - kamu/belediye/vakif kurumlari
        // veritabanindan zaten ayiklandigi icin anlamsizlasan "Kuruluş
        // Türleri" filtresi kaldirilip, yerine kullanicinin gercekten
        // kullandigi 3 durumu (Ön Kayıt / Anlaşmalı / Sahipli) ayirt eden
        // tek bir filtre kondu (bkz. FacilityController::filteredQuery()
        // ayni tarihli yorum). is_claimed VE is_broker_managed birbirinden
        // bagimsiz oldugu icin (bkz. Admin\BrokerController::toggleFacility()
        // yorumu) sahiplenilmis-VE-anlasmali bir kurumun "Sahipli" degil
        // "Anlaşmalı" filtresinde cikmasi gerekir.
        $this->rehabFacilityClaimed->update(['is_broker_managed' => true]);

        $this->assertFalse($this->rehabFacility->is_claimed);
        $this->assertFalse((bool) $this->rehabFacility->is_broker_managed);
        $this->assertTrue($this->childFacility->is_claimed);
        $this->assertFalse((bool) $this->childFacility->is_broker_managed);
        $this->assertTrue($this->rehabFacilityClaimed->is_claimed);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=pre_registered')
            ->assertOk()
            ->assertSee('Rehab Kurum', false)
            ->assertDontSee('Cocuk Kurum', false)
            ->assertDontSee('Rehab Kurum Onayli', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=broker_managed')
            ->assertOk()
            ->assertSee('Rehab Kurum Onayli', false)
            ->assertSee('🤝 Anlaşmalı', false)
            ->assertDontSee('Cocuk Kurum', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar?status=claimed')
            ->assertOk()
            ->assertSee('Cocuk Kurum', false)
            ->assertDontSee('Rehab Kurum Onayli', false);

        // Eski "Kuruluş Türleri" filtresi (ozel/kamu/belediye/vakif) artik yok.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar')
            ->assertOk()
            ->assertDontSee('Tüm Kuruluş Türleri')
            ->assertSee('Kurum Durumu: Tümü');
    }

    // 22 Eylul 2026: kullanicinin talebi - "abonelik" ozelligi. Sahiplenilmemis
    // VE anlasmali olmayan bir kurum, admin tarafindan abone yapilinca
    // odeme suresi boyunca telefon/WhatsApp butonlari aktif olur, suresi
    // dolunca (ayri bir "aktif" bayragi olmadan, canli hesaplanarak) otomatik
    // gizlenir.
    public function test_admin_can_enable_and_extend_facility_subscription(): void
    {
        $facility = $this->rehabFacility;
        $this->assertFalse($facility->is_claimed);
        $this->assertFalse((bool) $facility->is_broker_managed);

        // 23 Eylul 2026: kullanicinin bildirdigi gercek hata - "Abone Yap"
        // eskiden HEMEN "simdi+1 ay" yaziyordu, "Odeme Aldim" da AYRICA
        // ustune 1 ay daha ekleyince ayni kurum ilk gunde 2 aylik sureye
        // sahip oluyordu. Artik "Abone Yap" SADECE panele ekler (suresiz),
        // butonlar HENUZ aktif olmaz - sure sadece ilk "Odeme Aldim"
        // tiklamasinda baslar.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.facilities.subscription.enable', $facility), ['plan' => 'monthly', 'amount' => 250])
            ->assertRedirect();

        $facility->refresh();
        $this->assertTrue($facility->is_subscribed);
        $this->assertSame('monthly', $facility->subscription_plan);
        $this->assertSame(250.0, $facility->subscription_amount);
        $this->assertNull($facility->subscription_paid_until);
        $this->assertFalse($facility->isActiveSubscriber());

        // Ilk "Odeme aldim" - sure BURADA baslar (simdiden +1 ay).
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.facilities.subscription.extend', $facility), ['amount' => 300])
            ->assertRedirect();

        $facility->refresh();
        $this->assertTrue($facility->isActiveSubscriber());
        $this->assertEqualsWithDelta(now()->addMonth()->timestamp, $facility->subscription_paid_until->timestamp, 86400);
        $this->assertSame(300.0, $facility->subscription_amount);

        // Ikinci "Odeme aldim" - kalan gunler kaybolmadan uzatilmali (mevcut
        // bitis tarihinin ustune eklenir, bugunun degil).
        $previousPaidUntil = $facility->subscription_paid_until->copy();
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.facilities.subscription.extend', $facility), ['amount' => 300])
            ->assertRedirect();

        $facility->refresh();
        $this->assertEqualsWithDelta($previousPaidUntil->copy()->addMonth()->timestamp, $facility->subscription_paid_until->timestamp, 86400);
        $this->assertSame(300.0, $facility->subscription_amount);

        // Abone kurumlar sayfasinda gorunmeli, guncel ucretle birlikte.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/abone-kurumlar')
            ->assertOk()
            ->assertSee($facility->name)
            ->assertSee('300 TL')
            ->assertSee('Aktif');

        // Iptal edince aboneler listesinden dusmeli.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.facilities.subscription.cancel', $facility))
            ->assertRedirect();

        $facility->refresh();
        $this->assertFalse($facility->is_subscribed);
        $this->assertFalse($facility->isActiveSubscriber());

        // 22 Eylul 2026: "$facility->name" sayfada baska bir yerde de
        // (ör. admin layout'taki son islemler/aktivite widget'inda,
        // log_admin_event() cagrilarindan) MESRU sekilde gorunebilir -
        // burada SADECE abone tablosunun bos oldugunu ("Henüz abone kurum
        // yok.") kontrol etmek dogru/spesifik sinama.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/abone-kurumlar')
            ->assertOk()
            ->assertSee('Henüz abone kurum yok.');
    }

    // 24 Eylul 2026: kullanicinin talebi - sahipli ve anlasmali kurumlar da abone
    // olabilmeli, odemesi gecerliyken "Yardimsever Kurum" etiketi almali.
    public function test_claimed_and_broker_managed_facilities_can_subscribe_and_get_badge(): void
    {
        $this->rehabFacility->update(['is_broker_managed' => true]);

        foreach ([$this->childFacility, $this->rehabFacility] as $facility) {
            $this->withSession(['admin_id' => $this->admin->id])
                ->post(route('admin.facilities.subscription.enable', $facility), ['plan' => 'monthly'])
                ->assertRedirect();

            $facility->refresh();
            $this->assertTrue($facility->is_subscribed);
            $this->assertFalse($facility->isActiveSubscriber());

            // Odeme alinmadan etiket YOK
            $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)
                ->assertOk()
                ->assertDontSee('Yardımsever Kurum');

            $this->withSession(['admin_id' => $this->admin->id])
                ->post(route('admin.facilities.subscription.extend', $facility), ['amount' => 100])
                ->assertRedirect();

            $facility->refresh();
            $this->assertTrue($facility->isActiveSubscriber());
            $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)
                ->assertOk()
                ->assertSee('Yardımsever Kurum');
        }
    }

    public function test_active_subscriber_shows_phone_and_whatsapp_lapsed_subscriber_does_not(): void
    {
        $facility = $this->rehabFacility;
        $facility->update(['phone' => '05321234567']);

        // Abone degilken: sadece talep formu, telefon/WhatsApp yok.
        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)
            ->assertOk()
            ->assertDontSee('Hemen Ara')
            ->assertDontSee('WhatsApp\'tan Yaz', false);

        $facility->update([
            'is_subscribed' => true,
            'subscription_plan' => 'monthly',
            'subscription_started_at' => now(),
            'subscription_paid_until' => now()->addMonth()->toDateString(),
        ]);

        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)
            ->assertOk()
            ->assertSee('Hemen Ara')
            ->assertSee('WhatsApp\'tan Yaz', false);

        // Odeme suresi GECMISSE (dun dolmus) butonlar otomatik gizlenmeli -
        // ayri bir gece gorevi beklemeden, sayfa her yuklendiginde canli kontrol edilir.
        $facility->update(['subscription_paid_until' => now()->subDay()->toDateString()]);

        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)
            ->assertOk()
            ->assertDontSee('Hemen Ara')
            ->assertDontSee('WhatsApp\'tan Yaz', false);
    }

    // 22 Eylul 2026: kullanicinin talebi - aktif abone kurumlar artik
    // anlasmali/sahiplenilmis kurumlarla AYNI buyuk karti kullanir (kucuk
    // mini-karta dusmez), "Yardımsever Kurum" rozetiyle.
    public function test_active_subscriber_shows_full_card_with_charitable_badge(): void
    {
        $facility = $this->rehabFacility;
        $facility->update([
            'is_subscribed' => true,
            'subscription_plan' => 'yearly',
            'subscription_started_at' => now(),
            'subscription_paid_until' => now()->addYear()->toDateString(),
        ]);

        $response = $this->get('/site/bakimeviara/kurumlar?bolum=rehabilitasyon')->assertOk();
        $response->assertSee('Yardımsever Kurum', false);
        // Buyuk kart kullanildigini (mini-kartin kendine ozgu sarmalayicisi
        // DEGIL) dogrular - bkz. test_claimed_facility_card_uses_full_layout...
        $response->assertSee('Hemen Ücret Sor', false);
    }

    public function test_data_quality_page_detects_and_fixes_issues(): void
    {
        $kresCategory = FacilityCategory::create(['name' => 'Kreş ve Anaokulu', 'slug' => 'kres-ve-anaokulu', 'brand_scope' => 'cocuk-bakim']);
        $miscategorized = $this->facility('Merkez Kreş ve Anaokulu', $this->elderlyCategory, false);
        // 13 Agustos 2026: SQLite'in LOWER() fonksiyonu 'Ö' gibi ASCII-disi
        // Turkce buyuk harfleri kucultemiyor (yalnizca test ortami - gercek
        // MySQL/MariaDB'de sorun yok), bu yuzden aranan kelime kucuk harfle.
        $suspiciousOwnership = Facility::create([
            'name' => 'Şehir özel Bakım Vakfı', 'slug' => 'sehir-ozel-bakim-vakfi', 'city_id' => $this->city->id,
            'facility_category_id' => $this->elderlyCategory->id, 'district' => 'Merkez', 'address' => 'Adres',
            'phone' => '02120000001', 'description' => 'Aciklama', 'capacity' => 10, 'price_min' => 1000, 'price_max' => 2000,
            'services' => ['bakim'], 'is_published' => true, 'is_claimed' => false, 'ownership_type' => 'kamu',
        ]);
        $badName = $this->facility('  Fazla   Boşluklu İsim  ', $this->elderlyCategory, false);

        $response = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/veri-denetimi');
        $response->assertOk()
            ->assertSee('Merkez Kreş ve Anaokulu')
            ->assertSee('Şehir özel Bakım Vakfı')
            ->assertSee('Fazla');

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/veri-denetimi/kategori-duzelt')
            ->assertRedirect();
        $this->assertSame('kres-ve-anaokulu', $miscategorized->fresh()->category->slug);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/veri-denetimi/sahiplik-duzelt', ['id' => $suspiciousOwnership->id, 'type' => 'ozel'])
            ->assertRedirect();
        $this->assertSame('ozel', $suspiciousOwnership->fresh()->ownership_type);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/veri-denetimi/isim-duzelt')
            ->assertRedirect();
        $this->assertSame('Fazla Boşluklu İsim', $badName->fresh()->name);
    }

    public function test_claim_application_without_document_is_rejected_at_submission(): void
    {
        // 2 Eylul 2026: kullanicinin bildirdigi gercek sorun - belge
        // opsiyonelken kurumla hicbir ilgisi olmayan kisiler belgesiz, bos
        // basvuru olusturabiliyordu (bkz. FacilityClaimController@store ayni
        // tarihli yorum). Belge artik basvuru ANINDA zorunlu - form belgesiz
        // gonderilirse basvuru hic olusturulmamali.
        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Belgesiz Yetkili',
            'applicant_email' => 'belgesiz@test.local',
            'applicant_phone' => '05553334444',
            'consent' => '1',
        ])->assertSessionHasErrors('document');

        $this->assertDatabaseMissing('facility_claims', ['applicant_email' => 'belgesiz@test.local']);
        $this->assertSame('not_started', $this->rehabFacility->fresh()->invitation_status);
    }

    public function test_legacy_claim_without_document_cannot_be_approved_until_document_added(): void
    {
        // 2 Eylul 2026: belge artik yeni basvurularda zorunlu (bkz. yukaridaki
        // test), ama eski (bu degisiklikten once olusturulmus) belgesiz
        // basvurular veritabaninda kalmis olabilir - admin'in bunlari
        // belgesiz onaylayamamasi, belgeyi sonradan ekleyip onaylayabilmesi
        // guvencesi hala gecerli olmali.
        Storage::fake('local');
        Mail::fake();

        $claim = FacilityClaim::create([
            'facility_id' => $this->rehabFacility->id,
            'brand' => 'bakimevleri',
            'applicant_name' => 'Eski Belgesiz Yetkili',
            'applicant_email' => 'eski-belgesiz@test.local',
            'applicant_phone' => '05553334444',
            'document_path' => null,
            'status' => 'pending',
        ]);

        // Belge olmadan onay kesinlikle reddedilmeli (suistimal koruması).
        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertStatus(400);
        $this->assertSame('pending', $claim->fresh()->status);
        $this->assertFalse($this->rehabFacility->fresh()->is_claimed);

        // Admin belgeyi sonradan ekleyebilir, ardindan onay calisir.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/belge-yukle', [
                'document' => $this->fakePngUpload('sonradan-eklenen.png'),
            ])->assertRedirect();
        $this->assertNotNull($claim->fresh()->document_path);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertRedirect();
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertTrue($this->rehabFacility->fresh()->is_claimed);
    }

    public function test_expire_undocumented_claims_command_deletes_stale_claims_and_reverts_status(): void
    {
        // 2 Eylul 2026: yeni basvurularda belge zorunlu oldugu icin bu
        // senaryo artik sadece ESKI (bu degisiklikten once olusmus) belgesiz
        // basvurular icin gecerli - dogrudan Eloquent ile olusturularak
        // simule ediliyor (bkz. yukaridaki legacy testi ayni yorum).
        $claim = FacilityClaim::create([
            'facility_id' => $this->rehabFacility->id,
            'brand' => 'bakimevleri',
            'applicant_name' => 'Eski Belgesiz',
            'applicant_email' => 'eski.belgesiz@test.local',
            'applicant_phone' => '05559998877',
            'document_path' => null,
            'status' => 'pending',
        ]);
        $claim->forceFill(['created_at' => now()->subHours(30)])->save();
        $this->rehabFacility->update(['invitation_status' => 'claimed', 'invitation_status_at' => now()]);

        $this->artisan('claims:expire-undocumented')->assertSuccessful();

        $this->assertDatabaseMissing('facility_claims', ['id' => $claim->id]);
        // rehabFacility fixture telefonu '02120000000' (sabit hat) - bu yuzden
        // geri donus 'landline_only' olur, 'not_started' degil.
        $this->assertSame('landline_only', $this->rehabFacility->fresh()->invitation_status);
        $this->assertFalse($this->rehabFacility->fresh()->is_claimed);
    }

    public function test_claim_approved_during_active_campaign_grants_featured_status(): void
    {
        Storage::fake('local');
        Mail::fake();

        // 1 Eylul 2026: kampanya (facility_featured_campaign_deadline())
        // TAM bugun 1 Eylul'de bitiyor - bu test artik gercek saatle
        // "aktif kampanya" durumunu hic yakalayamiyordu (her gun biraz
        // daha gecmiste kaliyordu). Kardes testteki (bkz. hemen alttaki
        // test_claim_approved_after_campaign_deadline...) AYNI desen:
        // Carbon::setTestNow() ile deadline'dan ONCESINE zaman yolculugu -
        // boylece is kurali gercek takvimden BAGIMSIZ, kalici olarak
        // dogrulanabilir kalir.
        \Illuminate\Support\Carbon::setTestNow(facility_featured_campaign_deadline()->subDay());

        $this->assertFalse($this->rehabFacility->is_featured);
        $this->assertTrue(facility_featured_campaign_active(), 'Bu test yalnizca kampanya son tarihinden ONCE anlamlidir.');

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Yetkili One Cikan',
            'applicant_email' => 'onecikan@test.local',
            'applicant_phone' => '05557778899',
            'document' => $this->fakePngUpload('ruhsat-onecikan.png'),
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $claim = FacilityClaim::where('applicant_email', 'onecikan@test.local')->firstOrFail();

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertRedirect();

        $this->assertTrue($this->rehabFacility->fresh()->is_featured);

        \Illuminate\Support\Carbon::setTestNow();
    }

    // 14 Agustos 2026: kullanicinin talebi - "one cikan" ucretsiz rozeti
    // artik "yil sonu" gibi belirsiz/uzak degil, GERCEK bir son tarihe
    // bagli (bkz. facility_featured_campaign_deadline()). Bu tarihten
    // SONRA onaylanan basvurular otomatik one cikarilmamali.
    public function test_claim_approved_after_campaign_deadline_does_not_grant_featured_status(): void
    {
        Storage::fake('local');
        Mail::fake();

        \Illuminate\Support\Carbon::setTestNow(facility_featured_campaign_deadline()->addDay());

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Yetkili Kampanya Sonrasi',
            'applicant_email' => 'kampanyasonrasi@test.local',
            'applicant_phone' => '05557778800',
            'document' => $this->fakePngUpload('ruhsat-kampanyasonrasi.png'),
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $claim = FacilityClaim::where('applicant_email', 'kampanyasonrasi@test.local')->firstOrFail();

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertRedirect();

        $this->assertTrue($this->rehabFacility->fresh()->is_claimed);
        $this->assertFalse($this->rehabFacility->fresh()->is_featured);

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_related_facilities_prioritize_same_city_over_same_exact_category(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - "Benzer
        // Kurumlar" eskiden SADECE ayni facility_category_id'yi (tam ayni
        // alt kategori) filtreliyordu, sehir sadece siralama ipucuydu.
        // Bursa'da bir kurumun sayfasinda, ayni bolumde (yasli-bakim) ama
        // FARKLI alt kategorideki BASKA BIR BURSA kurumu hic gorunmuyordu -
        // onun yerine baska sehirlerdeki (Tekirdag, Ankara, Osmaniye gibi)
        // AYNI alt kategori kurumlari gosteriliyordu. Burada: elderlyFacility
        // ile AYNI sehirde ama FARKLI alt kategoride bir kurum, elderlyFacility
        // ile AYNI alt kategoride ama BASKA sehirlerde 3 kurum olusturulup,
        // sonucta AYNI SEHIR kurumunun (eskiden hic gorunmeyen) artik
        // goruldugu dogrulanir.
        $otherCategorySameSection = FacilityCategory::create(['name' => 'Huzurevi Test', 'slug' => 'huzurevi-test', 'brand_scope' => 'yasli-bakim']);
        $sameCityDifferentCategory = $this->facility('Ayni Sehir Farkli Kategori Kurumu', $otherCategorySameSection, true);

        $otherCity = City::create(['name' => 'Baska Sehir Test', 'slug' => 'baska-sehir-test']);
        for ($i = 1; $i <= 3; $i++) {
            $f = $this->facility('Baska Sehir Ayni Kategori Kurumu '.$i, $this->elderlyCategory, true);
            $f->update(['city_id' => $otherCity->id]);
        }

        $response = $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)->assertOk();
        $response->assertSee('Ayni Sehir Farkli Kategori Kurumu');
    }

    public function test_featured_facility_card_shows_premium_ribbon(): void
    {
        // 14 Agustos 2026: kullanicinin talebi - "Benzer Kurumlar" artik
        // buyuk facility-card.blade.php degil, kucuk yatay mini-kart
        // kullaniyor (bkz. facilities/show.blade.php) - kurdele yerine
        // kucuk "Öne Çıkan" etiketi gosteriyor. rehabFacilityClaimed'i
        // one cikan yapip AYNI kategorideki rehabFacility'nin sayfasinda
        // "Benzer Kurumlar" icinde gorunmesini test ediyoruz.
        $this->rehabFacilityClaimed->update(['is_featured' => true]);

        $response = $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug);
        $response->assertOk()->assertSee('Öne Çıkan');

        // childFacility'nin "Benzer Kurumlar" bolumunde one cikan hicbir
        // kurum yok (farkli kategori) - etiket hic gorunmemeli.
        $response2 = $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug);
        $response2->assertOk()->assertDontSee('Öne Çıkan');
    }

    public function test_broker_managed_facility_shows_family_value_message_instead_of_claim_prompt(): void
    {
        // 31 Agustos 2026: kullanicinin bildirdigi gercek olay - anlasmali
        // (is_broker_managed) ama henuz sahiplenilmemis bir kurumda "Bu
        // kurumun yetkilisi misiniz?" sahiplenme butonu hala gorunuyordu,
        // anlamsizdi (kurum zaten yonetiliyor). Sahiplenilmemis, anlasmasiz
        // bir kurumda ESKI davranis (claim butonu) korunmali.
        $this->assertFalse($this->rehabFacility->is_claimed);
        $this->assertFalse((bool) $this->rehabFacility->is_broker_managed);
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)
            ->assertOk()
            ->assertSee('transition">Üye Ol</a>', false)
            ->assertDontSee('Bu kurumu seçerseniz');

        // Ayni kurum anlasmali (ama hala sahiplenilmemis) yapilinca claim
        // butonu KAYBOLMALI. 2 Eylul 2026: kullanicinin bildirdigi gercek
        // hata - "ayda 2 defa ucretsiz ziyaret" vaat eden sari kart bu
        // bolumde (rehabilitasyon) YANLISLIKLA gorunuyordu, sadece yasli
        // bakim icin gecerli bir vaat - artik burada GORUNMEMELI.
        $this->rehabFacility->update(['is_broker_managed' => true]);
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)
            ->assertOk()
            ->assertDontSee('transition">Üye Ol</a>', false)
            ->assertDontSee('Bu kurumu seçerseniz');

        // Yasli bakim kategorisindeki anlasmali bir kurumda ise kart
        // GORUNMELI - vaat sadece bu bolum icin gecerli ve dogru.
        $this->elderlyFacility->update(['is_broker_managed' => true]);
        $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)
            ->assertOk()
            ->assertSee('Bu kurumu seçerseniz')
            ->assertSee('ayda 2 defa');
    }

    public function test_broker_managed_facility_contact_buttons_go_to_platform_number_not_facility(): void
    {
        // 31 Agustos 2026: kullanicinin bildirdigi gercek hata - anlasmali
        // (is_broker_managed) bir kurumun genel sayfasindaki "Kurumu Ara"/
        // "WhatsApp'tan Yaz" butonlari HALA kurumun kendi numarasina,
        // WhatsApp'ta ise kuruma hitap eden sahiplenme davet metniyle
        // gidiyordu (bir aile o metni goruyordu). Anlasmali kurumlarda
        // artik Guven Bakim Hizmetleri'nin numarasina (Setting
        // 'whatsapp_number', varsayilan 908503087991) ve aile-hitapli
        // normal bir mesajla gitmeli.
        $this->rehabFacility->update([
            'is_broker_managed' => true,
            'is_claimed' => false,
            'phone' => '05551112233',
        ]);

        $response = $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)->assertOk();

        $response->assertDontSee('tel:05551112233', false);
        $response->assertDontSee('wa.me/905551112233', false);
        $response->assertSee('tel:+908503087991', false);
        $response->assertSee('wa.me/908503087991', false);
        $response->assertDontSee('şu ana kadar');

        // 20 Eylul 2026'dan itibaren (bkz. facilities/show.blade.php ayni
        // tarihli yorum) anlasmasiz VE sahiplenilmemis kurumda artik NE
        // kurumun kendi numarasi NE de platform numarasi dogrudan gorunur -
        // sadece "Bilgi ve Fiyat Talep Et" formu var (abone olmadikca, bkz.
        // Facility::isActiveSubscriber()).
        $this->rehabFacility->update(['is_broker_managed' => false]);
        $response = $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)->assertOk();
        $response->assertDontSee('tel:05551112233', false);
        $response->assertDontSee('wa.me/905551112233', false);
        $response->assertSee('Bilgi ve Fiyat Talep Et');
        $response->assertDontSee('şu ana kadar');
    }

    public function test_broker_managed_facility_question_notification_goes_to_admin_not_facility_account(): void
    {
        // 31 Agustos 2026: kullanicinin talebi - "bütün anlaşmalı kurumlarda
        // mantıklı yönlendirme ve cevaplama olmalı" - teklif/ziyaret/mesaj
        // akislari zaten notify_facility_or_broker_admins() kuralina uyuyordu
        // (anlasmali kurumda bildirim kurumun kendi hesabina degil admine
        // gider), ama "Soru Sor" bu ortak kurala hic uymuyordu.
        $this->rehabFacilityClaimed->update(['is_broker_managed' => true]);
        \App\Models\FacilityUser::create([
            'facility_id' => $this->rehabFacilityClaimed->id,
            'name' => 'Rehab Kurum Yetkilisi',
            'email' => 'rehab-yetkili@test.local',
            'phone' => '05552223344',
            'password' => Hash::make('Kurum12345!'),
            'must_change_password' => false,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->withSession(['family_user_id' => $this->family->id])->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/soru-sor', [
            'question' => 'Boş yeriniz var mı?',
        ])->assertRedirect();

        $facilityUserNotifCount = \App\Models\PlatformNotification::where('notifiable_type', \App\Models\FacilityUser::class)
            ->where('type', 'new_question')->count();
        $this->assertSame(0, $facilityUserNotifCount);

        $adminNotifCount = \App\Models\PlatformNotification::where('notifiable_type', \App\Models\Admin::class)
            ->where('type', 'broker_new_question')->count();
        $this->assertSame(1, $adminNotifCount);

        // Anlasmasiz (normal) sahiplenilmis bir kurumda ESKI davranis
        // (kurumun kendi hesabina bildirim) korunmali.
        $this->rehabFacilityClaimed->update(['is_broker_managed' => false]);
        // Aynı aile aynı kuruma 24 saatte bir soru sorabilir; ilk soruyu geçmişe al.
        \App\Models\FacilityQuestion::query()->update(['created_at' => now()->subDays(2)]);
        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/soru-sor', [
            'question' => 'Fiyat bilgisi alabilir miyim?',
        ])->assertRedirect();

        $facilityUserNotifCount = \App\Models\PlatformNotification::where('notifiable_type', \App\Models\FacilityUser::class)
            ->where('type', 'new_question')->count();
        $this->assertSame(1, $facilityUserNotifCount);
    }

    public function test_featured_facility_card_on_homepage_shows_visited_badge_on_all_3_brands(): void
    {
        // 31 Agustos 2026: kullanicinin bildirdigi gercek eksiklik -
        // "yerinde ziyaret edildi" bilgisi sadece kurum detay sayfasinda
        // vardi, asil trafigin oldugu ana sayfa "Öne Çıkanlar" kartinda
        // hic gorunmuyordu. Ayrica bakimevleri temasi digerlerinden daha
        // kucuk bir kart kullaniyordu (grid-cols-2 + yatay 150px gorsel) -
        // artik 3 marka da ayni buyuklukte (grid-cols-3, dikey gorsel).
        // 31 Agustos 2026: kullanicinin bildirdigi gercek olay - "HepBahar
        // Huzurevi" henuz anlasmali (is_broker_managed) isaretlenmemis,
        // ON KAYITLI/sahiplenilmemis bir kurumdu ama yerinde ziyaret
        // edilip isaretlenmisti - rozet YANLISLIKLA is_broker_managed
        // sartina da bagliydi, bu yuzden hic gorunmuyordu. Bilerek
        // is_broker_managed=false, is_claimed=false birakiliyor.
        $this->rehabFacilityClaimed->update([
            'is_featured' => true,
            'is_broker_managed' => true,
            'is_claimed' => false,
            'site_visited_at' => now(),
        ]);
        \Illuminate\Support\Facades\Cache::flush();

        foreach (['bakimevleri', 'bakimeviara', 'bakimevibul'] as $brand) {
            $response = $this->get("/site/{$brand}/?bolum=rehabilitasyon");
            $response->assertOk()->assertSee('Yerinde Ziyaret');
        }

        // 30 Eylul 2026: kullanicinin talebi - "hepsi tek kart tipi"
        // birlestirmesiyle 3 marka artik SADECE ayni buyuklukte degil,
        // TAMAMEN AYNI paylasilan karti (facility-card.blade.php) kullanir -
        // bu eski kontrolden (grid-cols-3) daha guclu bir garanti.
        $this->assertStringContainsString("themes._shared.partials.facility-card", file_get_contents(resource_path('views/themes/bakimevleri/home/_results.blade.php')));
    }

    public function test_featured_facility_own_detail_page_shows_badge(): void
    {
        // 14 Agustos 2026: kullanicinin talebi - "kurum inceleme alaninda
        // bir fark olmadi" sikayeti uzerine, kurumun KENDI detay
        // sayfasinin ust basligina da (facilities/show.blade.php) bir
        // "Öne Çıkan Kurum" rozeti eklendi - onceden bu sayfada is_featured
        // icin hicbir gorsel isaret yoktu.
        $this->rehabFacilityClaimed->update(['is_featured' => true]);

        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug)
            ->assertOk()->assertSee('Öne Çıkan Kurum');

        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)
            ->assertOk()->assertDontSee('Öne Çıkan Kurum');
    }

    public function test_home_section_shows_only_first_twelve_with_see_more_link(): void
    {
        // 14 Agustos 2026: kullanicinin talebi - anasayfadaki kurum listesi
        // sinirsiz uzamamali.
        // 30 Eylul 2026: kullanicinin talebi - "anasayfada filtresiz sadece
        // 12 kurum kartı olacak ... onun altında filtreleme sayfasına
        // yönlendiren yazı" - anasayfada ARTIK SAYFALAMA (2./3. sayfa) YOK,
        // sadece ilk 12 kurum gosterilir, devami icin "Kurumlar" (filtre)
        // sayfasina yonlendiren bir link var (bkz. HomeController::index()
        // ve home/_results.blade.php ayni tarihli yorum).
        // HomeController::index() anasayfa bloklarini 10 dakikalik kisa
        // sureli onbellege alir (bkz. ayni tarihli yorum orada) - tam test
        // paketi calisirken (array cache driver surec omru boyunca kalici)
        // BASKA bir testin AYNI marka/bolum/sayfa icin daha once doldurdugu
        // stale bir sonuc bu testi yanlislikla etkilemesin diye temizlenir.
        \Illuminate\Support\Facades\Cache::flush();

        // 22 Eylul 2026: kok neden bulundu - duz "{$i}" isimlendirmesi
        // (1..13) "Cikan 1" gibi TEK HANELI bir adin "Cikan 10/11/12/13"
        // gibi CIFT HANELI adlarin ICINDE alt-dize (substring) olarak
        // yanlislikla "bulunmasina" yol aciyordu (str_contains). Sifir
        // dolgulu (01..13) isimlerde hicbir ad digerinin alt-dizesi olamaz.
        $names = [];
        for ($i = 1; $i <= 13; $i++) {
            $name = 'Rehab One Cikan '.sprintf('%02d', $i);
            $names[] = $name;
            $this->facility($name, $this->rehabCategory, false)->update(['is_featured' => true, 'is_broker_managed' => true]);
        }

        $body = $this->get('/site/bakimevleri/?bolum=rehabilitasyon')->assertOk()->getContent();
        $shown = collect($names)->filter(fn ($n) => str_contains($body, $n))->count();
        $this->assertSame(12, $shown, 'Anasayfada tam 12 kurum gorunmeli, sayfalama olmamali.');
        $this->assertStringContainsString('Devamını görmek için tıklayın', $body);
    }

    // 14 Agustos 2026: kullanicinin bildirdigi canli hata - 3 marka ayni
    // veritabanini paylastigi ve gunluk kontrolu ayni saatte tetikledigi
    // icin baska bir surec ayni "qatest-daily-*" kaydini az once
    // olusturmus olabilir. Bu test, ensureClaimedFacility() bu kaydi
    // ILK kez cagrildiginda (kendi "var mi" kontrolunden ONCE, baska
    // bir domainin surecince olusturulmus gibi) DB'de zaten bulup hata
    // firlatmadan guncelledigini dogrular.
    public function test_check_user_flows_ensure_claimed_facility_handles_row_created_by_another_process(): void
    {
        DB::table('facilities')->insert([
            'name' => 'QATEST Daily Racetest Claimed', 'slug' => 'qatest-daily-racetest-claimed',
            'city_id' => $this->city->id, 'facility_category_id' => $this->elderlyCategory->id,
            'ownership_type' => 'ozel', 'address' => 'Test', 'phone' => '05320000001', 'phone_type' => 'mobile',
            'is_published' => true, 'is_claimed' => false, 'invitation_status' => 'pending',
            'free_quote_credits' => 0, 'balance' => 0, 'source' => 'qa_test',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $command = new \App\Console\Commands\CheckUserFlows();
        $reflection = new \ReflectionClass($command);
        $reflection->getProperty('qaCityId')->setAccessible(true);
        $reflection->getProperty('qaCityId')->setValue($command, $this->city->id);
        $reflection->getProperty('qaCategoryId')->setAccessible(true);
        $reflection->getProperty('qaCategoryId')->setValue($command, $this->elderlyCategory->id);

        $method = $reflection->getMethod('ensureClaimedFacility');
        $method->setAccessible(true);
        $slug = $method->invoke($command, 'racetest');

        $this->assertSame('qatest-daily-racetest-claimed', $slug);
        $this->assertSame(1, DB::table('facilities')->where('slug', $slug)->count());
        $this->assertTrue((bool) DB::table('facilities')->where('slug', $slug)->value('is_claimed'));
    }

    // 15 Agustos 2026: kullanicinin "hata mesajini incele" talebi uzerine
    // bulundu - test kurumlari SoftDeletes kullanir ama ensureClaimedFacility/
    // ensureUnclaimedFacility ham DB::table() sorgusuyla soft-silinmis bir
    // kaydi da "var" sayip deleted_at'i hic temizlemiyordu. Sonuc: kurum
    // /kurumlar/{slug} sayfasi (Facility::published(), Eloquent SoftDeletes'e
    // saygi gosterir) kalici olarak 404 veriyordu - gunluk kontrol boylece
    // kendi kendini kaliciligi bozuk hale getiriyordu.
    public function test_check_user_flows_ensure_claimed_facility_revives_soft_deleted_row(): void
    {
        DB::table('facilities')->insert([
            'name' => 'QATEST Daily Softdel Claimed', 'slug' => 'qatest-daily-softdel-claimed',
            'city_id' => $this->city->id, 'facility_category_id' => $this->elderlyCategory->id,
            'ownership_type' => 'ozel', 'address' => 'Test', 'phone' => '05320000001', 'phone_type' => 'mobile',
            'is_published' => true, 'is_claimed' => true, 'invitation_status' => 'approved',
            'free_quote_credits' => 100, 'balance' => 0, 'source' => 'qa_test',
            'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now(),
        ]);

        $command = new \App\Console\Commands\CheckUserFlows();
        $reflection = new \ReflectionClass($command);
        $reflection->getProperty('qaCityId')->setAccessible(true);
        $reflection->getProperty('qaCityId')->setValue($command, $this->city->id);
        $reflection->getProperty('qaCategoryId')->setAccessible(true);
        $reflection->getProperty('qaCategoryId')->setValue($command, $this->elderlyCategory->id);

        $method = $reflection->getMethod('ensureClaimedFacility');
        $method->setAccessible(true);
        $slug = $method->invoke($command, 'softdel');

        $this->assertNull(DB::table('facilities')->where('slug', $slug)->value('deleted_at'));
        $this->assertNotNull(\App\Models\Facility::where('slug', $slug)->first(), 'Eloquent (soft-delete farkinda) sorgusu artik kaydi gormeli.');
    }

    // 28 Agustos 2026: kullanicinin talebi - "anlasmali kurumlarda surec
    // eksiksiz calisiyor mu" denetimi sirasinda CheckUserFlows'a eklenen
    // anlasmali kurum fixture yardimcilarinin (ensureBrokerManagedFacility/
    // ensureBrokerFacilityUser) dogru is_broker_managed=true+is_claimed=true
    // ile olusturdugunu ve idempotent oldugunu dogrular - ayni desen
    // ensureClaimedFacility testleriyle (yukarida).
    public function test_check_user_flows_ensure_broker_managed_facility_and_user(): void
    {
        $command = new \App\Console\Commands\CheckUserFlows();
        $reflection = new \ReflectionClass($command);
        $reflection->getProperty('qaCityId')->setAccessible(true);
        $reflection->getProperty('qaCityId')->setValue($command, $this->city->id);
        $reflection->getProperty('qaCategoryId')->setAccessible(true);
        $reflection->getProperty('qaCategoryId')->setValue($command, $this->elderlyCategory->id);

        $facilityMethod = $reflection->getMethod('ensureBrokerManagedFacility');
        $facilityMethod->setAccessible(true);
        $slug = $facilityMethod->invoke($command, 'brokertest');

        $this->assertSame('qatest-daily-brokertest-broker', $slug);
        $facility = DB::table('facilities')->where('slug', $slug)->first();
        $this->assertTrue((bool) $facility->is_broker_managed);
        $this->assertTrue((bool) $facility->is_claimed);
        $this->assertTrue((bool) $facility->is_published);

        $userMethod = $reflection->getMethod('ensureBrokerFacilityUser');
        $userMethod->setAccessible(true);
        $email = $userMethod->invoke($command, 'brokertest', $slug);

        $this->assertSame('qatest.daily.brokertest.broker@example.com', $email);
        $user = DB::table('facility_users')->where('email', $email)->first();
        $this->assertSame($facility->id, $user->facility_id);
        $this->assertSame('active', $user->status);

        // idempotent olmali - ikinci cagri hata firlatmadan AYNI kaydi gunceller
        $slugAgain = $facilityMethod->invoke($command, 'brokertest');
        $this->assertSame($slug, $slugAgain);
        $this->assertSame(1, DB::table('facilities')->where('slug', $slug)->count());
    }

    // 15 Agustos 2026: kullanicinin talebi - "testler hata bulunca otomatik
    // duzeltebilecek script" icin CheckUserFlows'un basarisiz akislarda
    // biraktigi eski test-veri kalintilarini (qatest.daily.*@example.com)
    // temizleyen dar kapsamli komut (bkz. App\Console\Commands\
    // CleanupStaleQaDebris). 2 gunden ESKI kalinti silinmeli, 2 GUNDEN
    // YENI (henuz inceleme penceresinde olan) kalinti korunmali.
    public function test_cleanup_stale_qa_debris_removes_only_old_leftovers(): void
    {
        DB::table('family_users')->insert([
            'name' => 'Eski Kalinti', 'email' => 'qatest.daily.bakimevleri.20260101@example.com',
            'phone' => '05320000000', 'password' => bcrypt('x'), 'status' => 'active',
            'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
        ]);
        DB::table('family_users')->insert([
            'name' => 'Taze Kalinti', 'email' => 'qatest.daily.bakimevleri.'.now()->format('Ymd').'@example.com',
            'phone' => '05320000000', 'password' => bcrypt('x'), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('family_users')->insert([
            'name' => 'Gercek Aile', 'email' => 'gercek.aile@example.com',
            'phone' => '05320000000', 'password' => bcrypt('x'), 'status' => 'active',
            'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
        ]);

        $this->artisan('platform:cleanup-stale-qa-debris')->assertSuccessful();

        $this->assertDatabaseMissing('family_users', ['email' => 'qatest.daily.bakimevleri.20260101@example.com']);
        $this->assertDatabaseHas('family_users', ['email' => 'qatest.daily.bakimevleri.'.now()->format('Ymd').'@example.com']);
        $this->assertDatabaseHas('family_users', ['email' => 'gercek.aile@example.com']);
    }

    public function test_platform_error_plain_explanation_translates_known_patterns(): void
    {
        $raceError = \App\Models\PlatformError::create([
            'source' => 'exception', 'title' => 'Illuminate\\Database\\UniqueConstraintViolationException — bakimeviara.com',
            'message' => "Hata: Illuminate\\Database\\UniqueConstraintViolationException\nCheckUserFlows.php satirinda olustu",
            'context' => ['exception_class' => 'Illuminate\\Database\\UniqueConstraintViolationException'],
        ]);
        $explanation = $raceError->plainExplanation();
        $this->assertStringContainsString('otomatik test kontrolü', $explanation['summary']);

        $unknownError = \App\Models\PlatformError::create([
            'source' => 'exception', 'title' => 'TumuyleBilinmeyenBirHata — bakimevleri.com',
            'message' => 'Hata: TumuyleBilinmeyenBirHata', 'context' => ['exception_class' => 'TumuyleBilinmeyenBirHata'],
        ]);
        $unknownExplanation = $unknownError->plainExplanation();
        $this->assertStringContainsString('çözemedim', $unknownExplanation['detail']);
        $this->assertSame('yuksek', $unknownExplanation['severity']);

        $tooManyConnectionsError = \App\Models\PlatformError::create([
            'source' => 'exception', 'title' => 'PDOException — bakimevleri.com',
            'message' => 'Hata: PDOException'."\n".'Mesaj: SQLSTATE[HY000] [1040] Too many connections',
            'context' => ['exception_class' => 'PDOException'],
        ]);
        $connectionsExplanation = $tooManyConnectionsError->plainExplanation();
        $this->assertStringContainsString('bağlantı isteği aldığı', $connectionsExplanation['summary']);
        $this->assertSame('orta', $connectionsExplanation['severity']);

        $response = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/hatalar');
        $response->assertOk()
            ->assertSee('otomatik test kontrolü')
            ->assertSee('Sistemde teknik bir hata oluştu')
            ->assertSee('İzlenmeli')
            ->assertSee('Teknik detay');
    }

    // 14 Agustos 2026: kullanicinin talebi - "hizli yanit veren kurum"
    // rozeti. En az 3 ornek + ortalama 2 saatin (120 dk) altinda yanit
    // sart (bkz. Facility::hasFastResponseBadge(),
    // App\Console\Commands\CalculateFacilityResponseTime).
    public function test_fast_response_badge_shows_after_calculating_response_time(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $req = OfferRequest::create($this->offerData('bakimevleri', $this->rehabCategory, "Yanit Talebi {$i}"));
            $req->forceFill(['created_at' => now()->subMinutes(200)])->save();

            $quote = Quote::create([
                'offer_request_id' => $req->id,
                'facility_id' => $this->rehabFacilityClaimed->id,
                'facility_user_id' => $this->facilityUser->id,
                'price' => 1000,
                'price_period' => 'monthly',
                'status' => 'pending',
            ]);
            $quote->forceFill(['created_at' => now()->subMinutes(170)])->save(); // 30 dk yanit suresi
        }

        $this->artisan('facility:calculate-response-time')->assertSuccessful();

        $this->rehabFacilityClaimed->refresh();
        $this->assertTrue($this->rehabFacilityClaimed->hasFastResponseBadge());
        $this->assertSame(30, $this->rehabFacilityClaimed->avg_response_minutes);

        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug)
            ->assertOk()->assertSee('Hızlı Yanıt');
    }

    public function test_fast_response_badge_hidden_with_insufficient_samples(): void
    {
        // Sadece 1 ornek (min 3 sart) - hizli olsa bile rozet kazanmamali.
        $req = OfferRequest::create($this->offerData('bakimevleri', $this->rehabCategory, 'Tek Yanit Talebi'));
        $req->forceFill(['created_at' => now()->subMinutes(200)])->save();

        $quote = Quote::create([
            'offer_request_id' => $req->id,
            'facility_id' => $this->rehabFacilityClaimed->id,
            'facility_user_id' => $this->facilityUser->id,
            'price' => 1000,
            'price_period' => 'monthly',
            'status' => 'pending',
        ]);
        $quote->forceFill(['created_at' => now()->subMinutes(190)])->save();

        $this->artisan('facility:calculate-response-time')->assertSuccessful();

        $this->rehabFacilityClaimed->refresh();
        $this->assertFalse($this->rehabFacilityClaimed->hasFastResponseBadge());
        $this->assertNull($this->rehabFacilityClaimed->avg_response_minutes);

        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug)
            ->assertOk()->assertDontSee('Hızlı Yanıt');
    }

    // 14 Agustos 2026: kullanicinin talebi - "kayitli arama" ozelligi.
    // Aile bir aramayi kaydedip, kriterlere uyan yeni bir kurum
    // eklendiginde bildirim alabilsin (bkz. Family\SavedSearchController,
    // App\Console\Commands\NotifyFamilySavedSearches).
    public function test_family_can_save_and_delete_search(): void
    {
        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/aile/kayitli-aramalar', [
                'section_slug' => 'rehabilitasyon',
                'city' => $this->city->slug,
            ])->assertRedirect();

        $search = \App\Models\FamilySavedSearch::where('family_user_id', $this->family->id)->firstOrFail();
        $this->assertSame($this->city->name, str($search->label)->after(' · ')->toString());

        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevleri/aile/panel')
            ->assertOk()->assertSee($search->label);

        $this->withSession(['family_user_id' => $this->family->id])
            ->delete('/site/bakimevleri/aile/kayitli-aramalar/'.$search->id)
            ->assertRedirect();

        $this->assertDatabaseMissing('family_saved_searches', ['id' => $search->id]);
    }

    public function test_saved_search_notifies_family_of_new_matching_facility(): void
    {
        $checkpoint = now();

        $search = \App\Models\FamilySavedSearch::create([
            'family_user_id' => $this->family->id,
            'brand' => 'bakimevleri',
            'section_slug' => 'rehabilitasyon',
            'filters' => ['city' => $this->city->slug],
            'label' => 'Fizik Tedavi ve Rehabilitasyon · '.$this->city->name,
            'last_checked_at' => $checkpoint,
        ]);

        // last_checked_at'ten ONCE olusturulmus kurum (rehabFacilityClaimed,
        // setUp'ta olusturuldu) bildirime konu OLMAMALI.
        $this->rehabFacilityClaimed->forceFill(['created_at' => $checkpoint->copy()->subDay()])->save();

        // last_checked_at'ten SONRA eklenen kurum bildirime konu OLMALI.
        $newFacility = $this->facility('Yeni Rehab Merkezi', $this->rehabCategory, false);
        $newFacility->forceFill(['created_at' => $checkpoint->copy()->addMinute()])->save();

        $this->artisan('family:notify-saved-searches')->assertSuccessful();

        $this->assertDatabaseHas('platform_notifications', [
            'notifiable_type' => \App\Models\FamilyUser::class,
            'notifiable_id' => $this->family->id,
            'type' => 'saved_search_match',
        ]);

        $notification = \App\Models\PlatformNotification::where('notifiable_id', $this->family->id)
            ->where('type', 'saved_search_match')->firstOrFail();
        $this->assertStringContainsString($newFacility->name, $notification->body);
        $this->assertStringNotContainsString($this->rehabFacilityClaimed->name, $notification->body);

        $search->refresh();
        $this->assertNotNull($search->last_checked_at);
        $this->assertTrue($search->last_checked_at->greaterThan(now()->subMinute()));
    }

    // 14 Agustos 2026: kullanicinin talebi - "kaliteli bir site" icin ozel,
    // markali 404/500/403 sayfalari. 500.blade.php bilerek layouts.brand'i
    // extend ETMIYOR (bkz. o dosyadaki yorum) - bu test, view'in DB'ye hic
    // dokunmadan (herhangi bir Facade/model cagrisi olmadan) render
    // edilebildigini dogrular.
    public function test_custom_error_pages_render_with_brand_styling(): void
    {
        $this->get('/site/bakimevleri/kurumlar/olmayan-bir-kurum-slug-qqzz')
            ->assertNotFound()
            ->assertSee('Aradığınız sayfa bulunamadı')
            ->assertSee('Ana Sayfaya Dön');

        $this->get('/site/bakimeviara/kurumlar/olmayan-bir-kurum-slug-qqzz')
            ->assertNotFound()
            ->assertSee('bakimeviara.com');
    }

    public function test_error_pages_render_standalone_views_directly(): void
    {
        // 500/403 sayfalarini gercek bir HTTP hatasi tetiklemeden, dogrudan
        // view olarak render ederek DB baglantisi olmadan da calistiklarini
        // dogrular (500.blade.php'nin ana amaci budur).
        $this->assertStringContainsString('Sistemde teknik bir hata oluştu', view('errors.500')->render());
        $this->assertStringContainsString('Bu sayfaya erişim yetkiniz yok', view('errors.403')->render());
    }

    // 14 Agustos 2026: kullanicinin talebi - admin "isletme sagligi ozeti"
    // (site ziyareti/yeni basvuru/yeni talep/yeni hata trendi tek ekranda,
    // bkz. Admin\DashboardController::healthSummary()).
    public function test_admin_dashboard_shows_business_health_summary(): void
    {
        \App\Models\SiteVisit::create(['brand' => 'bakimevleri', 'visit_date' => now()->toDateString(), 'count' => 5]);
        \App\Models\PlatformError::create([
            'source' => 'exception', 'title' => 'Test hatasi', 'message' => 'Test',
        ]);
        \App\Models\FacilityRegistration::create([
            'brand' => 'bakimevleri', 'name' => 'Bekleyen Kayit Kurumu',
            'facility_category_id' => $this->rehabCategory->id, 'city_id' => $this->city->id,
            'district' => 'Merkez', 'address' => 'Adres', 'applicant_name' => 'Test Basvuran',
            'applicant_email' => 'basvuru@test.local', 'applicant_phone' => '05550000001',
            'status' => 'pending',
        ]);

        $response = $this->withSession(['admin_id' => $this->admin->id])->get('/admin');

        $response->assertOk()
            ->assertSee('İşletme Sağlığı')
            ->assertSee('çözülmemiş hata')
            ->assertSee('yeni kurum kaydı onay bekliyor');
    }

    // 15 Kasım 2026: bireysel fizyoterapistler kurumlardan Uzmanlar bölümüne taşınır (doktorlar gibi; reklam yok,
    // doğrudan arama). Sahiplenilmiş kurum taşınmaz, eski adresler 301, veriler korunur, geri alınabilir.
    public function test_fizyoterapist_uzmana_tasima_ve_geri_alma(): void
    {
        $kat = FacilityCategory::create(['name' => 'Bireysel Fizyoterapist', 'slug' => 'bireysel-fizyoterapist', 'brand_scope' => $this->rehabCategory->brand_scope]);
        $ayse = $this->facility('Fzt Deneme Ayse', $kat, false);
        $ayse->update(['old_slug' => 'eski-fzt-ayse', 'phone' => '05321112233']);
        $sahipli = $this->facility('Fzt Sahipli Mehmet', $kat, true);
        \Illuminate\Support\Facades\DB::table('facility_google_reviews')->insert(['facility_id' => $ayse->id, 'author_name' => 'Veli', 'rating' => 5, 'body' => 'Çok ilgili', 'position' => 0, 'fetched_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        // Admin sekmesi: onay yazılmadan çalışmaz, yazılınca taşır (15 Kasım 2026 kullanıcı talebi).
        $admin = $this->withSession(['admin_id' => $this->admin->id]);
        $admin->post('/admin/fizyoterapist-tasima/tasi', ['onay' => 'yanlis'])->assertSessionHasErrors('onay');
        $this->assertSame(0, \App\Models\Expert::count());
        $admin->post('/admin/fizyoterapist-tasima/tasi', ['onay' => 'TAŞI'])->assertRedirect();

        $uzman = \App\Models\Expert::where('source', \App\Console\Commands\FizyoterapistUzmanaTasi::KAYNAK)->sole();
        $this->assertSame('Fizyoterapi', $uzman->branch);
        $this->assertSame('Fizyoterapist', $uzman->branch_label);
        $this->assertSame('05321112233', $uzman->phone);
        $this->assertSame($ayse->id, $uzman->source_payload['kurum_id']);
        $this->assertCount(1, $uzman->reviews);
        $this->assertSoftDeleted('facilities', ['id' => $ayse->id, 'uzmana_tasindi_expert_id' => $uzman->id]);
        $this->assertNotSoftDeleted('facilities', ['id' => $sahipli->id]);
        $this->assertDatabaseHas('facility_google_reviews', ['facility_id' => $ayse->id]);

        foreach ([$ayse->slug, 'eski-fzt-ayse'] as $eski) {
            $yanit = $this->get('/site/bakimeviara/kurumlar/'.$eski);
            $yanit->assertStatus(301);
            $this->assertStringContainsString('/doktor/'.$uzman->slug, $yanit->headers->get('Location'));
        }
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/cop-kutusu')->assertOk()->assertDontSee('Fzt Deneme Ayse');

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/fizyoterapist-tasima')->assertOk()->assertSee('Kurum haline geri döndür');
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/fizyoterapist-tasima/geri-al', ['onay' => 'GERİ AL'])->assertRedirect();
        $this->assertNotSoftDeleted('facilities', ['id' => $ayse->id, 'uzmana_tasindi_expert_id' => null]);
        $this->assertSame(0, \App\Models\Expert::withTrashed()->where('source', \App\Console\Commands\FizyoterapistUzmanaTasi::KAYNAK)->count());
        $this->assertDatabaseCount('expert_slug_redirects', 0);
    }

    // 15 Kasım 2026: İstatistikler sayfası - Google Analytics sayfa adresleri 4 bölüme ve site seçimine doğru ayrılır.
    public function test_ga_saatleri_degisim_oncesi_pasifik_sonrasi_turkiye_saati(): void
    {
        // 17 Kasım 2026: kullanıcının bildirdiği sahte boşluk - GA 17 Kasım'dan itibaren Türkiye saatiyle veriyor.
        config(['services.google_analytics.timezone' => 'America/Los_Angeles', 'services.google_analytics.timezone_degisim' => '2026111700']);
        $this->assertSame('2026111710', \App\Support\AnalitikPanelVerisi::gaSaati('2026111623')->format('YmdH'));
        $this->assertSame('2026111711', \App\Support\AnalitikPanelVerisi::gaSaati('2026111711')->format('YmdH'));
        $this->assertSame('2026111523', \App\Support\AnalitikPanelVerisi::gaSaati('2026111512')->format('YmdH'));
    }

    public function test_analitik_panel_bolum_ve_site_ayrimi(): void
    {
        $bos = fn () => [];
        $ham = [
            'ozet' => [['bakimevleri.com', 'date_range_0', 10, 8, 12, 6, 30, 600], ['bakimevibul.com', 'date_range_0', 100, 99, 100, 2, 100, 50]],
            'toplam' => [['date_range_0', 110, 107, 112, 8, 130, 650]],
            'gunluk' => [['20261110', 'bakimevleri.com', 5, 3]],
            'kanal' => [['Direct', 'bakimevibul.com', 100, 2, 100], ['Organic Search', 'bakimevleri.com', 12, 6, 10]],
            'kaynak' => [], 'sehir' => [], 'cihaz' => [], 'olay' => [],
            'sayfa' => [
                ['/kurumlar/'.$this->elderlyFacility->slug, 'bakimevleri.com', 7, 5],
                ['/kurumlar/'.$this->childFacility->slug.'/', 'www.bakimevibul.com', 4, 3],
                ['/doktor/ornek-dr', 'bakimevleri.com', 3, 2],
                ['/uzmanlar/bursa', 'bakimevibul.com', 2, 2],
            ],
            'sc' => [],
        ];
        $v = app(\App\Support\AnalitikPanelVerisi::class);
        $yasli = service_section_for_scope($this->elderlyCategory->brand_scope)['slug'];
        $cocuk = service_section_for_scope($this->childCategory->brand_scope)['slug'];

        $hepsi = $v->hazirla($ham, 'hepsi', null, null);
        $this->assertSame(7, (int) $hepsi['bolumler'][$yasli]['goruntulenme']);
        $this->assertSame(4, (int) $hepsi['bolumler'][$cocuk]['goruntulenme']);
        $this->assertSame(5, (int) $hepsi['bolumler']['doktorlar']['goruntulenme']);
        $this->assertSame(110, (int) $hepsi['toplam']['simdi']['activeUsers']);
        $this->assertSame($this->elderlyFacility->id, $hepsi['kurumlar'][0]['id']);

        $tek = $v->hazirla($ham, 'bakimevleri.com', null, null);
        $this->assertSame(0, (int) $tek['bolumler'][$cocuk]['goruntulenme']);
        $this->assertSame(3, (int) $tek['bolumler']['doktorlar']['goruntulenme']);
        $this->assertSame(10, (int) $tek['toplam']['simdi']['activeUsers']);
        $this->assertSame(['Organic Search'], array_keys($tek['kanallar']));

        $suzulmus = $v->hazirla($ham, 'hepsi', null, $cocuk);
        $this->assertSame([$this->childFacility->id], array_column($suzulmus['kurumlar'], 'id'));
    }

    public function test_admin_dashboard_shows_category_demand_by_real_views(): void
    {
        $this->elderlyFacility->update(['views_count' => 300]);
        $this->childFacility->update(['views_count' => 100]);

        $response = $this->withSession(['admin_id' => $this->admin->id])->get('/admin');

        // 15 Kasım 2026: kullanıcının kararı - ziyaret/ilgi istatistikleri İstatistikler sayfasına taşındı (Google Analytics);
        // Genel Bakış yalnızca oraya bağlantı verir.
        $response->assertOk()->assertSee('İstatistikler sayfasında')->assertDontSee('Kurum Türüne Göre İlgi');
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/site-istatistikleri')->assertOk()
            ->assertSee('Ziyaretçi İstatistikleri')->assertSee('Google Analytics bağlantısı ayarlı değil');

    }

    // 14 Agustos 2026: kullanicinin bildirdigi hata - "kurum ismi yaparak
    // yapilan filtrelemelerde yazilan kelimeler ters yaziliyor, bosluk
    // vermek isteyince satirin basina gidiyor". Kok neden: bu 3 admin
    // arama kutusunda HEM oninput="this.form.submit()" (senkron tam sayfa
    // yenileme) HEM de ayni forma bagli AJAX instant-filter (bkz.
    // location-filter-script.blade.php) AYNI ANDA calisiyordu - inline
    // reload her zaman once tetiklenip her tus vurusunda sayfayi
    // yeniliyor, autofocus imleci basa donduruyordu. Bu test, o kirik
    // oninput ozniteliginin bir daha geri gelmedigini dogrular.
    public function test_admin_search_inputs_do_not_reload_page_on_every_keystroke(): void
    {
        $pages = [
            '/admin/kurumlar',
            '/admin/kullanicilar/aileler',
            '/admin/kullanicilar/kurum-yetkilileri',
        ];

        foreach ($pages as $page) {
            $response = $this->withSession(['admin_id' => $this->admin->id])->get($page);
            $response->assertOk();
            $this->assertStringNotContainsString('oninput="this.form.submit()"', $response->getContent(), "{$page} hala her tus vurusunda sayfayi yeniliyor.");
        }
    }

    // 18 Agustos 2026: kullanicinin bildirdigi gercek hata - "kurumlar
    // sekmesindeki islemler gorunmuyor". Kok neden: admin/layout.blade.php
    // sayfa YUKLENDIGINDE tablolari otomatik yatay-kaydirilabilir yapan JS,
    // AJAX anlik filtre sonucu YENIDEN render edilen tabloyu bir daha
    // sarmiyordu - dar ekranda son sutun (islem butonlari) erisilemez
    // oluyordu. Duzeltme HEM ilk yuklemede HEM AJAX yanitinda
    // admin-table-scroll sinifinin var oldugunu dogrular.
    public function test_admin_instant_filter_tables_stay_horizontally_scrollable_after_ajax_refresh(): void
    {
        $pages = [
            '/admin/kurumlar',
            '/admin/kullanicilar/aileler',
            '/admin/kullanicilar/kurum-yetkilileri',
        ];

        foreach ($pages as $page) {
            $initial = $this->withSession(['admin_id' => $this->admin->id])->get($page);
            $initial->assertOk();
            // 17 Ekim 2026: bu listeler 1 ve 11 Ekim'de tablodan, yana kaydırma
            // gerektirmeyen karta çevrildi; artık hiç geniş tablo olmamalı.
            $this->assertStringNotContainsString('<table', $initial->getContent(), "{$page} ilk yuklemede genis tablo iceriyor.");

            $ajax = $this->withSession(['admin_id' => $this->admin->id])
                ->get($page.'?q=', ['X-Requested-With' => 'XMLHttpRequest']);
            $ajax->assertOk();
            $this->assertStringNotContainsString('<table', $ajax->json('html'), "{$page} AJAX yenilemesinden sonra genis tablo iceriyor.");
        }
    }

    // 18 Agustos 2026: kullanicinin ekran goruntusuyle bildirdigi gercek
    // hata - kurum gorseli eklerken tarayici GERI tusuna basinca ekranda
    // ham JSON metni ({"count":...,"html":"..."}) gorundu. Kok neden:
    // location-filter-script.blade.php AJAX (fetch) yanitindan sonra
    // history.replaceState ile adres cubugunu degistiriyor, ama bu JSON
    // yaniti hicbir cache basligi tasimiyordu - tarayici GERI tusunda o
    // URL'e sunucuya sormadan fetch'ten kalma JSON'i onbellekten geri
    // getirebiliyordu. TUM anlik-filtre uc noktalari artik no-store
    // donuyor, bu test o basligin var oldugunu dogrular.
    public function test_ajax_filter_endpoints_are_never_cached_to_prevent_raw_json_on_back_button(): void
    {
        $endpoints = [
            '/admin/kurumlar',
            '/admin/kullanicilar/aileler',
            '/admin/kullanicilar/kurum-yetkilileri',
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withSession(['admin_id' => $this->admin->id])
                ->get($endpoint.'?q=', ['X-Requested-With' => 'XMLHttpRequest']);
            $response->assertOk();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control') ?? '', "{$endpoint} AJAX yaniti onbelleklenmeye acik kalmis.");
        }

        $public = $this->get('/kurumlar?bolum=yasli-bakim', ['X-Requested-With' => 'XMLHttpRequest']);
        $public->assertOk();
        $this->assertStringContainsString('no-store', $public->headers->get('Cache-Control') ?? '');

        $home = $this->get('/?bolum=yasli-bakim&listele=1', ['X-Requested-With' => 'XMLHttpRequest']);
        $home->assertOk();
        $this->assertStringContainsString('no-store', $home->headers->get('Cache-Control') ?? '');
    }

    private function adminFacilityUpdatePayload(Facility $facility, array $overrides = []): array
    {
        return array_merge([
            'name' => $facility->name,
            'city_id' => $facility->city_id,
            'facility_category_id' => $facility->facility_category_id,
        ], $overrides);
    }

    // 22 Aralık 2026: kullanıcının talebi - kurum e-postası yönetici formundan ve kurum panelinden yazılabilsin.
    public function test_kurum_epostasi_admin_ve_kurum_panelinden_guncellenir(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar/'.$this->rehabFacility->id.'/edit')->assertOk()->assertSee('name="email"', false);
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['email' => ' Info@Kurum-Ornek.com ']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('info@kurum-ornek.com', $this->rehabFacility->fresh()->email);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['email' => 'gecersiz-adres']))
            ->assertSessionHasErrors(['email' => 'E-posta adresi geçerli değil (örnek: info@kurumadi.com).']);
        $this->assertSame('info@kurum-ornek.com', $this->rehabFacility->fresh()->email);

        // E-posta alanı gönderilmeyen kayıt mevcut adresi silmez.
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['vacancy_general' => '1']))
            ->assertRedirect();
        $this->assertSame('info@kurum-ornek.com', $this->rehabFacility->fresh()->email);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/profil')->assertOk()->assertSee('Kurum e-postası');
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->put('/site/bakimeviara/kurum-panel/profil', [
                'name' => $this->childFacility->name, 'city_id' => $this->city->id, 'email' => 'Iletisim@CocukKurum.com',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('iletisim@cocukkurum.com', $this->childFacility->fresh()->email);
        $this->get('/site/bakimeviara/kurumlar/'.$this->childFacility->slug)->assertDontSee('iletisim@cocukkurum.com');
    }

    public function test_sabit_hatta_whatsapp_numarasi_admin_ve_panelden_girilir_ve_kullanilir(): void
    {
        // 22 Aralık 2026: WhatsApp'ı sabit hatta bağlı kurum - "WhatsApp numarası" doluysa sabit hat da WhatsApp sayılır.
        $this->rehabFacility->update(['phone' => '0224 222 33 44', 'whatsapp_phone' => null]);
        $this->assertSame('', kayit_whatsapp_numarasi($this->rehabFacility->fresh()));
        $this->assertNull(facility_public_whatsapp_url($this->rehabFacility->fresh()));

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/kurumlar/'.$this->rehabFacility->id.'/edit')->assertOk()->assertSee('name="whatsapp_phone"', false);
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['whatsapp_phone' => '123']))
            ->assertSessionHasErrors(['whatsapp_phone' => 'WhatsApp numarası geçerli değil (örnek: 0224 123 45 67 ya da 0532 123 45 67).']);
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['phone' => '0224 222 33 44', 'whatsapp_phone' => ' 0224 222 33 44 ']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $kurum = $this->rehabFacility->fresh();
        $this->assertSame('0224 222 33 44', $kurum->whatsapp_phone);
        $this->assertSame('902242223344', kayit_whatsapp_numarasi($kurum));
        $this->assertStringStartsWith('https://wa.me/902242223344?text=', facility_public_whatsapp_url($kurum));
        $this->assertStringStartsWith('https://wa.me/902242223344?text=', \App\Support\KurumTalepBildirimi::whatsappAdresi($kurum, 'Deneme'));

        // Boş bırakılınca eski kurala döner: cep telefonu varsa o kullanılır.
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['phone' => '0532 111 22 33', 'whatsapp_phone' => '']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($this->rehabFacility->fresh()->whatsapp_phone);
        $this->assertSame('905321112233', kayit_whatsapp_numarasi($this->rehabFacility->fresh()));

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/profil')->assertOk()->assertSee('WhatsApp numarası');
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->put('/site/bakimeviara/kurum-panel/profil', [
                'name' => $this->childFacility->name, 'city_id' => $this->city->id, 'phone' => '0224 555 66 77', 'whatsapp_phone' => '0224 555 66 77',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('902245556677', kayit_whatsapp_numarasi($this->childFacility->fresh()));
    }

    public function test_sabit_hatli_kurumlara_whatsapp_sorgusu_kaydedilir_ve_suzulur(): void
    {
        // 22 Aralık 2026: önce "WhatsApp'ta Dene", sonra sonuç: açıldı / yok / ayrı numara / geri al.
        $yap = fn (string $ad, string $tel) => tap(Facility::create([
            'name' => $ad, 'slug' => \Illuminate\Support\Str::slug($ad), 'city_id' => $this->city->id,
            'facility_category_id' => $this->elderlyCategory->id, 'ownership_type' => 'ozel', 'address' => 'Test',
            'phone' => $tel, 'phone_type' => classify_phone_type($tel), 'is_published' => true,
        ]), fn ($f) => $f->forceFill(['created_at' => now()->addHour()])->saveQuietly());
        $acilan = $yap('Sabit Acilan Huzurevi', '0224 222 33 44');
        $yokOlan = $yap('Sabit Yok Huzurevi', '0224 555 66 77');
        $numarali = $yap('Sabit Numarali Huzurevi', '0224 888 99 00');
        $yap('Cepli Huzurevi', '0532 111 22 33');
        $admin = ['admin_id' => $this->admin->id];
        $git = fn (string $url) => $this->withSession($admin)->get($url);

        $git('/admin/kurum-davetleri?group=landline')->assertOk()
            ->assertSee('Sabit Acilan Huzurevi')->assertDontSee('Cepli Huzurevi')
            ->assertSee('WhatsApp\'ta Dene', false)->assertSee('📞 Denenmedi');

        // Dene: sabit hat numarası + hazır davet mesajıyla WhatsApp açılır, durum değişmez.
        $dene = $git('/admin/kurum-davetleri/'.$acilan->id.'/whatsapp-dene');
        $this->assertStringStartsWith('https://wa.me/902242223344?text=', $dene->headers->get('Location'));
        $this->assertNull($acilan->fresh()->whatsapp_sorgu);

        $this->withSession($admin)->post('/admin/kurum-davetleri/'.$acilan->id.'/whatsapp-sorgu', ['sonuc' => 'acildi'])->assertRedirect();
        $this->assertSame('var', $acilan->fresh()->whatsapp_sorgu);
        $this->assertSame('sent', $acilan->fresh()->invitation_status);
        $this->assertSame('902242223344', kayit_whatsapp_numarasi($acilan->fresh()));

        $this->withSession($admin)->post('/admin/kurum-davetleri/'.$yokOlan->id.'/whatsapp-sorgu', ['sonuc' => 'yok'])->assertRedirect();
        $this->assertSame('yok', $yokOlan->fresh()->whatsapp_sorgu);

        $this->withSession($admin)->post('/admin/kurum-davetleri/'.$numarali->id.'/whatsapp-sorgu', ['sonuc' => 'numara', 'numara' => ''])
            ->assertSessionHasErrors('numara');
        $this->withSession($admin)->post('/admin/kurum-davetleri/'.$numarali->id.'/whatsapp-sorgu', ['sonuc' => 'numara', 'numara' => '0532 444 55 66'])->assertRedirect();
        $this->assertSame('905324445566', kayit_whatsapp_numarasi($numarali->fresh()));
        $this->assertSame('var', $numarali->fresh()->whatsapp_sorgu);

        $git('/admin/kurum-davetleri?group=landline'); // önceki onay mesajı (kurum adı geçer) burada tüketilir
        $git('/admin/kurum-davetleri?group=landline')->assertOk()->assertSee('Sabit Acilan Huzurevi')->assertSee('Sabit Yok Huzurevi'); // varsayılan: tümü
        $git('/admin/kurum-davetleri?group=landline&wa=sorulmadi')->assertOk()->assertDontSee('Sabit Acilan Huzurevi')->assertDontSee('Sabit Yok Huzurevi');
        $git('/admin/kurum-davetleri?group=landline&wa=var')->assertOk()
            ->assertSee('Sabit Acilan Huzurevi')->assertSee('Sabit Numarali Huzurevi')->assertDontSee('Sabit Yok Huzurevi')->assertSee('Davet Gönder');
        $git('/admin/kurum-davetleri?group=landline&wa=yok')->assertOk()->assertSee('Sabit Yok Huzurevi')->assertDontSee('Sabit Acilan Huzurevi');

        // 444 çağrı merkezi hattı: sabit hat sayılır, listede görünür ama WhatsApp numarası olamaz.
        $this->assertSame('landline', classify_phone_type('444 7 686'));
        $this->assertSame('landline', classify_phone_type('0444 7686'));
        $this->assertFalse(whatsapp_numarasi_gecerli_mi('444 7 686'));
        $hat444 = $yap('Cagri Merkezli Huzurevi', '444 7 686');
        $git('/admin/kurum-davetleri?group=landline')->assertOk()->assertSee('Cagri Merkezli Huzurevi')->assertSee('444 hattı');
        $this->withSession($admin)->post('/admin/kurum-davetleri/'.$hat444->id.'/whatsapp-sorgu', ['sonuc' => 'numara', 'numara' => '444 7 686'])
            ->assertSessionHasErrors('numara');
        $this->withSession($admin)->post('/admin/kurum-davetleri/'.$hat444->id.'/whatsapp-sorgu', ['sonuc' => 'numara', 'numara' => '0532 777 88 99'])->assertRedirect();
        $this->assertSame('905327778899', kayit_whatsapp_numarasi($hat444->fresh()));

        // Geri al: Denenmedi listesine döner, WhatsApp numarası silinir.
        $this->withSession($admin)->post('/admin/kurum-davetleri/'.$acilan->id.'/whatsapp-sorgu', ['sonuc' => 'geri'])->assertRedirect();
        $this->assertNull($acilan->fresh()->whatsapp_sorgu);
        $this->assertNull($acilan->fresh()->whatsapp_phone);
        $this->assertSame('landline_only', $acilan->fresh()->invitation_status);
    }

    public function test_admin_can_set_vacancy_for_facility_with_no_facility_user_account(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi denetimde bulunan gercek
        // hata - "Boş Yer Durumu" SADECE kurumun kendi panelinden
        // (oturum acmis bir FacilityUser gerektirir) guncellenebiliyordu.
        // Anlasmali-ama-sahiplenilmemis (hic FacilityUser hesabi olmayan)
        // kurumlarda bu bilgiyi guncelleyecek HICBIR yol yoktu. rehabFacility
        // (fizik-tedavi -> genel/tek alan doluluk) icin admin'in artik bu
        // alani dogrudan duzenleyebildigini dogruluyoruz.
        $this->rehabFacility->update(['is_broker_managed' => true, 'is_claimed' => false]);
        $this->assertNull($this->rehabFacility->facilityUsers()->first());

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['vacancy_general' => '1']))
            ->assertRedirect();

        $this->rehabFacility->refresh();
        $this->assertTrue($this->rehabFacility->vacancy_general);
        $this->assertNotNull($this->rehabFacility->vacancy_updated_at);

        // Genel alan icin cinsiyet-ayrimli (yasli-bakim) kurumda "Bay/Bayan"
        // kullanilmali - elderlyFacility ile ayni akisi dogrular.
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->elderlyFacility->id, $this->adminFacilityUpdatePayload($this->elderlyFacility, ['vacancy_male' => '1', 'vacancy_female' => '0']))
            ->assertRedirect();

        $this->elderlyFacility->refresh();
        $this->assertTrue($this->elderlyFacility->vacancy_male);
        $this->assertFalse($this->elderlyFacility->vacancy_female);
    }

    public function test_admin_adding_duplicate_category_name_shows_error_not_500(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi denetimde bulunan gercek
        // hata - kardes controller CityController::store() 'unique:cities,name'
        // kullanirken bu form hic benzersizlik kontrolu yapmiyordu, ayni
        // isimle ikinci kez kategori eklenince ham bir QueryException
        // (500 hata sayfasi) firliyordu.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kategoriler', ['name' => $this->rehabCategory->name, 'brand_scope' => 'fizik-tedavi'])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, \App\Models\FacilityCategory::where('name', $this->rehabCategory->name)->count());
    }

    public function test_admin_marking_site_visited_sets_timestamp_once_and_shows_public_badge(): void
    {
        $this->rehabFacility->update(['is_broker_managed' => true]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['site_visited' => '1', 'is_published' => '1']))
            ->assertRedirect();

        $first = $this->rehabFacility->fresh()->site_visited_at;
        $this->assertNotNull($first);

        // 29 Agustos 2026: tekrar kaydedince (checkbox hala isaretliyken)
        // tarih SIFIRLANMAMALI - bkz. Admin\FacilityController::update() yorumu.
        $this->travel(1)->hours();
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['site_visited' => '1', 'is_published' => '1']))
            ->assertRedirect();
        $this->assertTrue($first->equalTo($this->rehabFacility->fresh()->site_visited_at));

        $response = $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)->assertOk();
        $this->assertStringContainsString('Yerinde Ziyaret Edildi', $response->getContent());

        // Isaret kaldirilip kaydedilirse silinmeli.
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility))
            ->assertRedirect();
        $this->assertNull($this->rehabFacility->fresh()->site_visited_at);
    }

    // 14 Agustos 2026: kullanicinin talebi - admin bir kuruma telefon
    // numarasi ekleyip kaydettiginde, kurum otomatik olarak dogru gruba
    // (cep/sabit hat) siniflandirilsin - bu alan (phone_type) WhatsApp
    // davet kuyrugunu belirliyor (bkz. helpers.php classify_phone_type(),
    // Admin\FacilityController::update()).
    public function test_admin_can_update_description_on_broker_managed_facility_with_video(): void
    {
        // 3 Eylul 2026: kullanicinin bildirdigi gercek hata - anlasmali,
        // videosu olan bir kurumda aciklamayi degistirip "Kaydet" deyince
        // guncellenmiyordu. Gercek senaryoyu (is_broker_managed + video_path
        // dolu + minimal olmayan tam form payload'u) birebir taklit eder.
        $this->childFacility->update(['is_broker_managed' => true, 'video_path' => 'facilities/videos/mevcut-test.mp4']);

        $response = $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->childFacility->id, [
                'name' => $this->childFacility->name,
                'city_id' => $this->childFacility->city_id,
                'facility_category_id' => $this->childFacility->facility_category_id,
                'district' => $this->childFacility->district,
                'address' => $this->childFacility->address,
                'phone' => $this->childFacility->phone,
                'description' => 'GUNCELLENMIS ACIKLAMA METNI 12345',
                'capacity' => $this->childFacility->capacity,
                'price_min' => $this->childFacility->price_min,
                'price_max' => $this->childFacility->price_max,
                'is_published' => '1',
            ]);

        $response->assertRedirect();
        $this->assertSame('GUNCELLENMIS ACIKLAMA METNI 12345', $this->childFacility->fresh()->description);
    }

    public function test_admin_saving_facility_phone_auto_classifies_phone_type(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['phone' => '0532 111 22 33']))
            ->assertRedirect();
        $this->assertSame('mobile', $this->rehabFacility->fresh()->phone_type);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['phone' => '0224 111 22 33']))
            ->assertRedirect();
        $this->assertSame('landline', $this->rehabFacility->fresh()->phone_type);
    }

    // 14 Agustos 2026: kullanicinin talebi - "kaydet'e basinca 2 defa geri
    // tusuna basmam gerekiyor" (ilk cozum: kaydedince dogrudan filtrelenmis
    // listeye donmek).
    //
    // 18 Agustos 2026: kullanicinin talebi uzerine bu GERI ALINDI - ayni
    // kuruma birden fazla gorsel ekleyip/silen admin her kayittan sonra
    // listeye atilmak istemiyor. Artik kayittan sonra AYNI duzenleme
    // sayfasinda kalinir, filtrelenmis liste bilgisi query string'te tasinir
    // ve sayfada GORUNUR bir "← Listeye dön" linki olarak sunulur - admin
    // isini bitirdiginde kendi kontrolunde listeye doner (tarayici geri
    // tusuna hic gerek kalmadan, orijinal "2 defa geri tusu" sikayeti de
    // boylece cozulur).
    public function test_admin_saving_facility_from_filtered_list_keeps_return_link_and_stays_on_edit_page(): void
    {
        // 14 Agustos 2026: gercek tarayicida bu deger Laravel'in kendi
        // url()->previous() mekanizmasiyla (StartSession'in her GET
        // isteginde session'a yazdigi '_previous.url') otomatik doluyor -
        // burada ayni session anahtarini dogrudan set ederek, iki ayri
        // test HTTP cagrisi arasinda 'array' session sürücüsünün durumu
        // gercekten koruyup korumadigina bagli olmadan senaryoyu dogruluyoruz.
        $listUrl = url('/admin/kurumlar?q='.urlencode($this->rehabFacility->name));

        $editResponse = $this->withSession(['admin_id' => $this->admin->id, '_previous.url' => $listUrl])
            ->get('/admin/kurumlar/'.$this->rehabFacility->id.'/edit');
        $editResponse->assertOk();
        $editResponse->assertSee('name="return_to" value="'.$listUrl, false);
        $editResponse->assertSee('href="'.$listUrl, false);

        $expectedEditUrl = route('admin.facilities.edit', $this->rehabFacility).'?return_to='.urlencode($listUrl);

        $updateResponse = $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['return_to' => $listUrl]));
        $updateResponse->assertRedirect($expectedEditUrl);

        // Kaydettikten sonra donulen duzenleme sayfasi da ayni "Listeye dön"
        // linkini korumali - ikinci bir gorsel islemi icin tekrar filtreli
        // listeden girmeye gerek kalmasin.
        $secondEditResponse = $this->withSession(['admin_id' => $this->admin->id])->get($expectedEditUrl);
        $secondEditResponse->assertOk();
        $secondEditResponse->assertSee('href="'.$listUrl, false);
    }

    public function test_admin_facility_update_ignores_foreign_return_to_url(): void
    {
        // 14 Agustos 2026: acik yonlendirme (open redirect) korumasi -
        // return_to sadece /admin/kurumlar ile baslamiyorsa yoksayilmali.
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['return_to' => 'https://evil.example.com/phish']))
            ->assertRedirect(route('admin.facilities.edit', $this->rehabFacility));
    }

    // 14 Agustos 2026: kullanicinin talebi uzerine yapilan denetimde bulunan
    // ayni sinif hatalar - dropdown filtrelerde de HEM onchange="this.form.
    // submit()" HEM AJAX instant-filter ayni anda bagliydi.
    public function test_admin_filter_dropdowns_do_not_double_submit(): void
    {
        $pages = [
            '/admin/kurumlar',
            '/admin/kullanicilar/aileler',
            '/admin/kullanicilar/kurum-yetkilileri',
        ];

        foreach ($pages as $page) {
            $response = $this->withSession(['admin_id' => $this->admin->id])->get($page);
            $response->assertOk();
            $this->assertStringNotContainsString('onchange="this.form.submit()"', $response->getContent(), "{$page} hala dropdown secilince sayfayi yeniliyor.");
        }
    }

    // 14 Agustos 2026: kullanicinin talebi - ayni denetimde bulunan bir
    // baska ayni-sinif sorun: ContentPageController::update() sabit bir
    // route'a redirect edip, admin brand/type filtreliyken kaydedince
    // filtreyi kaybediyordu (bkz. Admin\ContentPageController::update()).
    public function test_admin_content_page_update_preserves_filter(): void
    {
        $page = \App\Models\ContentPage::create([
            'brand' => 'bakimevleri', 'type' => 'guide', 'title' => 'Test Rehberi',
            'summary' => 'Ozet', 'slug' => 'test-rehberi', 'body' => 'Icerik',
        ]);

        $response = $this->withSession(['admin_id' => $this->admin->id])
            ->from('/admin/sayfalar?brand=bakimevleri&type=guide')
            ->put('/admin/sayfalar/'.$page->id, [
                'brand' => 'bakimevleri', 'type' => 'guide', 'title' => 'Guncellenmis Rehber',
                'summary' => 'Ozet', 'body' => 'Yeni icerik',
            ]);

        $response->assertRedirect('/admin/sayfalar?brand=bakimevleri&type=guide');
    }

    // 14 Agustos 2026: kullanicinin talebi - phone_type'a benzer sekilde,
    // kurum duzenlenirken serbest metin "district" alani, districts
    // tablosundaki district_id FK ile otomatik senkronize edilsin (bkz.
    // Admin\FacilityController::resolveDistrictId(), DataQualityService::
    // districtAudit()).
    public function test_admin_saving_facility_syncs_district_id_from_text(): void
    {
        $district = \App\Models\District::create(['city_id' => $this->city->id, 'name' => 'Nilüfer', 'slug' => 'nilufer']);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['district' => 'Nilüfer']))
            ->assertRedirect();

        $this->assertSame($district->id, $this->rehabFacility->fresh()->district_id);
    }

    public function test_admin_saving_facility_with_unmatched_district_text_does_not_clear_existing_district_id(): void
    {
        $district = \App\Models\District::create(['city_id' => $this->city->id, 'name' => 'Nilüfer', 'slug' => 'nilufer']);
        $this->rehabFacility->update(['district_id' => $district->id, 'district' => 'Nilüfer']);

        // Eslesmeyen/serbest bir metinle kaydedilirse mevcut district_id
        // KORUNMALI - sessizce null'lanmamali.
        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, ['district' => 'Bilinmeyen Bolge Xyz']))
            ->assertRedirect();

        $this->assertSame($district->id, $this->rehabFacility->fresh()->district_id);
    }

    // 14 Agustos 2026: kullanicinin talebi - "boyle hatalar affedilemez"
    // uyarisi uzerine yapilan genis site denetiminde bulunan gercek/yaygin
    // sorun: kurum detay sayfasindaki 4 form (yorum/soru/teklif talebi/
    // ziyaret talebi) dogrulama hatasi olunca kullanicinin yazdigi HER SEYI
    // siliyordu (old() hic kullanilmiyordu). Bu test, soru VE teklif
    // formlarinin artik girilen degerleri koruduğunu dogrular.
    public function test_facility_show_page_forms_preserve_input_on_validation_error(): void
    {
        // 15 Aralık 2026: soru için aile girişi şart; ad alanı kalktı, hatalı soru metni korunmalı.
        $this->withSession(['family_user_id' => $this->family->id])->post('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/soru-sor', [
            'question' => 'Yer?',
        ])->assertSessionHasErrors('question', null, 'soru'); // 17 Aralık 2026: soru hataları ayrı "soru" torbasında

        $questionPage = $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug);
        $questionPage->assertSee('value="Yer?"', false);

        $this->post('/site/bakimevleri/teklif-talebi', [
            'facility_id' => $this->rehabFacilityClaimed->id,
            'full_name' => '',
            'phone' => '05551234567',
            'message' => 'Ihtiyac detayi test mesaji',
        ])->assertSessionHasErrors('full_name');

        $offerPage = $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug);
        $offerPage->assertSee('value="05551234567"', false);
        $offerPage->assertSee('Ihtiyac detayi test mesaji');
    }

    // 14 Agustos 2026: kullanicinin talebi uzerine yapilan genis site
    // denetiminde bulunan yaris durumu - bkz. Family\DashboardController::
    // acceptQuote() ayni tarihli yorum. Bu test gercek eszamanliligi
    // simule edemez (SQLite testlerde gercek satir kilidi yok) ama YENI
    // eklenen "kilit icinde tekrar kontrol" mantiginin dogru calistigini
    // (zaten kabul edilmis bir talebe ikinci bir teklifin kabul
    // edilemedigini, ilk kabulun BOZULMADIGINI) dogrular.
    public function test_accepting_quote_fails_if_another_quote_already_accepted_for_same_request(): void
    {
        $request = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Cift Kabul Testi'));

        $quoteA = Quote::create([
            'offer_request_id' => $request->id, 'facility_id' => $this->childFacility->id,
            'facility_user_id' => $this->facilityUser->id, 'price' => 10000, 'price_period' => 'monthly', 'status' => 'pending',
        ]);
        $quoteB = Quote::create([
            'offer_request_id' => $request->id, 'facility_id' => $this->elderlyFacility->id,
            'facility_user_id' => $this->facilityUser->id, 'price' => 12000, 'price_period' => 'monthly', 'status' => 'pending',
        ]);

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimeviara/aile/teklif/'.$quoteA->id.'/kabul-et')
            ->assertRedirect();

        $this->assertSame($quoteA->id, $request->fresh()->accepted_quote_id);

        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimeviara/aile/teklif/'.$quoteB->id.'/kabul-et')
            ->assertSessionHasErrors('quote');

        $this->assertSame($quoteA->id, $request->fresh()->accepted_quote_id);
        // quoteB, quoteA kabul edilirken zaten 'declined' yapilmisti (kardes
        // teklifler otomatik reddedilir) - ikinci kabul denemesi bunu tekrar
        // 'accepted'a CEVIRMEMELI, 'declined' olarak kalmali.
        $this->assertSame('declined', $quoteB->fresh()->status);
    }

    // 14 Agustos 2026: kullanicinin talebi uzerine yapilan genis site
    // denetiminde bulunan guvenlik acigi - bkz. Facility\SubscriptionController
    // ayni tarihli yorum. 'image' validation kurali SVG'yi de kabul
    // ediyordu (icine <script> gomulup admin panelinde acildiginda
    // calisabilirdi). Bu test mimes: kuralinin SVG'yi reddettigini dogrular.
    public function test_subscription_package_purchase_rejects_svg_receipt(): void
    {
        Storage::fake('local');

        $package = \App\Models\SubscriptionPackage::create([
            'name' => 'Test Paket', 'price' => 500, 'bonus_quote_credits' => 5, 'is_active' => true,
        ]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/paketler/'.$package->id, [
                'receipt' => $this->fakeMaliciousSvgUpload(),
            ])
            ->assertSessionHasErrors('receipt');

        $this->assertDatabaseCount('wallet_topups', 0);
    }

    // 14 Agustos 2026: kullanicinin talebi uzerine yapilan genis site
    // denetiminde bulunan N+1 - bkz. Public\PriceGuideController::render()
    // ayni tarihli yorum. facility_category_id secilmedigi icin priceTier()
    // erisimi HER kurum icin ayri bir sorgu tetikliyordu VE bu FK eksik
    // oldugundan kategoriye ozel esikler yerine hep jenerik varsayilanlara
    // duşuyordu (sessiz bir dogruluk hatasi). Bu test sorgu sayisinin
    // fiyatli kurum adediyle BIRLIKTE artmadigini kalici olarak korur.
    public function test_price_guide_page_does_not_n_plus_one_query_on_tier_counts(): void
    {
        for ($i = 0; $i < 9; $i++) {
            $this->facility("Fiyat Test Kurum {$i}", $this->elderlyCategory, true)->update(['price_min' => 10000 + $i * 1000]);
        }

        $queryCount = 0;
        \Illuminate\Support\Facades\DB::listen(function () use (&$queryCount) {
            $queryCount++;
        });

        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/'.$this->city->slug)->assertOk();

        $this->assertLessThan(30, $queryCount, "Beklenenden fazla sorgu ({$queryCount}) - Fiyat Rehberi'nde N+1 geri gelmis olabilir.");
    }

    // 14 Agustos 2026: kullanicinin talebi uzerine yapilan genis site
    // denetiminde bulunan sorun - bkz. Public\FacilityController::index ayni
    // tarihli yorum. Eski bir yer imi/paylasilan link menzil disi bir sayfaya
    // (orn. filtre degisip sayfa sayisi azaldiktan sonra) isaret ediyorsa,
    // filtreye uyan kurum GERCEKTEN varken yanlislikla "kriterlere uygun
    // kurum bulunamadi" gosteriliyordu. Artik son gecerli sayfaya yonlendirir.
    public function test_facility_listing_redirects_out_of_range_page_to_last_valid_page(): void
    {
        // 17 Ekim 2026: sayfa başı kurum sayısı 24 (bkz. FacilityController 6 Ekim), test güncellendi.
        for ($i = 0; $i < 30; $i++) {
            $this->facility("Rehab Sayfalama Kurum {$i}", $this->rehabCategory, true);
        }

        $response = $this->get('/site/bakimevleri/kurumlar?bolum=rehabilitasyon&page=5');

        $response->assertRedirect('/site/bakimevleri/kurumlar?bolum=rehabilitasyon&page=2');
        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Rehab Sayfalama Kurum', false);
    }

    public function test_price_guide_redirects_out_of_range_page_to_last_valid_page(): void
    {
        for ($i = 0; $i < 13; $i++) {
            $this->facility("Fiyat Sayfalama Kurum {$i}", $this->elderlyCategory, true);
        }

        $response = $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/'.$this->city->slug.'?page=9');

        $response->assertRedirect();
        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Fiyat Sayfalama Kurum', false);
    }

    // 15 Agustos 2026: kullanicinin "tek seferde bulunan her seyi duzelt"
    // talebi uzerine yapilan son genis denetimde bulundu - admin "Panelde
    // Gor" ile bir kurum/aile hesabini goruntulerken, o panelin KENDI normal
    // cikis linkine tiklarsa (ust bardaki "Admin Paneline Don" yerine)
    // impersonator_admin_id/name session'da kalmaya devam ediyordu -
    // turuncu banner ve "geri don" butonu gorunmeye devam edip, o butona
    // basan HERKESIN sifresiz admin oturumuna donmesine izin veriyordu.
    public function test_facility_logout_during_impersonation_clears_admin_return_access(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.users.facility-users.impersonate', $this->facilityUser))
            ->assertRedirect();

        $this->assertNotNull(session('impersonator_admin_id'), 'Impersonation basladiginda session anahtari set edilmeli.');

        $this->post('/site/bakimeviara/kurum-panel/cikis')->assertRedirect();

        $this->assertNull(session('impersonator_admin_id'));
        $this->assertNull(session('impersonator_admin_name'));
        $this->assertNull(session('facility_user_id'));
    }

    public function test_family_logout_during_impersonation_clears_admin_return_access(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.users.families.impersonate', $this->family))
            ->assertRedirect();

        $this->assertNotNull(session('impersonator_admin_id'));

        $this->post('/site/bakimeviara/aile/cikis')->assertRedirect();

        $this->assertNull(session('impersonator_admin_id'));
        $this->assertNull(session('impersonator_admin_name'));
        $this->assertNull(session('family_user_id'));
    }

    // 15 Agustos 2026: kullanicinin ayni turdeki talebi uzerine bulundu -
    // cop kutusundan bir kurum geri yuklenince, o kuruma bagli TUM
    // FacilityUser kayitlari kosulsuz 'active' yapiliyordu. Admin'in
    // kotuye kullanim nedeniyle KASITLI banladigi bir hesap, kurum silinip
    // (askiya alinip) sonra geri yuklenince sessizce tekrar aktif oluyordu.
    public function test_trash_restore_does_not_reactivate_manually_suspended_facility_user(): void
    {
        $facility = $this->facility('Cop Kutusu Test Kurum', $this->childCategory, true);
        $bannedUser = FacilityUser::create([
            'facility_id' => $facility->id,
            'name' => 'Kotuye Kullanici',
            'email' => 'banli@test.local',
            'phone' => '05559998877',
            'password' => Hash::make('Kurum12345!'),
            'status' => 'suspended',
            'email_verified_at' => now(),
        ]);

        $facility->delete();

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/cop-kutusu/facility/'.$facility->id.'/geri-yukle')
            ->assertRedirect();

        $this->assertSame('suspended', $bannedUser->fresh()->status, 'Kasitli banli hesap otomatik aktive edilmemeli.');
    }

    // 15 Agustos 2026: ayni denetim turunde bulundu - Cop Kutusu son
    // sayfadaki tek kaydi geri yukleyip/silince back() ile ayni (artik bos)
    // sayfaya donuyordu, admin "kayit yok" saniyordu.
    public function test_trash_index_redirects_out_of_range_page_to_last_valid_page(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->facility('Cop Sayfalama Kurum '.$i, $this->childCategory, true)->delete();
        }

        $response = $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/cop-kutusu?type=facility&page=99');

        $response->assertRedirect();
        $this->withSession(['admin_id' => $this->admin->id])
            ->get($response->headers->get('Location'))
            ->assertOk();
    }

    // 15 Agustos 2026: ayni denetim turunde bulundu - WhatsApp numarasi
    // sadece "hepsi rakam mi" diye kontrol ediliyordu, yerel format
    // ("05321234567") kaydedilince platform geneli WhatsApp butonu/canli
    // sohbet widget'i sessizce calismaz hale geliyordu (wa.me/ gecersiz
    // numara formati). Artik kaydedilmeden once normalize ediliyor.
    public function test_whatsapp_number_is_normalized_to_international_format_on_save(): void
    {
        $this->assertSame('905321234567', normalize_whatsapp_number('05321234567'));
        $this->assertSame('905321234567', normalize_whatsapp_number('+90 532 123 45 67'));
        $this->assertSame('905321234567', normalize_whatsapp_number('905321234567'));
        $this->assertSame('905321234567', normalize_whatsapp_number('5321234567'));
    }

    // 15 Agustos 2026: ayni denetim turunde bulundu - facilities.city_id FK'si
    // cascadeOnDelete, ama silme kontrolu exists() Facility::SoftDeletes
    // yuzunden cop kutusundaki kurumlari gormuyordu - bir sehirdeki tum
    // kurumlar cop kutusundaysa sehir silinebiliyor, bu da MySQL'in o
    // kurumlari GERI DONDURULEMEZ sekilde fiziksel silmesine yol aciyordu.
    public function test_city_deletion_is_blocked_when_only_trashed_facilities_remain(): void
    {
        $city = City::create(['name' => 'Cop Kutusu Sehir Test', 'slug' => 'cop-kutusu-sehir-test']);
        $facility = Facility::create([
            'name' => 'Cop Kutusundaki Kurum',
            'slug' => 'cop-kutusundaki-kurum',
            'city_id' => $city->id,
            'facility_category_id' => $this->childCategory->id,
            'district' => 'Merkez',
            'address' => 'Adres',
            'phone' => '02120000000',
            'description' => 'Aciklama',
            'capacity' => 20,
            'services' => ['bakim'],
            'is_published' => true,
            'is_featured' => false,
            'is_claimed' => false,
            'free_quote_credits' => 0,
            'balance' => 0,
        ]);
        $facility->delete();

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/sehirler/'.$city->id)
            ->assertRedirect();

        $this->assertNotNull(City::find($city->id), 'Cop kutusunda kurumu olan sehir silinmemeli.');
        $this->assertSoftDeleted('facilities', ['id' => $facility->id]);
    }

    public function test_facility_category_deletion_is_blocked_when_only_trashed_facilities_remain(): void
    {
        $category = FacilityCategory::create(['name' => 'Cop Kutusu Kategori Test', 'slug' => 'cop-kutusu-kategori-test', 'brand_scope' => 'bakimevleri']);
        $facility = Facility::create([
            'name' => 'Cop Kutusundaki Kurum 2',
            'slug' => 'cop-kutusundaki-kurum-2',
            'city_id' => $this->city->id,
            'facility_category_id' => $category->id,
            'district' => 'Merkez',
            'address' => 'Adres',
            'phone' => '02120000000',
            'description' => 'Aciklama',
            'capacity' => 20,
            'services' => ['bakim'],
            'is_published' => true,
            'is_featured' => false,
            'is_claimed' => false,
            'free_quote_credits' => 0,
            'balance' => 0,
        ]);
        $facility->delete();

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kategoriler/'.$category->id)
            ->assertRedirect();

        $this->assertNotNull(FacilityCategory::find($category->id), 'Cop kutusunda kurumu olan kategori silinmemeli.');
        $this->assertSoftDeleted('facilities', ['id' => $facility->id]);
    }

    // 17 Agustos 2026: kullanicinin bildirdigi hata - QATEST Daily gunluk
    // kontrol kurumlari (source='qa_test') anasayfa/liste/rehber gibi kesif
    // yuzeylerinde gercek ailelerin karsisina cikiyordu. Facility::
    // scopeDiscoverable() eklendi - ILK denemede source != 'qa_test'
    // kullanildi ama SQL'de bu, source'u NULL olan (yani neredeyse TUM
    // gercek kurumlar) satirlari da SESSIZCE eliyordu (NULL != deger daima
    // BILINMIYOR/false doner). Bu test her iki davranisi da kilitler.
    public function test_discoverable_scope_hides_qa_test_facilities_but_keeps_null_source_facilities(): void
    {
        $normal = $this->facility('Gercek Kurum Null Source', $this->childCategory, true);
        $this->assertNull($normal->source);

        $qaTest = Facility::create([
            'name' => 'QATEST Gizlenmesi Gereken Kurum',
            'slug' => 'qatest-gizlenmesi-gereken-kurum',
            'city_id' => $this->city->id,
            'facility_category_id' => $this->childCategory->id,
            'district' => 'Merkez',
            'address' => 'Adres',
            'phone' => '02120000000',
            'description' => 'Aciklama',
            'capacity' => 20,
            'services' => ['bakim'],
            'is_published' => true,
            'is_claimed' => true,
            'source' => 'qa_test',
            'free_quote_credits' => 5,
            'balance' => 0,
        ]);

        $visibleIds = Facility::discoverable()->pluck('id');

        $this->assertTrue($visibleIds->contains($normal->id), 'source NULL olan gercek kurum kesif sorgusunda gorunmeli.');
        $this->assertFalse($visibleIds->contains($qaTest->id), 'source=qa_test olan test kurumu kesif sorgusunda gizlenmeli.');
    }

    // 17 Agustos 2026: kullanicinin talebi - sahiplenilmemis kurum sayfasinda
    // "size gercekten talep geliyor" kanitini gostermek icin eklenen 30
    // gunluk goruntulenme/telefon/WhatsApp istatistigi. 35 gun once olan
    // olay sayilmamali, 5 gun once olan sayilmali.
    public function test_facility_engagement_stats_30d_only_counts_recent_events(): void
    {
        $facility = $this->rehabFacility;

        $facility->engagementEvents()->create(['type' => 'view', 'created_at' => now()->subDays(35)]);
        $facility->engagementEvents()->create(['type' => 'view', 'created_at' => now()->subDays(5)]);
        $facility->engagementEvents()->create(['type' => 'view', 'created_at' => now()->subDays(1)]);
        $facility->engagementEvents()->create(['type' => 'phone_click', 'created_at' => now()->subDays(2)]);
        $facility->engagementEvents()->create(['type' => 'whatsapp_click', 'created_at' => now()->subDays(40)]);

        $stats = $facility->fresh()->engagementStats30d();

        $this->assertSame(2, $stats['views'], '35 gun onceki goruntulenme sayilmamali, sadece son 30 gun sayilmali.');
        $this->assertSame(1, $stats['phone_clicks']);
        $this->assertSame(0, $stats['whatsapp_clicks'], '40 gun onceki WhatsApp tiklamasi sayilmamali.');
    }

    public function test_facility_show_page_records_view_engagement_event(): void
    {
        $facility = $this->rehabFacilityClaimed;

        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)
            ->assertOk();

        $this->assertDatabaseHas('facility_engagement_events', ['facility_id' => $facility->id, 'type' => 'view']);
    }

    // 17 Agustos 2026: kullanicinin acik talebi - "cok gorunmesi icin her
    // inceleme sayfasina tiklama goruntuleme olarak islenmeli" - onceki
    // 24 saatlik oturum bazli tekillestirme kaldirildi, her ziyaret sayilir.
    public function test_facility_view_count_has_no_session_deduplication(): void
    {
        $facility = $this->rehabFacilityClaimed;
        $startCount = $facility->views_count;

        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)->assertOk();
        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)->assertOk();
        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)->assertOk();

        $this->assertSame($startCount + 3, $facility->fresh()->views_count, 'Ayni oturumdan 3 ziyaretin ucu de sayilmali, tekillestirme olmamali.');
        $this->assertSame(3, DB::table('facility_engagement_events')->where('facility_id', $facility->id)->where('type', 'view')->count());
    }

    // 22 Eylul 2026: bu test eskiden sahiplenilmemis/anlasmasiz HER kurumda
    // gorunen "kilitli/teaser" telefon-WhatsApp butonlarini sinardi - bu UI
    // 20 Eylul 2026'da (bkz. facilities/show.blade.php ayni tarihli yorum)
    // kaldirilip yerine sadece bir talep formu kondu. Tiklama izleme
    // mekanizmasi (data-contact-track + facilities.contact-click) simdi
    // SADECE abonelik odemesi GECERLI olan (Facility::isActiveSubscriber())
    // kurumlarda gorunen dogrudan butonlara bagli - test o senaryoyu kapsar.
    public function test_active_subscriber_facility_page_shows_direct_contact_buttons_and_tracks_clicks(): void
    {
        $facility = $this->rehabFacility;
        // facility_whatsapp_url() sadece mobil (05xx) formatli numaralarda
        // link uretir - fixture'in varsayilan sabit hatti bunun disinda kalir.
        $facility->update([
            'phone' => '05321234567',
            'is_subscribed' => true,
            'subscription_plan' => 'monthly',
            'subscription_started_at' => now(),
            'subscription_paid_until' => now()->addMonth()->toDateString(),
        ]);

        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)
            ->assertOk()
            ->assertSee('Hemen Ara')
            ->assertSee('WhatsApp');

        $this->postJson('/site/bakimeviara/kurumlar/'.$facility->slug.'/iletisim-tiklama', ['type' => 'phone_click'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('facility_engagement_events', ['facility_id' => $facility->id, 'type' => 'phone_click']);

        // Ayni oturumda 2. tiklama 24 saat icinde tekrar sayilmamali.
        $this->postJson('/site/bakimeviara/kurumlar/'.$facility->slug.'/iletisim-tiklama', ['type' => 'phone_click']);
        $this->assertSame(1, DB::table('facility_engagement_events')->where('facility_id', $facility->id)->where('type', 'phone_click')->count());
    }

    // 6 Kasım 2026: kurum sayfası gerçek ilgi ölçümü (yıllık üyelik satışı için kanıt).
    public function test_kurum_sayfasi_gercek_ilgi_olcumu_ve_satis_firsatlari(): void
    {
        $facility = $this->rehabFacility;
        $url = '/site/bakimeviara/kurumlar/'.$facility->slug.'/olay';
        $tarayici = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0'];

        // Sayfada ölçüm betiği ve olay adresi var.
        // Ön kayıtlı kurumda ölçüm betiği var ama doğrudan Ara / WhatsApp düğmesi YOK (aile yine formu kullanır).
        $facility->update(['phone' => '05321234567']);
        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)->assertOk()->assertSee($facility->slug.'\/olay', false)
            ->assertDontSee('href="tel:', false)->assertDontSee('data-kurum-iletisim="arama"', false)
            ->assertDontSee('data-kurum-iletisim="whatsapp"', false)->assertDontSee('Hemen Ara');

        // Ön kayıtlı kurumda "Ara" / "WhatsApp" düğmeleri form penceresi açar; metin "talebiniz kuruma iletilir".
        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)->assertSee('data-ilgi-ac="arama"', false)
            ->assertSee('data-ilgi-ac="whatsapp"', false)->assertSee('talebiniz kuruma iletilir', false)->assertSee('id="ilgi-pencere"', false);
        $this->withServerVariables($tarayici + ['REMOTE_ADDR' => '10.0.0.7'])->postJson($url, ['tur' => 'arama-istek'])->assertNoContent();
        $this->withServerVariables($tarayici + ['REMOTE_ADDR' => '10.0.0.7'])->postJson($url, ['tur' => 'whatsapp-istek'])->assertNoContent();
        $this->assertSame(2, $facility->fresh()->gercekIlgi(30)['istek']);
        $this->post('/site/bakimeviara/kurum-ilgi-talebi', ['facility_id' => $facility->id, 'full_name' => 'Ayşe Test', 'phone' => '05551112233', 'kaynak' => 'whatsapp'])->assertRedirect();
        $this->assertDatabaseHas('facility_interest_leads', ['facility_id' => $facility->id, 'source' => 'whatsapp']);
        // Talep gönderildikten sonra aynı oturumda düğmeler yerine "Talebiniz alındı" görünür.
        $this->get('/site/bakimeviara/kurumlar/'.$facility->slug)->assertDontSee('data-ilgi-ac="arama"', false)->assertSee('Talebiniz alındı');
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')->assertOk()->assertSee('"WhatsApp" düğmesinden', false);
        $this->flushSession();

        // CSRF jetonu olmadan (sendBeacon) kabul edilir; aynı ziyaretçi 24 saatte bir kez sayılır.
        $this->withServerVariables($tarayici)->postJson($url, ['tur' => 'ziyaret'])->assertNoContent();
        $this->withServerVariables($tarayici)->postJson($url, ['tur' => 'ziyaret'])->assertNoContent();
        $this->withServerVariables($tarayici)->postJson($url, ['tur' => 'arama'])->assertNoContent();
        $this->withServerVariables($tarayici)->postJson($url, ['tur' => 'whatsapp'])->assertNoContent();
        $this->withServerVariables($tarayici)->postJson($url, ['tur' => 'yol'])->assertNoContent();
        $this->withServerVariables($tarayici)->postJson($url, ['tur' => 'uydurma'])->assertNoContent();
        $say = fn ($tur) => DB::table('facility_engagement_events')->where('facility_id', $facility->id)->where('type', $tur)->count();
        $this->assertSame(1, $say('js_view'));
        $this->assertSame(1, $say('phone_click'));
        $this->assertSame(1, $say('whatsapp_click'));
        $this->assertSame(1, $say('directions_click'));

        // Botlar ve admin oturumu sayılmaz.
        $this->withServerVariables(['HTTP_USER_AGENT' => 'Googlebot/2.1', 'REMOTE_ADDR' => '10.0.0.9'])->postJson($url, ['tur' => 'ziyaret']);
        $this->withSession(['admin_id' => $this->admin->id])->withServerVariables($tarayici + ['REMOTE_ADDR' => '10.0.0.8'])->postJson($url, ['tur' => 'ziyaret']);
        $this->assertSame(1, $say('js_view'));

        $ilgi = $facility->fresh()->gercekIlgi(30);
        $this->assertSame(1, $ilgi['ziyaret']);
        $this->assertSame(1, $ilgi['arama']);
        $this->assertSame(1, $ilgi['whatsapp']);
        $this->assertSame(1, $ilgi['yol']);

        // Eski butonların gönderdiği 'phone' türü de artık kaydedilir (önceden 422 dönüyordu).
        $facility->update(['phone' => '05321234567', 'is_subscribed' => true, 'subscription_plan' => 'monthly',
            'subscription_started_at' => now(), 'subscription_paid_until' => now()->addMonth()->toDateString()]);
        DB::table('facility_engagement_events')->where('facility_id', $facility->id)->where('type', 'phone_click')->delete();
        $this->postJson('/site/bakimeviara/kurumlar/'.$facility->slug.'/iletisim-tiklama', ['type' => 'phone'])->assertOk();
        $this->assertSame(1, $say('phone_click'));
        $facility->update(['is_subscribed' => false, 'subscription_paid_until' => null]);

        // Satış Fırsatları: gerçek ilgiye göre listelenir, rakamlar ve teklif butonu görünür.
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/satis-firsatlari')
            ->assertOk()->assertSee($facility->name)->assertSee('arama tıklaması')->assertSee('kez aramak/yazmak istedi')->assertSee('Teklif + rakamlar');

        // Teklif linki WhatsApp mesajı kurumun rakamlarını içerir.
        $yon = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurum-davetleri/'.$facility->id.'/teklif-linki?via=whatsapp');
        $yon->assertRedirect();
        $this->assertStringContainsString(rawurlencode('Son 30 günde sitemizde'), $yon->headers->get('Location'));
    }

    public function test_claimed_and_unclaimed_facility_cards_both_use_the_same_full_layout(): void
    {
        // 30 Eylul 2026: kullanicinin talebi - "hepsi (ön kayıtlı dahil)
        // AYNI buyuk kart tipinde olsun" - kucuk kompakt mini-kart
        // TAMAMEN kaldirildi (bkz. facility-card.blade.php ayni tarihli
        // yorum). Bu test artik TERSINI (eski "sahipli buyuk, on kayitli
        // kompakt" ayrimini) degil, HEPSININ AYNI buyuk kart duzenini
        // kullandigini dogrular.
        $response = $this->get('/site/bakimeviara/kurumlar?bolum=rehabilitasyon');

        $response->assertOk();
        $response->assertSee('Karşılaştır');
        $response->assertSee('İncele', false);
        $response->assertDontSee('self-start bg-white border border-gray-100 rounded-lg p-2', false);
    }

    public function test_has_precise_location_rejects_city_centroid_fallback(): void
    {
        $facility = $this->rehabFacility;
        $centroid = config('turkiye_centroids.'.$facility->city->name);

        $facility->update(['lat' => $centroid[0], 'lng' => $centroid[1]]);
        $this->assertFalse($facility->fresh()->hasPreciseLocation(), 'Il merkezi koordinatiyla ayni olan konum hassas sayilmamali.');

        $facility->update(['lat' => $centroid[0] + 0.05, 'lng' => $centroid[1] + 0.05]);
        $this->assertTrue($facility->fresh()->hasPreciseLocation(), 'Il merkezinden belirgin sekilde farkli koordinat hassas sayilmali.');

        $facility->update(['lat' => null, 'lng' => null]);
        $this->assertFalse($facility->fresh()->hasPreciseLocation(), 'lat/lng bossa hassas konum olamaz.');
    }

    // 17 Agustos 2026: kullanicinin bildirdigi hata - kurum silinince bagli
    // sahiplenme basvurusu/teklif talebi/bakiye yuklemesi kayitlari kendi
    // admin listelerinde "kurum silinmemis gibi" gorunmeye devam ediyordu.
    // Bkz. FacilityCascadeService.
    public function test_deleting_facility_cascades_soft_delete_to_related_records(): void
    {
        $facility = $this->rehabFacility;

        $claim = FacilityClaim::create([
            'facility_id' => $facility->id,
            'brand' => 'bakimeviara',
            'applicant_name' => 'Yetkili',
            'applicant_email' => 'kaskad-claim@test.local',
            'applicant_phone' => '05552222222',
            'document_path' => 'claims/ruhsat.png',
            'status' => 'pending',
        ]);
        $offer = OfferRequest::create($this->offerData('bakimeviara', $this->rehabCategory, 'Kaskad talep'));
        $offer->update(['facility_id' => $facility->id]);
        $topup = WalletTopup::create([
            'facility_id' => $facility->id,
            'amount' => 500,
            'receipt_path' => 'topups/dekont.png',
            'status' => 'pending',
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kurumlar/'.$facility->id)
            ->assertRedirect();

        $this->assertSoftDeleted('facility_claims', ['id' => $claim->id]);
        $this->assertSoftDeleted('offer_requests', ['id' => $offer->id]);
        $this->assertSoftDeleted('wallet_topups', ['id' => $topup->id]);

        // Admin listelerinde artik gorunmemeli.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/sahiplenme-basvurulari?status=pending')
            ->assertDontSee('kaskad-claim@test.local');
    }

    public function test_restoring_facility_from_trash_cascades_restore_to_related_records(): void
    {
        $facility = $this->rehabFacility;

        $claim = FacilityClaim::create([
            'facility_id' => $facility->id,
            'brand' => 'bakimeviara',
            'applicant_name' => 'Yetkili',
            'applicant_email' => 'kaskad-restore@test.local',
            'applicant_phone' => '05552222222',
            'document_path' => 'claims/ruhsat.png',
            'status' => 'pending',
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kurumlar/'.$facility->id)
            ->assertRedirect();
        $this->assertSoftDeleted('facility_claims', ['id' => $claim->id]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/cop-kutusu/facility/'.$facility->id.'/geri-yukle')
            ->assertRedirect();

        $this->assertDatabaseHas('facility_claims', ['id' => $claim->id, 'deleted_at' => null]);
    }

    public function test_force_deleting_facility_from_trash_cascades_permanent_delete(): void
    {
        Storage::fake('local');

        $facility = $this->rehabFacility;
        $claim = FacilityClaim::create([
            'facility_id' => $facility->id,
            'brand' => 'bakimeviara',
            'applicant_name' => 'Yetkili',
            'applicant_email' => 'kaskad-force@test.local',
            'applicant_phone' => '05552222222',
            'document_path' => 'claims/kaskad-ruhsat.png',
            'status' => 'pending',
        ]);
        Storage::disk('local')->put($claim->document_path, 'test');

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kurumlar/'.$facility->id)
            ->assertRedirect();

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/cop-kutusu/facility/'.$facility->id.'/kalici-sil')
            ->assertRedirect();

        $this->assertDatabaseMissing('facility_claims', ['id' => $claim->id]);
        Storage::disk('local')->assertMissing($claim->document_path);
    }

    public function test_admin_lists_hide_records_belonging_to_deleted_facility(): void
    {
        $facility = $this->rehabFacility;

        VisitRequest::create([
            'facility_id' => $facility->id,
            'brand' => 'bakimeviara',
            'full_name' => 'Kaskad Ziyaretci',
            'phone' => '05559990000',
            'status' => 'new',
        ]);
        FacilityQuestion::create([
            'facility_id' => $facility->id,
            'brand' => 'bakimeviara',
            'asker_name' => 'Kaskad Soran',
            'question' => 'Kaskad test sorusu?',
            'status' => 'pending',
        ]);
        FacilityReview::create([
            'facility_id' => $facility->id,
            'family_user_id' => $this->family->id,
            'brand' => 'bakimeviara',
            'reviewer_name' => 'Kaskad Yorumcu',
            'rating' => 5,
            'body' => 'Kaskad test yorumu.',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kurumlar/'.$facility->id)
            ->assertRedirect();

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/ziyaret-talepleri')
            ->assertDontSee('Kaskad Ziyaretci');

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/aile-sorulari')
            ->assertDontSee('Kaskad Soran');

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/yorumlar')
            ->assertDontSee('Kaskad Yorumcu');
    }

    public function test_scheduled_job_monitor_records_success_and_failure(): void
    {
        \App\Services\ScheduledJobMonitor::recordSuccess('deneme-gorevi', 60, 'cikti');
        $job = \App\Models\ScheduledJobRun::where('job_name', 'deneme-gorevi')->first();
        $this->assertNotNull($job);
        $this->assertNotNull($job->last_success_at);
        $this->assertSame(0, $job->consecutive_failures);

        \App\Services\ScheduledJobMonitor::recordFailure('deneme-gorevi', 60, 'hata mesaji');
        $job->refresh();
        $this->assertNotNull($job->last_failure_at);
        $this->assertSame(1, $job->consecutive_failures);

        \App\Services\ScheduledJobMonitor::recordSuccess('deneme-gorevi', 60, 'tekrar basarili');
        $job->refresh();
        $this->assertSame(0, $job->consecutive_failures);
    }

    public function test_scheduled_job_marked_overdue_only_after_a_real_success_falls_behind(): void
    {
        $neverRun = \App\Models\ScheduledJobRun::create([
            'job_name' => 'hic-calismamis-gorev',
            'expected_frequency_minutes' => 60,
        ]);
        $this->assertTrue($neverRun->isOverdue());

        $recentlySucceeded = \App\Models\ScheduledJobRun::create([
            'job_name' => 'yeni-basarili-gorev',
            'expected_frequency_minutes' => 60,
            'last_success_at' => now(),
        ]);
        $this->assertFalse($recentlySucceeded->isOverdue());

        $stale = \App\Models\ScheduledJobRun::create([
            'job_name' => 'gecikmis-gorev',
            'expected_frequency_minutes' => 60,
            'last_success_at' => now()->subHours(3),
        ]);
        $this->assertTrue($stale->isOverdue());
    }

    public function test_health_check_ignores_never_run_jobs_but_fails_on_truly_overdue_ones(): void
    {
        // 26 Agustos 2026: bu test arada bir (deploy.py'nin kendi test
        // calistirmasinda gozlemlendi, ayni suitin izole/tekrarlanan
        // calistirmalarinda tekrarlanamadi) ilk assertOk() adiminda 503
        // aliyordu - baska bir testten (ör. gercekten gecikmis bir
        // ScheduledJobRun olusturan komsu test) kalma bir satirin, RefreshDatabase
        // transaction rollback'i beklenmedik sekilde atlanip sizmasindan
        // supheleniliyor ama kesin mekanizma tekrar uretilemedi. Bu testin
        // "tablo bastan bos" varsaymasi zaten yanlis bir bagimlilikti - hangi
        // sebeple olursa olsun kalinti satir gelirse artik testi degil, bu
        // acik temizlik onler.
        \App\Models\ScheduledJobRun::query()->delete();

        \App\Models\ScheduledJobRun::create([
            'job_name' => 'henuz-hic-calismamis',
            'expected_frequency_minutes' => 60,
        ]);

        $this->get('/_saglik')->assertOk();

        \App\Models\ScheduledJobRun::create([
            'job_name' => 'gercekten-gecikmis',
            'expected_frequency_minutes' => 60,
            'last_success_at' => now()->subHours(5),
        ]);

        $response = $this->get('/_saglik');
        $response->assertStatus(503);
        $response->assertJsonFragment(['status' => 'fail']);
        $this->assertStringContainsString('gercekten-gecikmis', $response->json('checks.scheduled_jobs'));
    }

    public function test_admin_scheduled_jobs_screen_shows_job_status(): void
    {
        \App\Models\ScheduledJobRun::create([
            'job_name' => 'gorunur-gorev',
            'expected_frequency_minutes' => 1440,
            'last_success_at' => now(),
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/zamanlanan-gorevler')
            ->assertOk()
            ->assertSee('gorunur-gorev');
    }

    public function test_all_major_admin_screens_are_reachable_without_error(): void
    {
        $adminScreens = [
            '/admin',
            '/admin/kurumlar',
            '/admin/kurum-davetleri',
            '/admin/sahiplenme-basvurulari',
            '/admin/kurum-kayit-basvurulari',
            '/admin/ayarlar',
            '/admin/bakiye-yuklemeleri',
            '/admin/veri-cekici',
            '/admin/teklif-talepleri',
            '/admin/yorumlar',
            '/admin/ziyaret-talepleri',
            '/admin/mesajlar',
            '/admin/whatsapp-tiklamalari',
            '/admin/canli-sohbet',
            '/admin/canli-sohbet-istatistik',
            '/admin/canli-sohbet-ayarlari',
            '/admin/sehirler',
            '/admin/kullanicilar/aileler',
            '/admin/kullanicilar/kurum-yetkilileri',
            '/admin/kategoriler',
            '/admin/sayfalar',
            '/admin/sss',
            '/admin/paketler',
            '/admin/cop-kutusu',
            '/admin/islem-gunlugu',
            '/admin/hatalar',
            '/admin/veri-denetimi',
            '/admin/aile-sorulari',
            '/admin/site-istatistikleri',
            '/admin/yakin-arama-kayitlari',
            '/admin/zamanlanan-gorevler',
        ];

        foreach ($adminScreens as $screen) {
            $this->withSession(['admin_id' => $this->admin->id])
                ->get($screen)
                ->assertOk();
        }
    }

    public function test_admin_manually_creating_facility_auto_geocodes_from_address(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '40.1885000', 'lon' => '29.0610000'],
            ]),
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurumlar', [
                'name' => 'Elle Eklenen Kurum',
                'city_id' => $this->city->id,
                'facility_category_id' => $this->rehabCategory->id,
                'district' => 'Merkez',
                'address' => 'Test Mahallesi Test Sokak No:1',
            ])
            ->assertRedirect();

        $facility = Facility::where('name', 'Elle Eklenen Kurum')->firstOrFail();
        $this->assertEquals(40.1885, $facility->lat);
        $this->assertEquals(29.061, $facility->lng);
    }

    public function test_admin_editing_facility_address_without_coordinates_regeocodes(): void
    {
        $facility = $this->rehabFacility;
        $facility->update(['lat' => null, 'lng' => null]);

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '41.0100000', 'lon' => '28.9700000'],
            ]),
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$facility->id, [
                'name' => $facility->name,
                'city_id' => $facility->city_id,
                'facility_category_id' => $facility->facility_category_id,
                'district' => $facility->district,
                'address' => 'Guncellenmis Yepyeni Adres No:5',
            ])
            ->assertRedirect();

        $facility->refresh();
        $this->assertEquals(41.01, $facility->lat);
        $this->assertEquals(28.97, $facility->lng);
    }

    public function test_admin_editing_facility_with_existing_coordinates_does_not_call_geocoder(): void
    {
        // 1 Eylul 2026: bu test eskiden "adres degismedi -> geocoder hic
        // cagrilmaz" davranisini dogruluyordu - ama tam da bu kural,
        // kullanicinin bildirdigi gercek hataydi: ilk geocode denemesi
        // basarisiz olan (lat/lng hala bos) bir kurum, adresi bir daha
        // degistirilmezse SONSUZA KADAR konumsuz kaliyordu. Asil korunmasi
        // gereken kural farkliydi: lat/lng zaten DOLUYSA (gercek bir
        // koordinat varsa) tekrar cagirma - o kural burada test edilir.
        $facility = $this->rehabFacility;
        $facility->update(['lat' => 41.5, 'lng' => 29.5, 'address' => 'Degismeyen Adres']);

        Http::fake();

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$facility->id, [
                'name' => $facility->name,
                'city_id' => $facility->city_id,
                'facility_category_id' => $facility->facility_category_id,
                'district' => $facility->district,
                'address' => 'Degismeyen Adres',
                'lat' => 41.5,
                'lng' => 29.5,
            ])
            ->assertRedirect();

        Http::assertNothingSent();
        $facility->refresh();
        $this->assertEquals(41.5, $facility->lat);
        $this->assertEquals(29.5, $facility->lng);
    }

    public function test_admin_editing_facility_without_address_change_still_retries_geocoding_if_still_missing(): void
    {
        // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - anlasmali/
        // sahiplenilmemis bir kurumun (HepBahar Huzurevi) adresi girilmisti
        // ama Google Haritalar hic gorunmuyordu. Kok neden: ilk otomatik
        // geocode denemesi (ne sebeple olursa olsun) basarisiz kalmissa,
        // ve admin sonraki kayitlarda adres metnini DEGISTIRMEMISSE, eski
        // kod bu durumu "adres ayni, tekrar denemeye gerek yok" sanip asla
        // yeniden denemiyordu. Artik lat/lng bos oldugu surece HER kayitta
        // yeniden denenir.
        $facility = $this->rehabFacility;
        $facility->update(['lat' => null, 'lng' => null, 'address' => 'Degismeyen Adres']);

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '40.2000000', 'lon' => '29.1000000'],
            ]),
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$facility->id, [
                'name' => $facility->name,
                'city_id' => $facility->city_id,
                'facility_category_id' => $facility->facility_category_id,
                'district' => $facility->district,
                'address' => 'Degismeyen Adres',
            ])
            ->assertRedirect();

        $facility->refresh();
        $this->assertEquals(40.2, $facility->lat);
        $this->assertEquals(29.1, $facility->lng);
    }

    public function test_data_extractor_approval_auto_geocodes_when_scrape_missing_coordinates(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '40.5000000', 'lon' => '29.5000000'],
            ]),
        ]);

        $batch = DataImportBatch::create([
            'source' => 'google_maps_veri_cekici_auto',
            'admin_id' => $this->admin->id,
            'city_id' => $this->city->id,
            'facility_category_id' => $this->rehabCategory->id,
            'file_name' => 'otomatik: geocode testi',
            'total_rows' => 1,
            'status' => 'pending_review',
        ]);

        $row = DataImportRow::create([
            'data_import_batch_id' => $batch->id,
            'row_number' => 1,
            'status' => 'pending_review',
            'name' => 'Koordinatsiz Veri Cekici Kurumu',
            'phone' => '02240000099',
            'payload' => [
                'name' => 'Koordinatsiz Veri Cekici Kurumu',
                'address' => 'Kazinan Adres No:9',
                'district' => 'Merkez',
                'phone' => '02240000099',
            ],
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/veri-cekici/satir/'.$row->id.'/onayla', ['is_published' => 1])
            ->assertRedirect();

        $facility = Facility::where('name', 'Koordinatsiz Veri Cekici Kurumu')->firstOrFail();
        $this->assertEquals(40.5, $facility->lat);
        $this->assertEquals(29.5, $facility->lng);
    }

    public function test_facility_registration_approval_auto_geocodes_new_facility(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '39.9000000', 'lon' => '32.8000000'],
            ]),
        ]);

        $registration = \App\Models\FacilityRegistration::create([
            'brand' => 'bakimevleri',
            'name' => 'Kendi Kaydini Yapan Kurum',
            'facility_category_id' => $this->rehabCategory->id,
            'city_id' => $this->city->id,
            'district' => 'Merkez',
            'address' => 'Basvuru Adresi No:12',
            'applicant_name' => 'Basvuran Kisi',
            'applicant_email' => 'gecodetest@test.local',
            'applicant_phone' => '05550000099',
            'status' => 'pending',
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurum-kayit-basvurulari/'.$registration->id.'/onayla')
            ->assertRedirect();

        $facility = Facility::where('name', 'Kendi Kaydini Yapan Kurum')->firstOrFail();
        $this->assertEquals(39.9, $facility->lat);
        $this->assertEquals(32.8, $facility->lng);
    }

    // 17 Agustos 2026: kullanicinin talebi uzerine yapilan SEO gelistirmesi
    // sirasinda canli sitede bulunan hata - kurum sayfasindaki JSON-LD
    // bloğunun anahtari '@@context' (cift @) olarak yazilmisti, bu yuzden
    // Google'in yapilandirilmis veri ayristiricisi tarafindan GECERSIZ
    // sayilip tum blok sessizce yok sayiliyordu - ozellik hicbir zaman
    // calismamisti. Bu test hem o hatanin bir daha geri gelmedigini hem de
    // yeni eklenen alanlarin (gorsel/konum/fiyat araligi) dogru
    // uretildigini dogrular.
    public function test_facility_page_publishes_valid_local_business_json_ld(): void
    {
        $this->elderlyFacility->update(['lat' => 41.05, 'lng' => 29.05]);
        FacilityReview::create([
            'facility_id' => $this->elderlyFacility->id,
            'family_user_id' => $this->family->id,
            'brand' => 'bakimevleri',
            'reviewer_name' => 'JSON-LD Test Yorumcusu',
            'rating' => 5,
            'body' => 'Json-ld testi icin yorum.',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $html = $this->get('/kurumlar/'.$this->elderlyFacility->slug)->assertOk()->getContent();

        preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $localBusinessBlock = null;
        foreach ($matches[1] as $rawJson) {
            $decoded = json_decode(trim($rawJson), true);
            if ($decoded && isset($decoded['@type']) && str_ends_with((string) $decoded['@type'], 'Business')) {
                $localBusinessBlock = $decoded;
                break;
            }
        }

        $this->assertNotNull($localBusinessBlock, 'Kurum sayfasinda gecerli bir *Business JSON-LD blogu bulunamadi.');
        $this->assertSame('https://schema.org', $localBusinessBlock['@context']);
        $this->assertArrayNotHasKey('@@context', $localBusinessBlock);
        $this->assertSame($this->elderlyFacility->name, $localBusinessBlock['name']);
        $this->assertSame('02120000000', $localBusinessBlock['telephone']);
        $this->assertArrayHasKey('image', $localBusinessBlock);
        $this->assertSame('GeoCoordinates', $localBusinessBlock['geo']['@type']);
        $this->assertEquals(41.05, $localBusinessBlock['geo']['latitude']);
        $this->assertEquals(29.05, $localBusinessBlock['geo']['longitude']);
        $this->assertArrayHasKey('priceRange', $localBusinessBlock);
        $this->assertSame(1, $localBusinessBlock['aggregateRating']['reviewCount']);
        $this->assertEquals(5.0, $localBusinessBlock['aggregateRating']['ratingValue']);
    }

    public function test_facility_page_json_ld_omits_empty_optional_fields(): void
    {
        $bareFacility = Facility::create([
            'name' => 'Bilgisi Eksik Kurum',
            'slug' => 'bilgisi-eksik-kurum-jsonld',
            'city_id' => $this->city->id,
            'facility_category_id' => $this->elderlyCategory->id,
            'services' => ['bakim'],
            'is_published' => true,
            'is_claimed' => false,
        ]);

        $html = $this->get('/kurumlar/'.$bareFacility->slug)->assertOk()->getContent();

        preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $localBusinessBlock = null;
        foreach ($matches[1] as $rawJson) {
            $decoded = json_decode(trim($rawJson), true);
            if ($decoded && isset($decoded['@type']) && str_ends_with((string) $decoded['@type'], 'Business')) {
                $localBusinessBlock = $decoded;
                break;
            }
        }

        $this->assertNotNull($localBusinessBlock);
        $this->assertArrayNotHasKey('telephone', $localBusinessBlock);
        $this->assertArrayNotHasKey('description', $localBusinessBlock);
        $this->assertArrayNotHasKey('geo', $localBusinessBlock);
        $this->assertArrayNotHasKey('priceRange', $localBusinessBlock);
        $this->assertArrayNotHasKey('aggregateRating', $localBusinessBlock);
    }

    // 17 Agustos 2026: kullanicinin talebi - canli sitede id=1 bir kurumun
    // slug'inin eski/teknik bir kalinti icerdigi (bkz. old_slug alani)
    // bulundu. Admin kurum ismini degistirip slug yenilendiginde, ESKI
    // adres artik sessizce 404 vermemeli - Google'da indekslenmis/
    // paylasilmis olabilir.
    public function test_renaming_facility_saves_old_slug_and_old_url_redirects_to_new_one(): void
    {
        $facility = $this->elderlyFacility;
        $oldSlug = $facility->slug;

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$facility->id, [
                'name' => 'Yeni Isimli Kurum',
                'city_id' => $facility->city_id,
                'facility_category_id' => $facility->facility_category_id,
                'district' => $facility->district,
                'address' => $facility->address,
                'is_published' => 1,
            ])
            ->assertRedirect();

        $facility->refresh();
        $this->assertSame($oldSlug, $facility->old_slug);
        $this->assertNotSame($oldSlug, $facility->slug);

        $this->get('/kurumlar/'.$oldSlug)
            ->assertRedirect('/kurumlar/'.$facility->slug)
            ->assertStatus(301);

        $this->get('/kurumlar/'.$facility->slug)->assertOk()->assertSee('Yeni Isimli Kurum');
    }

    public function test_unknown_facility_slug_still_returns_404(): void
    {
        $this->get('/kurumlar/hicbir-zaman-var-olmamis-bir-kurum-xyz')->assertNotFound();
    }

    // 18 Agustos 2026: kullanicinin bildirdigi gercek hata - anasayfada
    // hicbir filtre secmeden "Kurumları listele"ye basinca "hicbir kurum
    // bulunamiyordu". Kok neden: form BOS filtrelerle gonderildiginde
    // hasActiveFilters() false donuyor, sayfa gercek bir liste yerine
    // degismeden ayni tanitim ("Bilgi merkezi") blogunu gosteriyordu.
    public function test_homepage_list_button_shows_all_facilities_even_with_no_other_filters(): void
    {
        $response = $this->get('/?bolum=yasli-bakim&q=&city=&district=&category=&service=&price_tier=&listele=1');

        $response->assertOk()
            ->assertSee('Filtre sonuçları')
            ->assertSee($this->elderlyFacility->name);
    }

    public function test_homepage_without_list_marker_still_shows_landing_content(): void
    {
        // Sadece bir bolum karti tiklanip forma hic dokunulmadiginda
        // (ornegin ?bolum=yasli-bakim) davranis DEGISMEMELI - "listele" gizli
        // alani olmadan zorla liste/filtre moduna girilmemeli.
        $this->get('/?bolum=yasli-bakim')->assertOk()->assertDontSee('Filtre sonuçları');
    }

    // 18 Agustos 2026: kullanicinin bildirdigi gercek hata - "ön kayıtlı
    // kurumlar ana sayfa ve aramalarda kartları küçülsün dedim sadece bir
    // bölüme uygulamışsın". 30 Eylul 2026: kullanicinin SONRAKI talebi bunu
    // TERSINE cevirdi - "hepsi (ön kayıtlı dahil) AYNI buyuk kart tipinde
    // olsun", kucuk mini-kart TAMAMEN kaldirildi (bkz. facility-card.
    // blade.php ayni tarihli yorum). Bu test artik BUNU dogrular.
    public function test_homepage_pre_registered_facility_uses_same_large_card_as_others(): void
    {
        $preRegistered = Facility::create([
            'name' => 'Anasayfa On Kayit Testi',
            'slug' => 'anasayfa-on-kayit-testi',
            'city_id' => $this->city->id,
            'facility_category_id' => $this->elderlyCategory->id,
            'district' => 'Merkez',
            'address' => 'Adres',
            'services' => ['bakim'],
            'is_published' => true,
            'is_claimed' => false,
            'source' => 'google_maps_veri_cekici',
        ]);

        $response = $this->get('/?bolum=yasli-bakim')->assertOk()->assertSee($preRegistered->name);

        $html = $response->getContent();
        // Eski kucuk mini-kart (self-start bg-white border...) artik hic
        // kullanilmiyor - facility-card.blade.php'den tamamen kaldirildi.
        $this->assertStringNotContainsString('self-start bg-white border border-gray-100 rounded-lg p-2', $html);
        // Buyuk kartin ayirt edici elemanlari: "İncele" butonu (mini-kartta
        // hic yoktu, sadece "Karşılaştır" vardi).
        $this->assertStringContainsString('İncele</a>', $html);
    }

    // 19 Agustos 2026: kullanicinin bildirdigi gercek hata - kurum detay
    // sayfasinda 5'ten az gorsel oldugunda kalan slotlar "Ek görsel alanı"
    // yazan bos kutularla dolduruluyordu. Artik sadece gercek gorseller
    // gosterilir; birden fazla gorsel varsa ana gorselde sol/sag ok +
    // "x/toplam" sayaci olmali.
    public function test_facility_page_gallery_hides_empty_placeholder_slots(): void
    {
        FacilityImage::create(['facility_id' => $this->elderlyFacility->id, 'path' => 'facilities/gorsel-1.png', 'sort_order' => 0]);
        FacilityImage::create(['facility_id' => $this->elderlyFacility->id, 'path' => 'facilities/gorsel-2.png', 'sort_order' => 1]);

        $html = $this->get('/kurumlar/'.$this->elderlyFacility->slug)->assertOk()->getContent();

        $this->assertStringNotContainsString('Ek görsel alanı', $html);
        $this->assertStringContainsString('1/2', $html);
        $this->assertStringContainsString('shiftFacilityMainImage', $html);
    }

    public function test_facility_page_gallery_has_no_counter_or_arrows_with_single_image(): void
    {
        FacilityImage::create(['facility_id' => $this->elderlyFacility->id, 'path' => 'facilities/tek-gorsel.png', 'sort_order' => 0]);

        $html = $this->get('/kurumlar/'.$this->elderlyFacility->slug)->assertOk()->getContent();

        $this->assertStringNotContainsString('Ek görsel alanı', $html);
        $this->assertStringNotContainsString('Önceki görsel', $html);
        $this->assertStringNotContainsString('Sonraki görsel', $html);
    }

    // 19 Agustos 2026: kullanicinin talebi - kurumlari yerinde ziyaret eden
    // admin, kurum yetkilisi o an sahiplenmek isterse normal basvuru+belge+
    // onay bekleme surecine gerek kalmadan dogrudan gecici sifre versin.
    public function test_admin_can_instant_claim_a_facility_on_site(): void
    {
        $facility = $this->rehabFacility;
        $this->assertFalse($facility->is_claimed);

        $response = $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurumlar/'.$facility->id.'/yerinde-sahiplendir', [
                'applicant_name' => 'Yerinde Test Yetkilisi',
                'applicant_email' => 'yerinde.test@example.com',
                'applicant_phone' => '05551112233',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('instant_claim_credentials');
        $credentials = session('instant_claim_credentials');
        $this->assertSame('yerinde.test@example.com', $credentials['email']);
        $this->assertNotEmpty($credentials['password']);

        $facility->refresh();
        $this->assertTrue($facility->is_claimed);
        $this->assertNotNull($facility->claimed_at);

        $facilityUser = FacilityUser::where('email', 'yerinde.test@example.com')->first();
        $this->assertNotNull($facilityUser);
        $this->assertSame($facility->id, $facilityUser->facility_id);
        $this->assertTrue($facilityUser->must_change_password);
        $this->assertTrue(Hash::check($credentials['password'], $facilityUser->password));
    }

    public function test_admin_instant_claim_rejects_already_claimed_facility(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurumlar/'.$this->rehabFacilityClaimed->id.'/yerinde-sahiplendir', [
                'applicant_name' => 'Test',
                'applicant_email' => 'baska.test@example.com',
                'applicant_phone' => '05551112233',
            ])
            ->assertStatus(400);
    }

    public function test_admin_instant_claim_rejects_email_already_used_by_facility_user(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurumlar/'.$this->rehabFacility->id.'/yerinde-sahiplendir', [
                'applicant_name' => 'Test',
                'applicant_email' => $this->facilityUser->email,
                'applicant_phone' => '05551112233',
            ])
            ->assertSessionHasErrors('applicant_email');

        $this->rehabFacility->refresh();
        $this->assertFalse($this->rehabFacility->is_claimed);
    }

    // 19 Agustos 2026: kullanicinin talebi - KVKK "silme hakki". Kullanici
    // hesabini DOGRUDAN silemez, sadece talep olusturur - admin onaylayip
    // gercek silmeyi (anonimlestirme) yapar.
    public function test_family_can_request_account_deletion_and_admin_approves_it(): void
    {
        $response = $this->withSession(['family_user_id' => $this->family->id, 'family_user_name' => $this->family->name])
            ->delete('/aile/profil', ['password' => 'Aile12345!']);

        $response->assertRedirect();
        $this->assertDatabaseHas('account_deletion_requests', [
            'requestable_type' => FamilyUser::class,
            'requestable_id' => $this->family->id,
            'status' => 'pending',
        ]);

        // Talep olustuktan sonra hesap HALA calisir durumda olmali - admin
        // henuz onaylamadi.
        $this->family->refresh();
        $this->assertSame('active', $this->family->status);
        $this->assertNotSame('Silinmiş Kullanıcı', $this->family->name);

        $deletionRequest = \App\Models\AccountDeletionRequest::firstOrFail();

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/hesap-silme-talepleri/'.$deletionRequest->id.'/onayla')
            ->assertRedirect();

        $this->family->refresh();
        $this->assertSame('deleted', $this->family->status);
        $this->assertSame('Silinmiş Kullanıcı', $this->family->name);
        $this->assertStringContainsString('silinmis-', $this->family->email);

        $deletionRequest->refresh();
        $this->assertSame('completed', $deletionRequest->status);
        $this->assertSame($this->admin->id, $deletionRequest->processed_by);
    }

    public function test_family_account_deletion_requires_correct_password(): void
    {
        $this->withSession(['family_user_id' => $this->family->id, 'family_user_name' => $this->family->name])
            ->delete('/aile/profil', ['password' => 'yanlis-sifre'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseCount('account_deletion_requests', 0);
    }

    public function test_facility_user_can_request_account_deletion_and_admin_can_reject_it(): void
    {
        $response = $this->withSession(['facility_user_id' => $this->facilityUser->id, 'facility_user_name' => $this->facilityUser->name])
            ->delete('/kurum-panel/profil', ['password' => 'Kurum12345!']);

        $response->assertRedirect();
        $deletionRequest = \App\Models\AccountDeletionRequest::firstOrFail();
        $this->assertSame(FacilityUser::class, $deletionRequest->requestable_type);
        $this->assertSame($this->facilityUser->id, $deletionRequest->requestable_id);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/hesap-silme-talepleri/'.$deletionRequest->id.'/reddet', ['admin_note' => 'Aktif talep var, reddedildi.'])
            ->assertRedirect();

        // Reddedilince hesap DOKUNULMADAN kalmali.
        $this->facilityUser->refresh();
        $this->assertNotSame('Silinmiş Kullanıcı', $this->facilityUser->name);
        $this->assertSame('active', $this->facilityUser->status);

        $deletionRequest->refresh();
        $this->assertSame('rejected', $deletionRequest->status);

        // Kurumun kendisi (Facility) bu islemden HIC etkilenmemeli.
        $this->assertTrue($this->childFacility->fresh()->is_claimed);
    }

    public function test_admin_account_deletions_screen_loads(): void
    {
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/hesap-silme-talepleri')
            ->assertOk();
    }

    // 19 Agustos 2026: kullanicinin bildirdigi gercek eksik - aile kaydinda
    // KVKK onay kutusu vardi, sahiplenme basvurusunda yoktu.
    public function test_facility_claim_requires_consent_checkbox(): void
    {
        Storage::fake('local');

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Rizasiz Yetkili',
            'applicant_email' => 'rizasiz@test.local',
            'applicant_phone' => '05551110000',
        ])->assertSessionHasErrors('consent');

        $this->assertDatabaseMissing('facility_claims', ['applicant_email' => 'rizasiz@test.local']);
    }

    public function test_facility_claim_with_consent_stores_consent_timestamp(): void
    {
        Storage::fake('local');

        $this->post('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', [
            'applicant_name' => 'Rizali Yetkili',
            'applicant_email' => 'rizali@test.local',
            'applicant_phone' => '05551110001',
            'document' => $this->fakePngUpload('ruhsat-riza.png'),
            'consent' => '1',
            'marketing_consent' => '1',
        ])->assertRedirect();

        $claim = FacilityClaim::where('applicant_email', 'rizali@test.local')->firstOrFail();
        $this->assertNotNull($claim->consent_accepted_at);
        $this->assertNotNull($claim->consent_ip);
    }

    public function test_facility_registration_requires_consent_checkbox(): void
    {
        $this->post('/site/bakimevleri/kurum-kaydi', [
            'name' => 'Rizasiz Kurum',
            'facility_category_id' => $this->rehabCategory->id,
            'city_id' => $this->city->id,
            'applicant_name' => 'Rizasiz Yetkili',
            'applicant_email' => 'rizasiz.kayit@test.local',
            'applicant_phone' => '05551110002',
        ])->assertSessionHasErrors('consent');

        $this->assertDatabaseMissing('facility_registrations', ['applicant_email' => 'rizasiz.kayit@test.local']);
    }

    // 19 Agustos 2026: kullanicinin talebi - kurum kendi kendine kayit
    // olurken, sistemde ayni telefonla ZATEN sahiplenilmemis (on-kayitli)
    // bir kurum varsa, yeni bir bekleyen basvuru olusturmak yerine
    // dogrudan o kaydin sahiplenme formuna yonlendirilmeli - mukerrer
    // kayit onlenir.
    public function test_facility_registration_with_matching_unclaimed_facility_redirects_to_claim(): void
    {
        $preRegistered = $this->facility('Onceden Kayitli Huzurevi', $this->rehabCategory, false);
        $preRegistered->update(['phone' => '05559998877']);

        $response = $this->post('/site/bakimevleri/kurum-kaydi', [
            'name' => 'Onceden Kayitli Huzurevi Ltd',
            'facility_category_id' => $this->rehabCategory->id,
            'city_id' => $this->city->id,
            'phone' => '05559998877',
            'applicant_name' => 'Yeni Basvuran',
            'applicant_email' => 'mukerrer.basvuru@test.local',
            'applicant_phone' => '05551110003',
            'consent' => '1',
            'marketing_consent' => '1',
        ]);

        $response->assertRedirect(brand_route('facility-claim.create', $preRegistered->slug));
        $this->assertDatabaseMissing('facility_registrations', ['applicant_email' => 'mukerrer.basvuru@test.local']);
    }

    public function test_facility_registration_with_matching_claimed_facility_shows_error(): void
    {
        $claimed = $this->facility('Zaten Sahiplenilmis Huzurevi', $this->rehabCategory, true);
        $claimed->update(['phone' => '05553334455']);

        $response = $this->post('/site/bakimevleri/kurum-kaydi', [
            'name' => 'Zaten Sahiplenilmis Huzurevi A.S.',
            'facility_category_id' => $this->rehabCategory->id,
            'city_id' => $this->city->id,
            'phone' => '05553334455',
            'applicant_name' => 'Yeni Basvuran',
            'applicant_email' => 'sahipli.mukerrer@test.local',
            'applicant_phone' => '05551110004',
            'consent' => '1',
            'marketing_consent' => '1',
        ]);

        $response->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('facility_registrations', ['applicant_email' => 'sahipli.mukerrer@test.local']);
    }

    // 19 Agustos 2026: kullanicinin bildirdigi gercek hata - 3 domain ayni
    // veritabanini paylasiyor ama dosya deposu PAYLASILMIYORDU, bir domain'de
    // yuklenen kurum gorseli diger 2 domain'de kirik link (404) cikiyordu
    // (canlida dogrulandi). Kullanicinin acik talebi: hangi siteden
    // yuklenirse yuklensin ayni anda TUM sitelere yuklenmeli/silinmeli.
    // Bu testler CrossDomainImageSync'in TESTING ortaminda hicbir gercek
    // ag istegi yapmadan (otherDomains() bos donuyor) sorunsuz calistigini
    // - yani mevcut yukleme/silme akislarini BOZMADIGINI - dogrular; asil
    // senkronizasyon uc'unun (FacilityImageSyncController) davranisi ayri
    // test edilir.
    public function test_admin_uploading_facility_image_does_not_break_with_sync_service_wired_in(): void
    {
        Storage::fake('public');

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$this->rehabFacility->id, $this->adminFacilityUpdatePayload($this->rehabFacility, [
                'images' => [$this->fakePngUpload('yeni-gorsel.png')],
            ]))
            ->assertRedirect();

        $this->assertSame(1, $this->rehabFacility->images()->count());
    }

    public function test_admin_deleting_facility_image_does_not_break_with_sync_service_wired_in(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/silinecek.png', 'icerik');
        $image = FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/silinecek.png', 'sort_order' => 0]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kurumlar/gorsel/'.$image->id)
            ->assertRedirect();

        $this->assertDatabaseMissing('facility_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing('facilities/silinecek.png');
    }

    public function test_facility_user_deleting_own_image_does_not_break_with_sync_service_wired_in(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/kendi-gorseli.png', 'icerik');
        $image = FacilityImage::create(['facility_id' => $this->childFacility->id, 'path' => 'facilities/kendi-gorseli.png', 'sort_order' => 0]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->delete('/site/bakimeviara/kurum-panel/profil/gorsel/'.$image->id)
            ->assertRedirect();

        $this->assertDatabaseMissing('facility_images', ['id' => $image->id]);
    }

    // 19 Agustos 2026: kullanicinin talebi - "10 gorselden hangisi ana
    // gorsel olacak secilebilinmeli" (hem admin hem kurum yetkilisi icin).
    // Facility::primaryImage() varsayilan olarak images->first()'e (en
    // dusuk sort_order) duser - bu testler hem varsayilan fallback'i hem
    // de acikca is_primary=true secildiginde onun tercih edildigini
    // dogrular.
    public function test_facility_primary_image_falls_back_to_first_when_none_marked_primary(): void
    {
        $img1 = FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/a.png', 'sort_order' => 0]);
        FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/b.png', 'sort_order' => 1]);

        $this->assertSame($img1->id, $this->rehabFacility->fresh()->primaryImage()->id);
    }

    public function test_facility_primary_image_prefers_explicit_flag_over_sort_order(): void
    {
        FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/a.png', 'sort_order' => 0]);
        $img2 = FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/b.png', 'sort_order' => 1, 'is_primary' => true]);

        $this->assertSame($img2->id, $this->rehabFacility->fresh()->primaryImage()->id);
    }

    public function test_admin_can_set_primary_image(): void
    {
        $img1 = FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/a.png', 'sort_order' => 0]);
        $img2 = FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/b.png', 'sort_order' => 1]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurumlar/gorsel/'.$img2->id.'/ana-gorsel-yap')
            ->assertRedirect();

        $this->assertTrue($img2->fresh()->is_primary);
        $this->assertFalse($img1->fresh()->is_primary);
    }

    public function test_ana_gorsel_degisince_ana_sayfa_onbellegi_yenilenir(): void
    {
        // 7 Aralık 2026: ana görsel değişince ana sayfa kartı 60 dk eski görseli gösteriyordu.
        $img = FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/c.png', 'sort_order' => 0]);
        $anahtar = \App\Http\Middleware\CacheStaticPage::anahtar('bakimevleri.com', '/');
        $bolumAnahtari = 'home:sections:v3:'.md5('bakimevleri|cocuk|1');
        \Illuminate\Support\Facades\Cache::put($anahtar, 'eski', 600);
        \Illuminate\Support\Facades\Cache::put($anahtar.':stale', 'eski', 600);
        \Illuminate\Support\Facades\Cache::put($bolumAnahtari, ['eski'], 600);

        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/kurumlar/gorsel/'.$img->id.'/ana-gorsel-yap')->assertRedirect();

        $this->assertNull(\Illuminate\Support\Facades\Cache::get($anahtar));
        $this->assertNull(\Illuminate\Support\Facades\Cache::get($bolumAnahtari));
        $this->assertSame('eski', \Illuminate\Support\Facades\Cache::get($anahtar.':stale'));
    }

    public function test_facility_user_can_set_primary_image_on_own_facility(): void
    {
        $img1 = FacilityImage::create(['facility_id' => $this->childFacility->id, 'path' => 'facilities/c.png', 'sort_order' => 0]);
        $img2 = FacilityImage::create(['facility_id' => $this->childFacility->id, 'path' => 'facilities/d.png', 'sort_order' => 1]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/profil/gorsel/'.$img2->id.'/ana-gorsel-yap')
            ->assertRedirect();

        $this->assertTrue($img2->fresh()->is_primary);
        $this->assertFalse($img1->fresh()->is_primary);
    }

    public function test_facility_user_cannot_set_primary_image_on_other_facility(): void
    {
        $foreignImage = FacilityImage::create(['facility_id' => $this->rehabFacility->id, 'path' => 'facilities/yabanci.png', 'sort_order' => 0]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/profil/gorsel/'.$foreignImage->id.'/ana-gorsel-yap')
            ->assertForbidden();

        $this->assertFalse($foreignImage->fresh()->is_primary);
    }

    // 1 Eylul 2026: kullanicinin talebi - "yeni kurum eklendiginde otomatik
    // ornek yemek listesi gorseli eklensin, Turkiye geneli icin uygula".
    // Daha once bu SADECE Bursa'ya, tek seferlik bir OpsController ucuyla
    // uygulanmisti - artik admin panelden elle eklenen HER yeni kurumda
    // otomatik calisir (bkz. FacilityImportImageService::attachDefaultMenuImage()).
    public function test_admin_manually_creating_facility_auto_assigns_sample_menu_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/demo/menu-sample-source.webp', 'ornek-yemek-listesi-icerik');

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurumlar', [
                'name' => 'Yemek Listesi Test Kurumu',
                'city_id' => $this->city->id,
                'facility_category_id' => $this->rehabCategory->id,
                'district' => 'Merkez',
                'address' => 'Test Mahallesi Test Sokak No:1',
            ])
            ->assertRedirect();

        $facility = Facility::where('name', 'Yemek Listesi Test Kurumu')->firstOrFail();
        $this->assertNotNull($facility->menu_image_path);
        $this->assertNotNull($facility->menu_image_updated_at);
        Storage::disk('public')->assertExists($facility->menu_image_path);
    }

    // 19 Agustos 2026: kullanicinin talebi - "kurum panellerine yemek
    // listesi bolumu, kurum yetkilisi haftalik yemek listesinin gorselini
    // yuklesin, kullanicilar goruntuleyip buyutebilsin".
    public function test_facility_user_can_upload_menu_image(): void
    {
        Storage::fake('public');

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/profil/yemek-listesi', [
                'menu_image' => $this->fakePngUpload('yemek-listesi.png'),
            ])
            ->assertRedirect();

        $this->childFacility->refresh();
        $this->assertNotNull($this->childFacility->menu_image_path);
        $this->assertNotNull($this->childFacility->menu_image_updated_at);
        Storage::disk('public')->assertExists($this->childFacility->menu_image_path);
    }

    public function test_facility_user_uploading_new_menu_image_replaces_old_one(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/eski-yemek-listesi.png', 'icerik');
        $this->childFacility->update(['menu_image_path' => 'facilities/eski-yemek-listesi.png', 'menu_image_updated_at' => now()->subWeek()]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/profil/yemek-listesi', [
                'menu_image' => $this->fakePngUpload('yeni-yemek-listesi.png'),
            ])
            ->assertRedirect();

        $this->childFacility->refresh();
        $this->assertNotSame('facilities/eski-yemek-listesi.png', $this->childFacility->menu_image_path);
        Storage::disk('public')->assertMissing('facilities/eski-yemek-listesi.png');
        Storage::disk('public')->assertExists($this->childFacility->menu_image_path);
    }

    // 19 Agustos 2026: kullanicinin uyarisi - sahiplenilmemis kurumlara
    // toplu atanan PAYLASILAN ornek yemek listesi gorseli (bkz.
    // OpsController::menuImageDemoApply()) bir kurum sahiplenilip kendi
    // gercek listesini yukledikten/kaldirdiktan SONRA fiziksel olarak
    // silinmemeli - aksi halde ayni gorseli kullanan TUM diger on-kayitli
    // kurumlarin listesi kirilir.
    public function test_facility_user_uploading_own_menu_image_does_not_delete_shared_demo_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/demo/menu-sample.webp', 'paylasilan-ornek-icerik');
        $this->childFacility->update(['menu_image_path' => 'facilities/demo/menu-sample.webp', 'menu_image_updated_at' => now()]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/profil/yemek-listesi', [
                'menu_image' => $this->fakePngUpload('kendi-yemek-listesi.png'),
            ])
            ->assertRedirect();

        Storage::disk('public')->assertExists('facilities/demo/menu-sample.webp');
        $this->assertNotSame('facilities/demo/menu-sample.webp', $this->childFacility->fresh()->menu_image_path);
    }

    public function test_facility_user_removing_shared_demo_menu_image_does_not_delete_it_from_disk(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/demo/menu-sample.webp', 'paylasilan-ornek-icerik');
        $this->childFacility->update(['menu_image_path' => 'facilities/demo/menu-sample.webp', 'menu_image_updated_at' => now()]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->delete('/site/bakimeviara/kurum-panel/profil/yemek-listesi')
            ->assertRedirect();

        $this->assertNull($this->childFacility->fresh()->menu_image_path);
        Storage::disk('public')->assertExists('facilities/demo/menu-sample.webp');
    }

    public function test_facility_user_can_delete_menu_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/silinecek-yemek-listesi.png', 'icerik');
        $this->childFacility->update(['menu_image_path' => 'facilities/silinecek-yemek-listesi.png', 'menu_image_updated_at' => now()]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->delete('/site/bakimeviara/kurum-panel/profil/yemek-listesi')
            ->assertRedirect();

        $this->childFacility->refresh();
        $this->assertNull($this->childFacility->menu_image_path);
        $this->assertNull($this->childFacility->menu_image_updated_at);
        Storage::disk('public')->assertMissing('facilities/silinecek-yemek-listesi.png');
    }

    public function test_public_facility_page_shows_menu_image_when_set(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('facilities/gorunecek-yemek-listesi.png', 'icerik');
        $this->childFacility->update(['menu_image_path' => 'facilities/gorunecek-yemek-listesi.png', 'menu_image_updated_at' => now()]);

        $this->get('/site/bakimeviara/kurumlar/'.$this->childFacility->slug)
            ->assertOk()
            ->assertSee('Yemek Listesi');
    }

    public function test_public_facility_page_hides_menu_section_when_not_set(): void
    {
        $this->get('/site/bakimeviara/kurumlar/'.$this->rehabFacility->slug)
            ->assertOk()
            ->assertDontSee('Yemek Listesi');
    }

    // Asil senkronizasyon uc noktasi: gecerli Bearer token + bilinen yol
    // biciminde gercekten dosya yazip/siliyor mu, gecersiz istekleri
    // reddediyor mu.
    public function test_facility_image_sync_endpoint_requires_valid_bearer_token(): void
    {
        config(['platform.ops_secret' => 'test-sync-secret']);
        Storage::fake('public');

        $this->post('/_internal/kurum-gorseli-sync', [
            'path' => 'facilities/abcdefghijklmnop.webp',
            'file' => $this->fakePngUpload('x.png'),
        ])->assertStatus(403);

        $this->withHeaders(['Authorization' => 'Bearer yanlis-token'])
            ->post('/_internal/kurum-gorseli-sync', [
                'path' => 'facilities/abcdefghijklmnop.webp',
                'file' => $this->fakePngUpload('x.png'),
            ])->assertStatus(403);
    }

    public function test_facility_image_sync_endpoint_rejects_invalid_path(): void
    {
        config(['platform.ops_secret' => 'test-sync-secret']);
        Storage::fake('public');

        $this->withHeaders(['Authorization' => 'Bearer test-sync-secret'])
            ->post('/_internal/kurum-gorseli-sync', [
                'path' => '../../../etc/passwd',
                'file' => $this->fakePngUpload('x.png'),
            ])->assertStatus(422);
    }

    public function test_facility_image_sync_endpoint_stores_and_deletes_file(): void
    {
        config(['platform.ops_secret' => 'test-sync-secret']);
        Storage::fake('public');
        $path = 'facilities/'.\Illuminate\Support\Str::random(32).'.webp';

        $this->withHeaders(['Authorization' => 'Bearer test-sync-secret'])
            ->post('/_internal/kurum-gorseli-sync', [
                'path' => $path,
                'file' => $this->fakePngUpload('x.png'),
            ])->assertOk();

        Storage::disk('public')->assertExists($path);

        $this->withHeaders(['Authorization' => 'Bearer test-sync-secret'])
            ->post('/_internal/kurum-gorseli-sil', ['path' => $path])
            ->assertOk();

        Storage::disk('public')->assertMissing($path);
    }

    public function test_facility_image_sync_endpoint_accepts_demo_pool_subfolder_paths(): void
    {
        // 26 Agustos 2026: kullanicinin bildirdigi gercek canli hata -
        // eskiden PATH_PATTERN sadece duz 'facilities/{rastgele}.webp'
        // yollarini kabul ediyordu, 'veri cekici' demo gorsel havuzunun
        // alt klasorlu yollarini (facilities/demo/{kategori}/{n}.webp) 422
        // ile reddediyordu - bir demo gorseli admin panelinden silinince
        // diger 2 domain'e senkron silme istegi hep basarisiz oluyordu.
        // Bkz. FacilityImageSyncController::PATH_PATTERN ayni tarihli yorum.
        config(['platform.ops_secret' => 'test-sync-secret']);
        Storage::fake('public');
        $path = 'facilities/demo/5/1.webp';
        Storage::disk('public')->put($path, 'icerik');

        $this->withHeaders(['Authorization' => 'Bearer test-sync-secret'])
            ->post('/_internal/kurum-gorseli-sil', ['path' => $path])
            ->assertOk();

        Storage::disk('public')->assertMissing($path);
    }

    public function test_facility_image_sync_endpoint_accepts_video_path_and_larger_file(): void
    {
        // 3 Eylul 2026: kullanicinin bildirdigi gercek hata - "anlaşmalı
        // kuruma video eklenmiyor eklendi diyor ama kurum profilinde
        // görünmüyor". Kok neden: baska bir domain'den yuklenen video, TEK
        // depolama varsayimi (video BILEREK kopyalanmiyor) yuzunden
        // bakimevleri.com'da hic olmuyordu (bkz. sync_video_to_canonical_
        // domain() helpers.php ayni tarihli yorum). Bu senkronizasyonun
        // calisabilmesi icin PATH_PATTERN'in videos/ altklasorunu ve .mp4
        // uzantisini, boyut sinirinin da eski 20MB'i kabul etmesi sarttı -
        // eskiden bu istek 422 (yol) veya 413/422 (boyut) ile reddedilirdi.
        config(['platform.ops_secret' => 'test-sync-secret']);
        Storage::fake('public');
        $path = 'facilities/videos/'.\Illuminate\Support\Str::random(32).'.mp4';

        $this->withHeaders(['Authorization' => 'Bearer test-sync-secret'])
            ->post('/_internal/kurum-gorseli-sync', [
                'path' => $path,
                'file' => $this->fakeMp4Upload(),
            ])->assertOk();

        Storage::disk('public')->assertExists($path);

        $this->withHeaders(['Authorization' => 'Bearer test-sync-secret'])
            ->post('/_internal/kurum-gorseli-sil', ['path' => $path])
            ->assertOk();

        Storage::disk('public')->assertMissing($path);
    }

    public function test_job_application_button_only_shows_for_yasli_bakim_and_cocuk_bakim_categories(): void
    {
        // 26 Agustos 2026: kullanicinin bildirdigi gercek canli hata (bakimeviara.com'da
        // yakalandi) - eskiden gorunurluk kontrolu sadece brand_scope==='rehabilitasyon'
        // degerini disliyordu; "Nörolojik Rehabilitasyon Merkezi" gibi brand_scope'u
        // 'fizik-tedavi' olan kategoriler sizip butonu/route'u YANLISLIKLA gosteriyordu.
        // Bu test hem 'ozel-egitim' hem 'fizik-tedavi' fixture'larinin DOGRU sekilde
        // DISLANDIGINI, hem de yasli-bakim/cocuk-bakim'in DAHIL edildigini dogrudan
        // asserts eder - bkz. JobApplicationController::abortUnlessEligible() ve
        // themes/_shared/facilities/show.blade.php ayni tarihli yorumlar.
        $cocukBakimCategory = FacilityCategory::create(['name' => 'Kres', 'slug' => 'kres-test', 'brand_scope' => 'cocuk-bakim']);
        $cocukBakimFacility = $this->facility('Kres Kurum', $cocukBakimCategory, true);

        // yasli-bakim (sahiplenilmis) -> buton gorunmeli, route erisilebilir
        $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)
            ->assertOk()->assertSee('Burada Çalışmak İstiyorum');
        $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug.'/is-basvurusu')->assertOk();

        // cocuk-bakim (sahiplenilmis) -> buton gorunmeli, route erisilebilir
        $this->get('/site/bakimevleri/kurumlar/'.$cocukBakimFacility->slug)
            ->assertOk()->assertSee('Burada Çalışmak İstiyorum');
        $this->get('/site/bakimevleri/kurumlar/'.$cocukBakimFacility->slug.'/is-basvurusu')->assertOk();

        // ozel-egitim (sahiplenilmis) -> buton GORUNMEMELI, route 404
        $this->get('/site/bakimevleri/kurumlar/'.$this->childFacility->slug)
            ->assertOk()->assertDontSee('Burada Çalışmak İstiyorum');
        $this->get('/site/bakimevleri/kurumlar/'.$this->childFacility->slug.'/is-basvurusu')->assertNotFound();

        // fizik-tedavi (sahiplenilmis) -> buton GORUNMEMELI, route 404
        // (canlida yakalanan gercek hatanin BIREBIR senaryosu)
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug)
            ->assertOk()->assertDontSee('Burada Çalışmak İstiyorum');
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug.'/is-basvurusu')->assertNotFound();

        // fizik-tedavi (sahiplenilmemis) -> zaten 404 (is_claimed=false)
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug.'/is-basvurusu')->assertNotFound();
    }

    public function test_visit_service_cta_only_shows_for_yasli_bakim_facilities_with_flag_enabled(): void
    {
        // 26 Agustos 2026: kullanicinin talebi - "bakim takip ziyareti" hizmeti
        // SADECE yasli-bakim bolumunde VE admin'in acikca izin verdigi
        // (allows_visit_service) kurumlarda gorunur - sahiplenme durumundan
        // (is_claimed/is_broker_managed) BAGIMSIZDIR (kullanicinin acik talebi:
        // on kayitli bir kurum da admin onayiyla acik olabilir).
        $this->elderlyFacility->update(['allows_visit_service' => true]);
        $this->rehabFacilityClaimed->update(['allows_visit_service' => true]);

        // yasli-bakim + acik -> CTA gorunmeli
        $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)
            ->assertOk()->assertSee('Yakınımı Ziyaret Et');

        // fizik-tedavi + acik olsa bile -> KATEGORI DISI, GORUNMEMELI
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug)
            ->assertOk()->assertDontSee('Yakınımı Ziyaret Et');

        // yasli-bakim ama anahtar KAPALI (varsayilan) -> GORUNMEMELI
        $this->elderlyFacility->update(['allows_visit_service' => false]);
        $this->get('/site/bakimevleri/kurumlar/'.$this->elderlyFacility->slug)
            ->assertOk()->assertDontSee('Yakınımı Ziyaret Et');

        // on kayitli (sahiplenilmemis) bir yasli-bakim kurumu + acik anahtar -> YINE DE GORUNMELI
        // (sahiplenme durumundan bagimsiz oldugunu dogrudan kanitlar)
        $unclaimedElderly = $this->facility('On Kayitli Yasli Bakim', $this->elderlyCategory, false);
        $unclaimedElderly->update(['allows_visit_service' => true]);
        $this->get('/site/bakimevleri/kurumlar/'.$unclaimedElderly->slug)
            ->assertOk()->assertSee('Yakınımı Ziyaret Et');
    }

    public function test_visit_service_request_and_report_lifecycle(): void
    {
        // 26 Agustos 2026: kullanicinin talebi - aile kurumda yatan yakinina
        // periyodik ziyaret+rapor talep eder, admin talebi gorur ve her
        // fiziksel ziyaretten sonra bir rapor kaydi dusurur, aile bunu kendi
        // panelinde her zaman gorur. Uctan uca: talep -> admin bildirimi ->
        // rapor -> aile bildirimi -> durum 'aktif'e gecer -> aile rapor kaydini gorur.
        $this->elderlyFacility->update(['allows_visit_service' => true]);

        // kategori disi bir kuruma zorla talep gonderme denemesi reddedilmeli
        // (sunucu tarafi kontrol, sadece UI'da gizlemek yetmez)
        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/aile/ziyaret-servisi', [
                'facility_id' => $this->rehabFacilityClaimed->id,
                'patient_name' => 'Bypass Denemesi',
                'phone' => '05559998877',
            ])->assertNotFound();

        $response = $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimevleri/aile/ziyaret-servisi', [
                'facility_id' => $this->elderlyFacility->id,
                'patient_name' => 'Test Hasta',
                'patient_age' => 80,
                'patient_condition' => 'Yatalak',
                'desired_frequency' => 'Ayda 2 kez',
                'phone' => '05559998877',
            ]);
        $response->assertRedirect('/site/bakimevleri/aile/ziyaret-servisi');

        $visitServiceRequest = \App\Models\VisitServiceRequest::where('patient_name', 'Test Hasta')->firstOrFail();
        $this->assertSame('yeni', $visitServiceRequest->status);
        $this->assertSame($this->elderlyFacility->id, $visitServiceRequest->facility_id);

        $adminNotifCount = \App\Models\PlatformNotification::where('notifiable_type', \App\Models\Admin::class)
            ->where('type', 'visit_service_request_submitted')->count();
        $this->assertSame(1, $adminNotifCount);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/bakim-takip-ziyaretleri/'.$visitServiceRequest->id.'/rapor', [
                'visited_at' => now()->toDateString(),
                'note' => 'Ziyaret edildi, her şey yolunda.',
            ])->assertRedirect();

        $visitServiceRequest->refresh();
        $this->assertSame('aktif', $visitServiceRequest->status);
        $this->assertSame(1, $visitServiceRequest->reports()->count());

        $familyNotifCount = \App\Models\PlatformNotification::where('notifiable_type', \App\Models\FamilyUser::class)
            ->where('notifiable_id', $this->family->id)->where('type', 'visit_service_report_logged')->count();
        $this->assertSame(1, $familyNotifCount);

        $this->withSession(['family_user_id' => $this->family->id])
            ->get('/site/bakimevleri/aile/ziyaret-servisi')
            ->assertOk()->assertSee('Ziyaret edildi, her şey yolunda.');
    }

    public function test_video_upload_is_rejected_for_non_broker_managed_facility(): void
    {
        // 27 Agustos 2026: video yukleme SADECE anlasmali (is_broker_managed)
        // kurumlar icin - normal/on kayitli bir kurum icin ffmpeg'e hic
        // dokunulmadan, acik bir uyariyla reddedilmeli.
        $facility = $this->facility('Normal Kurum Video', $this->elderlyCategory, true);
        $this->assertFalse((bool) $facility->is_broker_managed);

        $payload = array_merge($facility->only([
            'name', 'city_id', 'facility_category_id', 'district', 'address', 'phone', 'description', 'capacity', 'price_min', 'price_max',
        ]), ['is_published' => '1', 'video' => $this->fakeMp4Upload()]);

        $response = $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$facility->id, $payload);
        $response->assertRedirect();

        $this->assertNull($facility->fresh()->video_path);
        $this->assertSame(
            'Video yalnızca anlaşmalı kurumlarda eklenebilir - önce "Anlaşmalı Kurumlar" ekranından bu kurumu anlaşmalı işaretleyin, sonra videoyu ekleyin.',
            session('image_warning')
        );
    }

    public function test_video_upload_is_accepted_compressed_and_deletable_for_broker_managed_facility(): void
    {
        if (! \App\Services\FfmpegLocator::resolve()) {
            $this->markTestSkipped('Bu ortamda ffmpeg bulunamadi, video sikistirma testi atlandi.');
        }

        $facility = $this->facility('Anlasmali Kurum Video', $this->elderlyCategory, true);
        $facility->update(['is_broker_managed' => true]);

        $payload = array_merge($facility->only([
            'name', 'city_id', 'facility_category_id', 'district', 'address', 'phone', 'description', 'capacity', 'price_min', 'price_max',
        ]), ['is_published' => '1', 'video' => $this->fakeMp4Upload()]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put('/admin/kurumlar/'.$facility->id, $payload)
            ->assertRedirect();

        $facility->refresh();
        $this->assertNotNull($facility->video_path);
        $this->assertTrue(Storage::disk('public')->exists($facility->video_path));

        // herkese acik kurum sayfasinda video gorunmeli
        $this->get('/site/bakimevleri/kurumlar/'.$facility->slug)
            ->assertOk()
            ->assertSee('Tanıtım Videosu')
            ->assertSee($facility->video_path);

        // video silme
        $storedPath = $facility->video_path;
        $this->withSession(['admin_id' => $this->admin->id])
            ->delete('/admin/kurumlar/'.$facility->id.'/video')
            ->assertRedirect();

        $facility->refresh();
        $this->assertNull($facility->video_path);
        $this->assertFalse(Storage::disk('public')->exists($storedPath));
    }

    public function test_facility_panel_shows_locked_video_area_and_rejects_upload_when_not_broker_managed(): void
    {
        // 27 Agustos 2026: kullanicinin talebi - anlasmasiz kurumlarda video
        // alani PASIF ama GORUNUR olsun (komisyonlu calismaya tesvik), sunucu
        // tarafi da gercek bir yukleme denemesini teşvik mesajiyla reddeder.
        $this->assertFalse((bool) $this->childFacility->is_broker_managed);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimevibul/kurum-panel/profil')
            ->assertOk()
            ->assertSee('Tanıtım Videosu')
            ->assertSee('Bu alan şu anda', false)
            ->assertSee('otomatik olarak aktif hale gelecek', false);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimevibul/kurum-panel/profil/video', ['video' => $this->fakeMp4Upload()])
            ->assertRedirect();

        $this->assertNull($this->childFacility->fresh()->video_path);
        $this->assertSame(
            'Video yalnızca anlaşmalı kurumlar ve Standart / Premium üyeler tarafından eklenebilir. Detaylı bilgi için yöneticinizle (admin) iletişime geçin.',
            session('errors')->first('video')
        );
    }

    public function test_facility_panel_video_upload_works_for_broker_managed_facility(): void
    {
        if (! \App\Services\FfmpegLocator::resolve()) {
            $this->markTestSkipped('Bu ortamda ffmpeg bulunamadi, video sikistirma testi atlandi.');
        }

        $this->childFacility->update(['is_broker_managed' => true]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimevibul/kurum-panel/profil')
            ->assertOk()
            ->assertSee('Tanıtım Videosu')
            ->assertDontSee('Bu alan şu anda', false);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimevibul/kurum-panel/profil/video', ['video' => $this->fakeMp4Upload()])
            ->assertRedirect();

        $this->childFacility->refresh();
        $this->assertNotNull($this->childFacility->video_path);
        $this->assertTrue(Storage::disk('public')->exists($this->childFacility->video_path));

        $storedPath = $this->childFacility->video_path;
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->delete('/site/bakimevibul/kurum-panel/profil/video')
            ->assertRedirect();

        $this->childFacility->refresh();
        $this->assertNull($this->childFacility->video_path);
        $this->assertFalse(Storage::disk('public')->exists($storedPath));
    }

    // 28 Agustos 2026: kullanicinin talebi - kurum tanitim broşüründe
    // "anlaşmalı kurumların kartlarını Öne Çıkan Kurumlar alanında
    // sergiliyoruz" diye acikca vaat ediliyor; bu vaadin GERCEKTEN
    // tutuldugunu (elle ayrica isaretlemeye gerek kalmadan) dogrular -
    // bkz. Admin\BrokerController::toggleFacility() ayni tarihli yorum.
    public function test_marking_facility_broker_managed_automatically_features_it(): void
    {
        $facility = $this->facility('Anlaşmalı Öne Çıkan Testi', $this->elderlyCategory, false);
        $this->assertFalse((bool) $facility->is_featured);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/aracilik/kurumlar/'.$facility->id.'/degistir')
            ->assertRedirect();

        $facility->refresh();
        $this->assertTrue((bool) $facility->is_broker_managed);
        $this->assertTrue((bool) $facility->is_featured, 'Anlaşmalı işaretlenince kurum otomatik Öne Çıkan olmalı.');

        // anlasmalidan CIKARILINCA Öne Çıkan durumu GERI ALINMAMALI -
        // baska bir yoldan (ör. sahiplenme kampanyasi) kazanilmis olabilir.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/aracilik/kurumlar/'.$facility->id.'/degistir')
            ->assertRedirect();

        $facility->refresh();
        $this->assertFalse((bool) $facility->is_broker_managed);
        $this->assertTrue((bool) $facility->is_featured, 'Anlaşmalı statüsü geri alınınca Öne Çıkan durumu korunmalı.');
    }

    // 1 Eylul 2026: kullanicinin sordugu gercek soru - "kurum yetkilisi X
    // sitesinden kurumu sahiplendi ama aile ayni kurumu Y sitesinden bulup
    // teklif istedi, kurum yetkilisi HANGI siteden giris yaparsa yapsin
    // bunu gorup islem yapabiliyor mu?" Asagidaki 4 test bunu dogrudan
    // dogrular - bkz. Facility\DashboardController/MessageController/
    // QuoteController ve Family\DashboardController/MessageController
    // ayni tarihli yorumlari (kok neden: 'brand' sutunu sadece hangi
    // sitenin talebi olusturdugunu kaydeder, erisim kontrolu icin
    // KULLANILAMAZ - kurum 3 markada da ayni envanteri paylasir).
    public function test_facility_dashboard_shows_offer_request_created_from_a_different_brand(): void
    {
        $offerRequest = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Baska marka panel testi') + ['facility_id' => $this->childFacility->id]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimevleri/kurum-panel/panel')
            ->assertOk()
            ->assertSee('Baska marka panel testi');
    }

    public function test_facility_can_view_and_send_message_for_offer_request_from_a_different_brand_session(): void
    {
        $offerRequest = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Baska marka mesaj testi') + ['facility_id' => $this->childFacility->id]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get("/site/bakimevleri/kurum-panel/talep/{$offerRequest->id}/mesajlar")
            ->assertOk();

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post("/site/bakimevleri/kurum-panel/talep/{$offerRequest->id}/mesajlar", ['body' => 'Merhaba, size ulasiyoruz.'])
            ->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'offer_request_id' => $offerRequest->id,
            'sender_type' => 'facility',
            'body' => 'Merhaba, size ulasiyoruz.',
        ]);
    }

    public function test_facility_can_send_quote_for_offer_request_from_a_different_brand_session(): void
    {
        $offerRequest = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Baska marka teklif testi') + ['facility_id' => $this->childFacility->id]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post("/site/bakimevleri/kurum-panel/talep/{$offerRequest->id}/teklif-ver", [
                'price' => 5000,
                'price_period' => 'monthly',
                'message' => 'Merhaba, teklifimiz ektedir.',
            ])
            ->assertSessionDoesntHaveErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('quotes', [
            'offer_request_id' => $offerRequest->id,
            'facility_id' => $this->childFacility->id,
        ]);
    }

    public function test_family_can_accept_quote_and_message_for_offer_request_from_a_different_brand_session(): void
    {
        $offerRequest = OfferRequest::create($this->offerData('bakimeviara', $this->childCategory, 'Aile baska marka testi') + ['facility_id' => $this->childFacility->id]);
        $quote = Quote::create([
            'offer_request_id' => $offerRequest->id,
            'facility_id' => $this->childFacility->id,
            'facility_user_id' => $this->facilityUser->id,
            'price' => 4000,
            'price_period' => 'monthly',
            'status' => 'pending',
        ]);

        $this->withSession(['family_user_id' => $this->family->id])
            ->post("/site/bakimevleri/aile/teklif/{$quote->id}/kabul-et")
            ->assertRedirect();

        $quote->refresh();
        $this->assertSame('accepted', $quote->status);

        $this->withSession(['family_user_id' => $this->family->id])
            ->get("/site/bakimevleri/aile/talep/{$offerRequest->id}/mesajlar")
            ->assertOk();

        $this->withSession(['family_user_id' => $this->family->id])
            ->post("/site/bakimevleri/aile/talep/{$offerRequest->id}/mesajlar", ['body' => 'Teklifinizi kabul ettim.'])
            ->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'offer_request_id' => $offerRequest->id,
            'sender_type' => 'family',
            'body' => 'Teklifinizi kabul ettim.',
        ]);
    }

    // ---- 18 Ekim 2026: İyilik Hareketi üyelik programı ----

    private function membershipPackage(string $badge): \App\Models\SubscriptionPackage
    {
        return \App\Models\SubscriptionPackage::membership()->where('badge_label', $badge)->firstOrFail();
    }

    public function test_membership_page_is_hidden_until_published_but_admin_can_preview(): void
    {
        $this->get('/site/bakimevleri/iyilik-hareketi')->assertNotFound();

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/site/bakimevleri/iyilik-hareketi')
            ->assertOk()
            ->assertSee('Önizleme', false)
            ->assertSee('noindex,nofollow', false)
            ->assertSee('Altın Kalpli Kurum', false)
            ->assertSee('Farkındalık Destekçisi', false)
            ->assertSee('Paketler bir bakışta', false)
            ->assertDontSee('49.000', false)
            ->assertDontSee('12.000', false);

        \App\Models\Setting::set('membership_live', '1');
        $this->get('/site/bakimevleri/iyilik-hareketi')
            ->assertOk()
            ->assertDontSee('Önizleme — bu sayfa', false)
            ->assertSee('Kurumunuz her gün ailelerin aradığı yerde olsun.', false)
            ->assertSee('3 Sitede Yayın, Tek Kurum Paneli', false)
            ->assertSee('Ekonomik Üyelik', false)->assertSee('Standart Üyelik', false)->assertSee('Premium Üyelik', false)
            ->assertSee('360° sanal tur', false)
            ->assertDontSee('Vizyoner İyilik Elçisi', false);
    }

    public function test_membership_offer_page_shows_prices_only_via_token_and_tracks_real_opens(): void
    {
        $facility = $this->rehabFacility;
        $token = $facility->ensureOfferToken();

        $this->get('/site/bakimevleri/kurum-teklifi/'.$token)->assertNotFound();

        // Admin önizlemesi açılış sayılmaz.
        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/site/bakimevleri/kurum-teklifi/'.$token)
            ->assertOk()
            ->assertSee($facility->name, false)
            ->assertSee('12.000₺', false)->assertSee('34.000₺', false)->assertSee('49.000₺', false)
            ->assertSee('noindex,nofollow', false)
            // 22 Ekim 2026: eski Bursa'ya özel Vizyoner paketi pasif.
            ->assertDontSee('50.000₺', false)
            ->assertSee('şehrinizdeki', false);
        $this->assertSame(0, (int) $facility->fresh()->offer_link_open_count);

        \App\Models\Setting::set('membership_live', '1');
        $this->flushSession();
        $this->get('/site/bakimevleri/kurum-teklifi/'.$token)->assertOk()->assertSee('style="color:#701a75;">Üye Ol</a>', false);
        $this->assertSame(1, (int) $facility->fresh()->offer_link_open_count);
        $this->assertNotNull($facility->fresh()->offer_link_opened_at);

        $this->get('/site/bakimevleri/kurum-teklifi/'.str_repeat('x', 40))->assertNotFound();
    }

    // 25 Aralık 2026: CRM görüşme notunda teklif edilen hizmet + kurumun cevabı, Teklif takibi listesi.
    public function test_admin_crm_offer_tracking_saves_services_and_answer_and_lists_them()
    {
        $f = $this->rehabFacility;
        $f->update(['is_claimed' => false, 'is_broker_managed' => false, 'is_subscribed' => false, 'phone' => '0532 777 88 99', 'phone_type' => 'mobile']);
        $f->refresh();
        $this->withSession(['admin_id' => $this->admin->id]);

        $this->get('/admin/crm?ara=7778899')->assertOk()->assertSee('Teklif edilen hizmet', false)->assertSee('📋 Teklif takibi', false);
        $this->get('/admin/crm/doktorlar')->assertOk()->assertDontSee('Teklif edilen hizmet', false);

        $this->post(route('admin.crm.store-note', $f), ['status' => 'interested', 'note' => 'Tur ve site anlatıldı',
            'teklif_hizmetleri' => ['sanal_tur', 'site', 'site'], 'teklif_cevabi' => 'satis'])->assertRedirect();
        $not = \App\Models\FacilityMarketingNote::where('facility_id', $f->id)->latest('id')->first();
        $this->assertSame(['sanal_tur', 'site'], $not->teklif_hizmetleri);
        $this->assertSame('satis', $not->teklif_cevabi);

        // Geçersiz değerler kaydedilmez.
        $this->post(route('admin.crm.store-note', $f), ['status' => 'called', 'teklif_cevabi' => 'uydurma'])->assertSessionHasErrors('teklif_cevabi');
        // Teklif alanı boş not listeye düşmez.
        $this->post(route('admin.crm.store-note', $f), ['status' => 'called', 'note' => 'Sadece arandı'])->assertRedirect();

        $this->get('/admin/crm?ara=7778899')->assertOk()->assertSee('📋 Teklif:', false);
        $this->get('/admin/crm/teklif-takibi')->assertOk()->assertSee($f->name, false)->assertSee('Satış oldu', false)
            ->assertSee('Tur ve site anlatıldı', false)->assertDontSee('Sadece arandı', false)
            ->assertSee(e(route('admin.site-sales.create', ['tur' => 'kurum', 'id' => $f->id, 'plan' => 'sanal_tur'])), false)
            ->assertSee(e(route('admin.site-sales.create', ['tur' => 'kurum', 'id' => $f->id, 'plan' => 'profesyonel'])), false);
        $this->get('/admin/crm/teklif-takibi?hizmet=video')->assertOk()->assertDontSee('Tur ve site anlatıldı', false);
        $this->get('/admin/crm/teklif-takibi?cevap=satis&hizmet=site')->assertOk()->assertSee('Tur ve site anlatıldı', false);
        $this->get('/admin/crm/teklif-takibi?cevap=ilgilenmedi')->assertOk()->assertDontSee('Tur ve site anlatıldı', false);
    }

    public function test_membership_offer_short_link_uses_name_and_code_and_hides_zero_counts(): void
    {
        // 25 Aralık 2026: kısa, okunur teklif linki (kurum adı + 4 haneli kod); 0 olan sayılar "?" görünür.
        $facility = $this->rehabFacility;
        $yol = $facility->offerKisaYol();
        $this->assertMatchesRegularExpression('/^'.preg_quote($facility->slug, '/').'-\d{4}$/', $yol);
        $this->assertStringEndsWith('/teklif/'.$yol, facility_offer_url($facility));

        $this->get('/site/bakimevleri/teklif/'.$yol)->assertNotFound();
        \App\Models\Setting::set('membership_live', '1');

        $kod = (int) $facility->offerKodu();
        $yanlis = $facility->slug.'-'.sprintf('%04d', ($kod + 1) % 10000);
        $this->get('/site/bakimevleri/teklif/'.$yanlis)->assertNotFound();
        $this->get('/site/bakimevleri/teklif/baska-kurum-'.$facility->offerKodu())->assertNotFound();

        $this->get('/site/bakimevleri/teklif/'.$yol)->assertOk()->assertSee($facility->name, false)
            ->assertSee('<div class="text-4xl font-black" style="color:#92400e;">?</div>', false)
            ->assertSee('<div class="text-4xl font-black text-gray-800">?</div>', false)
            // 25 Aralık 2026: her bölümün altında o bölüme özel hazır mesajlı WhatsApp düğmesi.
            ->assertSee(rawurlencode('Üyelik paketleri ve fiyatları'), false)
            ->assertSee(rawurlencode('Kurumuma özel internet sitesi'), false)
            ->assertSee('Üyelik için WhatsApp', false)->assertSee('İnternet sitesi için WhatsApp', false)
            ->assertDontSee(rawurlencode('Kurumuma gelen ilgi'), false);
        $this->assertSame(1, (int) $facility->fresh()->offer_link_open_count);
    }

    public function test_facility_panel_shows_membership_packages_only_after_publish(): void
    {
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/paketler')
            ->assertOk()
            ->assertDontSee('Kurumsal İyilik Ortağı', false);

        $package = $this->membershipPackage('Altın Kalpli Kurum');
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/paketler/'.$package->id, ['receipt' => \Illuminate\Http\UploadedFile::fake()->image('d.jpg')])
            ->assertNotFound();

        \App\Models\Setting::set('membership_live', '1');
        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->get('/site/bakimeviara/kurum-panel/paketler')
            ->assertOk()
            ->assertSee('Kurumsal İyilik Ortağı', false)
            ->assertSee('Standart Üyelik', false)
            ->assertSee('49.000₺', false)
            ->assertDontSee('Vizyoner İyilik Elçisi', false);
    }

    public function test_membership_topup_approval_starts_membership_without_touching_balance_and_grants_owner_features(): void
    {
        Storage::fake('local');
        Mail::fake();
        \App\Models\Setting::set('membership_live', '1');
        $facility = $this->childFacility;
        $facility->update(['is_claimed' => false, 'claimed_at' => null, 'balance' => 0]);
        $package = $this->membershipPackage('Kurumsal İyilik Ortağı');

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post('/site/bakimeviara/kurum-panel/paketler/'.$package->id, ['receipt' => \Illuminate\Http\UploadedFile::fake()->image('dekont.jpg')])
            ->assertRedirect();
        $topup = WalletTopup::where('facility_id', $facility->id)->latest('id')->firstOrFail();
        $this->assertSame(34000.0, (float) $topup->amount);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.topups.approve', $topup))
            ->assertRedirect();

        $facility->refresh();
        $this->assertSame(0.0, (float) $facility->balance);
        $this->assertTrue($facility->is_subscribed);
        $this->assertSame($package->id, $facility->subscription_package_id);
        $this->assertSame('yearly', $facility->subscription_plan);
        $this->assertEqualsWithDelta(now()->addMonths(12)->timestamp, $facility->subscription_paid_until->timestamp, 86400 * 2);
        $this->assertTrue($facility->is_claimed);
        $this->assertTrue($facility->isMember());
        $this->assertSame(['label' => 'Kurumsal İyilik Ortağı', 'emoji' => '💚'], $facility->membershipBadge());
        $this->assertTrue(BalanceLog::where('facility_id', $facility->id)->where('type', 'membership_payment')->exists());
    }

    public function test_member_sends_quotes_for_free_only_while_program_is_live(): void
    {
        $facility = $this->childFacility;
        $facility->update([
            'free_quote_credits' => 0, 'balance' => 0,
            'is_subscribed' => true, 'subscription_package_id' => $this->membershipPackage('Altın Kalpli Kurum')->id,
            'subscription_paid_until' => now()->addMonth()->toDateString(),
        ]);
        $facility->refresh();

        // 18 Ekim 2026 (ikinci karar): paket ödemiş üyenin hakkı program
        // kapalıyken de sürer.
        $this->assertTrue($facility->canSendQuote());

        // Paketi olmayan eski abone: yalnızca program yayındayken ücretsiz.
        $old = $this->rehabFacilityClaimed;
        $old->update(['free_quote_credits' => 0, 'balance' => 0, 'is_subscribed' => true, 'subscription_package_id' => null,
            'subscription_paid_until' => now()->addMonth()->toDateString()]);
        $this->assertFalse($old->fresh()->canSendQuote());

        \App\Models\Setting::set('membership_live', '1');
        $this->assertTrue($old->fresh()->canSendQuote());
        $facility->refresh();
        $this->assertTrue($facility->canSendQuote());
        $facility->chargeForQuote();
        $facility->refresh();
        $this->assertSame(0.0, (float) $facility->balance);
        $this->assertSame(0, (int) $facility->free_quote_credits);
        $this->assertTrue(BalanceLog::where('facility_id', $facility->id)->where('type', 'quote_charge_membership')->exists());

        // Üyelik bitince teklif başı ücrete döner.
        $facility->update(['subscription_paid_until' => now()->subDays(2)->toDateString()]);
        $this->assertFalse($facility->fresh()->canSendQuote());
    }

    public function test_member_badge_replaces_generic_badge_only_after_publish(): void
    {
        $facility = $this->rehabFacilityClaimed;
        $facility->update([
            'is_subscribed' => true, 'subscription_package_id' => $this->membershipPackage('Altın Kalpli Kurum')->id,
            'subscription_paid_until' => now()->addMonth()->toDateString(),
        ]);

        // Paket ödemiş üyenin rozeti program kapalıyken de görünür (linksiz).
        $this->get('/site/bakimevleri/kurumlar/'.$facility->slug)
            ->assertOk()
            ->assertSee('💛 Altın Kalpli Kurum', false)
            ->assertDontSee('Yardımsever Kurum', false);

        // Paketsiz eski abone: kapalıyken eski rozet.
        $old = $this->elderlyFacility;
        $old->update(['is_subscribed' => true, 'subscription_package_id' => null, 'subscription_paid_until' => now()->addMonth()->toDateString()]);
        $this->assertNull($old->fresh()->membershipBadge());

        \App\Models\Setting::set('membership_live', '1');
        $this->get('/site/bakimevleri/kurumlar/'.$facility->slug)
            ->assertOk()
            ->assertSee('💛 Altın Kalpli Kurum', false)
            ->assertDontSee('Yardımsever Kurum', false);
    }

    public function test_admin_can_edit_membership_package_and_publish_program(): void
    {
        $package = $this->membershipPackage('Altın Kalpli Kurum');

        $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/paketler')
            ->assertOk()
            ->assertSee('Üyelik Paketleri', false)->assertSee('Bakiye Paketleri', false)->assertDontSee('Toplam bakım saati', false)
            ->assertSee('Yayına Al', false);

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/paketler?edit='.$package->id)
            ->assertOk()->assertSee('Rozet adı', false)->assertDontSee('Hediye teklif hakkı', false);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/paketler?yeni=credit')
            ->assertOk()->assertSee('Hediye teklif hakkı', false)->assertDontSee('Rozet adı', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put(route('admin.packages.update', $package), [
                'kind' => 'membership', 'name' => 'Yıllık Üyelik', 'price' => 8500, 'months' => 12,
                'badge_label' => 'Altın Kalpli Kurum', 'badge_emoji' => '💛', 'free_months_label' => '4 ay ücretsiz',
                'tagline' => 'Yeni mesaj', 'features' => "Sertifika\nEk hak", 'is_active' => 1,
            ])->assertRedirect();
        $package->refresh();
        $this->assertSame(8500.0, $package->price);
        $this->assertSame('4 ay ücretsiz', $package->free_months_label);
        $this->assertSame(['Sertifika', 'Ek hak'], $package->featureList());
        $this->assertTrue($package->isMembership());

        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.membership.impact'), ['impact_patients' => 14, 'impact_period' => 'Ekim 2026'])
            ->assertRedirect();
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.membership.toggle'), ['live' => 1])
            ->assertRedirect();
        $this->assertTrue(membership_live());

        $this->get('/site/bakimevleri/iyilik-hareketi')->assertOk()->assertSee('Ekim 2026', false)->assertSee('14', false)->assertDontSee('saat profesyonel bakım', false);
    }

    public function test_signed_preview_link_opens_membership_pages_without_login(): void
    {
        $url = membership_signed_preview_url('pages.membership');
        $this->get($url)->assertOk()->assertSee('Önizleme', false);
        $this->get(preg_replace('/signature=[a-f0-9]+/', 'signature=deadbeef', $url))->assertNotFound();

        $facility = $this->rehabFacility;
        $offerUrl = membership_signed_preview_url('membership.offer', ['token' => $facility->ensureOfferToken()]);
        $this->get($offerUrl)->assertOk()->assertSee('9.000₺', false);
        // İmzalı önizleme, kurumun gerçek açılışı sayılmaz.
        $this->assertSame(0, (int) $facility->fresh()->offer_link_open_count);
    }

    public function test_marketer_offer_page_button_is_admin_controlled_and_scoped(): void
    {
        $marketer = \App\Models\Marketer::create(['name' => 'Pazarlamaci', 'phone' => '05559998877', 'password' => Hash::make('x'), 'is_active' => true]);
        $facility = $this->rehabFacility;
        $facility->update(['phone' => '05321112233', 'phone_type' => 'mobile']);

        // Varsayılan: kapalı - düğme yok, adres 403.
        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm')->assertOk()->assertDontSee('Teklif Sayfasını Gör', false);
        $this->withSession(['marketer_id' => $marketer->id])->get(route('marketer.crm.offer-page', $facility))->assertForbidden();

        // Admin kapsam ekranından açar.
        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.marketers.update-scope', $marketer), ['can_view_offer_page' => 1])
            ->assertRedirect();
        $this->assertTrue($marketer->fresh()->can_view_offer_page);

        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm')->assertOk()->assertSee('Teklif Sayfasını Gör', false);
        $redirect = $this->withSession(['marketer_id' => $marketer->id])->get(route('marketer.crm.offer-page', $facility));
        $redirect->assertRedirect();
        $this->flushSession();
        $this->get($redirect->headers->get('Location'))->assertOk()->assertSee('9.000₺', false);
        $this->assertSame(0, (int) $facility->fresh()->offer_link_open_count);

        // Kapsam dışındaki kurum (başka il) açılamaz.
        $otherCity = City::firstOrCreate(['slug' => 'ankara'], ['name' => 'Ankara']);
        $marketer->update(['assigned_city_ids' => [$otherCity->id]]);
        $this->withSession(['marketer_id' => $marketer->id])->get(route('marketer.crm.offer-page', $facility))->assertNotFound();
    }

    public function test_fee_info_badge_ignores_deleted_and_claimed_facility_requests(): void
    {
        $deleted = $this->facility('Silinecek Kurum', $this->rehabCategory, false);
        \App\Models\FacilityInterestLead::create(['facility_id' => $deleted->id, 'brand' => 'bakimevleri', 'full_name' => 'A', 'phone' => '05550000001', 'status' => 'yeni']);
        $deleted->delete();
        \App\Models\FacilityInterestLead::create(['facility_id' => $this->rehabFacilityClaimed->id, 'brand' => 'bakimevleri', 'full_name' => 'B', 'phone' => '05550000002', 'status' => 'yeni']);
        \App\Models\FacilityInterestLead::create(['facility_id' => $this->rehabFacility->id, 'brand' => 'bakimevleri', 'full_name' => 'C', 'phone' => '05550000003', 'status' => 'yeni']);

        $html = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/paketler')->assertOk()->getContent();
        // Yalnızca ön kayıtlı kurumun işlem bekleyen talebi sayılır.
        $this->assertMatchesRegularExpression('/<span>Ücret ve Bilgi Talepleri<\/span>\s*<span[^>]*>1<\/span>/u', $html);
    }

    public function test_marketer_note_records_contact_person_name_and_role(): void
    {
        $marketer = \App\Models\Marketer::create(['name' => 'Pazarlamaci', 'phone' => '05559998866', 'password' => Hash::make('x'), 'is_active' => true]);
        $facility = $this->rehabFacility;
        $facility->update(['phone' => '05321112244', 'phone_type' => 'mobile']);

        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm')->assertOk()->assertSee('Görüşülen kişinin adı', false)->assertSee('Müdür', false);
        $this->withSession(['marketer_id' => $marketer->id])
            ->post(route('marketer.crm.store-note', $facility), ['status' => 'called', 'contact_name' => 'Ayşe Yılmaz', 'contact_role' => 'mudur'])
            ->assertRedirect();

        $note = \App\Models\FacilityMarketingNote::where('facility_id', $facility->id)->latest('id')->firstOrFail();
        $this->assertSame('Ayşe Yılmaz (Müdür)', $note->contactLabel());
        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm')->assertSee('Ayşe Yılmaz (Müdür)', false);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/pazarlamaci-gorusmeleri')->assertOk()->assertSee('Ayşe Yılmaz (Müdür)', false);

        $this->withSession(['marketer_id' => $marketer->id])
            ->post(route('marketer.crm.store-note', $facility), ['status' => 'called', 'contact_role' => 'patron'])
            ->assertSessionHasErrors('contact_role');
    }

    public function test_new_family_registration_notifies_admins_but_not_for_daily_qa_accounts(): void
    {
        Mail::fake();
        $payload = fn ($email) => [
            'name' => 'Yeni Aile', 'email' => $email, 'phone' => '05321234567',
            'signup_city' => $this->city->name, 'age' => '45',
            'password' => 'Guclu12345!', 'password_confirmation' => 'Guclu12345!', 'consent' => '1',
        ];

        $this->post('/site/bakimevleri/aile/kayit', $payload('yeniaile@test.local'))->assertRedirect();
        $this->assertSame(1, PlatformNotification::where('notifiable_type', Admin::class)->where('type', 'family_registered')->count());

        $this->flushSession();
        $this->post('/site/bakimevleri/aile/kayit', $payload('qatest.daily.bakimevleri.20261018@example.com'))->assertRedirect();
        $this->assertSame(1, PlatformNotification::where('notifiable_type', Admin::class)->where('type', 'family_registered')->count());
    }

    // 18 Ekim 2026: görüşülen kişi satırındaki bitişik "@endif@if" Blade
    // derleme hatası canlıda kurum düzenleme ekranını 2 dakika çökertti;
    // notlu bir kurumla ekranın açıldığını doğrular.
    public function test_admin_facility_edit_renders_marketing_notes_with_contact_person(): void
    {
        $facility = $this->rehabFacility;
        \App\Models\FacilityMarketingNote::create([
            'facility_id' => $facility->id, 'status' => 'called', 'note' => 'Salı tekrar ara',
            'contact_name' => 'Mehmet Kaya', 'contact_role' => 'sahibi',
        ]);

        $this->withSession(['admin_id' => $this->admin->id])
            ->get(route('admin.facilities.edit', $facility))
            ->assertOk()
            ->assertSee('Mehmet Kaya (Sahibi)', false)
            ->assertSee('Salı tekrar ara', false);
        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.facilities.create'))->assertOk();
    }

    public function test_admin_is_notified_of_claimed_facility_activity_but_not_qatest(): void
    {
        Mail::fake();
        $this->withSession(['family_user_id' => $this->family->id])
            ->post('/site/bakimeviara/teklif-talebi', [
                'facility_id' => $this->childFacility->id, 'full_name' => 'Sahipli Hareket', 'phone' => '05551230001',
            ])->assertRedirect();

        $adminNote = PlatformNotification::where('notifiable_type', Admin::class)->where('type', 'owner_activity')->first();
        $this->assertNotNull($adminNote);
        $this->assertStringContainsString('Sahipli kurum · Cocuk Kurum', $adminNote->title);
        // Kuruma giden bildirim de aynen duruyor.
        $this->assertTrue(PlatformNotification::where('notifiable_type', FacilityUser::class)->where('type', 'offer_request')->exists());

        $qa = $this->facility('QATEST Daily Bakimeviara Claimed', $this->childCategory, true);
        $before = PlatformNotification::where('type', 'owner_activity')->count();
        notify_admins_owner_activity($qa, 'x', 'y');
        $this->assertSame($before, PlatformNotification::where('type', 'owner_activity')->count());

        // Ön kayıtlı (sahipsiz) kurumda tetiklenmez.
        notify_admins_owner_activity($this->rehabFacility, 'x', 'y');
        $this->assertSame($before, PlatformNotification::where('type', 'owner_activity')->count());
    }

    public function test_owner_daily_digest_lists_requests_without_quotes(): void
    {
        Mail::fake();
        $request = OfferRequest::create(array_merge(
            $this->offerData('bakimeviara', $this->childCategory, 'Cevapsiz talep'),
            ['facility_id' => $this->childFacility->id]
        ));
        // Dünün başı: hem 'dün' sayımına girer hem günün her saatinde 24 saati geçmiştir.
        $request->forceFill(['created_at' => now()->subDay()->startOfDay()])->save();

        $this->artisan('owners:daily-digest')->assertSuccessful();

        $digest = PlatformNotification::where('notifiable_type', Admin::class)->where('type', 'owner_daily_digest')->first();
        $this->assertNotNull($digest);
        $this->assertStringContainsString('cevapsız talep', $digest->title);
        $this->assertStringContainsString('Cocuk Kurum: 1 talep', $digest->body);

        // Hareket yoksa özet gönderilmez.
        OfferRequest::query()->delete();
        PlatformNotification::query()->delete();
        $this->artisan('owners:daily-digest')->assertSuccessful();
        $this->assertSame(0, PlatformNotification::where('type', 'owner_daily_digest')->count());
    }

    public function test_membership_menu_link_and_home_band_appear_only_when_live(): void
    {
        $this->get('/site/bakimevleri')->assertOk()->assertDontSee('💛 İyilik Hareketi', false);

        \App\Models\Setting::set('membership_live', '1');
        $this->get('/site/bakimevleri')->assertOk()
            ->assertSee('<b>İyilik Hareketi:</b> Kurumlarımız üyelikleriyle', false)->assertSee('class="ih-akan"', false)
            ->assertSee('💛 İyilik Hareketi</a>', false);
        // Band yalnızca ana sayfada, menü bağlantısı her sayfada.
        $this->get('/site/bakimevleri/kurumlar')->assertOk()
            ->assertDontSee('Kurumlarımız üyelikleriyle', false)
            ->assertSee('💛 İyilik Hareketi</a>', false);
    }

    public function test_only_broker_or_visionary_members_can_upload_video_from_panel(): void
    {
        \App\Models\Setting::set('membership_live', '1');
        $facility = $this->childFacility;
        $facility->update(['is_broker_managed' => false, 'is_subscribed' => true,
            'subscription_package_id' => $this->membershipPackage('Farkındalık Destekçisi')->id,
            'subscription_paid_until' => now()->addMonth()->toDateString()]);
        $this->assertFalse($facility->fresh()->canUploadVideo());

        $this->withSession(['facility_user_id' => $this->facilityUser->id])
            ->post(route('brand.facility.profile.video.store', ['brand' => 'bakimeviara']), ['video' => \Illuminate\Http\UploadedFile::fake()->create('v.mp4', 100, 'video/mp4')])
            ->assertSessionHasErrors('video');

        // 22 Ekim 2026: video Standart (Kurumsal İyilik Ortağı) ve Premium (Altın Kalpli Kurum) üyelikte açık.
        $facility->update(['subscription_package_id' => $this->membershipPackage('Kurumsal İyilik Ortağı')->id]);
        $this->assertTrue($facility->fresh()->canUploadVideo());
        $facility->update(['subscription_package_id' => $this->membershipPackage('Altın Kalpli Kurum')->id]);
        $this->assertTrue($facility->fresh()->canUploadVideo());

        $facility->update(['subscription_paid_until' => now()->subDays(2)->toDateString()]);
        $this->assertFalse($facility->fresh()->canUploadVideo());

        $facility->update(['is_broker_managed' => true]);
        $this->assertTrue($facility->fresh()->canUploadVideo());
    }

    // 22 Ekim 2026: Ekonomik / Standart / Premium - hepsi yıllık; fotoğraf
    // sınırı ve paket ayrıntıları pakete göre, admin yeni alanları düzenleyebilir.
    public function test_membership_tiers_are_yearly_with_photo_limits_and_editable_details(): void
    {
        $eko = $this->membershipPackage('Farkındalık Destekçisi');
        $std = $this->membershipPackage('Kurumsal İyilik Ortağı');
        $pre = $this->membershipPackage('Altın Kalpli Kurum');
        $this->assertSame(['Ekonomik Üyelik', 'Standart Üyelik', 'Premium Üyelik'], [$eko->name, $std->name, $pre->name]);
        $this->assertSame([12000.0, 34000.0, 49000.0], [$eko->price, $std->price, $pre->price]);
        $this->assertSame([12, 12, 12], [$eko->months, $std->months, $pre->months]);
        $this->assertSame(3, \App\Models\SubscriptionPackage::active()->membership()->count());
        $this->assertSame('Profil ve görünürlük', $pre->featureGroups()[0]['title']);
        $this->assertContains('360° sanal tur', array_column($pre->featureGroups(), 'title'));
        $this->assertNotContains('360° sanal tur', array_column($std->featureGroups(), 'title'));
        // Kendi internet sitesi olan paketlerde 4 sitede yayın.
        $this->assertStringContainsString('4 sitede aynı anda yayın', $std->features);
        $this->assertStringContainsString('4 sitede aynı anda yayın', $pre->features);
        $this->assertStringContainsString('3 sitede aynı anda yayın', $eko->features);
        $this->assertSame([false, true, true], [$eko->includesWebsite(), $std->includesWebsite(), $pre->includesWebsite()]);

        $facility = $this->childFacility;
        $this->assertSame(10, $facility->galleryImageLimit());
        $facility->update(['is_subscribed' => true, 'subscription_package_id' => $eko->id, 'subscription_paid_until' => now()->addYear()->toDateString()]);
        $this->assertSame(10, $facility->fresh()->galleryImageLimit());
        $facility->update(['subscription_package_id' => $std->id]);
        $this->assertNull($facility->fresh()->galleryImageLimit());

        $this->withSession(['admin_id' => $this->admin->id])
            ->put(route('admin.packages.update', $eko), [
                'kind' => 'membership', 'name' => 'Ekonomik Üyelik', 'price' => 12000, 'months' => 12,
                'badge_label' => 'Farkındalık Destekçisi', 'badge_emoji' => '💜', 'is_active' => 1,
                'audience' => 'Yeni hedef kitle', 'closing_text' => 'Yeni kapanış', 'photo_limit' => 15, 'can_upload_video' => 1,
                'features' => "## Bölüm A\nMadde: açıklama",
            ])->assertRedirect();
        $eko->refresh();
        $this->assertSame('Yeni hedef kitle', $eko->audience);
        $this->assertSame(15, $eko->photo_limit);
        $this->assertTrue($eko->can_upload_video);
        $this->assertSame([['title' => 'Bölüm A', 'items' => [['name' => 'Madde', 'text' => 'açıklama']]]], $eko->featureGroups());
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/paketler?edit='.$eko->id)
            ->assertOk()->assertSee('Kimler için?', false)->assertSee('Fotoğraf sınırı', false)->assertSee('Kapanış cümlesi', false);
    }

    // 22 Ekim 2026: doktorlar için sembolik "İyilik Hareketi Destekçisi" etiketi;
    // admin bitiş tarihi girer, tarih geçince etiket kalkar, sıralamaya etkisi yok.
    public function test_expert_supporter_badge_shows_until_expiry(): void
    {
        $expert = \App\Models\Expert::create(['name' => 'Destek Doktor', 'slug' => 'destek-doktor', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'is_published' => true]);
        $this->assertFalse($expert->isSupporter());

        $this->withSession(['admin_id' => $this->admin->id])
            ->put(route('admin.experts.update', $expert), [
                'name' => 'Destek Doktor', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id,
                'is_published' => 1, 'supporter_until' => now()->addYear()->toDateString(),
            ])->assertRedirect();
        $this->assertTrue($expert->fresh()->isSupporter());

        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.experts.index', ['q' => 'Destek Doktor']))
            ->assertOk()->assertSee('💗 Destekçi', false);
        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.experts.edit', $expert))
            ->assertOk()->assertSee('İyilik Hareketi Destekçisi — bitiş tarihi', false);

        $html = view('themes._shared.experts._results', [
            'experts' => new \Illuminate\Pagination\LengthAwarePaginator([$expert->fresh()], 1, 20),
            'activeExpertSlug' => null, 'hasFilter' => true, 'publiclyVisible' => true,
        ])->render();
        // 28 Ekim 2026: TTB md. 13 - etiket artık herkese açık kartta gösterilmez (yalnızca admin).
        $this->assertStringNotContainsString('İyilik Hareketi Destekçisi', $html);

        $expert->update(['supporter_until' => now()->subDays(2)->toDateString()]);
        $this->assertFalse($expert->fresh()->isSupporter());
    }

    // 22 Ekim 2026: doktorların internet sitesi durumu (kurumlardakiyle aynı).
    public function test_expert_website_status_classification_and_admin_filter(): void
    {
        $this->assertSame(['var', 'https://drahmet.com'], \App\Models\Expert::classifyWebsite('https://drahmet.com'));
        $this->assertSame('rehber', \App\Models\Expert::classifyWebsite('https://www.doktortakvimi.com/x')[0]);
        $this->assertSame('rehber', \App\Models\Expert::classifyWebsite('https://www.ozelhayathastanesi.com.tr/doktorlar/x')[0]);
        $this->assertSame('sosyal', \App\Models\Expert::classifyWebsite('https://instagram.com/dr')[0]);
        $this->assertSame(['yok', null], \App\Models\Expert::classifyWebsite(''));
        $this->assertSame([null, null], \App\Models\Expert::classifyWebsite(null, false));

        $base = ['branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'is_published' => true];
        $a = \App\Models\Expert::create($base + ['name' => 'Siteli Doktor', 'slug' => 'siteli', 'source_payload' => ['row' => ['Web Sitesi' => 'https://siteli.com']]]);
        $b = \App\Models\Expert::create($base + ['name' => 'Sitesiz Doktor', 'slug' => 'sitesiz', 'source_payload' => ['row' => ['Web Sitesi' => '']]]);
        $this->app->make(\App\Http\Controllers\Public\OpsController::class);
        $m = new \ReflectionMethod(\App\Http\Controllers\Public\OpsController::class, 'expertWebsiteBackfill');
        $m->setAccessible(true);
        $out = $m->invoke($this->app->make(\App\Http\Controllers\Public\OpsController::class), \Illuminate\Http\Request::create('/', 'POST', ['apply' => 1]));
        $this->assertStringContainsString('UYGULANDI', $out);
        $this->assertSame('var', $a->fresh()->website_status);
        $this->assertSame('yok', $b->fresh()->website_status);

        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.experts.index', ['site' => 'eksik']))
            ->assertOk()->assertSee('Sitesiz Doktor')->assertDontSee('Siteli Doktor')->assertSee('İnternet sitesi yok', false);
        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.experts.index', ['site' => 'var']))
            ->assertOk()->assertSee('Siteli Doktor')->assertDontSee('Sitesiz Doktor');
    }

    // 23 Ekim 2026: kurum internet sitesi - taslak önizleme, kurum paneli, admin yayına alma.
    public function test_facility_website_draft_preview_panel_edit_and_revision(): void
    {
        $facility = $this->facilityUser->facility;
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $this->assertSame('taslak', $site->status);
        $this->assertNotEmpty($site->slug);

        // Taslak: herkese kapalı, kurum yetkilisi ve admin önizler.
        $this->get('/siteler/'.$site->slug)->assertNotFound();
        $this->withSession(['facility_user_id' => $this->facilityUser->id])->get('/siteler/'.$site->slug)
            ->assertOk()->assertSee('Önizleme — bu site henüz yayında değil', false)->assertSee($facility->name, false);
        $this->flushSession();
        $this->withSession(['admin_id' => $this->admin->id])->get('/siteler/'.$site->slug)->assertOk();
        $this->flushSession();

        // Kurum paneli: Web Sitem sayfası ve düzenleme.
        $this->withSession(['facility_user_id' => $this->facilityUser->id])->get('/site/bakimeviara/kurum-panel/web-sitem')
            ->assertOk()->assertSee('Sitemi düzenle', false);
        $this->withSession(['facility_user_id' => $this->facilityUser->id])->put('/site/bakimeviara/kurum-panel/web-sitem', [
            'hero_title' => 'Sevgiyle Büyüyen Yuva', 'hero_subtitle' => 'Alt yazı denemesi', 'about_text' => 'Hakkımızda metni',
            'theme' => 'mavi', 'sections' => ['hakkimizda' => '1', 'galeri' => '1'],
        ])->assertRedirect();
        $site->refresh();
        $this->assertSame('Sevgiyle Büyüyen Yuva', $site->hero_title);
        $this->assertSame('mavi', $site->theme);
        $this->assertFalse($site->sectionEnabled('yorumlar'));
        $this->assertTrue($site->sectionEnabled('galeri'));
        $this->assertSame(1, $site->revisions()->count());
        $this->assertArrayHasKey('hero_title', $site->revisions()->first()->before);

        // Başka kurumun fotoğrafı seçilemez.
        $baskaFoto = \App\Models\FacilityImage::create(['facility_id' => $this->elderlyFacility->id, 'path' => 'facilities/x/1.webp', 'sort_order' => 1]);
        $this->withSession(['facility_user_id' => $this->facilityUser->id])->put('/site/bakimeviara/kurum-panel/web-sitem', [
            'theme' => 'mavi', 'hero_image_id' => $baskaFoto->id,
        ])->assertSessionHasErrors('hero_image_id');
    }

    public function test_facility_website_contact_for_unclaimed_facility_goes_to_admin_leads(): void
    {
        $facility = $this->rehabFacility;
        $facility->update(['is_claimed' => false, 'is_broker_managed' => false]);
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $site->update(['status' => 'yayinda']);
        $this->post('/siteler/'.$site->slug.'/iletisim', ['full_name' => 'Zeynep Aile', 'phone' => '05550001122'])->assertRedirect();
        $this->assertTrue(\App\Models\FacilityInterestLead::where('facility_id', $facility->id)->where('full_name', 'Zeynep Aile')->exists());
        $this->assertFalse(\App\Models\OfferRequest::where('full_name', 'Zeynep Aile')->exists());
        // Honeypot dolu ise talep oluşmaz.
        $this->post('/siteler/'.$site->slug.'/iletisim', ['full_name' => 'Bot', 'phone' => '1', 'website' => 'spam'])->assertSessionHasErrors('website');
    }

    public function test_admin_publishes_facility_website_with_domain_contact_and_revert(): void
    {
        $facility = $this->facilityUser->facility;
        $facility->update(['is_claimed' => true]);
        $site = \App\Models\FacilityWebsite::forFacility($facility);

        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.facility-websites.edit', $facility))
            ->assertOk()->assertSee('Kurum Sitesi', false)->assertSee('Değişiklik geçmişi', false);
        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.facilities.edit', $facility))
            ->assertOk()->assertSee('Kurum sitesini düzenle', false);

        $this->withSession(['admin_id' => $this->admin->id])->put(route('admin.facility-websites.update', $facility), [
            'status' => 'yayinda', 'slug' => 'gunes-yuvasi', 'custom_domain' => '', 'theme' => 'yesil',
            'hero_title' => 'Güneş Yuvası', 'sections' => ['hakkimizda' => '1'],
        ])->assertRedirect();
        $site->refresh();
        $this->assertTrue($site->isLive());
        $this->assertNotNull($site->published_at);
        $this->flushSession();
        $this->get('/siteler/gunes-yuvasi')->assertOk()->assertSee('Güneş Yuvası', false)->assertDontSee('Önizleme — bu site', false);

        // İletişim formu: sahipli kurumda doğrudan talep olarak kurum paneline düşer.
        $this->post('/siteler/gunes-yuvasi/iletisim', ['full_name' => 'Ayşe Aile', 'phone' => '05551112233', 'message' => 'Bilgi'])
            ->assertRedirect();
        $this->assertTrue(\App\Models\OfferRequest::where('facility_id', $facility->id)->where('full_name', 'Ayşe Aile')->exists());

        // Platform alan adı kurum sitesine verilemez; geçerli alan adı kaydedilir ve eski adres yönlenir.
        $this->withSession(['admin_id' => $this->admin->id])->put(route('admin.facility-websites.update', $facility), [
            'status' => 'yayinda', 'slug' => 'gunes-yuvasi', 'custom_domain' => 'bakimevleri.com', 'theme' => 'yesil',
        ])->assertSessionHasErrors('custom_domain');
        $this->withSession(['admin_id' => $this->admin->id])->put(route('admin.facility-websites.update', $facility), [
            'status' => 'yayinda', 'slug' => 'gunes-yuvasi', 'custom_domain' => 'https://www.GunesYuvasi.com/', 'theme' => 'yesil', 'hero_title' => 'Güneş Yuvası',
        ])->assertRedirect();
        $this->assertSame('gunesyuvasi.com', $site->fresh()->custom_domain);
        $this->flushSession();
        $this->get('/siteler/gunes-yuvasi')->assertRedirect('https://gunesyuvasi.com');

        // Alan adından açılış ve oradaki iletişim formu.
        $this->get('http://gunesyuvasi.com/')->assertOk()->assertSee('Güneş Yuvası', false);
        $this->get('http://gunesyuvasi.com/kurumlar')->assertRedirect('/');
        $this->post('http://gunesyuvasi.com/iletisim', ['full_name' => 'Mehmet Alan', 'phone' => '05554445566'])->assertRedirect();
        $this->assertTrue(\App\Models\OfferRequest::where('facility_id', $facility->id)->where('full_name', 'Mehmet Alan')->exists());

        // Geri alma: başlık değişikliği önceki haline döner.
        $rev = $site->fresh()->revisions()->get()->first(fn ($r) => array_key_exists('hero_title', $r->before));
        // Önceki istekler alan adına gittiği için admin isteği platform adresine açıkça yapılır.
        $this->withSession(['admin_id' => $this->admin->id])->post('http://localhost'.route('admin.facility-websites.revert', [$facility, $rev], false))->assertRedirect();
        $this->assertNull($site->fresh()->hero_title);
    }

    public function test_admin_facility_websites_list_filters_and_preview(): void
    {
        $yayinda = $this->facilityUser->facility;
        \App\Models\FacilityWebsite::forFacility($yayinda)->update(['status' => 'yayinda']);
        $taslak = $this->rehabFacility;
        \App\Models\FacilityWebsite::forFacility($taslak);
        $hic = $this->elderlyFacility;
        \App\Models\FacilityWebsite::where('facility_id', $hic->id)->delete();
        $hic->update(['website_status' => 'yok']);
        $admin = ['admin_id' => $this->admin->id];

        $this->withSession($admin)->get(route('admin.facility-websites.index'))
            ->assertOk()->assertSee('Kurum Siteleri', false)->assertSee($yayinda->name, false)->assertSee($hic->name, false);
        $this->withSession($admin)->get(route('admin.facility-websites.index', ['durum' => 'yayinda']))
            ->assertOk()->assertSee($yayinda->name, false)->assertDontSee($taslak->name, false)->assertDontSee($hic->name, false);
        $this->withSession($admin)->get(route('admin.facility-websites.index', ['durum' => 'taslak']))
            ->assertOk()->assertSee($taslak->name, false)->assertDontSee($yayinda->name, false);
        $this->withSession($admin)->get(route('admin.facility-websites.index', ['durum' => 'hic', 'kendi_sitesi' => 'yok']))
            ->assertOk()->assertSee($hic->name, false)->assertDontSee($yayinda->name, false);

        // Önizle: site yoksa taslak açılır ve önizlemeye gider.
        $this->withSession($admin)->get(route('admin.facility-websites.preview', $hic))->assertRedirect();
        $site = \App\Models\FacilityWebsite::where('facility_id', $hic->id)->first();
        $this->assertNotNull($site);
        $this->assertSame('taslak', $site->status);

        // Admin dışı erişemez.
        $this->flushSession();
        $this->get(route('admin.facility-websites.index'))->assertRedirect();
    }

    // 23 Ekim 2026: doktor sitesi - yalnızca adminden düzenlenir, yorum gösterilmez.
    public function test_admin_builds_expert_website_with_photo_contact_domain_and_revert(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Http::fake();
        $expert = \App\Models\Expert::create([
            'name' => 'Ayşe Yılmaz', 'slug' => 'ayse-yilmaz', 'title' => 'Uzm. Dr.', 'branch' => 'Dahiliye', 'branch_label' => 'İç Hastalıkları',
            'city_id' => $this->city->id, 'district' => 'Nilüfer', 'phone' => '0532 111 22 33', 'is_published' => true,
            'description' => 'Hastalar çok memnun kaldı', 'reviews' => [['author' => 'Hasta', 'text' => 'Harika doktor yorumu']],
        ]);
        $admin = ['admin_id' => $this->admin->id];

        $this->withSession($admin)->get(route('admin.experts.edit', $expert))->assertOk()->assertSee('Doktor sitesini düzenle', false);
        $this->withSession($admin)->get(route('admin.experts.website.edit', $expert))->assertOk()->assertSee('Doktor Sitesi', false);
        $site = \App\Models\ExpertWebsite::where('expert_id', $expert->id)->firstOrFail();
        $this->assertSame('taslak', $site->status);

        // Taslak: herkese kapalı, admin önizler; yorum ve yorumdan türetilmiş açıklama görünmez.
        $this->flushSession();
        $this->get('/dr/'.$site->slug)->assertNotFound();
        $this->withSession($admin)->get('/dr/'.$site->slug)->assertOk()
            ->assertSee('Uzm. Dr. Ayşe Yılmaz', false)->assertSee('Önizleme — bu site henüz yayında değil', false)
            ->assertDontSee('Harika doktor yorumu', false)->assertDontSee('Hastalar çok memnun kaldı', false);
        $this->withSession($admin)->get(route('admin.experts.website.preview', $expert))->assertRedirect('/dr/'.$site->slug.'?onizleme=1');

        $icerik = [
            'theme' => 'mor', 'hero_title' => 'Dr. Ayşe Yılmaz Muayenehanesi', 'ilgi_alanlari' => "Diyabet takibi\nTansiyon, Tiroid",
            'calisma_saatleri' => 'Hafta içi 09:00-18:00', 'sections' => ['hakkimda' => '1', 'ilgi_alanlari' => '1', 'calisma_saatleri' => '1'],
        ];
        $this->withSession($admin)->put(route('admin.experts.website.update', $expert), $icerik + [
            'status' => 'yayinda', 'slug' => 'dr-ayse-yilmaz', 'custom_domain' => '',
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('dr.jpg', 400, 500),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $site->refresh();
        $this->assertTrue($site->isLive());
        $this->assertNotNull($site->published_at);
        $this->assertStringStartsWith('facilities/', (string) $site->photo_path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($site->photo_path);
        $this->assertSame(['Diyabet takibi', 'Tansiyon', 'Tiroid'], $site->ilgiAlanlariListesi());
        $this->assertFalse($site->sectionEnabled('konum'));

        $this->flushSession();
        $this->get('/dr/dr-ayse-yilmaz')->assertOk()->assertSee('Dr. Ayşe Yılmaz Muayenehanesi', false)
            ->assertSee('Tiroid', false)->assertSee('Hafta içi 09:00-18:00', false)->assertDontSee('Önizleme — bu site', false);

        // 28 Ekim 2026: TTB md. 13 - doktor sitesinde form yok, gönderim reddedilir; uyarı en başta.
        $this->get('/dr/dr-ayse-yilmaz')->assertSee('Sayfa içeriği sadece bilgilendirme amaçlıdır', false)->assertDontSee('name="full_name"', false);
        $this->post('/dr/dr-ayse-yilmaz/iletisim', ['full_name' => 'Ali Hasta', 'phone' => '05550009988', 'message' => 'Randevu'])->assertNotFound();
        $this->assertFalse(\App\Models\ContactMessage::where('name', 'Ali Hasta')->exists());

        // Alan adı: kurum sitesinde kullanılan alan adı doktora verilemez; geçerli alan adıyla açılır.
        $kurumSitesi = \App\Models\FacilityWebsite::forFacility($this->rehabFacility);
        $kurumSitesi->update(['custom_domain' => 'kurumalani.com']);
        $this->withSession($admin)->put(route('admin.experts.website.update', $expert), $icerik + [
            'status' => 'yayinda', 'slug' => 'dr-ayse-yilmaz', 'custom_domain' => 'kurumalani.com',
        ])->assertSessionHasErrors('custom_domain');
        $this->withSession($admin)->put(route('admin.experts.website.update', $expert), $icerik + [
            'status' => 'yayinda', 'slug' => 'dr-ayse-yilmaz', 'custom_domain' => 'https://www.DrAyse.com/',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('drayse.com', $site->fresh()->custom_domain);
        $this->flushSession();
        $this->get('/dr/dr-ayse-yilmaz')->assertRedirect('https://drayse.com');
        $this->get('http://drayse.com/')->assertOk()->assertSee('Dr. Ayşe Yılmaz Muayenehanesi', false);
        $this->get('http://drayse.com/uzmanlar')->assertRedirect('/');
        $this->post('http://drayse.com/iletisim', ['full_name' => 'Veli Alan', 'phone' => '05554443322'])->assertNotFound();
        $this->assertFalse(\App\Models\ContactMessage::where('name', 'Veli Alan')->exists());

        // Geri alma: başlık önceki haline döner.
        $rev = $site->fresh()->revisions()->get()->first(fn ($r) => array_key_exists('hero_title', $r->before));
        $this->withSession($admin)->post('http://localhost'.route('admin.experts.website.revert', [$expert, $rev], false))->assertRedirect();
        $this->assertNull($site->fresh()->hero_title);

        // Kurum sitesine doktorun alan adı verilemez.
        $this->withSession($admin)->put('http://localhost'.route('admin.facility-websites.update', $this->rehabFacility, false), [
            'status' => 'taslak', 'slug' => $kurumSitesi->slug, 'custom_domain' => 'drayse.com', 'theme' => 'yesil',
        ])->assertSessionHasErrors('custom_domain');
    }

    // 23 Ekim 2026: gerçek fotoğrafı olmayan kurumda örnek görseller "temsili" notuyla gösterilir; form bölüm durumunu yazar.
    public function test_facility_website_uses_demo_images_as_representative_and_form_explains_sections(): void
    {
        $facility = $this->rehabFacility;
        $facility->images()->delete();
        $facility->update(['services' => [], 'lat' => null, 'lng' => null, 'menu_image_path' => null]);
        \App\Models\FacilityImage::create(['facility_id' => $facility->id, 'path' => 'facilities/demo/6/10.webp', 'sort_order' => 0]);
        \App\Models\FacilityImage::create(['facility_id' => $facility->id, 'path' => 'facilities/demo/6/11.webp', 'sort_order' => 1]);
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $site->update(['status' => 'yayinda']);

        $this->get('/siteler/'.$site->slug)->assertOk()
            ->assertSee('facilities/demo/6/10.webp', false)
            ->assertSee('Temsili görseldir', false)
            ->assertSee('Görseller temsilidir', false);

        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.facility-websites.edit', $facility))->assertOk()
            ->assertSee('2 örnek görsel', false)
            ->assertSee('Profilde hizmet seçilmemiş, görünmez', false)
            ->assertSee('Harita konumu yok, görünmez', false)
            ->assertSee('Menü görseli yok, görünmez', false);

        // Gerçek fotoğraf eklenince yalnızca o gösterilir, temsili notu kalkar.
        $this->flushSession();
        \App\Models\FacilityImage::create(['facility_id' => $facility->id, 'path' => 'facilities/gercekfoto123.webp', 'sort_order' => 2]);
        $this->get('/siteler/'.$site->slug)->assertOk()
            ->assertSee('facilities/gercekfoto123.webp', false)
            ->assertDontSee('facilities/demo/6/10.webp', false)
            ->assertDontSee('Temsili görseldir', false);
    }

    // 23 Ekim 2026: site formları kurumun / doktorun WhatsApp cep hattına yönlendirir, talep yine kaydedilir.
    public function test_site_contact_forms_redirect_to_whatsapp_mobile_line(): void
    {
        $facility = $this->rehabFacility;
        $facility->update(['is_claimed' => false, 'is_broker_managed' => false, 'phone' => '0532 444 55 66']);
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $site->update(['status' => 'yayinda']);
        $this->get('/siteler/'.$site->slug)->assertOk()->assertSee('WhatsApp ile Gönder', false);
        $r = $this->post('/siteler/'.$site->slug.'/iletisim', ['full_name' => 'Deniz Aile', 'phone' => '05551234567', 'message' => 'Fiyat bilgisi']);
        $r->assertRedirect();
        $hedef = $r->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/905324445566?text=', $hedef);
        $this->assertStringContainsString('Deniz Aile', rawurldecode($hedef));
        $this->assertStringContainsString('Fiyat bilgisi', rawurldecode($hedef));
        $this->assertTrue(\App\Models\FacilityInterestLead::where('full_name', 'Deniz Aile')->exists());

        // Sabit hatlı kurumda eski davranış: teşekkür mesajı, WhatsApp yok.
        $facility->update(['phone' => '0224 444 55 66']);
        $this->get('/siteler/'.$site->slug)->assertOk()->assertDontSee('WhatsApp ile Gönder', false);
        $this->post('/siteler/'.$site->slug.'/iletisim', ['full_name' => 'Sabit Aile', 'phone' => '05551234568'])
            ->assertRedirect('/siteler/'.$site->slug.'#iletisim');

        // Doktor sitesi.
        $expert = \App\Models\Expert::create(['name' => 'Can Demir', 'slug' => 'can-demir', 'title' => 'Dr.', 'branch' => 'Dahiliye', 'branch_label' => 'Dahiliye',
            'city_id' => $this->city->id, 'phone' => '0533 222 33 44', 'is_published' => true]);
        $ds = \App\Models\ExpertWebsite::forExpert($expert);
        $ds->update(['status' => 'yayinda']);
        // 28 Ekim 2026: doktor sitesinde form kaldırıldı (TTB md. 13) - gönderim reddedilir.
        $this->post('/dr/'.$ds->slug.'/iletisim', ['full_name' => 'Hasta Yakını', 'phone' => '05559998877'])->assertNotFound();
        $this->assertFalse(\App\Models\ContactMessage::where('name', 'Hasta Yakını')->exists());
    }

    // 23 Ekim 2026: sahiplenilmemiş kurumda menü bölümü kapalı başlar (örnek menü olabilir).
    public function test_facility_website_menu_section_starts_off_for_unclaimed(): void
    {
        $facility = $this->rehabFacility;
        $facility->update(['is_claimed' => false, 'is_broker_managed' => false, 'menu_image_path' => 'facilities/menuornek12345.webp']);
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $site->update(['status' => 'yayinda']);
        $this->assertFalse($site->fresh()->sectionEnabled('menu'));
        $this->get('/siteler/'.$site->slug)->assertOk()->assertDontSee('menuornek12345', false);

        // Admin açıkça işaretlerse görünür.
        $site->update(['sections' => ['menu' => true]]);
        $this->get('/siteler/'.$site->slug)->assertOk()->assertSee('menuornek12345', false);

        // Sahipli kurumda varsayılan açık.
        $site->update(['sections' => null]);
        $facility->update(['is_claimed' => true]);
        $this->assertTrue($site->fresh()->sectionEnabled('menu'));
    }

    // 23 Ekim 2026: Profesyonel Site - admin paketi açar, içerik girer; çok sayfalı premium şablon, sayaçlar, rapor.
    public function test_professional_site_plan_pages_counters_and_panel(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Http::fake();
        $facility = $this->facilityUser->facility;
        $facility->update(['is_claimed' => true, 'phone' => '0532 777 88 99', 'services' => ['Hemşire desteği', 'Fizyoterapi']]);
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $admin = ['admin_id' => $this->admin->id];
        $temel = ['status' => 'yayinda', 'slug' => 'altin-yuva', 'custom_domain' => '', 'theme' => 'yesil', 'about_text' => 'Otuz yıldır aile sıcaklığında hizmet veriyoruz.',
            'sections' => ['hakkimizda' => '1', 'hizmetler' => '1', 'galeri' => '1', 'yorumlar' => '1', 'konum' => '1']];

        // Paket yokken: hazır şablon; iç sayfa ana sayfaya döner; admin profesyonel tasarımı önizleyebilir, ziyaretçi göremez.
        $this->withSession($admin)->put(route('admin.facility-websites.update', $facility), $temel + ['plan' => 'standart'])->assertRedirect()->assertSessionHasNoErrors();
        $this->flushSession();
        $this->get('/siteler/altin-yuva')->assertOk()->assertDontSee('id="cekmece"', false);
        $this->get('/siteler/altin-yuva/sss')->assertRedirect('/siteler/altin-yuva');
        $this->get('/siteler/altin-yuva?tasarim=pro')->assertOk()->assertDontSee('id="cekmece"', false);
        $this->withSession($admin)->get('/siteler/altin-yuva?onizleme=1&tasarim=pro')->assertOk()
            ->assertSee('id="cekmece"', false)->assertSee('Profesyonel Site tasarım önizlemesi', false);
        $this->flushSession();

        // Kurum paneli: paket yokken tanıtım kartı, profesyonel alanlar yok; gönderse de kabul edilmez.
        $panel = ['facility_user_id' => $this->facilityUser->id];
        $this->withSession($panel)->get('/site/bakimeviara/kurum-panel/web-sitem')->assertOk()
            ->assertSee('Kurumunuza yakışan premium bir site', false)->assertSee('14.900', false)->assertDontSee('name="pro_form"', false);
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem', ['theme' => 'yesil', 'pro_form' => '1', 'font_style' => 'modern',
            'faqs' => [['soru' => 'Gizli soru?', 'cevap' => 'Cevap']]])->assertRedirect();
        $this->assertNull($site->fresh()->faqs);
        $this->flushSession();

        // Admin profesyonel paketi açar ve içerik girer.
        $this->withSession($admin)->put(route('admin.facility-websites.update', $facility), $temel + [
            'plan' => 'profesyonel', 'pro_until' => now()->addYear()->toDateString(), 'pro_form' => '1',
            'brand_color' => '#7A1F3D', 'font_style' => 'zarif', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'logo' => \Illuminate\Http\UploadedFile::fake()->image('logo.png', 300, 120),
            'stats' => [['deger' => '30+', 'etiket' => 'Yıllık tecrübe'], ['deger' => '', 'etiket' => '']],
            'values_list' => [['baslik' => 'Aile sıcaklığı', 'metin' => 'Her sakinimizi ailemizden biri gibi görürüz.']],
            'team' => [['ad' => 'Zehra Kaya', 'unvan' => 'Sorumlu Hemşire', 'aciklama' => '', 'foto_dosya' => \Illuminate\Http\UploadedFile::fake()->image('z.jpg', 300, 400)], ['ad' => '', 'unvan' => 'boş satır']],
            'faqs' => [['soru' => 'Ziyaret saatleriniz nedir?', 'cevap' => 'Her gün 10:00-18:00 arası.']],
            'announcements' => [['baslik' => 'Bahar şenliği yapıldı', 'tarih' => '2026-04-20', 'metin' => 'Sakinlerimizle bahçede buluştuk.']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $site->refresh();
        $this->assertTrue($site->isPro());
        $this->assertSame('#7a1f3d', $site->brand_color);
        $this->assertCount(1, $site->team);
        $this->assertNotNull($site->team[0]['foto']);
        $this->assertStringStartsWith('facilities/', (string) $site->logo_path);
        $this->assertCount(1, $site->stats);

        // Geçersiz video adresi reddedilir.
        $this->withSession($admin)->put(route('admin.facility-websites.update', $facility), $temel + ['plan' => 'profesyonel', 'pro_form' => '1', 'font_style' => 'zarif', 'video_url' => 'https://ornek.com/video'])
            ->assertSessionHasErrors('video_url');
        $this->flushSession();

        // Ziyaretçi: ana sayfa ve iç sayfalar.
        $this->get('/siteler/altin-yuva')->assertOk()->assertSee('id="cekmece"', false)->assertSee('#7a1f3d', false)
            ->assertSee('30+', false)->assertSee('Aile sıcaklığı', false)->assertSee('Zehra Kaya', false)->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('Ziyaret saatleriniz nedir?', false)->assertSee('Bahar şenliği yapıldı', false)->assertSee('/siteler/altin-yuva/sss', false);
        $this->get('/siteler/altin-yuva/hakkimizda')->assertOk()->assertSee('Otuz yıldır aile sıcaklığında', false);
        $this->get('/siteler/altin-yuva/hizmetler')->assertOk()->assertSee('Fizyoterapi', false);
        $this->get('/siteler/altin-yuva/ekibimiz')->assertOk()->assertSee('Sorumlu Hemşire', false);
        $this->get('/siteler/altin-yuva/duyurular')->assertOk()->assertSee('Sakinlerimizle bahçede buluştuk.', false);
        $this->get('/siteler/altin-yuva/sss')->assertOk()->assertSee('Her gün 10:00-18:00 arası.', false)->assertSee('FAQPage', false);
        $this->get('/siteler/altin-yuva/iletisim')->assertOk()->assertSee('name="kaynak" value="iletisim"', false)->assertSee('WhatsApp ile Gönder', false);
        $this->get('/siteler/altin-yuva/olmayan')->assertNotFound();

        // Sayaçlar: ziyaret (3 iç sayfa + ana sayfa vb.), WhatsApp tıklaması, form.
        $this->post('/siteler/altin-yuva/olay', ['tur' => 'whatsapp'])->assertNoContent();
        $this->post('/siteler/altin-yuva/olay', ['tur' => 'arama'])->assertNoContent();
        $this->post('/siteler/altin-yuva/olay', ['tur' => 'kotu'])->assertNoContent();
        $r = $this->post('/siteler/altin-yuva/iletisim', ['full_name' => 'Pro Aile', 'phone' => '05551110000', 'kaynak' => 'iletisim']);
        $this->assertStringStartsWith('https://wa.me/905327778899', $r->headers->get('Location'));
        $rapor = $site->fresh()->statsReport();
        $this->assertGreaterThanOrEqual(7, $rapor['son30']['ziyaret']);
        $this->assertSame(1, $rapor['son30']['whatsapp']);
        $this->assertSame(1, $rapor['son30']['arama']);
        $this->assertSame(1, $rapor['son30']['form']);
        // Bot ve admin bakışları sayılmaz.
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get('/siteler/altin-yuva')->assertOk();
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->withSession($admin)->get('/siteler/altin-yuva')->assertOk();
        $this->assertSame($rapor['son30']['ziyaret'], $site->fresh()->statsReport()['son30']['ziyaret']);

        // Admin sayfası: rapor ve geçmiş; liste: paket filtresi ve fiyat.
        $this->withSession($admin)->get(route('admin.facility-websites.edit', $facility))->assertOk()->assertSee('Site raporu', false)->assertSee('Zehra Kaya', false);
        $this->withSession($admin)->get(route('admin.facility-websites.index', ['paket' => 'profesyonel']))->assertOk()->assertSee('★ Profesyonel', false)->assertSee($facility->name, false);
        $this->withSession($admin)->post(route('admin.facility-websites.price'), ['fiyat' => '12.500 ₺ / yıl'])->assertRedirect();
        $this->flushSession();

        // Kurum paneli: paket etkin -> profesyonel alanlar ve rapor; kurum SSS ekleyebilir.
        $this->withSession($panel)->get('/site/bakimeviara/kurum-panel/web-sitem')->assertOk()
            ->assertSee('Profesyonel Site etkin', false)->assertSee('name="pro_form"', false)->assertSee('Site raporu', false);
        $mevcutEkip = $site->fresh()->team;
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem', ['theme' => 'yesil', 'about_text' => 'Otuz yıldır aile sıcaklığında hizmet veriyoruz.', 'sections' => $temel['sections'], 'pro_form' => '1', 'font_style' => 'modern', 'brand_color' => '#7a1f3d',
            'team' => [['ad' => 'Zehra Kaya', 'unvan' => 'Başhemşire', 'foto' => $mevcutEkip[0]['foto']]],
            'faqs' => [['soru' => 'Ziyaret saatleriniz nedir?', 'cevap' => 'Her gün 10:00-18:00 arası.'], ['soru' => 'Deneme süresi var mı?', 'cevap' => 'Evet, bir hafta.']]])->assertRedirect()->assertSessionHasNoErrors();
        $site->refresh();
        $this->assertCount(2, $site->faqs);
        $this->assertSame('modern', $site->font_style);
        $this->assertSame($mevcutEkip[0]['foto'], $site->team[0]['foto']);
        // Başka bir dosya yolu ekip fotoğrafı olarak verilemez.
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem', ['theme' => 'yesil', 'about_text' => 'Otuz yıldır aile sıcaklığında hizmet veriyoruz.', 'sections' => $temel['sections'], 'pro_form' => '1', 'font_style' => 'modern',
            'team' => [['ad' => 'Zehra Kaya', 'foto' => 'facilities/baskasinin-fotografi.webp']]])->assertRedirect();
        $this->assertNull($site->fresh()->team[0]['foto']);
        $this->assertSame('12.500 ₺ / yıl', \App\Models\Setting::get('kurum_sitesi_pro_fiyat'));
        $this->flushSession();

        // Alan adında iç sayfalar ve sayaç.
        $site->update(['custom_domain' => 'altinyuva.com']);
        $this->get('/siteler/altin-yuva/ekibimiz')->assertRedirect('https://altinyuva.com/ekibimiz');
        $this->get('http://altinyuva.com/ekibimiz')->assertOk()->assertSee('Zehra Kaya', false)->assertSee('href="/hakkimizda"', false);
        $this->get('http://altinyuva.com/hakkimizda')->assertOk()->assertSee('Otuz yıldır aile sıcaklığında', false);
        $this->get('http://altinyuva.com/sss')->assertNotFound();
        $this->get('http://localhost/hakkimizda')->assertNotFound();
        $this->post('http://altinyuva.com/olay', ['tur' => 'whatsapp'])->assertNoContent();
        $this->assertSame(2, $site->fresh()->statsReport()['son30']['whatsapp']);

        // Paket süresi dolunca hazır şablona döner.
        $site->update(['pro_until' => now()->subDay()->toDateString(), 'custom_domain' => null]);
        $this->get('http://localhost/siteler/altin-yuva')->assertOk()->assertDontSee('id="cekmece"', false);
        $this->get('http://localhost/siteler/altin-yuva/sss')->assertRedirect('/siteler/altin-yuva');
    }

    // 23 Ekim 2026: tek tıkla Profesyonel Site; liste kart görünümünde, gelişmiş ayarlar kapalı.
    public function test_admin_one_click_professional_site_toggle(): void
    {
        $facility = $this->rehabFacility;
        \App\Models\FacilityWebsite::where('facility_id', $facility->id)->delete();
        $admin = ['admin_id' => $this->admin->id];

        $this->withSession($admin)->get(route('admin.facility-websites.index'))->assertOk()
            ->assertSee("★ Profesyonel'e geçir", false)->assertDontSee('<table', false);

        $this->withSession($admin)->post(route('admin.facility-websites.toggle-pro', $facility))->assertRedirect()->assertSessionHas('success');
        $site = \App\Models\FacilityWebsite::where('facility_id', $facility->id)->firstOrFail();
        $this->assertTrue($site->isPro());
        $this->assertTrue($site->isLive());
        $this->assertNotNull($site->published_at);
        $this->assertSame(now()->addYear()->toDateString(), $site->pro_until->toDateString());

        $this->withSession($admin)->get(route('admin.facility-websites.index', ['paket' => 'profesyonel']))->assertOk()
            ->assertSee('Profesyoneli kapat', false)->assertSee($facility->name, false);
        // Düzenleme sayfasında profesyonel alanlar kapalı bölmede.
        $this->withSession($admin)->get(route('admin.facility-websites.edit', $facility))->assertOk()
            ->assertSee('Gelişmiş ayarları göster', false)->assertDontSee('<details open', false);

        // Site düğmeyle yayına alınmıştı: kapatınca taslağa döner.
        $this->withSession($admin)->post(route('admin.facility-websites.toggle-pro', $facility))->assertRedirect();
        $site->refresh();
        $this->assertFalse($site->isPro());
        $this->assertFalse($site->isLive());

        // Zaten yayındaki site: kapatınca yayında kalır.
        $site->update(['status' => 'yayinda']);
        $this->withSession($admin)->post(route('admin.facility-websites.toggle-pro', $facility))->assertRedirect();
        $this->withSession($admin)->post(route('admin.facility-websites.toggle-pro', $facility))->assertRedirect();
        $site->refresh();
        $this->assertFalse($site->isPro());
        $this->assertTrue($site->isLive());
    }

    // 23 Ekim 2026: kurum siteleri özeti (ana sayfa), Kurumlar listesinde site rozeti, bitiş tarihi filtreleri.
    public function test_facility_website_summary_badges_and_expiry_filters(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $pro = \App\Models\FacilityWebsite::forFacility($this->rehabFacility);
        $pro->update(['status' => 'yayinda', 'plan' => 'profesyonel', 'pro_until' => now()->addDays(10)->toDateString()]);
        $dolmus = \App\Models\FacilityWebsite::forFacility($this->elderlyFacility);
        $dolmus->update(['status' => 'yayinda', 'plan' => 'profesyonel', 'pro_until' => now()->subDays(3)->toDateString()]);
        $std = \App\Models\FacilityWebsite::forFacility($this->facilityUser->facility);
        $std->update(['status' => 'yayinda', 'plan' => 'standart']);
        \Illuminate\Support\Facades\DB::table('facility_website_stats')->insert(['facility_website_id' => $pro->id, 'gun' => now()->toDateString(), 'ziyaret' => 42, 'whatsapp' => 5, 'arama' => 2, 'form' => 1]);

        $oz = \App\Models\FacilityWebsite::summary();
        $this->assertSame(1, $oz['pro_aktif']);
        $this->assertSame(2, $oz['standart_yayinda']);
        $this->assertSame(1, $oz['pro_bitiyor']);
        $this->assertSame(1, $oz['pro_dolmus']);
        $this->assertSame(42, $oz['son30']['ziyaret']);

        $this->withSession($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('🌐 Kurum Siteleri', false)->assertSee('🩺 Doktor Siteleri', false)->assertSee('★ Profesyonel (aktif)', false)->assertSee('30 gün içinde bitiyor', false)
            ->assertSee($this->rehabFacility->name, false);

        $this->withSession($admin)->get(route('admin.facilities.index'))->assertOk()
            ->assertSee('Bizim site: ★ Profesyonel', false)->assertSee('Bizim site: Standart (yayında)', false);

        $kart = fn ($f) => 'overflow-wrap:anywhere;">'.e($f->name).'</div>';
        $liste = fn (array $p) => $this->withSession($admin)->get(route('admin.facility-websites.index', $p))->assertOk();
        $liste(['paket' => 'bitiyor'])->assertSee($kart($this->rehabFacility), false)->assertDontSee($kart($this->elderlyFacility), false);
        $liste(['paket' => 'dolmus'])->assertSee($kart($this->elderlyFacility), false)->assertDontSee($kart($this->rehabFacility), false);
        $liste(['paket' => 'standart'])->assertSee($kart($this->elderlyFacility), false)->assertDontSee($kart($this->rehabFacility), false);
        $liste(['bitis_bas' => now()->toDateString(), 'bitis_son' => now()->addDays(20)->toDateString()])
            ->assertSee($kart($this->rehabFacility), false)->assertDontSee($kart($this->elderlyFacility), false)->assertSee('👀 42 ziyaret', false);
    }

    // 25 Ekim 2026: Doktor Siteleri listesi, tek tıkla standart/profesyonel, iki önizleme, doktor profesyonel şablonu.
    public function test_expert_sites_list_toggles_previews_and_pro_template(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $expert = \App\Models\Expert::create([
            'name' => 'Selin Arı', 'slug' => 'selin-ari', 'title' => 'Uzm. Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Sağlığı',
            'city_id' => $this->city->id, 'district' => 'Nilüfer', 'phone' => '0533 444 55 66', 'is_published' => true,
            'reviews' => [['author' => 'Hasta', 'text' => 'Gizli yorum metni']],
        ]);

        $this->withSession($admin)->get(route('admin.expert-websites.index'))->assertOk()
            ->assertSee('Doktor Siteleri', false)->assertSee('Bizim site: açılmamış', false)->assertSee('Standart siteyi aç', false)
            ->assertSee("★ Profesyonel'e geçir", false)->assertSee('Profesyonel önizle', false)->assertDontSee('<table', false);

        // Standart siteyi aç -> yayında, standart.
        $this->withSession($admin)->post(route('admin.expert-websites.toggle-standard', $expert))->assertRedirect()->assertSessionHas('success');
        $site = \App\Models\ExpertWebsite::where('expert_id', $expert->id)->firstOrFail();
        $this->assertTrue($site->isLive());
        $this->assertFalse($site->isPro());
        $this->flushSession();
        $this->get('/dr/'.$site->slug)->assertOk()->assertDontSee('id="cekmece"', false)->assertDontSee('Gizli yorum metni', false);

        // Önizlemeler: profesyonel tasarım admin'e açık, ziyaretçiye kapalı.
        $this->get('/dr/'.$site->slug.'?onizleme=1&tasarim=pro')->assertOk()->assertDontSee('id="cekmece"', false);
        $this->withSession($admin)->get(route('admin.experts.website.preview', ['expert' => $expert, 'tasarim' => 'pro']))
            ->assertRedirect('/dr/'.$site->slug.'?onizleme=1&tasarim=pro');
        $this->withSession($admin)->get('/dr/'.$site->slug.'?onizleme=1&tasarim=pro')->assertOk()
            ->assertSee('id="cekmece"', false)->assertSee('Profesyonel Site tasarım önizlemesi', false)->assertDontSee('Gizli yorum metni', false);

        // Profesyonel'e geçir + içerik.
        $this->withSession($admin)->post(route('admin.expert-websites.toggle-pro', $expert))->assertRedirect();
        $this->assertTrue($site->fresh()->isPro());
        $this->withSession($admin)->put(route('admin.experts.website.update', $expert), [
            'status' => 'yayinda', 'slug' => $site->slug, 'custom_domain' => '', 'theme' => 'mavi', 'plan' => 'profesyonel', 'pro_until' => now()->addYear()->toDateString(),
            'ilgi_alanlari' => "Astım\nAlerji", 'calisma_saatleri' => 'Hafta içi 09-18', 'sections' => ['hakkimda' => '1', 'ilgi_alanlari' => '1', 'calisma_saatleri' => '1'],
            'pro_form' => '1', 'brand_color' => '#123456', 'font_style' => 'modern', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
            'stats' => [['deger' => '15+', 'etiket' => 'Yıllık tecrübe']], 'faqs' => [['soru' => 'Randevu nasıl alınır?', 'cevap' => 'Telefonla.']],
            'announcements' => [['baslik' => 'Bayram çalışma saatleri', 'tarih' => '2026-10-01', 'metin' => 'Açığız.']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $site->refresh();
        $this->assertSame('#123456', $site->brand_color);
        $this->assertCount(1, $site->faqs);
        $this->flushSession();
        $this->get('/dr/'.$site->slug)->assertOk()->assertSee('id="cekmece"', false)->assertSee('#123456', false)
            ->assertSee('15+', false)->assertSee('Randevu nasıl alınır?', false)->assertSee('Bayram çalışma saatleri', false)
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)->assertSee('Astım', false)->assertDontSee('Gizli yorum metni', false);
        // Admin profesyonel sitenin standart halini de görebilir.
        $this->withSession($admin)->get('/dr/'.$site->slug.'?onizleme=1&tasarim=standart')->assertOk()->assertDontSee('id="cekmece"', false);
        $this->withSession($admin)->get(route('admin.expert-websites.index', ['paket' => 'profesyonel']))->assertOk()->assertSee('Profesyoneli kapat', false);

        // Profesyoneli kapat: site zaten yayındaydı -> standart yayında kalır.
        $this->withSession($admin)->post(route('admin.expert-websites.toggle-pro', $expert))->assertRedirect();
        $site->refresh();
        $this->assertFalse($site->isPro());
        $this->assertTrue($site->isLive());
        // Yayından kaldır.
        $this->withSession($admin)->post(route('admin.expert-websites.toggle-standard', $expert))->assertRedirect();
        $this->assertFalse($site->fresh()->isLive());
    }

    // 25 Ekim 2026: Kurum Siteleri listesinde "Standart siteyi aç" düğmesi ve iki önizleme.
    public function test_facility_sites_standard_toggle_and_two_previews(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $f = $this->rehabFacility;
        \App\Models\FacilityWebsite::where('facility_id', $f->id)->delete();
        $this->withSession($admin)->get(route('admin.facility-websites.index'))->assertOk()
            ->assertSee('Standart siteyi aç', false)->assertSee('Standart önizle', false)->assertSee('Profesyonel önizle', false);
        $this->withSession($admin)->post(route('admin.facility-websites.toggle-standard', $f))->assertRedirect();
        $site = \App\Models\FacilityWebsite::where('facility_id', $f->id)->firstOrFail();
        $this->assertTrue($site->isLive());
        $this->assertFalse($site->isPro());
        $this->withSession($admin)->get(route('admin.facility-websites.preview', ['facility' => $f, 'tasarim' => 'pro']))->assertRedirect('/siteler/'.$site->slug.'?onizleme=1&tasarim=pro');
        $site->update(['plan' => 'profesyonel', 'pro_until' => now()->addYear()]);
        $this->withSession($admin)->get('/siteler/'.$site->slug.'?onizleme=1&tasarim=standart')->assertOk()->assertDontSee('id="cekmece"', false);
        $this->withSession($admin)->get('/siteler/'.$site->slug.'?onizleme=1')->assertOk()->assertSee('id="cekmece"', false);
        $site->update(['plan' => 'standart', 'pro_until' => null]);
        $this->withSession($admin)->post(route('admin.facility-websites.toggle-standard', $f))->assertRedirect();
        $this->assertFalse($site->fresh()->isLive());
    }

    // 25 Ekim 2026: doktor sitesi sayacı ve Doktorlar sayfası kart sayacı (yalnızca admin'de görünür).
    public function test_expert_site_and_card_counters_show_in_admin(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $expert = \App\Models\Expert::create(['name' => 'Kerem Uz', 'slug' => 'kerem-uz', 'title' => 'Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru',
            'city_id' => $this->city->id, 'phone' => '0533 111 22 33', 'is_published' => true]);
        $site = \App\Models\ExpertWebsite::forExpert($expert);
        $site->update(['status' => 'yayinda']);

        // Site: ziyaret (ziyaretçi sayılır, admin ve bot sayılmaz), tıklama, form.
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get('/dr/'.$site->slug)->assertOk()->assertSee(json_encode('/dr/'.$site->slug.'/olay'), false);
        $this->withHeaders(['User-Agent' => 'Googlebot'])->get('/dr/'.$site->slug)->assertOk();
        $this->withSession($admin)->get('/dr/'.$site->slug)->assertOk();
        $this->flushSession();
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->post('/dr/'.$site->slug.'/olay', ['tur' => 'whatsapp'])->assertNoContent();
        $this->post('/dr/'.$site->slug.'/olay', ['tur' => 'arama'])->assertNoContent();
        // 28 Ekim 2026: doktor sitesinde form kaldırıldı (TTB md. 13), form sayacı 0 kalır.
        $this->post('/dr/'.$site->slug.'/iletisim', ['full_name' => 'Sayaç Aile', 'phone' => '05550001111'])->assertNotFound();
        $r = $site->fresh()->statsReport()['son30'];
        $this->assertSame(['ziyaret' => 1, 'whatsapp' => 1, 'arama' => 1, 'form' => 0], $r);
        $this->assertSame(1, \App\Models\ExpertWebsite::summary()['son30']['ziyaret']);

        // Kart: listelenme (arama sonucu), açılma, telefon tıklaması.
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get('/site/bakimevleri/uzmanlar?search=Kerem')->assertOk();
        $this->post('/site/bakimevleri/uzmanlar/olay', ['slug' => 'kerem-uz', 'tur' => 'acilma'])->assertNoContent();
        $this->post('/site/bakimevleri/uzmanlar/olay', ['slug' => 'kerem-uz', 'tur' => 'arama'])->assertNoContent();
        $this->post('/site/bakimevleri/uzmanlar/olay', ['slug' => 'kerem-uz', 'tur' => 'kotu'])->assertNoContent();
        $ks = \App\Models\Expert::cardStats30([$expert->id])[$expert->id];
        $this->assertSame([1, 1, 1], [(int) $ks->listelenme, (int) $ks->acilma, (int) $ks->arama]);

        // Admin ekranları.
        $this->withSession($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Son 30 gün (tüm doktor siteleri', false)->assertSee('Kerem Uz', false);
        $this->withSession($admin)->get(route('admin.experts.index'))->assertOk()->assertSee('1 listelenme · 👁 1 açılma · 📞 1 arama', false);
        $this->withSession($admin)->get(route('admin.expert-websites.index'))->assertOk()->assertSee('Doktorlar sayfası kartı (30 gün)', false)->assertSee('👀 1 ziyaret', false);
        $this->withSession($admin)->get(route('admin.experts.website.edit', $expert))->assertOk()->assertSee('Site raporu', false);
    }

    // 25 Ekim 2026: pazarlamacı CRM'inde doktorlar - aynı sorular, yalnızca paket seçenekleri farklı.
    public function test_marketer_crm_doctors_tab_notes_and_admin_conversations(): void
    {
        $marketer = \App\Models\Marketer::create(['name' => 'Pazarlamaci D', 'phone' => '05559998866', 'password' => Hash::make('x'), 'is_active' => true]);
        $expert = \App\Models\Expert::create(['name' => 'Murat Can', 'slug' => 'murat-can', 'title' => 'Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru',
            'city_id' => $this->city->id, 'phone' => '0532 000 11 22', 'is_published' => true]);
        $m = ['marketer_id' => $marketer->id];

        $this->withSession($m)->get('/pazarlamaci/crm')->assertOk()->assertSee('🩺 Doktorlar', false);
        $this->withSession($m)->get('/pazarlamaci/crm/doktorlar')->assertOk()
            ->assertSee('Murat Can', false)->assertSee('İlgilendiği paket', false)->assertSee('İyilik Hareketi Destekçisi (1.200 ₺/yıl)', false)
            ->assertSee('Broşür dağıtımı', false)->assertSee('Ne zaman aranacak', false)->assertSee('Yetkiliyle Görüştü', false);

        $this->withSession($m)->post(route('marketer.crm.doctors.store-note', $expert), [
            'status' => 'price_requested', 'package_interest' => 'profesyonel_site', 'contact_name' => 'Sekreter Ayşe', 'contact_role' => 'calisan',
            'website_status' => 'yok', 'site_offer_interest' => 'ilgilendi', 'note' => 'Fiyat istedi', 'callback_at' => now()->addDay()->format('Y-m-d H:i'),
        ])->assertRedirect()->assertSessionHas('success');
        $expert->refresh();
        $this->assertSame('price_requested', $expert->marketing_status);
        $this->assertNotNull($expert->marketing_callback_at);
        $this->assertSame('yok', $expert->website_status);
        $this->assertSame('profesyonel_site', $expert->marketingNotes()->first()->package_interest);
        $this->withSession($m)->get('/pazarlamaci/crm/doktorlar?group=price_requested')->assertOk()->assertSee('Murat Can', false)->assertSee('Profesyonel Site', false);
        $this->withSession($m)->post(route('marketer.crm.doctors.store-note', $expert), ['status' => 'called', 'package_interest' => 'yanlis'])->assertSessionHasErrors('package_interest');
        $this->withSession($m)->post(route('marketer.crm.doctors.notify-admin', $expert))->assertRedirect();
        $this->flushSession();

        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.marketers.conversations', ['tur' => 'doktor']))->assertOk()
            ->assertSee('Murat Can', false)->assertSee('İlgilendiği paket: Profesyonel Site', false);
        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.marketers.conversations'))->assertOk()->assertSee('Doktor görüşmeleri', false);
    }

    public function test_launch_notice_shows_by_default_and_admin_can_change_or_hide_it(): void
    {
        \App\Models\Setting::set('membership_live', '1');
        $this->get('/site/bakimevleri/iyilik-hareketi')->assertOk()
            ->assertSee('İlk yılımıza özel lansman fiyatları uygulanmaktadır.', false)
            ->assertSee('yapılan anket çalışmalarında ve platforma gelen', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.membership.impact'), ['launch_notice' => 'Lansman dönemine özel fiyatlar'])->assertRedirect();
        $this->flushSession();
        $this->get('/site/bakimevleri/iyilik-hareketi')->assertSee('Lansman dönemine özel fiyatlar', false)->assertDontSee('İlk yılımıza özel', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.membership.impact'), ['launch_notice' => ''])->assertRedirect();
        $this->flushSession();
        $this->get('/site/bakimevleri/iyilik-hareketi')->assertDontSee('Lansman dönemine özel fiyatlar', false)->assertDontSee('İlk yılımıza özel', false);
    }

    public function test_list_price_shows_struck_through_only_when_set(): void
    {
        $package = $this->membershipPackage('Farkındalık Destekçisi');
        $token = $this->rehabFacility->ensureOfferToken();
        $url = membership_signed_preview_url('membership.offer', ['token' => $token]);

        $this->get($url)->assertOk()->assertDontSee('Lansman fiyatı', false);

        $this->withSession(['admin_id' => $this->admin->id])
            ->put(route('admin.packages.update', $package), [
                'kind' => 'membership', 'name' => $package->name, 'price' => 1000, 'list_price' => 2500, 'months' => 1,
                'badge_label' => $package->badge_label, 'badge_emoji' => $package->badge_emoji, 'is_active' => 1,
            ])->assertRedirect();
        $this->assertSame(2500.0, $package->fresh()->list_price);

        $this->flushSession();
        $this->get($url)->assertOk()->assertSee('2.500₺', false)->assertSee('Lansman fiyatı', false)->assertSee('1.000₺', false);
    }

    public function test_admin_can_hide_and_show_a_category_on_the_site(): void
    {
        $facility = $this->rehabFacilityClaimed;
        $this->get('/site/bakimevleri/kurumlar/'.$facility->slug)->assertOk();

        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.categories.visibility', $this->rehabCategory))->assertRedirect();
        $this->assertContains($this->rehabCategory->id, hidden_category_ids());

        $this->flushSession();
        $this->get('/site/bakimevleri/kurumlar/'.$facility->slug)->assertNotFound();
        $this->assertFalse(\App\Models\Facility::published()->whereKey($facility->id)->exists());
        $this->assertFalse(\App\Models\FacilityCategory::cachedPublic()->contains('id', $this->rehabCategory->id));
        // Admin'de kurum görünmeye devam eder.
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kategoriler')->assertOk()->assertSee('Sitede gizli', false);
        $this->assertTrue(\App\Models\Facility::whereKey($facility->id)->exists());

        $this->withSession(['admin_id' => $this->admin->id])
            ->post(route('admin.categories.visibility', $this->rehabCategory))->assertRedirect();
        $this->flushSession();
        $this->get('/site/bakimevleri/kurumlar/'.$facility->slug)->assertOk();
    }

    public function test_marketer_records_website_survey_and_admin_sees_summary(): void
    {
        $marketer = \App\Models\Marketer::create(['name' => 'Pazarlamaci', 'phone' => '05559998855', 'password' => Hash::make('x'), 'is_active' => true]);
        $facility = $this->rehabFacility;
        $facility->update(['phone' => '05321112255', 'phone_type' => 'mobile']);

        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm')->assertOk()->assertSee('Kurumun web sitesi var mı?', false);
        $this->withSession(['marketer_id' => $marketer->id])
            ->post(route('marketer.crm.store-note', $facility), ['status' => 'called', 'website_status' => 'yok', 'site_offer_interest' => 'ilgilendi'])
            ->assertRedirect();
        $this->withSession(['marketer_id' => $marketer->id])
            ->post(route('marketer.crm.store-note', $facility), ['status' => 'called', 'website_status' => 'belki'])
            ->assertSessionHasErrors('website_status');

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/pazarlamaci-gorusmeleri')
            ->assertOk()->assertSee('Kurum sitesi araştırması', false)->assertSee('Sitesi yok: <strong>1</strong>', false)
            ->assertSee('Site teklifiyle ilgilenen: <strong>1</strong>', false);
    }

    public function test_website_status_badge_and_filter_in_crm_and_admin(): void
    {
        $marketer = \App\Models\Marketer::create(['name' => 'Pazarlamaci', 'phone' => '05559998866', 'password' => Hash::make('x'), 'is_active' => true]);
        $siteYok = $this->rehabFacility;
        $siteYok->update(['phone' => '05321112266', 'phone_type' => 'mobile', 'website_status' => 'yok', 'website_source' => 'google', 'website_checked_at' => now()]);
        $siteVar = Facility::create([
            'name' => 'Siteli Test Kurumu', 'slug' => 'siteli-test-kurumu', 'city_id' => $siteYok->city_id,
            'facility_category_id' => $siteYok->facility_category_id, 'phone' => '05321112277', 'phone_type' => 'mobile',
            'is_published' => true, 'website_status' => 'var', 'website_url' => 'https://ornek-kurum.com', 'website_source' => 'google',
        ]);

        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm?group=all&site=eksik')
            ->assertOk()->assertSee($siteYok->name)->assertDontSee('Siteli Test Kurumu')->assertSee('İnternet sitesi yok');
        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm?group=all&site=var')
            ->assertOk()->assertSee('Siteli Test Kurumu')->assertSee('https://ornek-kurum.com', false);

        // Pazarlamacının görüşmede işaretlediği durum kurumun site durumunu günceller.
        $this->withSession(['marketer_id' => $marketer->id])
            ->post(route('marketer.crm.store-note', $siteYok), ['status' => 'called', 'website_status' => 'sosyal'])
            ->assertRedirect();
        $siteYok->refresh();
        $this->assertSame('sosyal', $siteYok->website_status);
        $this->assertSame('pazarlamaci', $siteYok->website_source);

        $this->flushSession();
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurumlar?site=eksik')
            ->assertOk()->assertSee($siteYok->name)->assertDontSee('Siteli Test Kurumu')->assertSee('Sadece Instagram / Facebook');
    }

    public function test_location_fill_skips_addressless_and_far_away_google_points(): void
    {
        config(['platform.ops_secret' => 'dogru-sifre']);
        $this->city->update(['name' => 'Bursa']);
        $mk = fn (string $name, array $payload) => Facility::create([
            'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'city_id' => $this->city->id,
            'facility_category_id' => $this->rehabCategory->id, 'is_published' => true,
            'source_payload' => $payload,
        ]);
        $iyi = $mk('Konum Iyi', ['address' => 'Nilüfer/Bursa', 'maps_url' => 'https://www.google.com/maps/place/x/data=!3d40.2100!4d28.9500']);
        $adressiz = $mk('Konum Adressiz', ['address' => '', 'maps_url' => 'https://www.google.com/maps/place/y/data=!3d41.0053!4d29.0121']);
        $uzak = $mk('Konum Uzak', ['address' => 'Bergama/İzmir', 'maps_url' => 'https://www.google.com/maps/place/z/data=!3d39.1200!4d27.1800']);

        $this->postJson('/_ops/facility-fill-location-from-source-payload', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk()->assertSee("Google'da adres yok (atlandi): 1", false)->assertSee('ilinden cok uzak (atlandi): 1', false);

        $this->assertEquals(40.21, round((float) $iyi->fresh()->lat, 2));
        $this->assertNull($adressiz->fresh()->lat);
        $this->assertNull($uzak->fresh()->lat);

        // Rapor: elle uzak bir konum yazılmış kurum (a) grubunda çıkar, apply=1 ile boşaltılır.
        $uzak->update(['lat' => 39.12, 'lng' => 27.18]);
        $this->postJson('/_ops/facility-geo-wrong-audit', [], ['Authorization' => 'Bearer dogru-sifre'])
            ->assertOk()->assertSee('ONIZLEME', false)->assertSee('#'.$uzak->id, false);
        $this->postJson('/_ops/facility-geo-wrong-audit?apply=1', [], ['Authorization' => 'Bearer dogru-sifre'])->assertOk();
        $this->assertNull($uzak->fresh()->lat);
        $this->assertEquals(40.21, round((float) $iyi->fresh()->lat, 2));
    }

    public function test_facility_card_thumbnail_is_generated_once_and_reused(): void
    {
        $ad = 'facilities/thumbtest'.uniqid().'.webp';
        $kaynak = storage_path('app/public/'.$ad);
        @mkdir(dirname($kaynak), 0755, true);
        $img = imagecreatetruecolor(1000, 900);
        imagewebp($img, $kaynak, 80);
        imagedestroy($img);
        $kucuk = storage_path('app/public/'.facility_thumb_path($ad));
        try {
            $this->assertStringContainsString('/kucuk-resim/360/'.$ad, facility_thumb($ad));
            $this->get('/kucuk-resim/360/'.$ad)->assertStatus(301);
            $this->assertFileExists($kucuk);
            $this->assertSame(360, getimagesize($kucuk)[0]);
            $this->assertStringContainsString('storage/facilities/k360/', facility_thumb($ad));
            $this->get('/kucuk-resim/999/'.$ad)->assertNotFound();
            $this->get('/kucuk-resim/360/facilities/../.env')->assertNotFound();
        } finally {
            @unlink($kaynak);
            @unlink($kucuk);
        }
    }

    // 25 Ekim 2026: Site Satışları - kurum + doktor satış kaydı, siteye uygulama, filtre, silme.
    public function test_admin_site_sales_track_facility_and_doctor_sales(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $marketer = \App\Models\Marketer::create(['name' => 'Satici Ayse', 'phone' => '05559998855', 'password' => Hash::make('x'), 'is_active' => true]);
        $expert = \App\Models\Expert::create([
            'name' => 'Can Er', 'slug' => 'can-er', 'title' => 'Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk',
            'city_id' => $this->city->id, 'district' => 'Nilüfer', 'phone' => '0533 444 55 77', 'is_published' => true,
        ]);

        $this->withSession($admin)->get(route('admin.site-sales.index'))->assertOk()->assertSee('Henüz satış kaydı yok', false);
        $this->withSession($admin)->get(route('admin.site-sales.create', ['tur' => 'doktor', 'id' => $expert->id, 'plan' => 'profesyonel']))
            ->assertOk()->assertSee('Dr. Can Er', false);
        $this->withSession($admin)->get(route('admin.facility-websites.index'))->assertOk()->assertSee('💰 Satış', false);

        // Olmayan kurum -> hata.
        $this->withSession($admin)->post(route('admin.site-sales.store'), [
            'owner_type' => 'kurum', 'owner_id' => 999999, 'plan' => 'standart', 'baslangic' => now()->toDateString(), 'ucret' => 100, 'odeme' => 'odendi',
        ])->assertSessionHasErrors('owner_id');

        // Doktor profesyonel satış, siteye uygulanır.
        $bitis = now()->addDays(20)->toDateString();
        $this->withSession($admin)->post(route('admin.site-sales.store'), [
            'owner_type' => 'doktor', 'owner_id' => $expert->id, 'plan' => 'profesyonel', 'baslangic' => now()->subDays(345)->toDateString(),
            'bitis' => $bitis, 'ucret' => 4500, 'odeme' => 'kismi', 'marketer_id' => $marketer->id, 'notlar' => 'Havale ile yarisi alindi', 'siteye_uygula' => 1,
        ])->assertRedirect(route('admin.site-sales.index'));
        $site = \App\Models\ExpertWebsite::where('expert_id', $expert->id)->firstOrFail();
        $this->assertSame('yayinda', $site->status);
        $this->assertSame('profesyonel', $site->plan);
        $this->assertSame($bitis, $site->pro_until->toDateString());

        // Kurum standart satış, siteye uygulanmaz.
        $this->withSession($admin)->post(route('admin.site-sales.store'), [
            'owner_type' => 'kurum', 'owner_id' => $this->rehabFacility->id, 'plan' => 'standart', 'baslangic' => now()->toDateString(),
            'bitis' => now()->addYear()->toDateString(), 'ucret' => 1500, 'odeme' => 'odendi',
        ])->assertRedirect();
        $this->assertNull(\App\Models\FacilityWebsite::where('facility_id', $this->rehabFacility->id)->value('status'));

        $this->withSession($admin)->get(route('admin.site-sales.index'))->assertOk()
            ->assertSee('Dr. Can Er', false)->assertSee(e($this->rehabFacility->name), false)->assertSee('Satici Ayse', false)
            ->assertSee('Havale ile yarisi alindi', false)->assertSee('6.000 ₺', false)->assertSee('1 / 1', false);
        $this->withSession($admin)->get(route('admin.site-sales.index', ['durum' => 'bitiyor']))->assertOk()
            ->assertSee('Dr. Can Er', false)->assertDontSee('🏠 '.e($this->rehabFacility->name), false);
        $this->withSession($admin)->get(route('admin.site-sales.index', ['tur' => 'kurum']))->assertOk()->assertDontSee('🩺 Dr. Can Er', false);

        $satis = \App\Models\SiteSale::where('owner_type', 'doktor')->firstOrFail();
        $this->withSession($admin)->get(route('admin.site-sales.edit', $satis))->assertOk()->assertSee('Satışı Düzenle', false);
        $this->withSession($admin)->put(route('admin.site-sales.update', $satis), [
            'owner_type' => 'doktor', 'owner_id' => $expert->id, 'plan' => 'profesyonel', 'baslangic' => $satis->baslangic->toDateString(),
            'bitis' => $bitis, 'ucret' => 4500, 'odeme' => 'odendi',
        ])->assertRedirect();
        $this->assertSame('odendi', $satis->fresh()->odeme);

        $this->withSession($admin)->delete(route('admin.site-sales.destroy', $satis))->assertRedirect();
        $this->assertSame(1, \App\Models\SiteSale::count());
        $this->assertSame('yayinda', $site->fresh()->status);
    }

    // 25 Ekim 2026: doktorlar sayfası reklam yasağı bilgilendirmesiyle başlar.
    public function test_experts_page_starts_with_no_advertising_notice(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get('/site/bakimevleri/uzmanlar')->assertOk()
            ->assertSee('ℹ️ Bilgilendirme', false)
            ->assertSee('Bu bölümde hiçbir hekimin ya da fizyoterapistin reklamı yapılmamaktadır', false)   // 15 Kasım: metin fizyoterapistleri de anıyor
            ->assertSeeInOrder(['Özel Doktorlar ve Bireysel Fizyoterapistler', 'ℹ️ Bilgilendirme'], false)   // 15 Kasım: başlık fizyoterapistleri de kapsıyor
            ->assertDontSee('💛 Teşekkür', false);

        \App\Models\Expert::create([
            'name' => 'Deniz Kaya', 'slug' => 'deniz-kaya', 'title' => 'Uzm. Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk',
            'city_id' => $this->city->id, 'phone' => '0533 111 22 99', 'is_published' => true, 'supporter_until' => now()->addMonths(3),
        ]);
        \App\Models\Expert::create([
            'name' => 'Eski Destekci', 'slug' => 'eski-destekci', 'title' => 'Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk',
            'city_id' => $this->city->id, 'phone' => '0533 111 22 98', 'is_published' => true, 'supporter_until' => now()->subDay(),
        ]);
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get('/site/bakimevleri/uzmanlar')->assertOk()
            ->assertSeeInOrder(['Sayfa içeriği sadece bilgilendirme amaçlıdır, reklam ve yönlendirme kesinlikle yasaktır.', 'Özel Doktorlar ve Bireysel Fizyoterapistler', 'ℹ️ Bilgilendirme'], false)
            ->assertDontSee('💛 Teşekkür', false)->assertDontSee('Uzm. Dr. Deniz Kaya', false)
            ->assertDontSee('Eski Destekci', false);
    }

    // 25 Ekim 2026: Doktorlar bölümü aç/kapat - anasayfada 4. kart, /uzmanlar herkese açık; geri alınabilir.
    public function test_doctors_section_toggle_adds_home_card_and_reverts(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $markalar = ['bakimevleri', 'bakimevibul', 'bakimeviara'];

        foreach ($markalar as $m) {
            $this->get('/site/'.$m.'/')->assertOk()->assertDontSee('doktor-bolum-karti', false)->assertDontSee('bolum-kartlari-4', false);
        }
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get('/site/bakimevleri/uzmanlar')->assertOk()
            ->assertSee('Test sayfası', false)->assertSee('noindex,nofollow', false);
        $this->withSession($admin)->get(route('admin.experts.index'))->assertOk()->assertSee('Gizli (test)', false)->assertSee('Bölümü yayına al', false);

        $this->withSession($admin)->post(route('admin.experts.section-toggle'), ['live' => 1])->assertRedirect()->assertSessionHas('success');
        $this->assertTrue(doctors_live());
        foreach ($markalar as $m) {
            $this->get('/site/'.$m.'/')->assertOk()->assertSee('bolum-kartlari-4', false)->assertSee('Özel Doktorlar', false)
                ->assertSee('/site/'.$m.'/uzmanlar', false);
        }
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get('/site/bakimevleri/uzmanlar')->assertOk()
            ->assertDontSee('Test sayfası', false)->assertSee('index,follow', false)
            ->assertSee('bolum-kartlari-4', false)->assertSee('aria-current=page', false)->assertSee('bolum=cocuk', false);
        $this->withSession($admin)->get(route('admin.experts.index'))->assertOk()->assertSee('Bölümü gizle (geri al)', false);

        $this->withSession($admin)->post(route('admin.experts.section-toggle'), ['live' => 0])->assertRedirect();
        $this->assertFalse(doctors_live());
        foreach ($markalar as $m) {
            $this->get('/site/'.$m.'/')->assertOk()->assertDontSee('doktor-bolum-karti', false);
        }
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get('/site/bakimevleri/uzmanlar')->assertOk()->assertSee('Test sayfası', false);
    }

    // 25 Ekim 2026: unvan alanı boşsa rozet unvanı isimden okur.
    public function test_expert_badge_reads_title_from_name_when_title_empty(): void
    {
        $e = fn (string $ad, ?string $unvan = null) => new \App\Models\Expert(['name' => $ad, 'title' => $unvan]);
        $this->assertSame('DR', $e('Acar Familycare Clinic Dr. Buğra ACAR')->titleAbbreviation());
        $this->assertSame('DOÇ', $e('Adana Çocuk Alerji Doktoru | Doç. Dr. Belgin Usta Güç')->titleAbbreviation());
        $this->assertSame('UZM', $e('Adana Çocuk Alerji, Uzm.Dr. Veysel Karakulak')->titleAbbreviation());
        $this->assertSame('PROF', $e('Adana Çocuk Kardiyoloji Doktoru | Prof. Dr. Selman Vefa')->titleAbbreviation());
        $this->assertSame('OP', $e('Op. Dr. Ali Veli')->titleAbbreviation());
        $this->assertSame('DT', $e('ADANA DİŞ HEKİMİ Fulya Güler Muayenehanesi')->titleAbbreviation());
        $this->assertSame('DT', $e('Adadent Adana Diş Kliniği Diş Hekimi Sinem')->titleAbbreviation());
        // "Doktoru", "Andrea", "Uzman" gibi kelimeler unvan sayılmaz.
        $this->assertSame('A', $e('Andrea Doktoru Klinik')->titleAbbreviation());
        $this->assertSame('#4f46e5', $e('X | Doç. Dr. Y')->titleRankColor());
        // Unvan alanı doluysa eskisi gibi o kullanılır.
        $this->assertSame('UZM', $e('Abdurrezak KAYA', 'Uzm. Dr.')->titleAbbreviation());
    }

    // 25 Ekim 2026: çocuk bölümündeki sigorta kutusunda uzun açıklama yok; yaşlı bakım kutusu aynen.
    public function test_child_broker_banner_has_no_long_body(): void
    {
        $this->get('/site/bakimevleri/?bolum=cocuk')->assertOk()
            ->assertSee('1 Yıl Ferdi Kaza Sigortası Bizden!', false)
            ->assertDontSee('okul saatleri içinde ve dışında', false)
            ->assertSee('sigorta sürecinizi sizin için biz başlatalım', false);
        $this->get('/site/bakimevleri/?bolum=yasli-bakim')->assertOk()->assertSee('Takibini Biz Üstlenelim', false)->assertDontSee('ayda 2 kez sizin adınıza', false);
    }

    // 25 Ekim 2026: yeni hareketli Profesyonel tasarım - yalnızca admin önizlemesinde (?tasarim=hareketli).
    public function test_professional_site_animated_design_preview_only(): void
    {
        $facility = $this->facilityUser->facility;
        $facility->update(['is_claimed' => true, 'phone' => '0532 777 88 99', 'services' => ['Hemşire desteği', 'Fizyoterapi', '7/24 bakım']]);
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $site->update(['status' => 'yayinda', 'slug' => 'isik-yuva', 'plan' => 'profesyonel', 'pro_until' => now()->addYear(), 'about_text' => 'Otuz yıldır aile sıcaklığında hizmet veriyoruz.',
            'stats' => [['deger' => '30+', 'etiket' => 'Yıllık deneyim'], ['deger' => '1.200', 'etiket' => 'Mutlu aile'], ['deger' => '4,9', 'etiket' => 'Google puanı']],
            'values_list' => [['baslik' => 'Sevgi', 'metin' => 'Aile sıcaklığı'], ['baslik' => 'Güven', 'metin' => '7/24 hemşire']],
            'faqs' => [['soru' => 'Ziyaret saatleri?', 'cevap' => 'Her gün 10-18.']]]);
        $admin = ['admin_id' => $this->admin->id];

        // Ziyaretçi: yayındaki Profesyonel site eskisi gibi, hareket katmanı yok (parametre yok sayılır).
        $this->get('/siteler/isik-yuva')->assertOk()->assertSee('id="cekmece"', false)->assertDontSee('class="hrk"', false);
        $this->get('/siteler/isik-yuva?tasarim=hareketli')->assertOk()->assertDontSee('class="hrk"', false)->assertDontSee('aurora', false);

        // Admin önizlemesi: hareket katmanı, iç sayfa bağlantıları parametreyi taşır.
        $this->withSession($admin)->get(route('admin.facility-websites.preview', ['facility' => $facility, 'tasarim' => 'hareketli']))
            ->assertRedirect('/siteler/isik-yuva?onizleme=1&tasarim=hareketli');
        $h = $this->withSession($admin)->get('/siteler/isik-yuva?onizleme=1&tasarim=hareketli')->assertOk()
            ->assertSee('class="hrk"', false)->assertSee('class="aurora"', false)->assertSee('id="ilerleme"', false)
            ->assertSee('Hareketli Profesyonel tasarım önizlemesi', false)->assertSee('hakkimizda?onizleme=1&amp;tasarim=hareketli', false)
            ->assertSee('noindex,nofollow', false)->getContent();
        $this->withSession($admin)->get('/siteler/isik-yuva/hakkimizda?onizleme=1&tasarim=hareketli')->assertOk()->assertSee('class="hrk"', false);
        $this->withSession($admin)->get(route('admin.facility-websites.index'))->assertOk()->assertSee('Hareketli önizle', false);
        if (getenv('HRK_DUMP')) {
            file_put_contents(getenv('HRK_DUMP'), $h);
        }
    }

    // 25 Ekim 2026: Profesyonel tasarımı admin seçer (Klasik / Hareketli); doktorda zengin hareketli sürüm.
    public function test_admin_chooses_professional_design_for_facility_and_doctor(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $facility = $this->facilityUser->facility;
        $facility->update(['is_claimed' => true, 'phone' => '0532 777 88 99']);
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $site->update(['status' => 'yayinda', 'slug' => 'secim-yuva', 'plan' => 'profesyonel', 'pro_until' => now()->addYear()]);
        $this->assertSame('klasik', $site->fresh()->pro_tasarim);

        // Varsayılan klasik: ziyaretçi hareket katmanını görmez.
        $this->get('/siteler/secim-yuva')->assertOk()->assertSee('id="cekmece"', false)->assertDontSee('class="hrk"', false);
        $this->withSession($admin)->get(route('admin.facility-websites.edit', $facility))->assertOk()->assertSee('name="pro_tasarim"', false);
        $this->flushSession();

        // Admin hareketliyi seçer: ziyaretçi hareketli görür, önizleme bandı yok; ?tasarim=pro önizlemesi klasiği gösterir.
        $site->update(['pro_tasarim' => 'hareketli']);
        $this->get('/siteler/secim-yuva')->assertOk()->assertSee('class="hrk"', false)->assertDontSee('Hareketli Profesyonel tasarım önizlemesi', false)
            ->assertSee('index,follow', false);
        $this->get('/siteler/secim-yuva/hakkimizda')->assertOk()->assertSee('class="hrk"', false);
        $this->withSession($admin)->get('/siteler/secim-yuva?onizleme=1&tasarim=klasik')->assertOk()->assertDontSee('class="hrk"', false);
        $this->withSession($admin)->get('/siteler/secim-yuva?onizleme=1&tasarim=pro')->assertOk()->assertSee('class="hrk"', false);
        // Listeden tek tıkla seçim.
        $this->withSession($admin)->get(route('admin.facility-websites.index'))->assertOk()->assertSee('✓ ✨ Hareketli', false);
        $this->withSession($admin)->post(route('admin.facility-websites.design', $facility), ['tasarim' => 'klasik'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('klasik', $site->fresh()->pro_tasarim);
        $this->withSession($admin)->post(route('admin.facility-websites.design', $facility), ['tasarim' => 'bozuk'])->assertSessionHasErrors('tasarim');
        $this->withSession($admin)->post(route('admin.facility-websites.design', $facility), ['tasarim' => 'hareketli'])->assertRedirect();
        $this->flushSession();

        // Paket standarda dönerse hareketli seçimi etkisiz (standart şablon).
        $site->update(['plan' => 'standart', 'pro_until' => null]);
        $this->get('/siteler/secim-yuva')->assertOk()->assertDontSee('id="cekmece"', false)->assertDontSee('class="hrk"', false);

        // Doktor: sade hareketli.
        $expert = \App\Models\Expert::create(['name' => 'Ece Tan', 'slug' => 'ece-tan', 'title' => 'Uzm. Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk',
            'city_id' => $this->city->id, 'phone' => '0533 444 55 01', 'is_published' => true]);
        $this->withSession($admin)->post(route('admin.expert-websites.toggle-pro', $expert))->assertRedirect();
        $this->withSession($admin)->get(route('admin.experts.website.edit', $expert))->assertOk()->assertSee('name="pro_tasarim"', false);
        $this->withSession($admin)->get(route('admin.expert-websites.index'))->assertOk()->assertSee('Hareketli önizle', false);
        $ds = \App\Models\ExpertWebsite::where('expert_id', $expert->id)->firstOrFail();
        $this->withSession($admin)->get(route('admin.experts.website.preview', ['expert' => $expert, 'tasarim' => 'hareketli']))
            ->assertRedirect('/dr/'.$ds->slug.'?onizleme=1&tasarim=hareketli');
        $this->withSession($admin)->get('/dr/'.$ds->slug.'?onizleme=1&tasarim=hareketli')->assertOk()
            ->assertSee('class="hrk hrk-dr"', false)->assertSee('Hareketli Profesyonel tasarım önizlemesi', false)->assertSee('class="ekg"', false);
        $this->flushSession();
        $this->get('/dr/'.$ds->slug)->assertOk()->assertDontSee('hrk-dr', false);
        $this->withSession($admin)->post(route('admin.expert-websites.design', $expert), ['tasarim' => 'hareketli'])->assertRedirect()->assertSessionHas('success');
        $this->withSession($admin)->get(route('admin.expert-websites.index'))->assertOk()->assertSee('✓ ✨ Hareketli', false);
        $this->flushSession();
        $this->get('/dr/'.$ds->slug)->assertOk()->assertSee('class="hrk hrk-dr"', false)->assertDontSee('Hareketli Profesyonel tasarım önizlemesi', false);
    }

    // 25 Ekim 2026: doktor Profesyonel sitesi branşa göre otomatik bilgilendirme içerikleri.
    public function test_doctor_pro_site_has_branch_based_information_sections(): void
    {
        $this->assertSame('pediatri', \App\Support\DoktorIcerik::tur('Pediatri', 'Çocuk Doktoru'));
        $this->assertSame('cocuk-noroloji', \App\Support\DoktorIcerik::tur('Çocuk Nörolojisi', 'Çocuk Beyin ve Sinir Hastalıkları'));
        $this->assertSame('geriatri', \App\Support\DoktorIcerik::tur('Geriatri', 'Yaşlılık Uzmanı'));
        $this->assertSame('dis', \App\Support\DoktorIcerik::tur('Diş Hekimliği', null));
        $this->assertSame('genel', \App\Support\DoktorIcerik::tur('Kardiyoloji', null));

        $expert = \App\Models\Expert::create(['name' => 'Ada Yel', 'slug' => 'ada-yel', 'title' => 'Uzm. Dr.', 'branch' => 'Geriatri', 'branch_label' => 'Yaşlılık Uzmanı',
            'city_id' => $this->city->id, 'phone' => '0533 444 55 09', 'is_published' => true]);
        $site = \App\Models\ExpertWebsite::forExpert($expert);
        $site->update(['status' => 'yayinda', 'plan' => 'profesyonel', 'pro_until' => now()->addYear()]);

        $this->get('/dr/'.$site->slug)->assertOk()
            ->assertSeeInOrder(['Hangi durumlarda başvurabilirsiniz?', 'İlaç düzenlemesi', 'Randevudan takibe adım adım', 'Muayeneye gelirken yanınızda bulunsun', 'Kullanılan tüm ilaçlar'], false)
            ->assertSee('Randevu nasıl alabilirim?', false)->assertDontSee('"FAQPage"', false)
            ->assertSee('muayene, tanı ve tedavinin yerine geçmez', false)->assertSee('href="#surec"', false)
            ->assertSee('class="alt-izgara"', false)->assertSee('Tüm hakları saklıdır', false)->assertSee('class="btn btn-ara"', false);

        // Doktor kendi SSS'sini girerse o gösterilir ve arama motoru özeti basılır.
        $site->update(['faqs' => [['soru' => 'Evde muayene var mı?', 'cevap' => 'Hayır.']]]);
        $this->get('/dr/'.$site->slug)->assertOk()->assertSee('Evde muayene var mı?', false)->assertDontSee('Randevu nasıl alabilirim?', false)->assertSee('"FAQPage"', false);
    }

    // 25 Ekim 2026: Doktorlar bölümü arama motoru sayfaları - il/ilçe/branş açılışları, doktor profili, site haritası.
    public function test_doctor_seo_landing_profile_pages_and_sitemap(): void
    {
        $il = $this->city->slug;
        $mk = fn (string $ad, string $slug, string $ilce, string $branch, string $label) => \App\Models\Expert::create([
            'name' => $ad, 'slug' => $slug, 'title' => 'Uzm. Dr.', 'branch' => $branch, 'branch_label' => $label,
            'city_id' => $this->city->id, 'district' => $ilce, 'phone' => '0533 444 55 '.random_int(10, 99), 'is_published' => true, 'address' => 'Test Cad. No:1',
            'reviews' => [['author_name' => 'Veli', 'rating' => 5, 'body' => 'Çok ilgili bir hekim.']], 'rating' => 4.8, 'review_count' => 12]);
        $mk('Ayşe Kar', 'ayse-kar', 'Nilüfer', 'Pediatri', 'Çocuk Doktoru');
        $mk('Burak Deniz', 'burak-deniz', 'Nilüfer', 'Pediatri', 'Çocuk Doktoru');
        $mk('Cem Ova', 'cem-ova', 'Osmangazi', 'Pediatri', 'Çocuk Doktoru');
        $mk('Deniz Tan', 'deniz-tan', 'Nilüfer', 'Geriatri', 'Yaşlılık Uzmanı');
        \Illuminate\Support\Facades\Cache::forget('doktor-seo:dagilim:v1');
        $ua = ['User-Agent' => 'Mozilla/5.0'];

        // Bölüm kapalıyken sayfalar açılır ama dizine alınmaz.
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/'.$il.'/nilufer/pediatri')->assertOk()->assertSee('noindex,nofollow', false);
        \App\Models\Setting::set('doctors_live', '1');

        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/'.$il.'/nilufer/pediatri')->assertOk()
            ->assertSee('<h1 class="text-2xl font-black text-gray-950 mb-2">Nilüfer Çocuk Doktorları (Pediatri)</h1>', false)
            ->assertSee('<link rel="canonical" href="https://bakimevleri.com/uzmanlar/'.$il.'/nilufer/pediatri">', false)
            ->assertSee('index,follow', false)->assertSee('"FAQPage"', false)->assertSee('"BreadcrumbList"', false)
            ->assertSee('Ayşe Kar', false)->assertSee('Burak Deniz', false)->assertDontSee('Cem Ova', false)->assertDontSee('Deniz Tan', false)
            ->assertSee('Bu bölgedeki diğer branşlar', false)->assertSee('Yakın ilçeler', false)
            ->assertSee('https://bakimevleri.com/doktor/ayse-kar', false)->assertSee('/site/bakimevleri/doktor/ayse-kar', false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/'.$il.'/pediatri')->assertOk()->assertSee('Cem Ova', false)->assertDontSee('Deniz Tan', false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/'.$il.'/nilufer')->assertOk()->assertSee('Deniz Tan', false)->assertDontSee('Cem Ova', false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/'.$il)->assertOk()->assertSee('İlçelere göre', false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/'.$il.'/yokilce')->assertNotFound();
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/'.$il.'/osmangazi/geriatri')->assertNotFound();
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar/olmayan-il')->assertNotFound();

        // Doktor profili
        $this->withHeaders($ua)->get('/site/bakimevleri/doktor/ayse-kar')->assertOk()
            ->assertSee('<h1', false)->assertSee('Bu sayfa sadece bilgilendirme amaçlı hazırlanmıştır.', false)->assertSee('Uzm. Dr. Ayşe Kar', false)->assertSee('"Physician"', false)
            ->assertSee('<link rel="canonical" href="https://bakimevleri.com/doktor/ayse-kar">', false)->assertDontSee('AggregateRating', false)
            ->assertDontSee('Çok ilgili bir hekim.', false)->assertSee('Burak Deniz', false)->assertSee('/site/bakimevleri/uzmanlar/'.$il.'/nilufer/pediatri', false);
        $this->withHeaders($ua)->get('/site/bakimevleri/doktor/olmayan')->assertNotFound();

        // 28 Ekim 2026: sağlıkta reklam yasağı - puan/yorumlar varsayılan gizli, yerine Google bağlantısı;
        // admin düğmesiyle yeniden açılabilir, veri silinmez.
        \App\Models\Expert::where('slug', 'ayse-kar')->update(['google_maps_url' => 'https://maps.google.com/?cid=123']);
        $this->withHeaders($ua)->get('/site/bakimevleri/doktor/ayse-kar')->assertOk()
            ->assertDontSee('Çok ilgili bir hekim.', false)->assertDontSee('Google’da ★', false)->assertSee("Google'daki yorumları gör", false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar?search=Ayşe')->assertOk()
            ->assertDontSee('Çok ilgili bir hekim.', false)->assertDontSee('★ 4.8', false)->assertDontSee('name="min_rating"', false)->assertSee("Google'daki yorumları gör", false);
        $admin = ['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name];
        $this->withSession($admin)->get(route('admin.experts.index'))->assertOk()->assertSee('Yorumları yeniden göster', false);
        $this->withSession($admin)->post(route('admin.experts.reviews-toggle'), ['visible' => '1'])->assertRedirect();
        $this->flushSession();
        $this->withHeaders($ua)->get('/site/bakimevleri/doktor/ayse-kar')->assertOk()
            ->assertSee('Çok ilgili bir hekim.', false)->assertSee('Google’da ★ 4,8', false)->assertDontSee("Google'daki yorumları gör", false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar?search=Ayşe')->assertOk()->assertSee('name="min_rating"', false)->assertSee('Çok ilgili bir hekim.', false);
        \App\Models\Setting::set('doctor_reviews_visible', '0');

        // Ana Doktorlar sayfası: popüler aramalar; filtre sonuçları dizine alınmaz; asıl adres bakimevleri.com
        $this->withHeaders($ua)->get('/site/bakimevibul/uzmanlar')->assertOk()->assertSee('Popüler doktor aramaları', false)   // 15 Kasım: başlık değişti
            ->assertSee('<link rel="canonical" href="https://bakimevleri.com/uzmanlar">', false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar?city='.$il)->assertOk()->assertSee('noindex,follow', false);
        $this->withHeaders($ua)->get('/site/bakimevleri/uzmanlar?uzman=ayse-kar')->assertOk()->assertSee('https://bakimevleri.com/doktor/ayse-kar">', false);

        // Site haritası: yalnızca bakimevleri.com'da
        \Illuminate\Support\Facades\Cache::flush();
        $this->get('http://bakimevleri.com/sitemap.xml')->assertOk()
            ->assertSee('/uzmanlar/'.$il.'/nilufer/pediatri</loc>', false)->assertSee('/doktor/ayse-kar</loc>', false)->assertSee('/uzmanlar/'.$il.'/pediatri</loc>', false);
        $this->get('http://bakimevibul.com/sitemap.xml')->assertOk()->assertDontSee('/doktor/ayse-kar', false);
    }

    // 25 Ekim 2026: kurum / doktor sitelerinde arama motoru düzeni - ilçe + tür başlığı, tür bilgisi, alan adı dosyaları, kontrol listesi.
    public function test_facility_and_doctor_sites_local_seo(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $f = $this->rehabFacility;
        $f->update(['district' => 'Nilüfer', 'phone' => '0224 111 22 33', 'address' => 'Ata Cad. No:5']);
        $f->load('category', 'city');
        $site = \App\Models\FacilityWebsite::forFacility($f);
        $site->update(['status' => 'yayinda', 'slug' => 'guneş-rehab' === '' ? '' : 'gunes-rehab', 'about_text' => 'Kısa metin.']);
        $beklenen = 'Nilüfer '.$f->category->name.' – '.$f->name.' | '.$f->city->name;
        $this->assertSame($beklenen, $site->fresh()->seoBaslik());

        $this->get('/siteler/gunes-rehab')->assertOk()->assertSee('<title>'.e($beklenen).'</title>', false)
            ->assertSee('"@type":"'.$site->fresh()->schemaTuru().'"', false)->assertSee('"areaServed":"Nilüfer, '.$f->city->name.'"', false)
            ->assertSee('bölgesinde', false);

        // Profesyonel: iç sayfa başlığı ve etiket satırında ilçe
        $site->update(['plan' => 'profesyonel', 'pro_until' => now()->addYear()]);
        $this->get('/siteler/gunes-rehab')->assertOk()->assertSee('<title>'.e($beklenen).'</title>', false)->assertSee('Nilüfer / '.$f->city->name, false);
        $this->get('/siteler/gunes-rehab/iletisim')->assertOk()->assertSee('<title>İletişim | '.e($f->name).' – Nilüfer '.e($f->category->name).'</title>', false);

        // Platformdaki kurum sayfasından siteye bağlantı
        $this->get('/site/bakimeviara/kurumlar/'.$f->slug)->assertOk()->assertSee('Kurumun web sitesi', false)->assertSee($site->publicUrl(), false);

        // Admin kontrol listesi ve Google önizlemesi
        $this->withSession($admin)->get(route('admin.facility-websites.edit', $f))->assertOk()
            ->assertSee('Google hazırlığı', false)->assertSee('✗ Özgün tanıtım metni', false)->assertSee('✓ İlçe girilmiş', false)->assertSee(e($beklenen), false);

        // Doktor sitesi başlığı
        $e = \App\Models\Expert::create(['name' => 'Ece Su', 'slug' => 'ece-su', 'title' => 'Uzm. Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru',
            'city_id' => $this->city->id, 'district' => 'Nilüfer', 'phone' => '0533 444 55 77', 'is_published' => true]);
        $ds = \App\Models\ExpertWebsite::forExpert($e);
        $ds->update(['status' => 'yayinda']);
        $dBaslik = 'Nilüfer Çocuk Doktoru – Uzm. Dr. Ece Su | '.$this->city->name;
        $this->get('/dr/'.$ds->slug)->assertOk()->assertSee('<title>'.e($dBaslik).'</title>', false);
        $ds->update(['plan' => 'profesyonel', 'pro_until' => now()->addYear()]);
        $this->get('/dr/'.$ds->slug)->assertOk()->assertSee('<title>'.e($dBaslik).'</title>', false)->assertSee('"areaServed":"Nilüfer, '.$this->city->name.'"', false);
        $this->withSession($admin)->get(route('admin.experts.website.edit', $e))->assertOk()->assertSee('Google hazırlığı', false)->assertSee('✗ Fotoğraf', false);

        // Kendi alan adı: robots.txt ve sitemap.xml
        $site->update(['custom_domain' => 'gunesrehab.com']);
        \Illuminate\Support\Facades\Cache::forget('facility_website_domains');
        $this->get('http://gunesrehab.com/robots.txt')->assertOk()->assertSee('Sitemap: https://gunesrehab.com/sitemap.xml', false);
        $this->get('http://gunesrehab.com/sitemap.xml')->assertOk()->assertSee('<loc>https://gunesrehab.com/</loc>', false)->assertSee('<loc>https://gunesrehab.com/iletisim</loc>', false);
    }

    // 26 Ekim 2026: Doktorlar bölümü giriş sayaçları + panelde 4 bölüm için son 24 saat (gerçek kişi / toplam).
    public function test_doctor_entry_counters_and_dashboard_last_24h(): void
    {
        $e = \App\Models\Expert::create(['name' => 'Sayac Dr', 'slug' => 'sayac-dr', 'title' => 'Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru',
            'city_id' => $this->city->id, 'district' => 'Nilüfer', 'phone' => '0533 444 55 31', 'is_published' => true]);
        $tarayici = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120'];
        $sayi = fn (string $tur) => \Illuminate\Support\Facades\DB::table('expert_engagement_events')->where('expert_id', $e->id)->where('type', $tur)->count();

        $this->withHeaders($tarayici)->get('/site/bakimevleri/doktor/sayac-dr')->assertOk();
        $this->withHeaders($tarayici)->get('/site/bakimevleri/doktor/sayac-dr')->assertOk();
        $this->assertSame(2, $sayi('view'));
        $this->assertSame(1, $sayi('real_view'));

        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get('/site/bakimevleri/doktor/sayac-dr')->assertOk();
        $this->assertSame(3, $sayi('view'));
        $this->assertSame(1, $sayi('real_view'));

        // Kart açılması da giriş sayılır
        $this->withHeaders($tarayici)->post('/site/bakimevleri/uzmanlar/olay', ['tur' => 'acilma', 'slug' => 'sayac-dr'])->assertNoContent();
        $this->assertSame(4, $sayi('view'));

        // Kurum sayfası: bir gerçek açılış
        $this->withHeaders($tarayici)->get('/site/bakimeviara/kurumlar/'.$this->rehabFacility->slug)->assertOk();

        $this->flushSession();
        $this->withSession(['admin_id' => $this->admin->id])->get(route('admin.dashboard'))->assertOk()
            // 15 Kasım 2026: bölüm giriş sayıları İstatistikler sayfasında Google Analytics'ten gösteriliyor;
            // kendi sayacımız kayıt tutmaya devam eder (yukarıdaki sayaç kontrolleri).
            ->assertSee('İstatistikler sayfasında', false)->assertDontSee('Son 24 Saat — Bölümlere Giriş', false);
    }

    // 26 Ekim 2026: erişim kayıtlarından ziyaretçi türü özeti + Site İstatistikleri dönem tablosu.
    public function test_traffic_summary_classifies_visitors_and_shows_periods(): void
    {
        $klasor = storage_path('framework/testing/access-logs-'.uniqid());
        @mkdir($klasor, 0777, true);
        $g = now()->format('d/M/Y');
        $s = fn ($ip, $yol, $ua, $saat = '10:00:00') => $ip.' - - ['.$g.':'.$saat.' +0300] "GET '.$yol.' HTTP/2" 200 1234 "-" "'.$ua.'" "S-port: 1"'."\n";
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
        $guncel = $s('1.1.1.1', '/kurumlar/a', $chrome)                  // insan: sayfa + stil
            .$s('1.1.1.1', '/build/assets/app.css', $chrome)
            .$s('1.1.1.1', '/kurumlar/b', $chrome, '10:01:00')
            .$s('2.2.2.2', '/kurumlar/c', $chrome)                         // şüpheli: yalnız sayfa
            .$s('66.249.1.1', '/uzmanlar', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')
            .$s('3.3.3.3', '/', 'Mozilla/5.0 (compatible; GPTBot/1.2)')
            .$s('4.4.4.4', '/sss', 'curl/8.0')
            .$s('5.5.5.5', '/storage/x.webp', $chrome);                    // yalnız resim: sayılmaz
        file_put_contents($klasor.'/bakimevleri.com-ssl_log', $guncel);
        // Aynı satır arşivde de var: iki kez sayılmamalı
        file_put_contents('compress.zlib://'.$klasor.'/bakimevleri.com-ssl_log-'.now()->format('M-Y').'.gz', $s('2.2.2.2', '/kurumlar/c', $chrome));
        \App\Support\TrafikAnaliz::$klasor = $klasor;

        $this->artisan('platform:trafik-ozet', ['--gun' => 1])->assertSuccessful();
        $v = fn ($tur) => \Illuminate\Support\Facades\DB::table('trafik_gunluk')->where('tarih', now()->toDateString())->where('marka', 'bakimevleri')->where('tur', $tur)->first();
        $this->assertSame(2, (int) $v('insan')->istek);
        $this->assertSame(1, (int) $v('insan')->ip);
        $this->assertSame(1, (int) $v('supheli')->istek);
        $this->assertSame(1, (int) $v('googlebot')->istek);
        $this->assertSame(1, (int) $v('yz')->istek);
        $this->assertSame(1, (int) $v('diger_bot')->istek);

        // Yeniden çalıştırınca üzerine yazar, ikiye katlamaz
        $this->artisan('platform:trafik-ozet', ['--gun' => 1])->assertSuccessful();
        $this->assertSame(2, (int) $v('insan')->istek);
        \App\Support\TrafikAnaliz::$klasor = null;

        // 5 Kasım 2026: tablodaki kişi sütunu, kartlardaki gerçek ziyaretçi sayacıyla aynı rakamı gösterir.
        \App\Models\SiteVisit::create(['brand' => 'bakimevleri', 'visit_date' => now()->toDateString(), 'count' => 50, 'real_count' => 7]);
        $admin = ['admin_id' => $this->admin->id];
        $this->withSession($admin)->get(route('admin.site-stats.index', ['donem' => '1']))->assertOk()
            ->assertSee('color:#15803d;background:#f0fdf4;">7</td>', false)->assertDontSee('Gerçek kişi', false)
            ->assertSee('Ziyaretçi Türleri — Bot mu, İnsan mı?', false)->assertSee('Gerçek ziyaretçi (kişi)', false)->assertSee('Sayfa açılışları (kişi değil)', false)
            ->assertSee('Son 6 ay', false)->assertSee('Son 1 yıl', false)->assertSee('%33', false);
        $this->withSession($admin)->get(route('admin.site-stats.index', ['donem' => 'dun']))->assertOk()->assertSee('Bu dönem için henüz kayıt yok.', false);
        $this->withSession($admin)->get(route('admin.site-stats.index', ['donem' => '365']))->assertOk();
    }

    // 28 Ekim 2026: VDS (OpenLiteSpeed) kaydı - tek dosyada 3 marka, marka satır sonundaki Host alanından.
    public function test_traffic_summary_reads_vds_single_log_split_by_host(): void
    {
        $klasor = storage_path('framework/testing/vds-logs-'.uniqid());
        @mkdir($klasor, 0777, true);
        $g = now()->format('d/M/Y');
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
        $s = fn ($ip, $yol, $ua, $host, $ref = '-') => $ip.' - - ['.$g.':10:00:00 +0300] "GET '.$yol.' HTTP/2" 200 1234 "'.$ref.'" "'.$ua.'" "'.$host.'"'."\n";
        // Eski biçim (Host alanı yok, satır başında fazladan tırnak)
        $eski = fn ($ip, $yol, $ua, $ref = '-') => '"'.$ip.' - - ['.$g.':09:00:00 +0300] "GET '.$yol.' HTTP/2" 200 1234 "'.$ref.'" "'.$ua.'""'."\n";
        file_put_contents($klasor.'/yedek.bakimevleri.com.access_log',
            $s('1.1.1.1', '/kurumlar/a', $chrome, 'www.bakimevibul.com')
            .$s('1.1.1.1', '/build/assets/app.css', $chrome, 'www.bakimevibul.com')
            .$s('2.2.2.2', '/kurumlar/b', $chrome, 'bakimeviara.com')
            .$s('66.249.1.1', '/', 'Mozilla/5.0 (compatible; Googlebot/2.1)', 'bakimevleri.com')
            .$eski('7.7.7.7', '/kurumlar/c', $chrome, 'https://bakimeviara.com/kurumlar')
            .$eski('8.8.8.8', '/sss', 'curl/8.0'));
        file_put_contents('compress.zlib://'.$klasor.'/yedek.bakimevleri.com.access_log.'.now()->format('Y_m_d').'.gz', $s('2.2.2.2', '/kurumlar/b', $chrome, 'bakimeviara.com'));
        \App\Support\TrafikAnaliz::$klasor = $klasor;
        $r = \App\Support\TrafikAnaliz::gunler([now()->toDateString()])[now()->toDateString()];
        \App\Support\TrafikAnaliz::$klasor = null;

        $this->assertSame(1, $r['bakimevibul']['insan']['istek']);
        $this->assertSame(2, $r['bakimeviara']['supheli']['istek']);   // 2.2.2.2 (tekrar sayılmaz) + 7.7.7.7 (yönlendirenden)
        $this->assertSame(1, $r['bakimevleri']['googlebot']['istek']);
        $this->assertSame(1, $r['bakimevleri']['diger_bot']['istek']); // Host ve yönlendiren yok → ana marka
    }

    // 26 Ekim 2026: yedek (bekleme) sunucusu anahtarı - açıkken Google'a kapalı, kapalıyken değişiklik yok.
    public function test_standby_mode_blocks_indexing_only_when_enabled(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap:', false)->assertHeaderMissing('X-Robots-Tag');
        config(['app.bekleme' => true]);
        $this->get('/robots.txt')->assertOk()->assertSee("Disallow: /\n", false)->assertDontSee('Sitemap:', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/site/bakimevleri/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    // 28 Ekim 2026: TTB kılavuzu - fizyoterapist / fizik tedavi gibi sağlık kuruluşlarında puan,
    // yorum, alıntı ve "Öne Çıkan" yok, sayfa başında uyarı var; diğer kurumlar etkilenmez.
    public function test_health_provider_pages_hide_reviews_and_featured_badge(): void
    {
        $kategori = FacilityCategory::create(['name' => 'Bireysel Fizyoterapist', 'slug' => 'bireysel-fizyoterapist', 'brand_scope' => 'rehabilitasyon']);
        \Illuminate\Support\Facades\Cache::forget('saglik-kategori-idleri:v1');
        $fzt = $this->facility('Fzt Deniz Ak', $kategori, true);
        $fzt->update(['is_featured' => true, 'rating' => 4.8, 'google_maps_url' => 'https://maps.google.com/?cid=1',
            'description' => 'Bir hasta yorumunda şunları paylaşmış: "Harika bir terapist."']);
        \App\Models\FacilityGoogleReview::create(['facility_id' => $fzt->id, 'author_name' => 'Ali Veli', 'rating' => 5, 'body' => 'Çok memnun kaldık gerçekten', 'fetched_at' => now()]);
        $this->assertTrue($fzt->fresh()->hidesPatientReviews());
        $this->assertFalse($this->rehabFacilityClaimed->fresh()->hidesPatientReviews());

        $this->get('/site/bakimevleri/kurumlar/'.$fzt->slug)->assertOk()
            ->assertSee('Bu sayfa sadece bilgilendirme amaçlı hazırlanmıştır.', false)
            ->assertDontSee('Öne Çıkan Kurum', false)->assertDontSee('Harika bir terapist', false)
            ->assertDontSee('Çok memnun kaldık gerçekten', false)->assertDontSee('Sitemizdeki Aile Yorumları', false)
            ->assertDontSee('AggregateRating', false)->assertSee("Google'daki yorumları gör", false);

        $kart = view('themes._shared.partials.facility-card', ['facility' => $fzt->fresh()->load(['category', 'city'])])->render();
        $this->assertStringNotContainsString('ÖNE ÇIKAN', $kart);
        $this->assertStringNotContainsString('★ 4.8', $kart);
        $this->assertStringContainsString('Onaylı', $kart);

        // Ayar ile geri açılabilir.
        \App\Models\Setting::set('health_reviews_visible', '1');
        $this->assertFalse($fzt->fresh()->hidesPatientReviews());
        \App\Models\Setting::set('health_reviews_visible', '0');

        // Sağlık kuruluşu olmayan kurumda değişiklik yok.
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacilityClaimed->slug)->assertOk()
            ->assertDontSee('Bu sayfa sadece bilgilendirme amaçlı hazırlanmıştır.', false)->assertSee('Sitemizdeki Aile Yorumları', false);
    }

    // 29 Ekim 2026: demo site linki - yayında olmayan site, geçerli demo linkiyle
    // giriş yapmadan açılır; link yenilenince ya da süresi dolunca kapanır.
    public function test_demo_link_opens_unpublished_sites_and_whatsapp_message(): void
    {
        $expert = \App\Models\Expert::create(['name' => 'Demo Doktor', 'slug' => 'demo-doktor', 'title' => 'Dr.', 'branch' => 'Dahiliye', 'branch_label' => 'Dahiliye',
            'city_id' => $this->city->id, 'phone' => '0533 222 33 44', 'is_published' => true]);
        $ds = \App\Models\ExpertWebsite::forExpert($expert);
        $this->get('/dr/'.$ds->slug)->assertNotFound();
        $this->get('/dr/'.$ds->slug.'?demo=yanlis')->assertNotFound();

        // Admin 3 tasarımı da seçip WhatsApp'a yönlenir.
        $r = $this->withSession(['admin_id' => $this->admin->id])
            ->get('/admin/doktor-siteleri/'.$expert->id.'/demo?islem=whatsapp&tasarim[]=standart&tasarim[]=klasik&tasarim[]=hareketli');
        $hedef = (string) $r->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/905332223344?text=', $hedef);
        $metin = rawurldecode($hedef);
        $ds->refresh();
        $this->assertNotEmpty($ds->demo_token);
        foreach (['standart', 'klasik', 'hareketli'] as $t) {
            $this->assertStringContainsString('demo='.$ds->demo_token.'&tasarim='.$t, $metin);
        }
        $this->assertStringContainsString('3) Profesyonel tasarım (Hareketli)', $metin);
        // Listeler ve düzenleme sayfalarında demo düğmeleri.
        $this->get('/admin/doktor-siteleri')->assertOk()->assertSee('/admin/doktor-siteleri/'.$expert->id.'/demo', false)->assertSee('💬 WhatsApp', false);
        $this->get('/admin/kurum-siteleri')->assertOk()->assertSee('/demo', false);
        $this->get('/admin/doktorlar/'.$expert->id.'/web-sitesi')->assertOk()->assertSee('Demo gönder', false);
        $this->get('/admin/kurumlar/'.$this->rehabFacility->id.'/web-sitesi')->assertOk()->assertSee('Demo gönder', false);
        // Tek tasarım seçilince tek link.
        $this->get('/admin/doktor-siteleri/'.$expert->id.'/demo?tasarim[]=klasik')->assertOk()
            ->assertSee('Profesyonel tasarım (Klasik)', false)->assertDontSee('&tasarim=hareketli', false);

        // Giriş yapmamış kişi demo linkiyle açar.
        $this->flushSession();
        $this->get('/dr/'.$ds->slug.'?demo='.$ds->demo_token.'&tasarim=hareketli')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $eski = $ds->demo_token;
        $ds->demoToken(true);
        $this->flushSession();
        $this->get('/dr/'.$ds->slug.'?demo='.$eski)->assertNotFound();
        $ds->forceFill(['demo_until' => now()->subDay()])->saveQuietly();
        $this->get('/dr/'.$ds->slug.'?demo='.$ds->demo_token)->assertNotFound();

        // Kurum sitesi: demo linkiyle iç sayfa açılır, form gerçek talep oluşturmaz.
        $facility = $this->rehabFacility;
        $facility->update(['is_claimed' => false, 'is_broker_managed' => false, 'phone' => '0532 444 55 66']);
        $ks = \App\Models\FacilityWebsite::forFacility($facility);
        $this->get('/siteler/'.$ks->slug)->assertNotFound();
        $link = $ks->demoUrl('klasik');
        $this->get(parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY))->assertOk();
        $this->get('/siteler/'.$ks->slug.'/iletisim?onizleme=1&tasarim=klasik')->assertOk();
        $this->post('/siteler/'.$ks->slug.'/iletisim', ['full_name' => 'Demo Bakan', 'phone' => '05551112233'])
            ->assertRedirect('/siteler/'.$ks->slug.'#iletisim');
        $this->assertFalse(\App\Models\FacilityInterestLead::where('full_name', 'Demo Bakan')->exists());
    }

    // 30 Ekim 2026: kurum kayıt kartında internet sitesi alanı.
    public function test_admin_can_set_facility_website_url(): void
    {
        $f = $this->rehabFacility;
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurumlar/'.$f->id.'/edit')->assertOk()->assertSee('name="website_url"', false);
        $this->put('/admin/kurumlar/'.$f->id, $this->adminFacilityUpdatePayload($f, ['website_url' => 'ornekkurum.com', 'website_status' => '']))->assertRedirect();
        $f->refresh();
        $this->assertSame('https://ornekkurum.com', $f->website_url);
        $this->assertSame('var', $f->website_status);
        $this->assertNotNull($f->website_checked_at);
    }

    // 30 Ekim 2026: site satışı yapılmış (yayındaki) kurum/doktor sitesi kartlarda görünür;
    // kurum alan adını panelden bağlar, alan adı sunucumuza bağlı değilse kaydedilmez.
    public function test_live_site_address_on_cards_and_panel_domain_verification(): void
    {
        $facility = $this->facilityUser->facility;
        $site = \App\Models\FacilityWebsite::forFacility($facility);
        $kart = fn () => view('themes._shared.partials.facility-card', ['facility' => $facility->fresh()->load(['category', 'city'])])->render();
        $this->assertStringNotContainsString('🌐', $kart());
        $site->update(['status' => 'yayinda']);
        $this->assertStringContainsString('🌐 '.\App\Models\FacilityWebsite::displayAddress($site->publicUrl()), $kart());

        // Doğrulama adresi bu uygulamanın imzasını döndürür.
        $kod = str_repeat('a1', 10);
        $this->get('/alan-adi-dogrulama/'.$kod)->assertOk()->assertSee(\App\Http\Controllers\Public\AlanAdiDogrulamaController::imza($kod), false);

        $panel = ['facility_user_id' => $this->facilityUser->id];
        $this->withSession($panel)->get('/site/bakimeviara/kurum-panel/web-sitem')->assertOk()->assertSee('Alan adınız', false);

        // Bağlı olmayan alan adı reddedilir.
        \Illuminate\Support\Facades\Http::fake(['https://bagsiz.com/*' => \Illuminate\Support\Facades\Http::response('baska site', 200)]);
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem/alan-adi', ['custom_domain' => 'https://www.bagsiz.com/'])
            ->assertSessionHasErrors('custom_domain');
        $this->assertNull($site->fresh()->custom_domain);
        // Platform alan adı reddedilir.
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem/alan-adi', ['custom_domain' => 'bakimevleri.com'])
            ->assertSessionHasErrors('custom_domain');

        // Bağlı alan adı kaydedilir, kartta görünür.
        \Illuminate\Support\Facades\Http::fake(['https://gunesbakim.com/*' => fn ($istek) => \Illuminate\Support\Facades\Http::response(
            \App\Http\Controllers\Public\AlanAdiDogrulamaController::imza(basename(parse_url($istek->url(), PHP_URL_PATH))), 200)]);
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem/alan-adi', ['custom_domain' => 'GunesBakim.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('gunesbakim.com', $site->fresh()->custom_domain);
        $this->assertStringContainsString('🌐 gunesbakim.com', $kart());
        // Boş gönderince kaldırılır.
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem/alan-adi', ['custom_domain' => '']);
        $this->assertNull($site->fresh()->custom_domain);

        // Yayında olmayan sitede panelden alan adı girilemez.
        $site->update(['status' => 'taslak']);
        $this->withSession($panel)->put('/site/bakimeviara/kurum-panel/web-sitem/alan-adi', ['custom_domain' => 'gunesbakim.com'])->assertForbidden();
        $this->assertStringNotContainsString('🌐', $kart());

        // Doktor sayfası: yayındaki sitenin adresi yazar.
        $expert = \App\Models\Expert::create(['name' => 'Site Doktor', 'slug' => 'site-doktor', 'title' => 'Dr.', 'branch' => 'Dahiliye', 'branch_label' => 'Dahiliye',
            'city_id' => $this->city->id, 'phone' => '0533 222 33 44', 'is_published' => true]);
        $ds = \App\Models\ExpertWebsite::forExpert($expert);
        $ds->update(['status' => 'yayinda', 'custom_domain' => 'drsite.com']);
        $this->assertSame('https://drsite.com', \App\Models\ExpertWebsite::liveUrlMap()[$expert->id]);
        $this->assertSame('drsite.com', \App\Models\ExpertWebsite::displayAddress('https://drsite.com'));
    }

    // 24 Kasım 2026: arama kartı - ilk aramada satış için canlı rakamlar, rakipler, yorum konuları, teklif ve itirazlar.
    public function test_admin_crm_arama_karti(): void
    {
        $f = $this->facilityUser->facility->fresh(['city', 'category']);
        $f->forceFill(['district' => 'Nilüfer', 'is_claimed' => false, 'is_broker_managed' => false, 'is_subscribed' => false, 'is_published' => true,
            'phone' => '0532 777 88 99', 'rating' => 4.6, 'price_min' => 30000, 'opening_hours' => ['Pazartesi' => '08:00–18:00']])->save();
        foreach (['Rakip Bir', 'Rakip İki', 'Rakip Üç', 'Rakip Dört'] as $i => $ad) {
            $r = $f->replicate(['slug', 'offer_token']);
            $r->forceFill(['name' => $ad, 'slug' => 'rakip-'.$i, 'is_claimed' => $i === 0, 'rating' => 4.0 + $i / 10])->save();
        }
        $f->googleReviews()->create(['author_name' => 'A', 'rating' => 5, 'body' => 'Çok temiz bir yer, personel çok ilgili ve güler yüzlü, annemiz burada çok mutlu.', 'position' => 1, 'fetched_at' => now()]);
        $f->googleReviews()->create(['author_name' => 'B', 'rating' => 1, 'body' => 'Yemek kötüydü, porsiyonlar küçük ve menü hep aynı, bunu düzeltmeleri lazım.', 'position' => 2, 'fetched_at' => now()]);
        \App\Models\FacilityInterestLead::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Gizli Aile', 'phone' => '05320000000', 'status' => 'new']);
        \App\Models\OfferRequest::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Gizli Aile 2', 'phone' => '05321111111', 'status' => 'new',
            'city_id' => $f->city_id, 'facility_category_id' => $f->facility_category_id, 'district_id' => $f->district_id]);
        $this->withSession(['admin_id' => $this->admin->id]);
        $this->get(route('admin.facilities.edit', $f))->assertOk()->assertSee(route('admin.crm.call-card', $f), false);
        $html = $this->get(route('admin.crm.call-card', $f))->assertOk()
            ->assertSee('Arama kartı', false)->assertSee($f->name, false)
            ->assertSee('Temizlik ve hijyen', false)->assertSee('Yemek ve beslenme', false)
            ->assertSee('Rakip Bir', false)                       // bizimle çalışan rakip
            ->assertSee('<b>1 kurum</b>', false)->assertSee('bizimle çalışıyor', false)
            ->assertSee('<b>1 aile</b> size ulaşmak istedi', false)
            ->assertSee('İtiraz gelirse', false)
            ->assertSee(route('admin.crm.offer-page', $f), false)
            ->assertSee('Gizli Aile', false)->assertSee('05320000000', false)   // 24 Kasım 2026 ikinci karar: aileler adıyla görünür
            ->assertSee('Kurum sahibi / yetkili hakkında', false)->assertSee('linkedin.com/search', false)
            ->assertSee('Görüşme notu ve takip', false)
            ->getContent();
        $this->assertStringContainsString('En uygun arama saati', $html);
        $k = \App\Support\AramaKarti::hazirla($f->fresh());
        // 4 katman: mahalle / 2 km çevre (konum varsa) / ilçe / il - il silinmez
        $katman = collect($k['rakip']['seviyeler'])->keyBy('kapsam');
        $this->assertSame(5, $katman['ilçe']['toplam']);
        $this->assertSame(1, $katman['ilçe']['uye_sayisi']);
        $this->assertTrue($katman->has('il'));
        $this->assertSame('Nilüfer', $k['rakip']['ilce']);
        // İlçesi boş kurumda ilçe, en yakın kurumların ilçesinden tahmin edilir; mahalle katmanı oluşur
        \App\Models\Facility::where('city_id', $f->city_id)->where('facility_category_id', $f->facility_category_id)
            ->update(['lat' => 40.2100, 'lng' => 28.9800, 'neighborhood' => 'Ataevler Mahallesi']);
        $f->forceFill(['district' => '', 'district_id' => null, 'lat' => 40.2105, 'lng' => 28.9805])->save();
        $k2 = \App\Support\AramaKarti::hazirla($f->fresh());
        $this->assertSame('Nilüfer', $k2['rakip']['ilce']);
        $this->assertTrue($k2['rakip']['ilce_tahmin']);
        $katman2 = collect($k2['rakip']['seviyeler'])->keyBy('kapsam');
        $this->assertSame(['mahalle', 'çevre', 'ilçe', 'il'], $katman2->keys()->all());
        $this->assertSame(5, $katman2['mahalle']['toplam']);
        $this->assertSame('mahalle', $k2['rakip']['kapsam']);
        $this->assertNotNull($k2['bolge']['ilce_30']);
        $f->forceFill(['district' => 'Nilüfer'])->save();
        $this->assertSame(1, $k['ilgi']['ulasamayan_90']);
        $this->assertSame(1, $k['bolge']['il_30']);
        // Sahip bilgileri kaydedilir ve kartta görünür; boş gönderilince silinir
        $this->post(route('admin.crm.owner-profile', $f), ['ad' => 'Ayşe Yılmaz', 'ilgi' => 'Bahçecilik, Bursaspor', 'kisisel' => ''])
            ->assertRedirect(route('admin.crm.call-card', $f).'#sahip');
        $this->assertSame(['ad' => 'Ayşe Yılmaz', 'ilgi' => 'Bahçecilik, Bursaspor'], \Illuminate\Support\Arr::except($f->fresh()->sahip_profili, 'guncelleme'));
        $this->get(route('admin.crm.call-card', $f))->assertSee('Bahçecilik, Bursaspor', false)->assertSee(rawurlencode('"Ayşe Yılmaz"'), false);
        $this->post(route('admin.crm.owner-profile', $f), ['ad' => '', 'ilgi' => '']);
        $this->assertNull($f->fresh()->sahip_profili);
        // Görüşme notu karttan kaydedilir, geçmişte görünür
        $this->from(route('admin.crm.call-card', $f))->post(route('admin.crm.store-note', $f), ['status' => 'interested', 'note' => 'Yeni şube düşünüyor'])->assertRedirect();
        $this->get(route('admin.crm.call-card', $f))->assertSee('Yeni şube düşünüyor', false);
        // Sağlık kuruluşunda da paketler görünür (uyarıyla)
        $this->assertNotNull(\App\Support\AramaKarti::hazirla($this->rehabFacility->fresh())['teklif']);
    }

    // 30 Ekim 2026: adminin ayrıntılı CRM'i - pazarlamacıyla aynı notlar, kapsam/arama/kim filtresi.
    public function test_admin_crm_site_sozlesmesi_whatsapp(): void
    {
        $f = $this->rehabFacility;
        $f->update(['is_claimed' => false, 'is_broker_managed' => false, 'is_subscribed' => false, 'phone' => '0532 777 88 99', 'phone_type' => 'mobile']);
        $this->withSession(['admin_id' => $this->admin->id]);
        $this->get('/admin/crm?group=all')->assertOk()->assertSee('Site sözleşmesi gönder', false)->assertSee(route('admin.crm.contract', $f), false);
        $r = $this->post(route('admin.crm.contract', $f), ['paket' => 'Profesyonel Site', 'ucret' => '14.900']);
        $r->assertRedirect();
        $hedef = $r->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/905327778899?text=', $hedef);
        $metin = rawurldecode(substr($hedef, strpos($hedef, '=') + 1));
        foreach (['Sayın '.$f->name, 'İlk yıl 14.900 ₺ (KDV dahil)', 'yıllık yenileme ücreti', 'alan adını satan firmanın kurallarına', 'vergi dairesi', 'Okudum, kabul ediyorum', '24 saat', 'Güven Bakım ve Danışmanlık Hizmetleri'] as $parca) {
            $this->assertStringContainsString($parca, $metin);
        }
        $not = \App\Models\FacilityMarketingNote::where('facility_id', $f->id)->first();
        $this->assertTrue($not->sozlesme);
        // Görüşme sayısına katılmaz, geçmişte görünür, silinemez.
        $this->post(route('admin.crm.store-note', $f), ['status' => 'called'])->assertRedirect();
        $this->get('/admin/crm?group=all')->assertSee('<b>1</b><span>☎️ Bugün tüm görüşmeler', false)->assertSee('Site sözleşmesi WhatsApp', false)
            ->assertDontSee(route('admin.crm.destroy-note', [$f, $not->id]), false);
        $this->post(route('admin.crm.destroy-note', [$f, $not->id]))->assertSessionHas('error');
        $this->assertDatabaseHas('facility_marketing_notes', ['id' => $not->id]);
        // Geçersiz paket / ücret reddedilir.
        $this->post(route('admin.crm.contract', $f), ['paket' => 'Uydurma', 'ucret' => '1'])->assertSessionHasErrors('paket');
        $this->post(route('admin.crm.contract', $f), ['paket' => 'Standart Site', 'ucret' => 'abc'])->assertSessionHasErrors('ucret');

        // Doktor paketleri hekim paket fiyatlarından gelir.
        $e = \App\Models\Expert::create(['name' => 'Dr. Soz Test', 'slug' => 'dr-soz-test', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'phone' => '0533 111 22 33', 'is_published' => true]);
        $r = $this->post(route('admin.crm.doctors.contract', $e), ['paket' => 'Profesyonel Site', 'ucret' => '12.900']);
        $this->assertStringStartsWith('https://wa.me/905331112233?text=', $r->headers->get('Location'));
        $this->assertTrue(\App\Models\ExpertMarketingNote::where('expert_id', $e->id)->first()->sozlesme);
    }

    public function test_admin_crm_gorusme_kaydi_silme_tek_kayit_korunur(): void
    {
        $f = $this->rehabFacility;
        $f->update(['is_claimed' => false, 'is_broker_managed' => false, 'is_subscribed' => false, 'phone' => '0532 777 88 99', 'phone_type' => 'mobile']);
        $this->withSession(['admin_id' => $this->admin->id]);
        $this->post(route('admin.crm.store-note', $f), ['status' => 'called', 'note' => 'İlk görüşme'])->assertRedirect();
        $ilk = \App\Models\FacilityMarketingNote::where('facility_id', $f->id)->first();
        // Tek kayıt: buton yok, sunucu da silmez.
        $this->get('/admin/crm?group=all')->assertDontSee(route('admin.crm.destroy-note', [$f, $ilk->id]), false);
        $this->post(route('admin.crm.destroy-note', [$f, $ilk->id]))->assertSessionHas('error');
        $this->assertDatabaseHas('facility_marketing_notes', ['id' => $ilk->id]);
        // İkinci kayıt eklenince silinebilir; sonuncu silinirse durum bir öncekine döner.
        $this->post(route('admin.crm.store-note', $f), ['status' => 'price_requested', 'note' => 'Tekrar kayıt'])->assertRedirect();
        $ikinci = \App\Models\FacilityMarketingNote::where('facility_id', $f->id)->latest('id')->first();
        $this->get('/admin/crm?group=all')->assertSee(route('admin.crm.destroy-note', [$f, $ikinci->id]), false);
        $this->post(route('admin.crm.destroy-note', [$f, $ikinci->id]))->assertSessionHas('success');
        $this->assertDatabaseMissing('facility_marketing_notes', ['id' => $ikinci->id]);
        $this->assertSame('called', $f->fresh()->marketing_status);
        // Başka kurumun kaydı bu kurum adresinden silinemez.
        $this->post(route('admin.crm.destroy-note', [$f, 999999]))->assertNotFound();

        // Doktor tarafı.
        $e = \App\Models\Expert::create(['name' => 'Dr. Sil Test', 'slug' => 'dr-sil-test', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk Doktoru', 'city_id' => $this->city->id, 'phone' => '0532 111 22 33', 'is_published' => true]);
        $this->post(route('admin.crm.doctors.store-note', $e), ['status' => 'called'])->assertRedirect();
        $this->post(route('admin.crm.doctors.store-note', $e), ['status' => 'called'])->assertRedirect();
        $son = \App\Models\ExpertMarketingNote::where('expert_id', $e->id)->latest('id')->first();
        $this->post(route('admin.crm.doctors.destroy-note', [$e, $son->id]))->assertSessionHas('success');
        $kalan = \App\Models\ExpertMarketingNote::where('expert_id', $e->id)->first();
        $this->post(route('admin.crm.doctors.destroy-note', [$e, $kalan->id]))->assertSessionHas('error');
        $this->assertSame(1, \App\Models\ExpertMarketingNote::where('expert_id', $e->id)->count());
    }

    public function test_admin_crm_lists_calls_and_shares_notes_with_marketers(): void
    {
        $marketer = \App\Models\Marketer::create(['name' => 'Pazarlamaci K', 'phone' => '05559998855', 'password' => Hash::make('x'), 'is_active' => true]);
        $f = $this->rehabFacility;
        $f->update(['is_claimed' => false, 'is_broker_managed' => false, 'is_subscribed' => false, 'phone' => '0532 777 88 99', 'phone_type' => 'mobile']);
        $f->refresh();
        $admin = ['admin_id' => $this->admin->id];

        $this->withSession($admin)->get('/admin/crm')->assertOk()->assertSee($f->name, false)->assertSee('💬 WhatsApp', false)
            ->assertSee('Hiç aranmadı', false)->assertSee('CRM — Arama Listem', false);
        $this->get('/admin/crm?ara=7778899')->assertOk()->assertSee($f->name, false);
        $this->get('/admin/crm?ara=boyle-bir-kurum-yok')->assertOk()->assertDontSee('id="k'.$f->id.'"', false);

        // Admin notu: admin_id dolu, marketer_id boş; kayıt durumu güncellenir.
        $this->post(route('admin.crm.store-note', $f), ['status' => 'price_requested', 'note' => 'Admin aradı, fiyat istedi', 'contact_name' => 'Müdür Ali', 'contact_role' => 'mudur',
            'callback_at' => now()->addDay()->format('Y-m-d H:i')])->assertRedirect();
        $not = \App\Models\FacilityMarketingNote::where('facility_id', $f->id)->latest('id')->first();
        $this->assertSame($this->admin->id, (int) $not->admin_id);
        $this->assertNull($not->marketer_id);
        $this->assertSame('price_requested', $f->fresh()->marketing_status);
        $this->get('/admin/crm?group=price_requested&kim=ben')->assertOk()->assertSee($f->name, false)->assertSee('Admin aradı, fiyat istedi', false);
        $this->get('/admin/crm?kim=hic')->assertOk()->assertDontSee('id="k'.$f->id.'"', false);
        // Randevuyu kapat.
        $this->post(route('admin.crm.store-note', $f), ['status' => 'called', 'randevu_kapat' => '1'])->assertRedirect();
        // Aynı kuruma 2 dakika içinde düşen ikinci not = tek görüşme (2 Kasım 2026 hatası: 4 görüşme 5 görünüyordu);
        // daha sonraki bir saatte yapılan görüşme ise ayrıca sayılır.
        $this->get('/admin/crm')->assertSee('<b>1</b><span>☎️ Bugün tüm görüşmeler', false)->assertSee('<b>1</b><span>🛡️ Bugün sizin görüşmeleriniz', false);
        \App\Models\FacilityMarketingNote::where('facility_id', $f->id)->latest('id')->first()->forceFill(['created_at' => now()->addMinutes(30)])->save();
        $this->get('/admin/crm')->assertSee('<b>2</b><span>☎️ Bugün tüm görüşmeler', false);
        $this->assertNull($f->fresh()->marketing_callback_at);
        $this->flushSession();

        // Pazarlamacı ekranı eskisi gibi çalışır ve adminin notunu görür.
        $this->withSession(['marketer_id' => $marketer->id])->get('/pazarlamaci/crm?group=all')->assertOk()->assertSee('Admin aradı, fiyat istedi', false);
        $this->flushSession();

        // Kapsam: sahiplenilmiş kurum ön kayıtlı listesinde yok, "Sahiplenilmiş"te var.
        $f->update(['is_claimed' => true]);
        $this->withSession($admin)->get('/admin/crm?group=all')->assertOk()->assertDontSee('id="k'.$f->id.'"', false);
        $this->get('/admin/crm?group=all&musteri=sahipli')->assertOk()->assertSee('id="k'.$f->id.'"', false);

        // Doktorlar.
        $e = \App\Models\Expert::create(['name' => 'Crm Doktor', 'slug' => 'crm-doktor', 'title' => 'Dr.', 'branch' => 'Dahiliye', 'branch_label' => 'Dahiliye',
            'city_id' => $this->city->id, 'phone' => '0533 444 55 66', 'is_published' => true]);
        $this->get('/admin/crm/doktorlar')->assertOk()->assertSee('Dr. Crm Doktor', false)->assertSee('İlgilendiği paket', false);
        $this->get('/admin/crm/doktorlar')->assertSee('Görüşme rehberi', false)->assertSee('yani ayda yaklaşık 600 ₺', false);
        $this->post(route('admin.crm.guide'), ['rehber' => "## Yeni Başlık
\"Selam Hocam\"
! dikkat **önemli**
- madde {temel_fiyat}"])->assertRedirect();
        $this->get('/admin/crm/doktorlar')->assertSee('Yeni Başlık', false)->assertSee('<b>önemli</b>', false)->assertSee('• madde 6.900 ₺ / yıl', false)->assertDontSee('Doktortakvimi', false);
        $this->post(route('admin.crm.guide'), ['rehber' => '<script>alert(1)</script>'])->assertRedirect();
        $this->get('/admin/crm/doktorlar')->assertDontSee('<script>alert(1)</script>', false);
        $this->post(route('admin.crm.guide'), ['varsayilan' => '1'])->assertRedirect();
        $this->get('/admin/crm/doktorlar')->assertSee('Doktortakvimi', false);
        // Kurum rehberi: ayrı metin, sağlık kuruluşu uyarısı, ayrı kaydedilir.
        $this->get('/admin/crm')->assertSee('kurum yöneticisiyle konuşurken', false)->assertSee('İlk 15 saniye', false)->assertDontSee('Doktortakvimi', false);
        $this->get('/admin/crm?category=bireysel-fizyoterapist')->assertSee('bu kurumlara üyelik teklif edilmez', false);
        $this->post(route('admin.crm.guide'), ['tur' => 'kurum', 'rehber' => "## Kurum Özel
Metin {standart_fiyat}"])->assertRedirect();
        $this->get('/admin/crm')->assertSee('Kurum Özel', false)->assertDontSee('İlk 15 saniye', false);
        $this->get('/admin/crm/doktorlar')->assertDontSee('Kurum Özel', false);
        $this->post(route('admin.crm.guide'), ['tur' => 'kurum', 'varsayilan' => '1'])->assertRedirect();
        $this->get('/admin/crm')->assertSee('İlk 15 saniye', false);
        $this->post(route('admin.crm.doctors.store-note', $e), ['status' => 'interested', 'package_interest' => 'standart_site'])->assertRedirect();
        $this->assertSame('interested', $e->fresh()->marketing_status);
        $this->assertSame($this->admin->id, (int) \App\Models\ExpertMarketingNote::where('expert_id', $e->id)->value('admin_id'));
        $this->get('/admin/crm/doktorlar?group=interested')->assertOk()->assertSee('Crm Doktor', false)->assertSee('🛡️', false);
        $this->get(route('admin.marketers.conversations', ['tur' => 'doktor']))->assertOk()->assertSee('Admin', false);
    }

    // 30 Ekim 2026: hekim site paketleri sayfası, admin fiyatları, demo bağlantıları.
    public function test_doctor_package_page_prices_and_demo_links(): void
    {
        $this->get('/hekim-site-paketleri')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('En çok tercih edilen', false)->assertSee('12.900 ₺ / yıl', false)->assertSee('21.900 ₺ / yıl', false)
            ->assertSee('ücretsiz ve alfabetiktir', false)->assertDontSee('Kendi sitemde gör', false)->assertDontSee('KDV', false);

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/doktor-siteleri')->assertOk()->assertSee('Paket fiyatları', false);
        $this->post(route('admin.expert-websites.package-prices'), ['fiyat' => ['temel' => '5.900 ₺ / yıl', 'profesyonel' => '11.900 ₺ / yıl', 'prestij' => '19.900 ₺ / yıl']])->assertRedirect();
        $this->assertSame('11.900 ₺ / yıl', \App\Http\Controllers\Public\HekimPaketController::fiyat('profesyonel'));

        $e = \App\Models\Expert::create(['name' => 'Paket Doktor', 'slug' => 'paket-doktor', 'title' => 'Dr.', 'branch' => 'Dahiliye', 'branch_label' => 'Dahiliye',
            'city_id' => $this->city->id, 'phone' => '0533 444 55 77', 'is_published' => true]);
        $r = $this->get('/admin/doktor-siteleri/'.$e->id.'/demo?islem=whatsapp');
        $metin = rawurldecode((string) $r->headers->get('Location'));
        $this->assertStringContainsString('Az önce telefonda görüştüğümüz gibi', $metin);
        $this->assertStringContainsString('Paketler ve fiyatlar:', $metin);
        $ds = \App\Models\ExpertWebsite::where('expert_id', $e->id)->first();
        $this->assertStringContainsString('hekim-site-paketleri?d='.$ds->slug.'&k='.$ds->demo_token, $metin);
        $this->flushSession();

        // Demodan gelen doktor: kişisel karşılama + her paketi kendi sitesinde görür; demo şeridinde paket bağlantısı.
        $this->get('/hekim-site-paketleri?d='.$ds->slug.'&k='.$ds->demo_token)->assertOk()->assertSee('Dr. Paket Doktor', false)
            ->assertSee('Kendi sitemde gör', false)->assertSee('demo='.$ds->demo_token.'&amp;tasarim=hareketli', false)->assertSee('11.900 ₺ / yıl', false);
        $this->get('/hekim-site-paketleri?d='.$ds->slug.'&k=yanlis')->assertOk()->assertDontSee('Kendi sitemde gör', false);
        $this->get('/dr/'.$ds->slug.'?demo='.$ds->demo_token.'&tasarim=klasik')->assertOk()->assertSee('Paketleri incele', false);
        $this->get('/dr/'.$ds->slug.'?demo='.$ds->demo_token.'&tasarim=standart')->assertOk()->assertSee('Paketleri incele', false);
    }

    // 30 Ekim 2026: çalışma saatleri kartta özet, detay sayfasında tablo olarak görünür.
    public function test_opening_hours_on_card_and_detail_page(): void
    {
        $f = $this->facilityUser->facility;
        $kart = fn () => view('themes._shared.partials.facility-card', ['facility' => $f->fresh()->load(['category', 'city'])])->render();
        $this->assertStringNotContainsString('🕒', $kart());
        $this->get('/site/bakimevleri/kurumlar/'.$f->slug)->assertOk()->assertDontSee('Çalışma saatleri', false);

        $saat = ['Pazartesi' => '08:30 - 17:30', 'Salı' => '08:30 - 17:30', 'Çarşamba' => '08:30 - 17:30', 'Perşembe' => '08:30 - 17:30',
            'Cuma' => '08:30 - 17:30', 'Cumartesi' => '09:00 - 12:00,13:00 - 16:00', 'Pazar' => 'Kapalı'];
        $f->update(['opening_hours' => $saat, 'opening_hours_fetched_at' => now()]);
        $this->assertSame('Pzt–Cum 08:30–17:30 · Cmt 09:00–12:00, 13:00–16:00 · Paz Kapalı', $f->fresh()->openingHoursSummary());
        // 9 Kasım 2026: kartta gün adı yok, yalnız saat aralığı (bugününki tarayıcıda yazılır).
        $this->assertStringContainsString('js-kart-saat-metin">08:30–17:30<', $kart());
        $this->assertStringNotContainsString('Pzt–Cum', $kart());
        $this->get('/site/bakimevleri/kurumlar/'.$f->slug)->assertOk()->assertSee('Çalışma saatleri', false)->assertSee('Cumartesi', false);

        $f->update(['opening_hours' => array_fill_keys(\App\Models\Facility::GUNLER, '24 saat açık')]);
        $this->assertSame('7 gün 24 saat açık', $f->fresh()->openingHoursSummary());
        // Hepsi kapalı görünen kayıt hatalı sayılır, gösterilmez.
        $f->update(['opening_hours' => array_fill_keys(\App\Models\Facility::GUNLER, 'Kapalı')]);
        $this->assertNull($f->fresh()->openingHoursSummary());
    }

    // 31 Ekim 2026: kalıcı silinen mükerrer kurumun eski adresi yayındaki kuruma 301 ile yönlenir.
    public function test_deleted_duplicate_slug_redirects_to_live_facility(): void
    {
        $f = $this->facilityUser->facility;
        $this->get('/site/bakimevleri/kurumlar/silinen-kopya-kurum')->assertNotFound();
        \Illuminate\Support\Facades\DB::table('facility_slug_redirects')->insert(['old_slug' => 'silinen-kopya-kurum', 'facility_id' => $f->id, 'created_at' => now(), 'updated_at' => now()]);
        $yanit = $this->get('/site/bakimevleri/kurumlar/silinen-kopya-kurum');
        $yanit->assertStatus(301);
        $this->assertStringEndsWith('/kurumlar/'.$f->slug, $yanit->headers->get('Location'));
    }

    // 1 Kasım 2026: bot kalkanı - engelli ağ 403, hız sınırı 429, Googlebot serbest, engeller kayda geçer.
    public function test_bot_kalkani_engelli_ag_ve_hiz_siniri(): void
    {
        config(['bot_kalkani' => array_merge(require config_path('bot_kalkani.php'), ['ip_siniri' => 3, 'ag_siniri' => 100])]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->withServerVariables(['REMOTE_ADDR' => '185.216.75.10'])->get('/site/bakimevibul/')->assertStatus(403);
        $this->assertSame(1, (int) \Illuminate\Support\Facades\DB::table('bot_engel_kayitlari')->where('neden', 'liste')->sum('sayi'));
        $this->assertNotNull(\App\Http\Middleware\BotKalkani::engelliAg('2a02:c206:1234::1'));
        $this->assertNull(\App\Http\Middleware\BotKalkani::engelliAg('88.230.1.1'));

        $ip = ['REMOTE_ADDR' => '88.230.1.1'];
        for ($i = 0; $i < 3; $i++) {
            $this->withServerVariables($ip)->get('/site/bakimevibul/')->assertOk();
        }
        $this->withServerVariables($ip)->get('/site/bakimevibul/')->assertStatus(429);
        $this->withServerVariables($ip)->get('/site/bakimevibul/')->assertStatus(429);
        $this->assertSame(2, (int) \Illuminate\Support\Facades\DB::table('bot_engel_kayitlari')->where('anahtar', '88.230.1.1')->sum('sayi'));
        // aynı IP'den Googlebot kimliğiyle gelen istek sınırlanmaz
        $this->withServerVariables($ip)->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->get('/site/bakimevibul/')->assertOk();
        // admin sayfası engelleri gösterir
        \Illuminate\Support\Facades\Cache::flush();
        $this->actingAsAdminForStats()->get('/admin/site-istatistikleri')->assertOk()->assertSee('Engellenen Botlar')->assertSee('88.230.1.1');
    }

    // 16 Kasım 2026: istenmeyen botlar (ElevenLabs/Semrush/Petal) ve Shanghai263 ağı 403; robots.txt onlara açık ve "girme" der.
    public function test_bot_kalkani_istenmeyen_botlar_ve_shanghai263(): void
    {
        config(['bot_kalkani' => require config_path('bot_kalkani.php')]);
        \Illuminate\Support\Facades\Cache::flush();
        foreach (['Mozilla/5.0 (compatible; ElevenlabsCrawler/1.0; +https://elevenlabs.io/docs/bots)', 'Mozilla/5.0 (compatible; SemrushBot/7~bl; +http://www.semrush.com/bot.html)',
            'Mozilla/5.0 (Linux; Android 7.0;) AppleWebKit/537.36 (HTML, like Gecko) Mobile Safari/537.36 (compatible; PetalBot;+https://webmaster.petalsearch.com/site/petalbot)'] as $ua) {
            $this->withHeader('User-Agent', $ua)->get('/site/bakimevibul/')->assertStatus(403);
        }
        $this->assertSame(3, (int) \Illuminate\Support\Facades\DB::table('bot_engel_kayitlari')->where('neden', 'kotu-bot')->sum('sayi'));
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; SemrushBot/7~bl)')->get('/robots.txt')->assertOk()->assertSee('User-agent: SemrushBot')->assertSee('User-agent: PetalBot');

        $this->assertSame('Shanghai263 veri merkezi (Çin)', \App\Http\Middleware\BotKalkani::engelliAg('202.46.62.16'));
        $this->assertNull(\App\Http\Middleware\BotKalkani::engelliAg('202.46.64.1'));
        $cin = ['REMOTE_ADDR' => '202.46.33.7'];
        $this->withServerVariables($cin)->get('/site/bakimevibul/')->assertStatus(403);
        $this->withServerVariables($cin)->post('/site/bakimevibul/ziyaret')->assertStatus(403);
        // Googlebot ve normal ziyaretçi etkilenmez
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->get('/site/bakimevibul/')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '88.230.1.2'])->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/133.0 Safari/537.36')->get('/site/bakimevibul/')->assertOk();
    }

    // 16 Kasım 2026: ana panelde son 24 saat giriş sayıları (saatlik görevin önbelleğinden).
    public function test_ana_panel_son_24_saat_giris_sayilari(): void
    {
        $saat = array_fill_keys([now()->format('YmdH')], 3);
        \Illuminate\Support\Facades\Cache::forever('google_son24', ['tarih' => now()->toDateTimeString(), 'siteler' => [
            'bakimevleri.com' => ['kisi' => 1234, 'oturum' => 50, 'etk' => 37, 'sayfa' => 126, 'sure' => 900, 'bugun' => 20, 'bot' => 53, 'saat' => $saat],
            'bakimevibul.com' => ['kisi' => 7, 'oturum' => 7, 'etk' => 5, 'sayfa' => 18, 'sure' => 270, 'bugun' => 3, 'bot' => 328, 'saat' => $saat],
            'bakimeviara.com' => ['kisi' => 35, 'oturum' => 35, 'etk' => 26, 'sayfa' => 75, 'sure' => 700, 'bugun' => 9, 'bot' => 0, 'saat' => $saat],
        ]]);
        $this->actingAsAdminForStats()->get('/admin')->assertOk()->assertSee('Son 24 saat:')->assertSee('1.234');
    }

    // 18 Kasım 2026: saatlik grafik şu anki saate kadar uzanır; Google'ın henüz işlemediği saatler "henüz gelmedi" görünür.
    // Aynı gün: Search Console saatlik tıklamaları da (Google'ın kendi ekranındaki rakam) aynı pencereyle toplanır.
    public function test_son_24_saat_penceresi_simdiye_kadar_islenmeyen_saatler_isaretli(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-18 11:47', config('app.timezone')));
        $satir = fn ($saat, $host, $n) => [$saat, $host, 'Turkey', $n, $n, $n, $n * 2, $n * 30];
        $this->mock(\App\Services\GoogleVeriServisi::class, fn ($m) => $m->shouldReceive('rapor')->andReturn([
            $satir('2026111712', 'bakimevleri.com', 5),
            $satir('2026111808', 'bakimevleri.com', 4),
            $satir('2026111809', 'bakimeviara.com', 2),
        ])->shouldReceive('aramaKonsoluSaatlik')->andReturnUsing(fn ($site) => $site === 'bakimevleri.com'
            ? ['saatler' => ['2026111711' => ['tik' => 50, 'gos' => 900], '2026111712' => ['tik' => 7, 'gos' => 300], '2026111808' => ['tik' => 3, 'gos' => 40]], 'eksik' => '2026111804']
            : ['saatler' => [], 'eksik' => null]));
        $v = app(\App\Support\AnalitikPanelVerisi::class)->cekSon24();
        $this->assertEquals('2026111712', $v['bas']);
        $this->assertSame('2026111809', $v['son']);
        $this->assertSame(1, $v['gecikme']);
        $this->assertArrayHasKey('2026111811', $v['siteler']['bakimevleri.com']['saat']);
        $this->assertSame(9, $v['siteler']['bakimevleri.com']['kisi']);   // 17.11 12:00 – 18.11 12:00
        // Search Console: pencere dışındaki 17.11 11:00 sayılmaz; saatlik dizi ve kesinleşmemiş saat tutulur
        $this->assertTrue($v['sc_var']);
        $this->assertSame(10, $v['siteler']['bakimevleri.com']['tik']);
        $this->assertSame(340, $v['siteler']['bakimevleri.com']['gos']);
        $this->assertSame(3, $v['siteler']['bakimevleri.com']['tik_saat']['2026111808']);
        $this->assertSame(0, $v['siteler']['bakimevibul.com']['tik']);
        $this->assertSame('2026111808', $v['sc_son']);
        $this->assertSame('2026111804', $v['sc_eksik']);
        // 20 Kasım 2026: kart rakamları Search Console ekranındaki "24 saat" ile aynı pencere (son saat dahil geriye 23 saat)
        $this->assertSame('2026111710', $v['sc24_bas']);
        $this->assertSame(['tik' => 60, 'gos' => 1240], $v['siteler']['bakimevleri.com']['sc24']);
        // 24 Kasım 2026: grafikler son gelen saatten geriye tam 24 saat (boş sütun yok)
        $gTik = $v['siteler']['bakimevleri.com']['g_tik'];
        $this->assertCount(24, $gTik);
        $this->assertSame('2026111709', (string) array_key_first($gTik));
        $this->assertSame('2026111808', (string) array_key_last($gTik));
        $this->assertSame(3, $gTik['2026111808']);
        $this->assertSame(7, $gTik['2026111712']);
        $gSaat = $v['siteler']['bakimevleri.com']['g_saat'];
        $this->assertCount(24, $gSaat);
        $this->assertSame('2026111809', (string) array_key_last($gSaat));
        $this->assertSame(5, $gSaat['2026111712']);
        $this->assertSame(4, $gSaat['2026111808']);
        \Illuminate\Support\Carbon::setTestNow();
    }

    // 24 Kasım 2026: "Sitelerin Durumu" çizgi grafiği - 24 saat / 7 / 30 / 90 / 365 gün, 3 site ayrı; oran ve sıra ortalama alınır.
    public function test_site_durumu_grafigi_donemleri_ve_olculeri(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-24 10:00', config('app.timezone')));
        $sc = fn ($tarih, $tik, $gos, $sira) => ['keys' => [$tarih], 'clicks' => $tik, 'impressions' => $gos, 'ctr' => 0, 'position' => $sira];
        $ham = ['bas' => '2025-11-24', 'son' => '2026-11-23', 'sc_bas' => '2025-11-22', 'sc_son' => '2026-11-21',
            'gunluk' => [['20261123', 'bakimevleri.com', 40, 30], ['20261122', 'www.bakimevibul.com', 10, 6], ['20261101', 'bakimevleri.com', 5, 5]],
            'sc' => ['bakimevleri.com' => ['gunluk' => [$sc('2026-11-21', 20, 400, 5.0), $sc('2026-11-20', 10, 100, 10.0)]],
                'bakimevibul.com' => ['gunluk' => []], 'bakimeviara.com' => ['gunluk' => [$sc('2026-10-01', 3, 30, 8.0)]]]];
        \Illuminate\Support\Facades\Cache::forever('google_ham_365_son', $ham);
        $saat = ['2026112309' => 2, '2026112408' => 5];
        $sira = ['2026112309' => 4.0, '2026112408' => 10.0];
        $son24 = ['siteler' => ['bakimevleri.com' => ['g_tik' => $saat, 'g_gos' => ['2026112309' => 20, '2026112408' => 80], 'g_sira' => $sira, 'g_saat' => $saat, 'g_etk' => ['2026112309' => 1, '2026112408' => 3]], 'bakimevibul.com' => ['g_tik' => $saat, 'g_gos' => $saat, 'g_saat' => $saat], 'bakimeviara.com' => ['g_tik' => $saat, 'g_gos' => $saat, 'g_saat' => $saat]]];
        $d = app(\App\Support\AnalitikPanelVerisi::class)->durumGrafigi($son24);
        $this->assertSame([1, 7, 30, 90, 180, 365], array_keys($d));
        $this->assertCount(180, $d[180]['tik']['etiket']);
        $this->assertCount(7, $d[7]['tik']['etiket']);
        $this->assertSame('21.11', end($d[7]['tik']['etiket']));
        $this->assertSame(30, $d[7]['tik']['toplam']['bakimevleri.com']);
        $this->assertSame(500, $d[7]['gos']['toplam']['bakimevleri.com']);
        $this->assertSame(6.0, $d[7]['ctr']['toplam']['bakimevleri.com']);   // 30 / 500
        $this->assertSame(6.0, $d[7]['sira']['toplam']['bakimevleri.com']);  // (5*400 + 10*100) / 500
        $this->assertNull($d[7]['sira']['toplam']['bakimevibul.com']);
        $this->assertSame(3, $d[90]['tik']['toplam']['bakimeviara.com']);
        $this->assertSame(0, $d[30]['tik']['toplam']['bakimeviara.com']);
        $this->assertSame(40, $d[7]['giris']['toplam']['bakimevleri.com']);
        $this->assertSame(10, $d[7]['giris']['toplam']['bakimevibul.com']);   // www. kırpılır
        $this->assertSame(35, $d[30]['etk']['toplam']['bakimevleri.com']);
        $this->assertCount(365, $d[365]['giris']['etiket']);
        $this->assertSame(['09:00', '08:00'], $d[1]['tik']['etiket']);
        $this->assertSame(100, $d[1]['gos']['toplam']['bakimevleri.com']);
        // 24 saatte oran, sıra ve etkileşimli ziyaret de var (sıra gösterimle ağırlıklı ortalama)
        $this->assertSame(7.0, $d[1]['ctr']['toplam']['bakimevleri.com']);
        $this->assertSame(8.8, $d[1]['sira']['toplam']['bakimevleri.com']);   // (4*20 + 10*80) / 100
        $this->assertSame([4.0, 10.0], $d[1]['sira']['seri']['bakimevleri.com']);
        $this->assertSame(4, $d[1]['etk']['toplam']['bakimevleri.com']);
        $this->assertSame(['09:00', '08:00'], $d[1]['sira']['etiket']);
        \Illuminate\Support\Carbon::setTestNow();
    }

    // 18 Kasım 2026: ülke geneli fiyat sayfaları + il sayfasında yıl/kurum sayılı başlık, ilçe dağılımı, son güncelleme.
    public function test_ulke_geneli_fiyat_sayfasi_ve_il_sayfasi_seo(): void
    {
        $yil = (string) now()->year;
        $sehir = $this->city;
        // 2 Aralık 2026: 23 Kasım'dan beri kreş fiyat sayfaları yalnız kreş kategorisini sayar (config/brands.php seo_scopes);
        // test kurumu özel eğitimdeydi, ile hiç girmiyordu - kreş kategorisine alındı.
        $f = $this->facilityUser->facility->fresh(['city', 'category']);
        $f->forceFill(['district' => 'Nilüfer', 'rating' => 4.6, 'price_min' => 12000, 'price_max' => 15000, 'city_id' => $sehir->id,
            'facility_category_id' => \App\Models\FacilityCategory::firstOrCreate(['slug' => 'kres-ve-anaokulu'], ['name' => 'Kreş ve Anaokulu', 'brand_scope' => 'cocuk-bakim'])->id])->save();
        $f = $f->fresh(['city', 'category']);
        $bolum = service_section_for_scope($f->category->brand_scope)['slug'];
        $site = ['cocuk' => 'bakimevleri', 'yasli-bakim' => 'bakimevibul', 'rehabilitasyon' => 'bakimeviara'][$bolum];
        config(['piyasa_ucretleri' => ['genel' => null, 'iller' => []]]);   // piyasa özeti kapalı: kurumun girdiği ücret görünür
        \Illuminate\Support\Facades\Cache::flush();

        // Ülke geneli sayfa: başlıkta yıl, ilin kartı ve il sayfasına bağlantı, SSS şeması
        $html = $this->get("/site/{$site}/fiyat-rehberi/{$bolum}")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<title>[^<]*Fiyatları '.$yil.': İllere Göre/u', $html);
        $this->assertStringContainsString('/fiyat-rehberi/'.$bolum.'/'.$sehir->slug, $html);
        $this->assertStringContainsString($sehir->name, $html);
        $this->assertStringContainsString('"FAQPage"', $html);
        $this->assertStringContainsString('12.000 TL', $html);   // yalnız kurumun girdiği ücret
        // Kategoriye göre ülke geneli sayfa
        $this->get("/site/{$site}/fiyat-rehberi/{$bolum}/kategori/".$f->category->slug)->assertOk()->assertSee($f->category->name.' Fiyatları '.$yil, false);
        $this->get("/site/{$site}/fiyat-rehberi/olmayan-bolum")->assertNotFound();

        // İl sayfası: başlıkta yıl + kurum sayısı, ilçe dağılımı, son güncelleme, ülke geneli sayfaya bağlantı
        $il = $this->get("/site/{$site}/fiyat-rehberi/{$bolum}/".$sehir->slug)->assertOk()->getContent();
        // 10 Aralık 2026: kreş il sayfası başlığı "0-2 Yaş ve İlçe İlçe Ücretler" (diğer bölümler eski biçimde).
        // 28 Aralık 2026: başlıkta rakam (kreşte aralık + 0-3 yaş, diğerlerinde ortalama veya resmi aralık) - veri yoksa eski biçim.
        $this->assertMatchesRegularExpression('/<title>[^<]*Fiyatları '.$yil.': (\d+ Kurum, Ücretler ve Yorumlar|0-2 Yaş ve İlçe İlçe Ücretler|Aylık [\d.]+–[\d.]+ TL, 0-3 Yaş|Ort\. [\d.]+ TL, \d+ Kurum)/u', $il);
        $this->assertStringContainsString('İlçelere Göre', $il);
        $this->assertStringContainsString('/fiyat-rehberi/'.$bolum.'/'.$sehir->slug.'/nilufer', $il);
        $this->assertStringContainsString('Son güncelleme:', $il);
        $this->assertStringContainsString('Türkiye geneli', $il);

        // Seçim ekranı ?bolum= ile açılınca asıl adres ülke geneli sayfa; site haritasında ülke geneli sayfa var
        $this->get('/site/bakimevleri/fiyat-rehberi?bolum=cocuk')->assertOk()->assertSee('/fiyat-rehberi/cocuk"', false);
        $this->get('http://bakimevleri.com/sitemap.xml')->assertOk()->assertSee('/fiyat-rehberi/cocuk</loc>', false);
    }

    // 2 Aralık 2026 (SEO fırsatları): ana sayfada "Popüler aramalar", kreş fiyat sayfasında yaşa göre bölüm, uzun adlı kurumda başlık eki.
    public function test_seo_populer_aramalar_yas_bolumu_ve_kisa_baslik(): void
    {
        $sehir = $this->city;
        \Illuminate\Support\Facades\Cache::flush();

        // Ana sayfa: ülke geneli fiyat sayfasına ve il fiyat/liste sayfalarına doğrudan bağlantı (yalnız sitenin kendi bölümü)
        $ana = $this->get('/site/bakimevleri')->assertOk()->getContent();
        $this->assertStringContainsString('Popüler aramalar', $ana);
        $this->assertStringContainsString('Türkiye Geneli Kreş Fiyatları', $ana);
        $this->assertStringContainsString('/fiyat-rehberi/cocuk"', $ana);
        if (in_array($sehir->slug, ['istanbul', 'ankara', 'izmir', 'bursa', 'antalya', 'kocaeli', 'konya', 'gaziantep', 'adana', 'kayseri'], true)) {
            $this->assertStringContainsString($sehir->name.' Kreş Fiyatları', $ana);
            $this->assertStringContainsString('/rehber/cocuk/'.$sehir->slug.'"', $ana);
        }
        $this->assertStringNotContainsString('Huzurevi ve Yaşlı Bakımevi Fiyatları', $ana);

        // Kreş fiyat sayfası: yaşa göre bölüm + SSS şemasında 0-2 yaş sorusu; yaşlı bakımda yok
        $il = $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/'.$sehir->slug)->assertOk()->getContent();
        $this->assertStringContainsString('Yaşa Göre '.$sehir->name.' Kreş Fiyatları (0-2, 0-3 ve 3-6 Yaş)', $il);
        $this->assertStringContainsString('0-2 yaş kreş fiyatları neden daha yüksek?', $il);
        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/'.$sehir->slug)->assertOk()->assertDontSee('Yaşa Göre', false);
        // Ülke geneli kreş sayfasında da yaş bölümü + SSS
        $ulke = $this->get('/site/bakimevleri/fiyat-rehberi/cocuk')->assertOk()->getContent();
        $this->assertStringContainsString('Yaşa Göre Kreş Fiyatları (0-2, 0-3 ve 3-6 Yaş)', $ulke);
        $this->assertStringContainsString('0-3 yaş kreş fiyatları neden daha yüksek?', $ulke);

        // Uzun adlı kurum: ek sığmazsa parantez içi atılır
        $f = $this->facilityUser->facility->fresh(['city', 'category']);
        $f->forceFill(['name' => 'Mini Mavi Akademi (Çocuk Etkinlik ve Oyun Evi)', 'district' => 'Kartal', 'rating' => 5.0])->save();
        $site = ['cocuk' => 'bakimevleri', 'yasli-bakim' => 'bakimevibul', 'rehabilitasyon' => 'bakimeviara'][service_section_for_scope($f->category->brand_scope)['slug']];
        $html = $this->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<title>Mini Mavi Akademi – Kartal: Yorum, Fiyat, Telefon/u', $html);
        // 15 Aralık 2026: ilçeyle ek sığmazsa ilçesiz + ek; küçük harfli ad düzeltilir; açıklamada fiyat bilgisi önde
        $f->forceFill(['name' => 'Cebeci Özel Eğitim ve Rehabilitasyon Merkezi', 'district' => 'Sultangazi', 'rating' => 4.2])->save();
        $html = $this->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<title>Cebeci Özel Eğitim ve Rehabilitasyon Merkezi: Yorum ve Fiyat<\/title>/u', $html);
        $f->forceFill(['name' => 'gülen gözler kreş', 'district' => 'Çankaya', 'rating' => 2.3])->save();
        $html = $this->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<title>Gülen Gözler Kreş – Çankaya: Yorum, Fiyat, Telefon/u', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="Gülen Gözler Kreş, Çankaya\/[^"]*aile puanı\. \d{4} fiyatları, /u', $html);
        $this->assertStringContainsString('0-2 ve 0-3 yaş kreş ücretleri', $il);

        // Ana kategori (kreş ve anaokulu) kopyaları: ülke sayfasının asıl adresi bölüm sayfası; haritada hiçbir kopya yok
        $kres = \App\Models\FacilityCategory::firstOrCreate(['slug' => 'kres-ve-anaokulu'], ['name' => 'Kreş ve Anaokulu', 'brand_scope' => 'cocuk-bakim']);
        $f->forceFill(['facility_category_id' => $kres->id, 'city_id' => $sehir->id])->save();
        \Illuminate\Support\Facades\Cache::flush();
        $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/kategori/kres-ve-anaokulu')->assertOk()
            ->assertSee('<link rel="canonical" href="https://bakimevleri.com/fiyat-rehberi/cocuk">', false);
        $harita = $this->get('http://bakimevleri.com/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/fiyat-rehberi/cocuk/'.$sehir->slug.'</loc>', $harita);
        $this->assertStringNotContainsString('/kategori/kres-ve-anaokulu', $harita);
    }

    // 15 Aralık 2026 (SEO fırsatları): huzurevi / yaşlı bakım evi fiyat sayfaları il sayfasının kopyası; kısa başlık;
    // rehabilitasyonda il rehber başlığı "Fizik Tedavi ve Rehabilitasyon Merkezleri", ana kategori rehber sayfası kopya.
    public function test_huzurevi_fiyat_kopyalari_ve_fizik_tedavi_rehberi(): void
    {
        $sehir = $this->city;
        $f = $this->facilityUser->facility;
        $huzur = \App\Models\FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $f->forceFill(['facility_category_id' => $huzur->id, 'city_id' => $sehir->id])->save();
        \Illuminate\Support\Facades\Cache::flush();

        $il = $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/'.$sehir->slug)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<title>'.preg_quote($sehir->name, '/').' Huzurevi Fiyatları \d{4}: /u', $il);
        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/'.$sehir->slug.'/kategori/huzurevi')->assertOk()
            ->assertSee('<link rel="canonical" href="https://bakimevibul.com/fiyat-rehberi/yasli-bakim/'.$sehir->slug.'">', false)
            // 28 Aralık 2026: kopya kategori sayfası asıl sayfayla yarışmasın - noindex,follow; asıl il sayfası dizinde.
            ->assertSee('<meta name="robots" content="noindex,follow">', false);
        $this->assertStringContainsString('<meta name="robots" content="index,follow">', $il);
        $this->assertStringContainsString('Türkiye geneli huzurevi ve yaşlı bakımevi fiyatları', $il);
        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/kategori/huzurevi')->assertOk()
            ->assertSee('<link rel="canonical" href="https://bakimevibul.com/fiyat-rehberi/yasli-bakim">', false);
        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim')->assertOk()->assertSee('<title>Huzurevi Fiyatları', false);
        $harita = $this->get('http://bakimevibul.com/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/fiyat-rehberi/yasli-bakim/'.$sehir->slug.'</loc>', $harita);
        $this->assertStringNotContainsString('/fiyat-rehberi/yasli-bakim/'.$sehir->slug.'/kategori/huzurevi', $harita);
        $this->assertStringNotContainsString('/fiyat-rehberi/yasli-bakim/kategori/huzurevi<', $harita);

        $fzt = \App\Models\FacilityCategory::firstOrCreate(['slug' => 'fizik-tedavi-ve-rehabilitasyon'], ['name' => 'Fizik Tedavi ve Rehabilitasyon', 'brand_scope' => 'rehabilitasyon']);
        $f->forceFill(['facility_category_id' => $fzt->id])->save();
        \Illuminate\Support\Facades\Cache::flush();
        $this->get('/site/bakimeviara/rehber/rehabilitasyon/'.$sehir->slug)->assertOk()
            // 16 Aralık 2026 SEO çalışmasından beri başlıkta yıl var.
            ->assertSee('<title>'.$sehir->name.' Fizik Tedavi ve Rehabilitasyon Merkezleri '.now()->year, false);
        $this->get('/site/bakimeviara/rehber/rehabilitasyon/'.$sehir->slug.'/kategori/fizik-tedavi-ve-rehabilitasyon')->assertOk()
            ->assertSee('<link rel="canonical" href="https://bakimeviara.com/rehber/rehabilitasyon/'.$sehir->slug.'">', false);
        $harita = $this->get('http://bakimeviara.com/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/rehber/rehabilitasyon/'.$sehir->slug.'</loc>', $harita);
        $this->assertStringNotContainsString('/rehber/rehabilitasyon/'.$sehir->slug.'/kategori/fizik-tedavi-ve-rehabilitasyon', $harita);
    }

    // 2 Aralık 2026 (URL denetimi): ilçe rehber sayfasında ilk 12 kartın dışındaki kurumlar da A-Z listede bağlantılı.
    public function test_ilce_rehberinde_tum_kurumlar_listesi(): void
    {
        $sehir = $this->city;
        $ilce = districts_for_city($sehir->name)[0];
        $kres = \App\Models\FacilityCategory::firstOrCreate(['slug' => 'kres-ve-anaokulu'], ['name' => 'Kreş ve Anaokulu', 'brand_scope' => 'cocuk-bakim']);
        $f = $this->facilityUser->facility;
        $f->forceFill(['city_id' => $sehir->id, 'district' => $ilce, 'facility_category_id' => $kres->id])->save();
        foreach (range(1, 14) as $i) {
            $k = $f->replicate();
            $k->forceFill(['name' => 'Zeytin Kreşi '.$i, 'slug' => 'zeytin-kresi-test-'.$i])->save();
        }
        \Illuminate\Support\Facades\Cache::flush();
        $html = $this->get('/site/bakimevleri/rehber/cocuk/'.$sehir->slug.'/'.\Illuminate\Support\Str::slug($ilce))->assertOk()->getContent();
        $this->assertStringContainsString('Kreşleri: Tüm Liste (A–Z)', $html);
        foreach (range(1, 14) as $i) {
            $this->assertStringContainsString('/kurumlar/zeytin-kresi-test-'.$i.'"', $html);
        }
        // İl sayfasında (ilçesiz) liste yok
        $this->get('/site/bakimevleri/rehber/cocuk/'.$sehir->slug)->assertOk()->assertDontSee('(A–Z)', false);
    }

    // 2 Aralık 2026: kurum performansı son 24 saat / 7 gün / 30 gün (tüm açılışlar + eklenen görüntülemeler); kutuyu yalnız yetkili görür.
    public function test_kurum_performansi_pencereleri_ve_yalniz_yetkili_gorur(): void
    {
        $f = $this->facilityUser->facility->fresh(['city', 'category']);
        $olay = fn (string $tur, $zaman) => DB::table('facility_engagement_events')->insert(['facility_id' => $f->id, 'type' => $tur, 'created_at' => $zaman]);
        $olay('view', now()->subHours(2));
        $olay('view', now()->subDays(3));
        $olay('view', now()->subDays(20));
        $olay('view', now()->subDays(40));          // pencere dışı
        $olay('phone_click', now()->subDays(2));
        $olay('phone_intent', now()->subDays(10));
        $olay('whatsapp_click', now()->subHours(1));
        DB::table('facility_view_boosts')->insert([
            ['facility_id' => $f->id, 'date' => now()->toDateString(), 'added' => 4],
            ['facility_id' => $f->id, 'date' => now()->subDays(5)->toDateString(), 'added' => 6],
            ['facility_id' => $f->id, 'date' => now()->subDays(25)->toDateString(), 'added' => 7],
        ]);
        $p = $f->gorunumPencereleri();
        $this->assertSame(1 + 4, $p['24s']['goruntuleme']);
        $this->assertSame(2 + 4 + 6, $p['7g']['goruntuleme']);
        $this->assertSame(3 + 4 + 6 + 7, $p['30g']['goruntuleme']);
        $this->assertSame([0, 1, 2], [$p['24s']['telefon'], $p['7g']['telefon'], $p['30g']['telefon']]);
        $this->assertSame(1, $p['24s']['whatsapp']);

        $site = ['cocuk' => 'bakimevleri', 'yasli-bakim' => 'bakimevibul', 'rehabilitasyon' => 'bakimeviara'][service_section_for_scope($f->category->brand_scope)['slug']];
        // 25 Aralık 2026: kutu herkese görünür; ziyaretçi yalnız görüntülenme satırını görür.
        $this->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()->assertSee('Kurum Performansı')->assertSee('Profil görüntüleme')
            ->assertDontSee('Telefonla ulaşmak isteyen')->assertDontSee('üye olduğunuzda görebilirsiniz')->assertSee('Bu kurumun yetkilisi misiniz?')
            ->assertSee('Son 30 günde ? kez görüntülendi'); // 50'nin altı "?" (25 Aralık 2026)
        $this->withSession(['facility_user_id' => $this->facilityUser->id])->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()
            ->assertSee('Kurum Performansı')->assertSee('Son 30 gün')->assertDontSee('Telefonla ulaşmak isteyen'); // 28 Aralık 2026: yetkili de yalnız görüntülenmeyi görür

        // 25 Aralık 2026: ücretli üye olmayan her kurumda (sahipli / anlaşmalı / denemede dahil) iletişim sayıları "?" görünür.
        $kilitNotu = 'Telefon, WhatsApp ve yol tarifi sayılarını üye olduğunuzda görebilirsiniz.';
        foreach ([['is_claimed' => true], ['is_broker_managed' => true], ['trial_started_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(3)], []] as $durum) {
            $f->update(array_merge(['is_claimed' => false, 'is_broker_managed' => false, 'is_subscribed' => false, 'trial_started_at' => null, 'trial_ends_at' => null], $durum));
            $this->assertTrue($f->fresh()->iletisimSayilariKilitli(), json_encode(array_keys($durum)));
        }
        $this->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()->assertDontSee($kilitNotu);
        $this->get('/site/bakimeviara/kurum-panel/panel')->assertOk()->assertSee('Telefon ve WhatsApp sayıları üyelikle açılır.');
        // 28 Aralık 2026: kurum sayfasındaki kartta yönetici de iletişim satırlarını görmez.
        $this->withSession(['admin_id' => $this->admin->id])->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()->assertDontSee($kilitNotu)->assertDontSee('Yol tarifi alan');
        // Ücretli üye kurum gerçek sayıyı görür.
        $f->update(['is_subscribed' => true, 'subscription_paid_until' => now()->addMonth()]);
        $this->assertFalse($f->fresh()->iletisimSayilariKilitli());
        $this->withSession(['admin_id' => null, 'facility_user_id' => $this->facilityUser->id])->get("/site/{$site}/kurumlar/".$f->slug)->assertOk()->assertDontSee($kilitNotu);
    }

    // 18 Kasım 2026: aile sayıları + şehir dağılımı Kullanıcılar > Aileler sayfasında; konumsuzlar "Şehri bilinmiyor".
    public function test_aileler_sayfasinda_sehir_dagilimi_ve_konum_filtresi(): void
    {
        FamilyUser::create(['registered_brand' => 'bakimevleri', 'name' => 'Konumlu Aile', 'email' => 'konumlu@test.local', 'phone' => '05550000001',
            'password' => Hash::make('Aile12345!'), 'signup_lat' => 40.19, 'signup_lng' => 29.06, 'signup_city_name' => 'Bursa']);

        // 19 Aralık 2026: günlük kontrolün test hesapları listede ve özet sayılarında görünmez; 1 günden eskisi silinir.
        $qa = FamilyUser::create(['registered_brand' => 'bakimevleri', 'name' => 'QATEST Daily Aile', 'email' => 'qatest.daily.bakimevleri.20261216@example.com',
            'phone' => '05320000000', 'password' => Hash::make('Aile12345!'), 'signup_city_name' => 'Bursa']);
        $html = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kullanicilar/aileler')->assertOk()->getContent();
        $this->assertStringContainsString('Şehre Göre Dağılım', $html);
        $this->assertStringNotContainsString('QATEST Daily Aile', $html);
        $this->artisan('platform:cleanup-stale-qa-debris')->assertSuccessful();
        $this->assertDatabaseHas('family_users', ['id' => $qa->id]);
        DB::table('family_users')->where('id', $qa->id)->update(['created_at' => now()->subHours(25)]);
        $aileSayisi = FamilyUser::count();
        $this->artisan('platform:cleanup-stale-qa-debris')->assertSuccessful();
        $this->assertDatabaseMissing('family_users', ['id' => $qa->id]);
        $this->assertSame($aileSayisi - 1, FamilyUser::count());
        $this->assertStringContainsString('Şehri bilinmiyor', $html);
        $this->assertStringContainsString('Haritada gör', $html);
        $this->assertMatchesRegularExpression('/Bursa<\/span>.*?font-black">1</s', $html);

        $sadeceKonumlu = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kullanicilar/aileler?has_location=1')->assertOk()->getContent();
        $this->assertStringContainsString('Konumlu Aile', $sadeceKonumlu);
        $this->assertStringNotContainsString('Demo Aile', $sadeceKonumlu);

        // İstatistikler sayfasında artık yalnız yönlendirme bağlantısı var
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/site-istatistikleri')->assertOk()
            ->assertSee('Kullanıcılar › Aileler', false)->assertDontSee('Kayıt Olan Ailelerin Konumları', false);
    }

    // 18 Kasım 2026: Ocak/Temmuz otomatik yenileme - liste sayfasından yalnız ilçe+fiyat alınır, özet il/ilçe eşiğine uyar.
    public function test_piyasa_ucret_yenile_ozet_hesabi(): void
    {
        $c = new \App\Console\Commands\PiyasaUcretYenile;
        $html = '<p>12 okul bulundu.</p>'
            .'<div>Güneş Kreşi Karşılaştır Nilüfer / Beşevler Mah. Seçildi 20.000 TL - 30.000 TL Hemen İncele</div>'
            .'<div>Ay Kreşi Karşılaştır Nilüfer / Ataevler Mah. Seçildi 26.000 TL Hemen İncele</div>'
            .'<div>Yıldız Kreşi Karşılaştır Osmangazi / Çekirge Mah. Seçildi Hemen İncele</div>';
        $this->assertSame([['Nilüfer', 20000, 30000], ['Nilüfer', 26000, 26000], ['Osmangazi', null, null]], $c->kartlar($html));
        $sehir = $this->city;
        $ilce = districts_for_city($sehir->name)[0];
        $kart = fn ($a) => [$ilce, $a, $a];
        $o = $c->ozetCikar([$sehir->slug => ['sayfalar' => [[$kart(20000), $kart(22000), $kart(24000), $kart(24000), ['X', 30000, 30000], ['X', 1000, 1000], ['X', null, null]]]],
            'yok-il' => ['yok' => true, 'sayfalar' => []]], '2027-01');
        $this->assertSame('2027-01', $o['tarih']);
        $this->assertSame(5, $o['iller'][$sehir->slug]['n'] ?? null);   // 1.000 TL uç değer ve fiyatsız kart sayılmaz
        $this->assertSame(24000, $o['iller'][$sehir->slug]['ort']);
        $this->assertSame(4, $o['iller'][$sehir->slug]['ilceler'][$ilce]['n']);
        $this->assertArrayNotHasKey('yok-il', $o['iller']);
    }

    // 18 Kasım 2026: kreş/anaokulu aylık ücret özeti (config/piyasa_ucretleri.php) - il/ilçe sayfası ve ülke geneli sayfa.
    public function test_kres_piyasa_ucreti_ozeti_fiyat_sayfalarinda(): void
    {
        $sehir = $this->city;
        $yil = (string) now()->year;
        $ilce = districts_for_city($sehir->name)[0];
        config(['piyasa_ucretleri' => ['tarih' => '2026-11', 'genel' => ['n' => 900, 'ort' => 27000, 'medyan' => 25000, 'alt' => 21000, 'ust' => 32000, 'en_az' => 9000, 'en_cok' => 90000],
            'iller' => [$sehir->slug => ['n' => 40, 'ort' => 24500, 'medyan' => 24000, 'alt' => 20000, 'ust' => 28000, 'en_az' => 15000, 'en_cok' => 42000,
                'ilceler' => [$ilce => ['n' => 12, 'ort' => 27500, 'medyan' => 27000, 'alt' => 24000, 'ust' => 31000, 'en_az' => 20000, 'en_cok' => 42000]]]]]]);
        \Illuminate\Support\Facades\Cache::flush();
        // 2 Aralık 2026: ülke geneli kreş sayfasında ilin kartı için ilde en az bir kreş kurumu gerekir (seo_scopes, 23 Kasım).
        $this->facilityUser->facility->forceFill(['city_id' => $sehir->id, 'facility_category_id' => \App\Models\FacilityCategory::firstOrCreate(['slug' => 'kres-ve-anaokulu'], ['name' => 'Kreş ve Anaokulu', 'brand_scope' => 'cocuk-bakim'])->id])->save();

        $il = $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/'.$sehir->slug)->assertOk()->getContent();
        // 10 Aralık 2026: başlıkta ortalama yerine aranan ifadeler; ortalama sayfada, aralık açıklamada.
        // 28 Aralık 2026: başlıkta aralık + 0-3 yaş.
        $this->assertMatchesRegularExpression('/<title>[^<]*Kreş Fiyatları '.$yil.': Aylık 20\.000–28\.000 TL, 0-3 Yaş/u', $il);
        $this->assertStringContainsString('Ortalama 24.500 TL', $il);
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]*ilçe ilçe; çoğu 20\.000 TL – 28\.000 TL arası\. 0-2 ve 0-3 yaş kreş ücretleri/u', $il);
        $this->assertStringContainsString('Size En Yakın Kreşleri Gösterin', $il);
        $this->assertStringContainsString('20.000 TL – 28.000 TL', $il);
        $this->assertStringContainsString('40 özel okulun', $il);
        $this->assertStringContainsString('"FAQPage"', $il);
        $this->assertStringNotContainsString('henüz fiyat bilgisi girilmiş kurum yok', $il);
        // İlçe sayfası: ilçenin kendi özeti; özeti olmayan ilçede il geneli
        $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/'.$sehir->slug.'/'.\Illuminate\Support\Str::slug($ilce))->assertOk()->assertSee('Ortalama 27.500 TL', false)->assertSee($ilce.' Kreşleri ve Fiyatları '.$yil.': ', false)->assertSee('Aylık 24.000–31.000 TL', false);
        // Ülke geneli sayfa
        $this->get('/site/bakimevleri/fiyat-rehberi/cocuk')->assertOk()->assertSee('Ort. 27.000 TL', false)->assertSee('24.500 TL/ay', false);
        // Başka bölümde (yaşlı bakım) ve verisi olmayan ilde gösterilmez
        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/'.$sehir->slug)->assertOk()->assertDontSee('Aylık Ortalama', false);
        \App\Models\City::firstOrCreate(['slug' => 'erzurum'], ['name' => 'Erzurum']);
        $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/erzurum')->assertOk()->assertDontSee('Aylık Ortalama', false);
    }

    // 18 Kasım 2026: SEO fırsatları - Search Console aranan kelime + sayfa verisinden iş yapılabilir listeler.
    public function test_fiyat_ve_rehber_liste_sayfalarinin_2_sayfasi_dizine_alinmaz(): void
    {
        // 28 Aralık 2026: ?page=2… sayfaları ilk sayfayla aynı başlıkla dizine girip aynı aramada asıl sayfayla yarışıyordu.
        $il = $this->childFacility->city->slug;
        foreach (['/site/bakimevleri/fiyat-rehberi/cocuk/'.$il, '/site/bakimevleri/rehber/cocuk/'.$il] as $yol) {
            $ilk = $this->get($yol)->assertOk()->getContent();
            $this->assertStringContainsString('<meta name="robots" content="index,follow">', $ilk, $yol);
            $this->assertStringNotContainsString('– Sayfa', $ilk, $yol);
            $iki = $this->get($yol.'?page=2')->assertOk()->getContent();
            $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $iki, $yol);
            $this->assertMatchesRegularExpression('#<title>[^<]*– Sayfa 2#u', $iki, $yol);
        }
    }

    public function test_seo_firsatlari_listeleri_doktor_haric_eski_adres_bilgi(): void
    {
        // 8 Aralık 2026: listeler yalnız hâlâ var olan kurum adreslerini gösterir.
        $this->facilityUser->facility->update(['slug' => 'ozel-lotus-kres']);
        $this->rehabFacility->update(['slug' => 'avrupa-ada']);
        $satir = fn ($sorgu, $sayfa, $tik, $gos, $sira) => ['keys' => [$sorgu, $sayfa], 'clicks' => $tik, 'impressions' => $gos, 'ctr' => $gos ? $tik / $gos : 0, 'position' => $sira];
        $this->mock(\App\Services\GoogleVeriServisi::class, fn ($m) => $m->shouldReceive('aramaKonsolu')->andReturnUsing(fn ($site) => $site !== 'bakimevleri.com' ? [] : [
            // genel arama, www'lu ve www'suz iki satır -> tek satırda birleşir
            $satir('ankara kreş fiyatları', 'https://bakimevleri.com/fiyat-rehberi/cocuk/ankara', 2, 60, 14),
            $satir('ankara kreş fiyatları', 'https://www.bakimevleri.com/fiyat-rehberi/cocuk/ankara/', 0, 40, 16),
            // 28 Aralık 2026: bölümü başka siteye ait (bakimevibul'a 301 ile giden) sayfa -> listelere girmez, yalnız sayılır
            $satir('ankara huzurevi fiyatları', 'https://bakimevleri.com/fiyat-rehberi/yasli-bakim/ankara', 0, 70, 12),
            // kurum adıyla arama, ilk sayfada ama tıklanmıyor
            $satir('özel lotus kreş selçuklu', 'https://bakimevleri.com/kurumlar/ozel-lotus-kres', 0, 190, 8.3),
            // 21 Aralık 2026: kurum adı yer adıyla aynı ("Lotus" ilçe gibi) -> genel sayılmaz, kurum adı aramasıdır
            $satir('lotus kreş', 'https://bakimevleri.com/kurumlar/ozel-lotus-kres', 0, 120, 4.0),
            // artık kurum olmayan adres (doktor bölümüne taşınmış) -> hiçbir listeye girmez
            $satir('tasinmis fizyoterapist', 'https://bakimevleri.com/kurumlar/tasinmis-fizyoterapist', 0, 900, 6.0),
            // kurum adı, 2. sayfa eşiği
            $satir('avrupa ada rehabilitasyon', 'https://bakimevleri.com/kurumlar/avrupa-ada', 1, 110, 11.9),
            // doktor sayfası: hiçbir listeye girmez
            $satir('diş hekimi ferhat ağın', 'https://bakimevleri.com/doktor/dis-hekimi-ferhat-agin-iKppL', 0, 375, 9.5),
            $satir('istanbul diş hekimi', 'https://bakimevleri.com/uzmanlar/istanbul/dis-hekimligi', 0, 62, 85),
            // eski /site/ adresi: yalnız bilgi
            $satir('duru engelli bakım merkezi', 'https://bakimevleri.com/site/bakimevibul/kurumlar/duru', 0, 486, 11.4),
        ]));
        \App\Models\City::firstOrCreate(['slug' => 'lotus'], ['name' => 'Lotus']);
        $v = app(\App\Support\SeoFirsatlari::class)->cek();
        $x = $v['siteler']['bakimevleri.com'];
        $this->assertCount(1, $x['genel']);
        $this->assertSame(['ankara kreş fiyatları', 100, 2, 14.8], [$x['genel'][0]['sorgu'], $x['genel'][0]['gos'], $x['genel'][0]['tik'], $x['genel'][0]['sira']]);
        $this->assertStringContainsString('İlk sayfada değiliz', $x['genel'][0]['oneri']);
        $this->assertSame(['özel lotus kreş selçuklu', 'lotus kreş'], array_column($x['az_tik'], 'sorgu'));
        $this->assertTrue($x['az_tik'][1]['bekliyor']);
        $this->assertSame(['avrupa ada rehabilitasyon', 'ankara kreş fiyatları'], array_column($x['yakin'], 'sorgu'));   // az_tik'tekiler tekrar edilmez
        $tum = json_encode($x, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('ferhat', $tum);
        $this->assertStringNotContainsString('/uzmanlar/', $tum);
        $this->assertStringNotContainsString('duru', $tum);
        $this->assertSame([1, 486], [$x['yanlis_adres_sayisi'], $x['yanlis_adres_gos']]);
        $this->assertSame([1, 70], [$x['tasinan_sayisi'], $x['tasinan_gos']]);
        $this->assertStringNotContainsString('huzurevi', $tum);

        $html = view('admin.site-stats._seo_firsat', ['seo' => $v, 'gaSite' => 'hepsi', 'kart' => '', 'h2' => '', 'acik' => '',
            'sayi' => fn ($n) => number_format((float) $n, 0, ',', '.'), 'renk' => ['bakimevleri.com' => '#0b5d8c']])->render();
        $this->assertStringContainsString('SEO Fırsatları', $html);
        $this->assertStringContainsString('“ankara kreş fiyatları”', $html);
        $this->assertStringContainsString('beklenen ~', $html);
        $this->assertStringContainsString('486 görünme', $html);
        $this->assertStringContainsString('Yapıldı, sonuç bekleniyor', $html);
    }

    // 18 Kasım 2026: gece açıklama görevi "formu kullanarak" kalıbını tanımadığı için aynı cümleyi her gece ekliyordu.
    public function test_aciklama_form_cumlesi_tekrar_eklenmez_ve_tekrarlar_temizlenir(): void
    {
        $this->assertTrue(\App\Services\ReviewBasedDescriptionGenerator::ctaIceriyorMu('Fiyat için aşağıdaki formu kullanarak kuruma ulaşabilirsiniz.'));
        $this->assertTrue(\App\Services\ReviewBasedDescriptionGenerator::ctaIceriyorMu('Bilgi için aşağıdaki formu kullanabilirsiniz.'));
        $this->assertFalse(\App\Services\ReviewBasedDescriptionGenerator::ctaIceriyorMu('Bahçeli, güvenli bir kreş.'));

        $giris = 'Özel Deneme Kreşi, Selçuklu/Konya bölgesinde hizmet veren bir kurumdur.';
        $cta1 = 'Fiyat ve kontenjan bilgisi almak için aşağıdaki formu kullanarak kuruma doğrudan ulaşabilirsiniz.';
        $cta2 = 'Bu kurum hakkında şu an yeterli yorum bulunmamaktadır. Konya Selçuklu\'deki bu kreş için fiyat ve kontenjan bilgisi almak isterseniz, aşağıdaki formu kullanarak kuruma doğrudan ulaşabilirsiniz.';
        $bozuk = implode("\n\n", [$giris, $cta1, $cta2, $cta2, $cta2, $cta2]);
        $this->assertSame($giris."\n\n".$cta1, \App\Console\Commands\AciklamaTekrarTemizle::temizle($bozuk));

        $f = \App\Models\Facility::query()->whereNull('deleted_at')->first();
        $f->forceFill(['description' => $bozuk, 'is_claimed' => false, 'is_broker_managed' => false])->save();
        $f->googleReviews()->delete();
        // Gece görevi bu kuruma artık yeni cümle eklemez
        app(\App\Services\ReviewBasedDescriptionGenerator::class)->run(50, 0, 3, null, [$f->id]);
        $this->assertSame($bozuk, $f->fresh()->description);
        // Temizleme komutu: önce deneme, sonra gerçek + yedek
        $this->artisan('platform:aciklama-tekrar-temizle')->assertSuccessful();
        $this->assertSame($bozuk, $f->fresh()->description);
        $this->artisan('platform:aciklama-tekrar-temizle --gercek')->assertSuccessful();
        $this->assertSame($giris."\n\n".$cta1, $f->fresh()->description);
    }

    // 1 Kasım 2026: gerçek ziyaretçi sayacı ayrı tutulur; bot dahil sayaç korunur.
    public function test_gercek_ziyaretci_sayaci(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        $this->get('/site/bakimevibul/')->assertOk()->assertSee('bakimevibul\/ziyaret', false);
        $this->post('/site/bakimevibul/ziyaret')->assertNoContent();
        $this->withHeader('User-Agent', 'python-requests/2.31')->post('/site/bakimevibul/ziyaret')->assertNoContent();
        $satir = \App\Models\SiteVisit::where('brand', 'bakimevibul')->whereDate('visit_date', now()->toDateString())->first();
        $this->assertSame(1, (int) $satir->real_count);
        $this->assertGreaterThanOrEqual(1, (int) $satir->count);
        // 15 Kasım 2026: sayaç kartları kaldırıldı (rakamlar Google Analytics'ten); sayfa açılır, bot güvenliği bölümü durur.
        $this->actingAsAdminForStats()->get('/admin/site-istatistikleri')->assertOk()->assertSee('Güvenlik — Bot İzleme');
    }

    private function actingAsAdminForStats()
    {
        return $this->withSession(['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name]);
    }

    // 1 Kasım 2026: bot gözcüsü - şüpheli ağ kaydı, firma uyarısı (bir kez), panelden engelle/kaldır, korumalı ağ.
    public function test_bot_gozcu_uyari_ve_panelden_engelleme(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Http::fake([
            'stat.ripe.net/data/network-info/*' => \Illuminate\Support\Facades\Http::response(['data' => ['asns' => ['64500'], 'prefix' => '203.0.113.0/24']]),
            'stat.ripe.net/data/as-overview/*' => \Illuminate\Support\Facades\Http::response(['data' => ['holder' => 'Ornek Sunucu Ltd']]),
            'stat.ripe.net/data/announced-prefixes/*' => \Illuminate\Support\Facades\Http::response(['data' => ['prefixes' => [['prefix' => '203.0.113.0/24'], ['prefix' => '203.0.113.128/25'], ['prefix' => '2001:db8::/32']]]]),
        ]);
        $klasor = storage_path('framework/testing/gozcu-'.uniqid());
        @mkdir($klasor, 0777, true);
        $gun = now()->format('d/M/Y:H:i:s O');
        $satirlar = '';
        for ($i = 0; $i < 1700; $i++) {
            $satirlar .= '203.0.113.'.($i % 40).' - - ['.$gun.'] "GET /kurumlar?page='.$i.' HTTP/1.1" 200 1000 "-" "Mozilla/5.0 (Windows NT 10.0) Chrome/124.0" "bakimevibul.com"'."\n";
        }
        $satirlar .= '198.51.100.5 - - ['.$gun.'] "GET / HTTP/1.1" 200 1000 "-" "Mozilla/5.0 Chrome/124.0" "bakimevleri.com"'."\n";
        file_put_contents($klasor.'/yedek.bakimevleri.com.access_log', $satirlar);
        \App\Support\TrafikAnaliz::$klasor = $klasor;
        \Illuminate\Support\Facades\Mail::fake();

        $this->artisan('platform:bot-gozcu')->assertSuccessful();
        $this->assertSame(1700, (int) \Illuminate\Support\Facades\DB::table('supheli_aglar')->where('ag', '203.0.113.0/24')->value('supheli'));
        $this->assertSame('Ornek Sunucu Ltd', \Illuminate\Support\Facades\DB::table('supheli_aglar')->where('ag', '203.0.113.0/24')->value('firma'));
        $this->assertSame(1, \App\Models\PlatformNotification::where('type', 'bot_alarm')->where('notifiable_id', $this->admin->id)->count());
        // ikinci çalıştırmada aynı uyarı tekrar gönderilmez
        $this->artisan('platform:bot-gozcu')->assertSuccessful();
        $this->assertSame(1, \App\Models\PlatformNotification::where('type', 'bot_alarm')->where('notifiable_id', $this->admin->id)->count());

        $oturum = ['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name];
        $this->withSession($oturum)->get('/admin/site-istatistikleri')->assertOk()->assertSee('Şüpheli Ağlar')->assertSee('Ornek Sunucu Ltd')->assertSee('Engelle');
        // panelden engelle -> kalkan hemen engeller
        $this->withSession($oturum)->post('/admin/bot-engel', ['asn' => 64500, 'firma' => 'Ornek Sunucu Ltd'])->assertRedirect();
        $this->assertSame([[3405803776, 3405804031]], json_decode(\Illuminate\Support\Facades\DB::table('engelli_aglar')->value('v4'), true));
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->get('/site/bakimevibul/')->assertStatus(403);
        $this->withSession($oturum)->get('/admin/site-istatistikleri')->assertSee('Engelli ✓')->assertSee('Kaldır');
        // kaldır -> erişim geri açılır
        $id = \Illuminate\Support\Facades\DB::table('engelli_aglar')->value('id');
        $this->withSession($oturum)->post('/admin/bot-engel/'.$id.'/kaldir')->assertRedirect();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->get('/site/bakimevibul/')->assertOk();
        // korumalı ağ (Türk Telekom) engellenemez
        $this->withSession($oturum)->post('/admin/bot-engel', ['sorgu' => 'AS9121'])->assertSessionHas('error');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('engelli_aglar')->where('asn', 9121)->count());
        // kalıcı listedeki firma için "engelle" uyarısı gönderilmez
        \Illuminate\Support\Facades\DB::table('bot_alarmlari')->delete();
        \App\Models\PlatformNotification::where('type', 'bot_alarm')->delete();
        config(['bot_kalkani.engelli_aglar' => [['ad' => 'Ornek (AS64500)', 'v4' => [], 'v6' => []]]]);
        $this->artisan('platform:bot-gozcu')->assertSuccessful();
        $this->assertSame(0, \App\Models\PlatformNotification::where('type', 'bot_alarm')->count());
        \App\Support\TrafikAnaliz::$klasor = null;
    }

    // 1 Kasım 2026: HTTP ile gelen istekler HTTPS'e 301 ile yönlenir; https ve acme-challenge hariç.
    public function test_http_istekleri_httpse_yonlendirilir(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $r = $this->get('http://bakimevibul.com/kurumlar?city=bursa');
        $r->assertStatus(301);
        $this->assertSame('https://bakimevibul.com/kurumlar?city=bursa', $r->headers->get('Location'));
        // zaten https olan yönlendirilmez (sonsuz döngü olmaz)
        $this->get('https://localhost/site/bakimevibul/')->assertOk();
        // SSL sertifikası yenilemesi (acme-challenge) http üzerinden çalışmalı
        $this->get('http://bakimevibul.com/.well-known/acme-challenge/dosya')->assertStatus(404);
    }

    // 1 Kasım 2026: doktor çalışma saatleri kart özeti, açılan detay ve doktor sayfasında görünür.
    public function test_doktor_calisma_saatleri_gorunur(): void
    {
        $e = new \App\Models\Expert(['opening_hours' => ['Pazartesi' => '09:00 - 18:00', 'Salı' => '09:00 - 18:00', 'Çarşamba' => '09:00 - 18:00', 'Perşembe' => '09:00 - 18:00', 'Cuma' => '09:00 - 18:00', 'Cumartesi' => '09:00 - 14:00', 'Pazar' => 'Kapalı']]);
        $this->assertSame('Pzt–Cum 09:00–18:00 · Cmt 09:00–14:00 · Paz Kapalı', $e->openingHoursSummary());
        $this->assertSame([], (new \App\Models\Expert(['opening_hours' => array_fill_keys(\App\Models\Expert::GUNLER, 'Kapalı')]))->openingHoursRows());
        $html = view('themes._shared.partials.saat-ozet', ['kayit' => $e])->render().view('themes._shared.partials.saat-tablo', ['kayit' => $e])->render();
        $this->assertStringContainsString('js-kart-saat-metin">09:00–18:00<', $html);
        $this->assertStringContainsString('js-saat-satir', $html);
        $this->assertSame('', trim(view('themes._shared.partials.saat-ozet', ['kayit' => new \App\Models\Expert()])->render()));
    }

    // 9 Kasım 2026: SEO - eski /public/ adresi 301, giriş sayfası ve akışın ileri sayfası noindex, tanıtım cümleleri bölümle eşleşir.
    public function test_seo_denetimi_public_yonlendirme_ve_noindex(): void
    {
        $y = $this->get('/public/fiyat-rehberi/cocuk/sakarya?page=2');
        $y->assertStatus(301);
        $this->assertStringEndsWith('/fiyat-rehberi/cocuk/sakarya?page=2', $y->headers->get('Location'));
        $this->get('/site/bakimevleri/aile/giris')->assertOk()->assertSee('<meta name="robots" content="noindex,follow">', false);
        $this->assertStringContainsString('Kreş', config('brands.brands.bakimevleri.tagline'));
        $this->assertStringContainsString('huzurevi', config('brands.brands.bakimevibul.tagline'));
    }

    // 9 Kasım 2026: her bölümün tek sahibi site - sahip olmayan sitedeki rehber/fiyat/tanı sayfası asıl adres olarak sahibi gösterir.
    // 2 Aralık 2026 (kullanıcı onayı): rehber ve fiyat sayfalarında artık 301 ile sahip siteye yönlendirilir (sayfa numarası korunur).
    public function test_bolum_sahibi_site_asil_adres(): void
    {
        $sehir = $this->city->slug;
        $kanonik = fn ($yanit) => preg_match('/<link rel="canonical" href="([^"]*)"/', $yanit->getContent(), $m) ? html_entity_decode($m[1]) : null;
        $this->get('/site/bakimevibul/rehber/cocuk/'.$sehir)->assertStatus(301)->assertRedirect('https://bakimevleri.com/rehber/cocuk/'.$sehir);
        $this->get('/site/bakimeviara/fiyat-rehberi/cocuk/'.$sehir.'?page=2')->assertStatus(301)->assertRedirect('https://bakimevleri.com/fiyat-rehberi/cocuk/'.$sehir.'?page=2');
        $this->get('/site/bakimevleri/rehber/yasli-bakim/'.$sehir)->assertStatus(301)->assertRedirect('https://bakimevibul.com/rehber/yasli-bakim/'.$sehir);
        $this->get('/site/bakimevleri/fiyat-rehberi/rehabilitasyon')->assertStatus(301)->assertRedirect('https://bakimeviara.com/fiyat-rehberi/rehabilitasyon');
        $this->get('/site/bakimevibul/rehber/cocuk')->assertStatus(301)->assertRedirect('https://bakimevleri.com/rehber/cocuk');
        $this->assertStringEndsWith('/rehber/cocuk/'.$sehir, $kanonik($this->get('/site/bakimevleri/rehber/cocuk/'.$sehir)->assertOk()));
        $this->assertStringStartsWith('https://bakimevleri.com/rehber/cocuk/'.$sehir, (string) $kanonik($this->get('/site/bakimevleri/kurumlar?bolum=cocuk&city='.$sehir)->assertOk()));

        // 8 Aralık 2026: tür süzülmüş liste tür rehberini, bölümsüz liste sitenin kendi bölümünün şehir rehberini gösterir;
        // bölüm seçme ara sayfası arama dışıdır. Kurum sayfası başlığına site adı eklenmez.
        $tur = $this->childCategory->slug;
        $this->assertSame('https://bakimevleri.com/rehber/cocuk/'.$sehir.'/kategori/'.$tur, $kanonik($this->get('/site/bakimevleri/kurumlar?bolum=cocuk&city='.$sehir.'&category='.$tur)->assertOk()));
        $this->assertSame('https://bakimevleri.com/rehber/cocuk/'.$sehir, $kanonik($this->get('/site/bakimevleri/kurumlar?city='.$sehir)->assertOk()));
        $this->get('/site/bakimevleri/kurumlar')->assertOk()->assertSee('<meta name="robots" content="noindex,follow">', false);
        $this->get('/site/bakimevleri/kurumlar?bolum=cocuk')->assertOk()->assertDontSee('content="noindex', false);
        $f = $this->facilityUser->facility->fresh();
        $baslik = preg_match('#<title>([^<]*)</title>#', $this->get('/site/bakimevleri/kurumlar/'.$f->slug)->getContent(), $m) ? $m[1] : '';
        $this->assertStringNotContainsString(' · ', html_entity_decode($baslik));
    }

    // 9 Kasım 2026: kurum sayfası ilçe rehberine bağlanır (metin bağlantısı + breadcrumb kodu).
    public function test_kurum_sayfasi_ilce_rehberine_baglanir(): void
    {
        $f = $this->facilityUser->facility->fresh(['city', 'category']);
        $html = $this->get('/site/bakimevleri/kurumlar/'.$f->slug)->assertOk()->getContent();
        $this->assertStringContainsString('/rehber/', $html);
        $this->assertMatchesRegularExpression('/bölgesindeki tüm [^<]+ →/u', $html);
        // 21 Aralık 2026: adın üstündeki görünür konum satırı.
        $this->assertStringContainsString('<nav aria-label="Konum"', $html);
        $this->assertStringContainsString($f->city->name.' ', $html);
    }

    // 9 Kasım 2026: fiyat sayfasında yalnız resmi ücret bilgisi - İstanbul huzurevi taban-tavanı, tablosu olmayan ilde açıklama, rehabilitasyonda MEB desteği.
    public function test_fiyat_rehberi_resmi_ucret_bilgisi(): void
    {
        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/istanbul')->assertOk()
            ->assertSee('20.250 TL – 106.616 TL', false)->assertSee('İstanbul Aile ve Sosyal Hizmetler İl Müdürlüğü', false);
        \App\Models\City::firstOrCreate(['slug' => 'erzurum'], ['name' => 'Erzurum']);
        $this->get('/site/bakimevibul/fiyat-rehberi/yasli-bakim/erzurum')->assertOk()->assertSee('kamuya açık olarak yayımlanmadığından', false);
        $this->get('/site/bakimeviara/fiyat-rehberi/rehabilitasyon/istanbul')->assertOk()->assertSee('7.748 TL', false);
        $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/istanbul')->assertOk()->assertDontSee('7.748 TL', false)->assertDontSee('>0 TL<', false);
    }

    // 6 Aralık 2026 (ücretsiz deneme planı): yönetici "WhatsApp'tan gönder" → kuruma mail + WhatsApp; kurum bağlantıdan
    // hesap açar → 7 günlük deneme başlar → talebin içeriği açık, ailenin telefonu gizli; sonraki talep kendiliğinden maille gider.
    public function test_kurum_deneme_akisi_whatsapp_mail_hesap_ve_kilit(): void
    {
        Mail::fake();
        $f = $this->rehabFacility;
        $f->forceFill(['phone' => '0532 111 22 33', 'email' => 'kurum-deneme@test.local'])->save();
        $lead = \App\Models\FacilityInterestLead::create([
            'facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Ayşe Yılmaz',
            'phone' => '05447778899', 'message' => 'Annem için fiyat? Numaram 0544 777 88 99', 'source' => 'form',
        ]);

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertSee("WhatsApp'tan Gönder + mail", false)->assertSee('⭐ Gerçek talep', false)->assertSee('✉ Kuruma mail gitmedi', false);
        $cevap = $this->withSession(['admin_id' => $this->admin->id])->post('/admin/ucret-bilgi-talepleri/ilgi/'.$lead->id.'/whatsapp');
        $this->assertStringStartsWith('https://wa.me/905321112233?text=', $cevap->headers->get('Location'));
        Mail::assertSent(\App\Mail\KurumTalepDavetMail::class, fn ($m) => $m->hasTo('kurum-deneme@test.local'));
        $lead->refresh();
        $this->assertNotNull($lead->admin_whatsapp_at);
        $this->assertNotNull($lead->kurum_mail_at);

        // Maildeki bağlantıyla hesap açılır (mail kanalı + aynı mail = doğrulanmış), deneme başlar.
        $davetMail = null;
        Mail::assertSent(\App\Mail\KurumTalepDavetMail::class, function ($m) use (&$davetMail) { $davetMail = $m; return true; });
        $yol = parse_url($davetMail->baglanti, PHP_URL_PATH);
        $this->get($yol)->assertOk()->assertSee('Ücretsiz Denemeyi Başlat')->assertDontSee('05447778899');
        $this->post($yol, [
            'name' => 'Kurum Yetkili', 'phone' => '05321112233', 'email' => 'kurum-deneme@test.local',
            'password' => 'Deneme12345', 'password_confirmation' => 'Deneme12345', 'kvkk' => '1',
        ])->assertRedirect();
        $f->refresh();
        $this->assertTrue($f->isTrialActive());
        $hesap = FacilityUser::where('email', 'kurum-deneme@test.local')->first();
        $this->assertNotNull($hesap->email_verified_at);
        $this->get($yol)->assertOk()->assertSee('geçersiz', false);

        // Panel: deneme süresinde talebin tamamı açık (ad, mesaj, telefon) - kullanıcı kararı 6 Aralık 2026.
        $this->withSession(['facility_user_id' => $hesap->id])->get('/site/bakimevleri/kurum-panel/talepler')
            ->assertOk()->assertSee('Ayşe Yılmaz')->assertSee('0544 777 88 99')->assertSee('wa.me/905447778899', false);

        // Deneme bittikten sonra gelen talep kilitli; denemede açılan açık kalır.
        $f->forceFill(['trial_started_at' => now()->subDays(8), 'trial_ends_at' => now()->subDay()])->save();
        $lead->forceFill(['created_at' => now()->subDays(3)])->save();
        $kilitli = \App\Models\FacilityInterestLead::create([
            'facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Gizli Veli', 'phone' => '05001112233', 'source' => 'form',
        ]);
        $this->withSession(['facility_user_id' => $hesap->id])->get('/site/bakimevleri/kurum-panel/talepler')
            ->assertOk()->assertSee('Ayşe Yılmaz')->assertDontSee('Gizli Veli')->assertDontSee('05001112233')->assertSee('üyelikte açılır');
        $kilitli->delete();
        $f->forceFill(['trial_started_at' => now(), 'trial_ends_at' => now()->addDays(7)])->save();

        // Sonraki talep kendiliğinden kuruma maille bildirilir.
        $yeni = \App\Models\FacilityInterestLead::create([
            'facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Mehmet Kaya', 'phone' => '05009998877', 'source' => 'form',
        ]);
        \App\Support\KurumTalepBildirimi::yeniTalepBildir($yeni);
        Mail::assertSent(\App\Mail\KurumYeniTalepMail::class, fn ($m) => $m->hasTo('kurum-deneme@test.local'));

        // Bildirim iptal bağlantısı: yanlış imza 404, doğru imza kapatır; sonra mail gitmez.
        $this->get('/site/bakimevleri/kurum-bildirim-iptal/'.$f->id.'/yanlis')->assertNotFound();
        $this->get('/site/bakimevleri/kurum-bildirim-iptal/'.$f->id.'/'.\App\Support\KurumTalepBildirimi::iptalImzasi($f->id))->assertOk()->assertSee('Bildirimler kapatıldı');
        $this->assertFalse(\App\Support\KurumTalepBildirimi::kurumaMail($yeni->fresh(), 'mail'));
        $this->assertSame('kurum bildirim istemiyor', $yeni->fresh()->kurum_mail_hata);
    }

    // 6 Aralık 2026 (ücretsiz deneme planı): sabit hatlı kurum - yalnız "İşlem yapıldı" (mail gider); günde en fazla 5 mail.
    public function test_kurum_deneme_sabit_hat_islem_yapildi_ve_gunluk_sinir(): void
    {
        Mail::fake();
        $f = $this->rehabFacility;
        $f->forceFill(['phone' => '0212 444 55 66', 'email' => 'sabit@test.local'])->save();
        $talepler = collect(range(1, 6))->map(fn ($i) => \App\Models\FacilityInterestLead::create([
            'facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Veli '.$i, 'phone' => '0500000000'.$i, 'source' => 'form',
        ]));
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertDontSee("WhatsApp'tan Gönder", false)->assertSee('İşlem Yapıldı (mail gönder)', false);
        foreach ($talepler as $t) {
            $this->withSession(['admin_id' => $this->admin->id])->post('/admin/ucret-bilgi-talepleri/ilgi/'.$t->id.'/islem-yapildi')->assertRedirect();
        }
        Mail::assertSentCount(5);
        // Sabit hatlı kuruma WhatsApp bağlantısı açılmaz (doğrudan istekle de).
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/ucret-bilgi-talepleri/ilgi/'.$talepler->first()->id.'/whatsapp')->assertRedirect();
        $this->assertNull($talepler->first()->fresh()->admin_whatsapp_at);
        $this->assertSame('günlük 5 mail sınırı doldu', $talepler->last()->fresh()->kurum_mail_hata);
        $this->assertNotNull($talepler->last()->fresh()->admin_islem_at);
    }

    // 6 Aralık 2026 (deneme planı 4. adım): aile "benzer kurumlara da sor" derse talep en yakın 3 benzer kuruma kopyalanır
    // (toplam 4); önce aynı ilçe, sahipli/anlaşmalı/başka il/başka tür kurum seçilmez; kutu kaldırılırsa kopya yok.
    // 10 Aralık 2026: Ücret ve Bilgi Talepleri filtreleri birlikte çalışır, eski kayıtlar da bulunur, işlem sonrası yer korunur.
    public function test_ucret_bilgi_talepleri_filtreleri_birlikte_calisir(): void
    {
        $bursa = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $bursaKurum = $this->facility('Filtre Bursa Kurum', $this->rehabCategory, false);
        $bursaKurum->forceFill(['city_id' => $bursa->id, 'phone' => '05321112233'])->save();
        $istKurum = $this->facility('Filtre Istanbul Kurum', $this->rehabCategory, false);

        $yeni = fn (Facility $k, string $ad, array $ek = []) => tap(\App\Models\FacilityInterestLead::create($ek + ['facility_id' => $k->id, 'full_name' => $ad, 'phone' => '0555 111 22 33', 'source' => 'form', 'brand' => 'bakimevleri']));
        $yeni($bursaKurum, 'Bursa Arayan Veli', ['source' => 'arama']);
        $yeni($bursaKurum, 'Bursa Islenmis Veli', ['sent_to_facility_at' => now()]);
        $eski = $yeni($istKurum, 'Cok Eski Veli', ['message' => 'eski kış talebi']);
        $eski->forceFill(['created_at' => now()->subYear()])->save();
        // Eski 500 kayıt sınırını aşacak kadar yeni kayıt.
        foreach (range(1, 505) as $n) {
            \App\Models\FacilityInterestLead::create(['facility_id' => $istKurum->id, 'full_name' => 'Dolgu '.$n, 'phone' => '05550000000', 'brand' => 'bakimevleri']);
        }

        $admin = $this->withSession(['admin_id' => $this->admin->id]);
        $admin->get('/admin/ucret-bilgi-talepleri?il='.$bursa->id)->assertOk()
            ->assertSee('Bursa Arayan Veli')->assertSee('Bursa Islenmis Veli')->assertDontSee('Dolgu 1')->assertSee('<strong>2</strong> talep bulundu', false);
        $admin->get('/admin/ucret-bilgi-talepleri?il='.$bursa->id.'&islem=bekleyen&kaynak=arama')->assertOk()
            ->assertSee('Bursa Arayan Veli')->assertDontSee('Bursa Islenmis Veli');
        $admin->get('/admin/ucret-bilgi-talepleri?q=kış talebi')->assertOk()->assertSee('Cok Eski Veli')->assertSee('<strong>1</strong> talep bulundu', false);
        $admin->get('/admin/ucret-bilgi-talepleri?q=Cok+Eski&tarih=30')->assertOk()->assertDontSee('Cok Eski Veli');
        $admin->get('/admin/ucret-bilgi-talepleri?q=Filtre+Bursa&scope=islem_yapildi')->assertOk()->assertSee('Bursa Islenmis Veli')->assertDontSee('Bursa Arayan Veli');
        $admin->get('/admin/ucret-bilgi-talepleri?durum=tel_yok&q=Veli')->assertOk()->assertSee('Cok Eski Veli')->assertDontSee('Bursa Arayan Veli');
        $admin->get('/admin/ucret-bilgi-talepleri?talep=teklif&q=Veli')->assertOk()->assertSee('<strong>0</strong> talep bulundu', false);
        $admin->get('/admin/ucret-bilgi-talepleri?page=17')->assertOk()->assertSee('Cok Eski Veli')->assertSee('data-yer-koru', false);
    }

    public function test_benzer_kurumlara_da_sor_en_yakin_uc_kuruma_kopyalar(): void
    {
        $f = $this->rehabFacility;
        $f->forceFill(['district' => 'Kadıköy', 'lat' => 40.99, 'lng' => 29.03])->save();
        $ayniIlce = $this->facility('Benzer Ayni Ilce', $this->rehabCategory, false);
        $ayniIlce->forceFill(['district' => 'Kadıköy', 'lat' => 41.20, 'lng' => 29.30])->save();
        $yakin = $this->facility('Benzer Yakin', $this->rehabCategory, false);
        $yakin->forceFill(['district' => 'Üsküdar', 'lat' => 41.00, 'lng' => 29.04])->save();
        $orta = $this->facility('Benzer Orta', $this->rehabCategory, false);
        $orta->forceFill(['district' => 'Ataşehir', 'lat' => 41.05, 'lng' => 29.10])->save();
        $uzak = $this->facility('Benzer Uzak', $this->rehabCategory, false);
        $uzak->forceFill(['district' => 'Silivri', 'lat' => 41.07, 'lng' => 28.25])->save();
        $anlasmali = $this->facility('Benzer Anlasmali', $this->rehabCategory, false);
        $anlasmali->forceFill(['district' => 'Kadıköy', 'is_broker_managed' => true])->save();

        $sayfa = '/site/bakimevleri/kurumlar/'.$f->slug;
        $this->get($sayfa)->assertOk()->assertSee('Talebim bölgemdeki benzer 3 kuruma da iletilsin', false)->assertSee('name="benzer_kurumlar" value="1" checked', false);
        $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', [
            'facility_id' => $f->id, 'full_name' => 'Benzer Veli', 'phone' => '0555 123 45 67', 'benzer_kurumlar' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $asil = \App\Models\FacilityInterestLead::where('facility_id', $f->id)->where('full_name', 'Benzer Veli')->firstOrFail();
        $kopyalar = \App\Models\FacilityInterestLead::where('benzer_kaynak_id', $asil->id)->get();
        $this->assertSame(4, \App\Models\FacilityInterestLead::where('full_name', 'Benzer Veli')->count());
        $this->assertEqualsCanonicalizing([$ayniIlce->id, $yakin->id, $orta->id], $kopyalar->pluck('facility_id')->all());
        $this->assertTrue($kopyalar->every(fn ($k) => $k->source === 'benzer' && $k->phone === '0555 123 45 67'));

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertSee('🔁 Benzer kurum kopyası — asıl talep: '.$f->name, false)->assertSee('+ 3 benzer kuruma iletildi', false)->assertSee('Ücretsiz deneme özeti');
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri?scope=benzer')->assertOk()->assertSee('Benzer Ayni Ilce')->assertDontSee('⭐ Gerçek talep — ailenin', false);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurum-ilgi-talepleri')->assertRedirect();

        // Kutu kaldırılırsa (gizli alan 0) kopya açılmaz.
        $this->flushSession();
        $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', [
            'facility_id' => $f->id, 'full_name' => 'Tek Veli', 'phone' => '0555 765 43 21', 'benzer_kurumlar' => '0',
        ])->assertRedirect();
        $this->assertSame(1, \App\Models\FacilityInterestLead::where('full_name', 'Tek Veli')->count());
        // 17 Aralık 2026: ailenin seçimi kaydedilir, listede sebebi görünür.
        $this->assertFalse(\App\Models\FacilityInterestLead::where('full_name', 'Tek Veli')->value('benzer_izni'));
        $this->assertTrue((bool) $asil->benzer_izni);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertSee('🚫 Aile benzer kurumlara iletilmesini istemedi', false);

        // Hakaret / suçlama içeren mesaj benzer kurumlara kopyalanmaz; 'fiziksel' gibi kelimeler engellenmez.
        $this->assertTrue(\App\Support\KurumTalepBildirimi::uygunsuzMesajMi('Sizin Allah belanızı versin katiller'));
        $this->assertFalse(\App\Support\KurumTalepBildirimi::uygunsuzMesajMi('Annem için fiziksel terapi ve fiyat bilgisi istiyorum'));
        $this->flushSession();
        $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', ['facility_id' => $f->id, 'full_name' => 'Kufur Veli', 'phone' => '0555 999 88 77', 'message' => 'Sizin Allah belanızı versin katiller', 'benzer_kurumlar' => '1'])->assertRedirect();
        $this->assertSame(1, \App\Models\FacilityInterestLead::where('full_name', 'Kufur Veli')->count());
    }

    // 6 Aralık 2026 (kullanıcı talebi): deneme sürecinde ödeme yapan kurumu yönetici "deneme"den "üye"ye geçirir; yalnız güncel
    // üyelik paketleri (Ekonomik / Standart / Premium) seçilir, süre ve ücret paketten gelir; paket ücreti değişince forma yansır.
    public function test_yonetici_deneme_kurumunu_uye_yapar(): void
    {
        $f = $this->rehabFacility;
        $f->forceFill(['trial_started_at' => now()->subDays(2), 'trial_ends_at' => now()->addDays(5)])->save();
        $standart = \App\Models\SubscriptionPackage::updateOrCreate(['kind' => 'membership', 'name' => 'Standart Üyelik'], ['price' => 34000, 'months' => 12, 'is_active' => true, 'sort_order' => 2]);
        $eski = \App\Models\SubscriptionPackage::create(['kind' => 'membership', 'name' => 'Eski Paket', 'price' => 1, 'months' => 1, 'is_active' => false, 'sort_order' => 9]);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertSee('Deneme kurumları (1)', false)->assertSee('Üye yap (ödeme alındı)', false)
            ->assertSee('Standart Üyelik — 34.000 TL / yıllık', false)->assertDontSee('Eski Paket')->assertDontSee('3 Aylık');

        // Yönetici paket ücretini Paketler ekranında değiştirince üye yap formuna ve kaydedilen ücrete yansır.
        $standart->update(['price' => 36000]);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertSee('Standart Üyelik — 36.000 TL / yıllık', false)->assertDontSee('Standart Üyelik — 34.000 TL', false);

        // Paket seçmeden ya da pasif paketle üye yapılamaz.
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/kurum-ilgi-talepleri/kurum/'.$f->id.'/uye-yap', [])->assertSessionHasErrors('package_id');
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/kurum-ilgi-talepleri/kurum/'.$f->id.'/uye-yap', ['package_id' => $eski->id])->assertSessionHasErrors('package_id');
        $this->assertFalse($f->fresh()->isActiveSubscriber());

        $this->withSession(['admin_id' => $this->admin->id])
            ->post('/admin/kurum-ilgi-talepleri/kurum/'.$f->id.'/uye-yap', ['package_id' => $standart->id])
            ->assertRedirect()->assertSessionHas('success');
        $f->refresh();
        $this->assertTrue($f->isActiveSubscriber());
        $this->assertFalse($f->isTrialActive());
        $this->assertSame($standart->id, (int) $f->subscription_package_id);
        $this->assertSame(now()->addYear()->toDateString(), $f->subscription_paid_until->toDateString());
        $this->assertEquals(36000.0, $f->subscription_amount);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertSee('★ Üye', false)->assertDontSee('Üye yap (ödeme alındı)', false);
    }

    // 6 Aralık 2026 (deneme planı 5. adım): "2 gün kaldı" ve "deneme bitti" birer kez; sınıra takılan talepler ertesi sabah özetle.
    public function test_deneme_gorevleri_hatirlatma_bitti_ve_ozet_maili(): void
    {
        // 14 Aralık 2026: haftalık kilitli talep maili yalnız pazartesi çalışır; test pazartesi günü fazladan mail sayıyordu.
        $this->travelTo(now()->next(\Carbon\CarbonInterface::WEDNESDAY)->setTime(10, 0));
        Mail::fake();
        $kaldi = $this->rehabFacility;
        $bitti = $this->facility('Deneme Bitti Kurum', $this->rehabCategory, false);
        $ozetli = $this->facility('Ozet Kurum', $this->rehabCategory, false);
        foreach ([[$kaldi, 'k1@test.local'], [$bitti, 'k2@test.local'], [$ozetli, 'k3@test.local']] as [$fx, $mail]) {
            FacilityUser::create(['facility_id' => $fx->id, 'name' => 'Yetkili', 'email' => $mail, 'phone' => '0532'.random_int(1000000, 9999999),
                'password' => Hash::make('Deneme12345'), 'must_change_password' => false, 'status' => 'active', 'email_verified_at' => now()]);
            \App\Models\FacilityInterestLead::create(['facility_id' => $fx->id, 'brand' => 'bakimevleri', 'full_name' => 'Aile '.$fx->id,
                'phone' => '05001112233', 'source' => 'form']);
        }
        $kaldi->forceFill(['trial_started_at' => now()->subDays(5), 'trial_ends_at' => now()->addHours(48)])->save();
        $bitti->forceFill(['trial_started_at' => now()->subDays(8), 'trial_ends_at' => now()->subHours(20)])->save();
        $ozetli->forceFill(['trial_started_at' => now()->subDays(2), 'trial_ends_at' => now()->addDays(5)])->save();
        foreach (range(1, 2) as $i) {
            $t = \App\Models\FacilityInterestLead::create(['facility_id' => $ozetli->id, 'brand' => 'bakimevleri', 'full_name' => 'Sinir Veli '.$i,
                'phone' => '0500000000'.$i, 'source' => 'form', 'kurum_mail_hata' => \App\Support\KurumTalepBildirimi::SINIR_HATASI]);
            $t->forceFill(['created_at' => now()->subDay()])->save();
        }

        $this->artisan('kurum:deneme-gorevleri')->assertSuccessful();
        Mail::assertSent(\App\Mail\KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'kaldi' && $m->hasTo('k1@test.local'));
        Mail::assertSent(\App\Mail\KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'bitti' && $m->hasTo('k2@test.local'));
        Mail::assertSent(\App\Mail\KurumTalepOzetMail::class, fn ($m) => $m->hasTo('k3@test.local') && $m->talepler->count() === 2);
        $this->assertSame(2, \App\Models\FacilityInterestLead::where('facility_id', $ozetli->id)->whereNotNull('kurum_ozet_at')->count());

        // İkinci çalışmada aynı mailler tekrar gitmez.
        $this->artisan('kurum:deneme-gorevleri')->assertSuccessful();
        Mail::assertSentCount(3);
    }

    // 6 Aralık 2026: deneme hesabı açmış kurum aynı e-postayla sahiplenme başvurusu yaparsa onay hata vermez; mevcut hesap
    // sahiplenme yetkisi kazanır, şifresi değişmez. Sahiplenilmiş kuruma deneme açılmaz.
    public function test_deneme_hesabi_olan_kurum_ayni_epostayla_sahiplenebilir(): void
    {
        Mail::fake();
        $f = $this->rehabFacility;
        $hesap = FacilityUser::create(['facility_id' => $f->id, 'name' => 'Deneme Yetkili', 'email' => 'deneme-sahip@test.local', 'phone' => '05321234567',
            'password' => Hash::make('Deneme12345'), 'must_change_password' => false, 'status' => 'active', 'email_verified_at' => now()]);
        $claim = FacilityClaim::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'applicant_name' => 'Deneme Yetkili',
            'applicant_email' => 'deneme-sahip@test.local', 'applicant_phone' => '05321234567', 'document_path' => 'belgeler/x.pdf', 'status' => 'pending']);

        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')
            ->assertRedirect()->assertSessionHas('success')->assertSessionHasNoErrors();
        $this->assertTrue($f->fresh()->is_claimed);
        $this->assertSame(1, FacilityUser::where('email', 'deneme-sahip@test.local')->count());
        $this->assertTrue(Hash::check('Deneme12345', $hesap->fresh()->password));
        Mail::assertNotSent(FacilityClaimApprovedMail::class);

        // Başka kurumun hesabındaki e-postayla sahiplenme yine reddedilir.
        $baska = $this->facility('Baska Kurum', $this->rehabCategory, false);
        $claim2 = FacilityClaim::create(['facility_id' => $baska->id, 'brand' => 'bakimevleri', 'applicant_name' => 'X',
            'applicant_email' => 'deneme-sahip@test.local', 'applicant_phone' => '05321234568', 'document_path' => 'belgeler/y.pdf', 'status' => 'pending']);
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/sahiplenme-basvurulari/'.$claim2->id.'/onayla')->assertSessionHasErrors('email');
        $this->assertFalse($baska->fresh()->is_claimed);

        // 9 Aralık 2026 (kullanıcı kararı): sahiplenme onayında hediye teklif hakkı yerine 7 günlük deneme başlar.
        $this->assertTrue($f->fresh()->isTrialActive());
        $this->assertSame(0, (int) $f->fresh()->free_quote_credits);
    }

    // 7 Aralık 2026: telefon alanına numara yerine yazı (ör. soyad) yazılırsa talep oluşmaz ve uyarı formun üstünde görünür.
    public function test_ilgi_formu_gecersiz_telefonu_kabul_etmez_ve_uyari_gosterir(): void
    {
        $f = $this->rehabFacility;
        $sayfa = '/site/bakimevleri/kurumlar/'.$f->slug;
        foreach (['Maktabi', '12345', '0123 456 78 90', '0555 12 34'] as $yanlis) {
            $this->from($sayfa)->post('/site/bakimevleri/kurum-ilgi-talebi', ['facility_id' => $f->id, 'full_name' => 'Gecersiz Veli', 'phone' => $yanlis])
                ->assertRedirect($sayfa.'#ilgi-formu')->assertSessionHasErrors('phone');
        }
        $this->assertSame(0, \App\Models\FacilityInterestLead::where('full_name', 'Gecersiz Veli')->count());
        $this->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['phone' => 'Lütfen geçerli bir telefon numarası yazın (örn. 0532 123 45 67).']))])
            ->get($sayfa)->assertOk()->assertSee('Lütfen geçerli bir telefon numarası yazın', false);
        foreach (['0532 123 45 67', '+90 (212) 444 55 66', '5321234567', '0850 333 22 11'] as $dogru) {
            $this->assertTrue(\App\Http\Controllers\Public\FacilityInterestLeadController::gecerliTelefon($dogru), $dogru);
        }
    }

    // 7 Aralık 2026: silinmiş kurumun sayfası ve sahiplenme adresi 410 döner (Google daha çabuk çıkarır); hiç olmayan adres 404.
    public function test_silinmis_kurum_adresi_410_doner(): void
    {
        $f = $this->facility('Silinecek Kurum', $this->rehabCategory, false);
        $f->delete();
        $this->get('/site/bakimevleri/kurumlar/'.$f->slug)->assertStatus(410)->assertSee('Aradığınız sayfa bulunamadı', false);
        $this->get('/site/bakimevleri/kurumlar/'.$f->slug.'/sahiplen')->assertStatus(410);
        $this->get('/site/bakimevleri/kurumlar/hic-olmayan-kurum-xyz')->assertNotFound();
        $this->get('/site/bakimevleri/kurumlar/'.$this->rehabFacility->slug)->assertOk();
    }

    // 7 Aralık 2026: istatistik ekranındaki "Şu an sitede" kutusu - GA4 gerçek zamanlı, site bazında, HK/Çin hariç.
    public function test_istatistik_anlik_ziyaretci(): void
    {
        config(['services.google_analytics.property_id' => '123']);
        // Google giriş jetonu önbellekte hazır (gerçek hizmet hesabı anahtarı gerekmez).
        \Illuminate\Support\Facades\Cache::put('google_token_'.md5('https://www.googleapis.com/auth/analytics.readonly'), 't', 60);
        \Illuminate\Support\Facades\Cache::forget('google_anlik');
        Http::fake([
            'analyticsdata.googleapis.com/*' => Http::sequence()
                ->push(['rows' => [['dimensionValues' => [['value' => 'bakimevleri.com']], 'metricValues' => [['value' => '7']]], ['dimensionValues' => [['value' => 'bakimeviara.com']], 'metricValues' => [['value' => '2']]]]])
                ->push(['rows' => [['dimensionValues' => [['value' => 'bakimevleri.com']], 'metricValues' => [['value' => '3']]]]]),
        ]);
        $this->withSession(['admin_id' => $this->admin->id])->getJson('/admin/site-istatistikleri/anlik')->assertOk()
            ->assertJson(['siteler' => ['bakimevleri.com' => ['dk30' => 7, 'dk5' => 3], 'bakimeviara.com' => ['dk30' => 2, 'dk5' => 0], 'bakimevibul.com' => ['dk30' => 0, 'dk5' => 0]]]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'runRealtimeReport') && in_array('Hong Kong', $r->data()['dimensionFilter']['notExpression']['filter']['inListFilter']['values'] ?? [], true));
        $this->flushSession();
        $this->get('/admin/site-istatistikleri/anlik')->assertRedirect();
    }

    // 7 Aralık 2026 (SEO denetimi): başlıkta kesme işareti çift kaçışlanmaz; ?page=1 parametresiz adrese 301;
    // başlığı/açıklaması olmayan sayfalar artık site sloganını değil kendi başlığını taşır.
    public function test_seo_baslik_kacis_page1_ve_eksik_basliklar(): void
    {
        $html = $this->get('/site/bakimevleri/rehber/cocuk')->assertOk()->getContent();
        $this->assertStringNotContainsString('&amp;#039;', $html);
        $this->assertMatchesRegularExpression("/<title>[^<]*Türkiye(&#039;|')nin 81 İlinde/u", $html);

        $this->get('/site/bakimevleri/kurumlar?bolum=cocuk&page=1')->assertStatus(301)->assertRedirect('/site/bakimevleri/kurumlar?bolum=cocuk');
        $this->get('/site/bakimevleri/kurumlar?page=1')->assertStatus(301)->assertRedirect('/site/bakimevleri/kurumlar');
        $this->get('/site/bakimevleri/kurumlar?page=2')->assertStatus(200);

        $this->get('/site/bakimevleri/karar-sihirbazi')->assertOk()->assertSee('<title>Kurum Seçim Sihirbazı: Size En Uygun Kurumu Kolayca Bulun</title>', false);
        $this->get('/site/bakimevleri/karsilastir')->assertOk()->assertSee('Kurum Karşılaştırma: Fiyat, Yorum ve Olanakları Yan Yana Görün', false);
        $this->get('/site/bakimevleri/son-eklenen-fotograflar')->assertOk()->assertSee('<title>Kurumlardan Son Eklenen Fotoğraflar', false);
        $this->get('/site/bakimevleri/sss')->assertOk()->assertSee('en çok sorulan soruların kısa ve net cevapları', false);
        $this->get('/site/bakimevleri/yeni-eklenen-kurumlar')->assertOk()->assertSee('fotoğraf, fiyat ve yorumlarıyla inceleyin', false);
    }

    public function test_pusula_ayni_anket_tekrar_gonderilince_tek_bildirim(): void
    {
        // 8 Aralık 2026: "Sonuçları Gör"e art arda basılınca 7 aynı bildirim düşmüştü.
        $url = '/site/bakimevleri/bakim-danismani/sonuclar?bolum=cocuk&progress_token=tek-bildirim-test&city=bursa&phone=05464523333';
        for ($i = 0; $i < 3; $i++) {
            $this->get($url)->assertOk();
        }
        $this->assertSame(1, \App\Models\CareAdvisorLead::where('progress_token', 'tek-bildirim-test')->count());
        $this->assertSame(1, \App\Models\PlatformNotification::where('notifiable_type', Admin::class)->where('notifiable_id', $this->admin->id)->where('type', 'care_advisor_lead')->count());
    }

    public function test_kilitli_talep_sayaci_haftalik_mail_ve_whatsapp_talep_metni(): void
    {
        // 9 Aralık 2026 (kullanıcı kararı): üyeliği biten kurum kaçırdığı aileleri sayıyla ve konusuyla görür;
        // ailenin adı/telefonu gizli. WhatsApp mesajı gerçek talep metnini taşır.
        \Illuminate\Support\Facades\Mail::fake();
        $this->travelTo(\Illuminate\Support\Carbon::parse('next monday 09:20'));
        $f = $this->facilityUser->facility;
        $f->forceFill(['is_broker_managed' => false, 'is_subscribed' => true, 'subscription_started_at' => now()->subMonths(13),
            'subscription_paid_until' => now()->subDays(10)->toDateString(), 'trial_started_at' => null, 'trial_ends_at' => null])->save();
        $lead = \App\Models\FacilityInterestLead::create([
            'facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Gizli Veli', 'phone' => '05001112233', 'source' => 'form',
            'message' => '3 yaş için servis var mı? Numaram 0532 111 22 33',
        ]);

        $this->withSession(['facility_user_id' => $this->facilityUser->id])->get('/site/bakimevleri/kurum-panel/talepler')
            ->assertOk()->assertSee('1 aile')->assertSee('Üyeliği Yenile')->assertSee('3 yaş için servis var mı?')->assertSee('[telefon gizlendi]')
            ->assertDontSee('Gizli Veli')->assertDontSee('0532 111 22 33')->assertDontSee('05001112233');
        $this->withSession(['facility_user_id' => $this->facilityUser->id])->get('/site/bakimevleri/kurum-panel/panel')
            ->assertOk()->assertSee('size ulaşmak istedi');

        $this->artisan('kurum:deneme-gorevleri')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\KurumKilitliTalepMail::class, fn ($m) => $m->hasTo($this->facilityUser->email) && $m->talepler->count() === 1);
        $this->artisan('kurum:deneme-gorevleri')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\KurumKilitliTalepMail::class, 1);

        // 14 Aralık 2026 (kullanıcı kararı): kuruma giden WhatsApp'ta talebin TÜM bilgileri (ad, telefon, gizlenmemiş not).
        $metin = \App\Support\KurumTalepBildirimi::whatsappMetni($lead, 'https://ornek.test/baglanti');
        $this->assertStringContainsString('Ad Soyad: Gizli Veli', $metin);
        $this->assertStringContainsString('Telefon: 05001112233', $metin);
        $this->assertStringContainsString('3 yaş için servis var mı?', $metin);
        $this->assertStringNotContainsString('gizlendi', $metin);

        // Panel hesabı olmayan, sahiplenilmemiş kuruma "Sahiplen / Üye Ol" bağlantısı eklenir.
        $diger = \App\Models\FacilityInterestLead::create([
            'facility_id' => $this->rehabFacility->id, 'brand' => 'bakimevleri', 'full_name' => 'X', 'phone' => '05001112244', 'source' => 'form', 'message' => '',
        ]);
        $metin2 = \App\Support\KurumTalepBildirimi::whatsappMetni($diger, 'https://ornek.test/b');
        $this->assertStringContainsString('yeni bir aile talebi var', $metin2);
        $this->assertStringContainsString('Telefon: 05001112244', $metin2);
        $this->assertStringContainsString('üye olabilirsiniz (ilk 7 gün ücretsiz)', $metin2);
        $this->assertStringContainsString('/kurumlar/'.$this->rehabFacility->slug.'/sahiplen', $metin2);

        // Üyelik yenilenince kilit kalkar.
        $f->forceFill(['subscription_paid_until' => now()->addYear()->toDateString(), 'subscription_started_at' => now()])->save();
        $this->assertNull($f->fresh()->talepKilidi());
    }

    public function test_sahiplenmede_secilen_ucretli_paket_onay_mailinde_ve_paneldedir(): void
    {
        // 9 Aralık 2026 (kullanıcı kararı): seç → onay maili (paket, ücret, IBAN, dekont bağlantısı) → dekont → üye.
        \Illuminate\Support\Facades\Mail::fake();
        \App\Models\Setting::set('membership_live', '1');
        foreach (array_keys(config('brands.brands')) as $__marka) {
            \App\Models\Setting::set('bank_iban_'.$__marka, 'TR00 1111 2222 3333 4444 5555 66');
        }
        $paket = \App\Models\SubscriptionPackage::create([
            'kind' => 'membership', 'name' => 'Deneme Premium', 'price' => 49000, 'months' => 12, 'is_active' => true,
            'badge_label' => 'Test Kalpli Kurum', 'badge_emoji' => '🧡',
        ]);
        $f = $this->facility('Secimli Kurum', $this->childCategory, false);
        $claim = FacilityClaim::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'applicant_name' => 'Y', 'applicant_email' => 'secimli@test.local',
            'applicant_phone' => '05321112299', 'document_path' => 'belgeler/s.jpg', 'status' => 'pending',
            'note' => '[Seçim: '.$paket->sahiplenmeSecimMetni().'] ilk yıl']);
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/sahiplenme-basvurulari/'.$claim->id.'/onayla')->assertSessionHasNoErrors();

        \Illuminate\Support\Facades\Mail::assertSent(FacilityClaimApprovedMail::class, function ($m) use ($paket) {
            $html = $m->render();
            return $m->secilenPaket?->id === $paket->id && str_contains($html, 'Seçtiğiniz paket') && str_contains($html, '49.000 ₺')
                && str_contains($html, 'TR00 1111 2222 3333 4444 5555 66') && str_contains($html, '/paketler');
        });

        $hesap = FacilityUser::where('email', 'secimli@test.local')->firstOrFail();
        $hesap->forceFill(['must_change_password' => false, 'email_verified_at' => now()])->save();
        $this->withSession(['facility_user_id' => $hesap->id])->get('/site/bakimevleri/kurum-panel/paketler')
            ->assertOk()->assertSee('TR00 1111 2222 3333 4444 5555 66')->assertSee('Deneme Premium')->assertSee('Başvuruda seçtiğiniz paket');

        // Ücretli paket seçilmediyse mailde ödeme kutusu yok.
        $this->assertNull(\App\Models\SubscriptionPackage::sahiplenmeSecimindenBul('[Seçim: 7 gün ücretsiz deneme, sonra karar vereceğim]'));
    }

    public function test_kurum_degisince_kartinin_gorundugu_onbellekli_sayfalar_yenilenir(): void
    {
        // 9 Aralık 2026: kurum bilgisi/görseli değişince ana sayfa + il/ilçe/tür rehberi + listeler hemen yenilenir.
        $f = $this->childFacility->fresh(['city', 'category']);
        $bolum = service_section_for_scope($f->category->brand_scope)['slug'];
        $yol = '/rehber/'.$bolum.'/'.$f->city->slug;
        $host = config('brands.brands.bakimevleri.domains.0');
        $anahtar = \App\Http\Middleware\CacheStaticPage::anahtar($host, $yol);
        \Illuminate\Support\Facades\Cache::put($anahtar, 'eski', 3600);
        \Illuminate\Support\Facades\Cache::put(\App\Http\Middleware\CacheStaticPage::anahtar($host, '/son-guncellenen-kurumlar'), 'eski', 3600);
        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($f);
        $this->assertNull(\Illuminate\Support\Facades\Cache::get($anahtar));
        $this->assertNull(\Illuminate\Support\Facades\Cache::get(\App\Http\Middleware\CacheStaticPage::anahtar($host, '/son-guncellenen-kurumlar')));

        // Admin kurum düzenleme ekranında bakiye ve özel teklif ücreti alanları yok, ücretsiz hak düzenlemesi var.
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurumlar/'.$f->id.'/edit')->assertOk()
            ->assertSee('Ücretsiz Teklif Hakkı (Manuel Düzenleme)')->assertDontSee('name="balance_delta"', false)->assertDontSee('Özel Teklif Ücreti');
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/paketler')->assertOk()->assertDontSee('+ Yeni bakiye paketi');
    }

    private function aylikMailKurumu(string $ad, string $email, array $ek = []): Facility
    {
        $f = $this->facility($ad, $this->childCategory, false);
        $f->forceFill(array_merge(['email' => $email], $ek))->save();

        return $f;
    }

    public function test_aylik_kurum_mailleri_on_kayitli_hepsine_rakamlarla_gider(): void
    {
        // 9 Aralık 2026 (kullanıcı kararları): talebi olana talep özeti, olmayana görüntülenme özeti; rakamlar sitenin sayaçlarından.
        \Illuminate\Support\Facades\Mail::fake();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-10 10:00'));
        $talepli = $this->aylikMailKurumu('Talepli Onkayit', 'talepli@test.local');
        $talepsiz = $this->aylikMailKurumu('Talepsiz Onkayit', 'talepsiz@test.local', ['views_count' => 72]);
        $sahipli = $this->facility('Sahipli Mailli', $this->childCategory, true);
        $sahipli->forceFill(['email' => 'sahipli@test.local'])->save();
        \App\Models\FacilityInterestLead::create(['facility_id' => $talepli->id, 'brand' => 'bakimevleri', 'full_name' => 'Gizli Aile', 'phone' => '05001112233', 'source' => 'form', 'message' => 'Ocak için yer var mı? 0532 111 22 33'])
            ->forceFill(['created_at' => '2026-12-15 12:00'])->save();
        $bolum = service_section_for_scope($this->childCategory->brand_scope)['slug'];
        $marka = collect(config('brands.brands'))->search(fn ($m) => ($m['default_section'] ?? null) === $bolum) ?: 'bakimevleri';
        \Illuminate\Support\Facades\DB::table('search_queries')->insert(['brand' => $marka, 'city_id' => $talepsiz->city_id, 'search_date' => '2026-12-05', 'count' => 1653, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('kurum:aylik-ilgi-maili --hepsi')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\KurumAylikIlgiMail::class, function ($m) {
            $h = $m->render();
            return $m->hasTo('talepli@test.local') && str_contains($h, 'Ocak için yer var mı?') && str_contains($h, '[telefon gizlendi]')
                && ! str_contains($h, 'Gizli Aile') && str_contains($h, '1.653 arama') && str_contains($h, '/kurum-mail/t/');
        });
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\KurumAylikZiyaretMail::class, function ($m) {
            $h = $m->render();
            return $m->hasTo('talepsiz@test.local') && str_contains($h, 'bugüne kadar') && str_contains($h, '72 kez') && str_contains($h, '1.653 arama')
                && ! str_contains($h, 'aile aradı') && substr_count($h, '/kurum-mail/t/') >= 3;
        });
        \Illuminate\Support\Facades\Mail::assertNotSent(\App\Mail\KurumAylikIlgiMail::class, fn ($m) => $m->hasTo('sahipli@test.local'));
        \Illuminate\Support\Facades\Mail::assertNotSent(\App\Mail\KurumAylikZiyaretMail::class, fn ($m) => $m->hasTo('sahipli@test.local'));
        $toplam = \App\Models\KurumMailKaydi::count();
        $this->artisan('kurum:aylik-ilgi-maili --hepsi')->assertSuccessful();
        $this->assertSame($toplam, \App\Models\KurumMailKaydi::count(), 'Aynı ay ikinci kez gitmemeli');

        // Geçen ay rakamı saklandıysa "geçen ay" yazar.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-10 10:00'));
        $talepsiz->forceFill(['gecen_ay_goruntulenme' => 345])->save();
        $this->artisan('kurum:aylik-ilgi-maili --hepsi')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\KurumAylikZiyaretMail::class, fn ($m) => $m->hasTo('talepsiz@test.local') && str_contains($m->render(), 'Ocak ayında kurum sayfanız 345 kez görüntülendi'));
    }

    public function test_aylik_kurum_mailleri_18e_kadar_partilere_yayilir_ve_takip_edilir(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        foreach (range(1, 4) as $i) {
            $this->aylikMailKurumu('Parti Kurum '.$i, "parti{$i}@test.local");
        }
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-10 17:55'));
        $this->artisan('kurum:aylik-ilgi-maili')->assertSuccessful(); // 17:55 ve 18:00 -> kalan 2 parti, yarısı
        $ilk = \App\Models\KurumMailKaydi::count();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-10 17:59'));
        $this->artisan('kurum:aylik-ilgi-maili')->assertSuccessful(); // son parti: kalanların hepsi
        $hepsi = \App\Models\KurumMailKaydi::count();
        $this->assertGreaterThanOrEqual(4, $hepsi);
        $this->assertSame((int) ceil($hepsi / 2), $ilk);

        // Açılma (görünmez görsel) + tıklama + Genel Bakış raporu.
        $k = \App\Models\KurumMailKaydi::whereHas('facility', fn ($q) => $q->where('name', 'Parti Kurum 1'))->firstOrFail();
        $this->assertNotNull($k->gonderildi_at);
        // 13 Aralık 2026: ana sayfada yalnız özet kutusu; kurum listesi ayrıntı sayfasında (bkz. KurumAileKarisikligiTest).
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin')->assertOk()->assertSee('Aylık Kurum Mailleri');
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurum-mailleri?ay=2027-01')->assertOk()->assertSee('Parti Kurum 1');
        $this->get('/site/bakimevleri/kurum-mail/a/'.$k->token)->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get('/site/bakimevleri/kurum-mail/t/'.$k->token)->assertRedirect();
        $k->refresh();
        $this->assertNotNull($k->acildi_at);
        // 14 Aralık 2026: yönlendirme tıklama saymaz (e-posta güvenlik tarayıcıları); sahiplenme sayfasındaki gerçek hareket sayar, bot sayılmaz.
        $this->assertNull($k->tiklandi_at);
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; bingbot/2.0)'])->get('/site/bakimevleri/kurum-mail/g/'.$k->token)->assertNoContent();
        $this->assertNull($k->fresh()->tiklandi_at);
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0'])->get('/site/bakimevleri/kurum-mail/g/'.$k->token)->assertNoContent();
        $this->assertNotNull($k->fresh()->tiklandi_at);
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurum-mailleri?ay=2027-01')->assertOk()->assertSee('✓ Tıkladı', false);
    }

    public function test_aylik_sayac_sifirlanirken_gecen_ay_rakami_saklanir(): void
    {
        $f = $this->childFacility;
        $f->forceFill(['views_count' => 100, 'views_count_at_month_start' => 40, 'boosted_views_count' => 10])->save();
        $this->artisan('platform:reset-monthly-view-counters')->assertSuccessful();
        $f->refresh();
        $this->assertSame(70, (int) $f->gecen_ay_goruntulenme);
        $this->assertSame(100, (int) $f->views_count_at_month_start);
        $this->assertSame(0, (int) $f->boosted_views_count);
    }

    public function test_aylik_kurum_mailleri_gunluk_sinira_uyar_kalanlar_ertesi_gun_gider(): void
    {
        // 9 Aralık 2026 (kullanıcı kararı): Gmail sınırı yüzünden günde en fazla N aylık mail; kalanlar ertesi gün.
        \Illuminate\Support\Facades\Mail::fake();
        config(['platform.aylik_mail_gunluk_sinir' => 3]);
        foreach (range(1, 5) as $i) {
            $this->aylikMailKurumu('Sinir Kurum '.$i, "sinir{$i}@test.local");
        }
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-10 17:59'));
        $this->artisan('kurum:aylik-ilgi-maili')->assertSuccessful();
        $this->artisan('kurum:aylik-ilgi-maili')->assertSuccessful();
        $this->assertSame(3, \App\Models\KurumMailKaydi::count(), 'İlk gün sınır kadar');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-11 17:59'));
        $this->artisan('kurum:aylik-ilgi-maili')->assertSuccessful();
        $this->assertGreaterThan(3, \App\Models\KurumMailKaydi::count(), 'Ertesi gün kalanlar devam eder');
        $this->assertSame(\App\Models\KurumMailKaydi::count(), \App\Models\KurumMailKaydi::distinct('facility_id')->count('facility_id'), 'Aynı kuruma ikinci mail yok');
    }

    /** 20 Aralık 2026: bir sitenin Search Console yetkisi düşünce diğer siteler yenilenir, hata günde bir kez kaydedilir. */
    public function test_search_console_tek_site_hatasi_digerlerini_durdurmaz(): void
    {
        \Illuminate\Support\Facades\Cache::forever('google_ham_7_son', ['sc_son' => '2026-12-10', 'sc' => ['bakimevibul.com' => ['toplam' => ['clicks' => 5], 'gunluk' => [], 'sorgu' => []]]]);
        $hata = fn ($site) => $site === 'bakimevibul.com' ? throw new \RuntimeException('Search Console hatası: 403 yetki yok') : null;
        $this->mock(\App\Services\GoogleVeriServisi::class, function ($m) use ($hata) {
            $m->shouldReceive('rapor')->andReturn([]);
            $m->shouldReceive('aramaKonsolu')->andReturnUsing(function ($site) use ($hata) {
                $hata($site);

                return [['clicks' => 9, 'impressions' => 90]];
            });
            $m->shouldReceive('aramaKonsoluSaatlik')->andReturnUsing(function ($site) use ($hata) {
                $hata($site);

                return ['saatler' => [], 'eksik' => null];
            });
        });
        \Illuminate\Support\Facades\Exceptions::fake();
        $v = app(\App\Support\AnalitikPanelVerisi::class);
        $ham = $v->cek(7);
        $v->cekSon24();
        $v->cekSon24();
        $this->assertSame(9, $ham['sc']['bakimevleri.com']['toplam']['clicks']);
        $this->assertSame(9, $ham['sc']['bakimeviara.com']['toplam']['clicks']);
        $this->assertSame(5, $ham['sc']['bakimevibul.com']['toplam']['clicks']);
        $this->assertSame(['bakimevibul.com' => '2026-12-10'], $ham['sc_eski']);
        \Illuminate\Support\Facades\Exceptions::assertReportedCount(1);
        $this->travel(1)->days();
        $v->cekSon24();
        \Illuminate\Support\Facades\Exceptions::assertReportedCount(2);
    }
}
