<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityUser;
use App\Models\FamilyUser;
use App\Models\PlatformNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

// 10 Aralık 2026: kurumların yanlışlıkla aile hesabı açmasını önleyen kontroller
// (Elitokullar'da bir okul veli olarak kayıt oldu; burada da Selin Huzurevi'nin telefonuyla aile hesabı açılmıştı).
class KurumAileKarisikligiTest extends TestCase
{
    use RefreshDatabase;

    private City $sehir;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
    }

    private function kurum(array $ek = []): Facility
    {
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);

        return Facility::create(array_merge(['name' => 'Selin Huzurevi ve Yaşlı Bakım Merkezi', 'slug' => 'selin-huzurevi', 'city_id' => $this->sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'phone' => '0224 555 12 34',
            'is_published' => true, 'is_claimed' => false, 'services' => ['bakim']], $ek));
    }

    private function kayit(array $ek = []): array
    {
        return array_merge(['name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornekaile.com', 'phone' => '0532 111 22 33', 'signup_city' => 'Bursa', 'age' => '45',
            'password' => 'Sifre12345!', 'password_confirmation' => 'Sifre12345!', 'consent' => '1'], $ek);
    }

    public function test_kurum_telefonuyla_aile_kaydi_acilmaz_sahiplenmeye_yonlenir(): void
    {
        $kurum = $this->kurum();
        $this->post('/site/bakimevleri/aile/kayit', $this->kayit(['name' => 'Lokanta', 'phone' => '+90 (224) 555-1234', 'email' => 'selinhuzur@gmail.com']))
            ->assertRedirect('/site/bakimevleri/aile/kurum-hesabi');
        $this->assertSame(0, FamilyUser::count(), 'kurum telefonuyla aile hesabı açıldı');
        $this->get('/site/bakimevleri/aile/kurum-hesabi')->assertOk()->assertSee('Selin Huzurevi ve Yaşlı Bakım Merkezi')->assertSee('/kurumlar/selin-huzurevi/sahiplen', false);
        $this->get('/site/bakimevleri/kurumlar/'.$kurum->slug.'/sahiplen')->assertOk()->assertSee('value="selinhuzur@gmail.com"', false)->assertSee('+90 (224) 555-1234');
    }

    public function test_kurum_epostasiyla_aile_kaydi_acilmaz_sahipli_kurumda_kurum_girisi(): void
    {
        $this->kurum(['email' => 'Bilgi@SelinHuzurevi.com', 'is_claimed' => true]);
        $this->post('/site/bakimevleri/aile/kayit', $this->kayit(['email' => 'bilgi@selinhuzurevi.com']))->assertRedirect('/site/bakimevleri/aile/kurum-hesabi');
        $this->assertSame(0, FamilyUser::count());
        $this->get('/site/bakimevleri/aile/kurum-hesabi')->assertOk()->assertSee('Kurum Girişi')->assertDontSee('Bu kurum için üye ol');
    }

    public function test_kurum_adi_gibi_ad_aileyim_onayi_ister_ve_admin_uyarilir(): void
    {
        $this->kurum();
        $this->post('/site/bakimevleri/aile/kayit', $this->kayit(['name' => 'Güneş Huzurevi']))
            ->assertRedirect()->assertSessionHasErrors('name')->assertSessionHas('kurum_adi_uyarisi');
        $this->assertSame(0, FamilyUser::count());
        $this->get('/site/bakimevleri/aile/kayit')->assertSee('Kurum yetkilisi değilim, aile üyesiyim');

        $this->post('/site/bakimevleri/aile/kayit', $this->kayit(['name' => 'Güneş Huzurevi', 'aileyim_onay' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(1, FamilyUser::count());
        $this->assertStringStartsWith('⚠ Kurum aile olarak kayıt olmuş olabilir', PlatformNotification::where('type', 'family_registered')->latest('id')->value('title'));
    }

    public function test_normal_aile_kaydi_etkilenmez(): void
    {
        $this->kurum();
        $this->post('/site/bakimevleri/aile/kayit', $this->kayit())->assertSessionHasNoErrors();
        $this->assertSame(1, FamilyUser::count());
        $this->assertStringStartsWith('Yeni aile üyesi', PlatformNotification::where('type', 'family_registered')->latest('id')->value('title'));
    }

    public function test_google_ile_aile_kaydinda_kurum_telefonu_ve_kurum_adi(): void
    {
        $this->kurum();
        Socialite::fake('google', SocialiteUser::fake(['id' => 'g-kurum', 'name' => 'Selin Huzurevi', 'email' => 'selinhuzur@gmail.com']));
        $this->get('/site/bakimevleri/aile/google-callback')->assertRedirect();
        $this->get('/site/bakimevleri/aile/google-tamamla')->assertOk()->assertSee('Bu hesap bir kuruma mı ait?');
        $form = ['phone' => '0532 999 88 77', 'signup_city' => 'Bursa', 'age' => '40', 'consent' => '1'];
        $this->post('/site/bakimevleri/aile/google-tamamla', $form)->assertSessionHasErrors('aileyim_onay');
        $this->post('/site/bakimevleri/aile/google-tamamla', ['phone' => '02245551234', 'aileyim_onay' => '1'] + $form)->assertRedirect('/site/bakimevleri/aile/kurum-hesabi');
        $this->assertSame(0, FamilyUser::count());
    }

    public function test_kurum_google_girisinde_hesap_yoksa_kurum_bulma_kutusu(): void
    {
        $kurum = $this->kurum(['email' => 'selinhuzur@gmail.com']);
        Socialite::fake('google', SocialiteUser::fake(['id' => 'g-kurum-2', 'name' => 'Selin', 'email' => 'selinhuzur@gmail.com']));
        $this->get('/site/bakimevleri/kurum-panel/google-callback')->assertRedirect('/site/bakimevleri/kurum-panel/giris');
        $this->get('/site/bakimevleri/kurum-panel/giris')->assertOk()
            ->assertSee('Bu Google hesabıyla henüz kurum hesabı yok')->assertSee('Kurumunuz bu mu?')
            ->assertSee('/kurumlar/'.$kurum->slug.'/sahiplen', false)->assertSee('id="kurum-bul"', false);
        $this->assertSame(0, FamilyUser::count());
    }

    public function test_kurum_bul_ve_giris_sayfalari(): void
    {
        $this->kurum();
        $this->kurum(['name' => 'Selin Gündüz Bakımevi', 'slug' => 'selin-gunduz', 'phone' => '0224 000 00 01', 'is_claimed' => true]);
        $sonuc = collect($this->getJson('/site/bakimevleri/kurum-bul?q=selin huzur')->assertOk()->json());
        $this->assertCount(1, $sonuc);
        $this->assertFalse($sonuc[0]['sahipli']);
        $this->assertStringEndsWith('/kurumlar/selin-huzurevi/sahiplen', $sonuc[0]['sahiplen']);
        $this->assertTrue(collect($this->getJson('/site/bakimevleri/kurum-bul?q=selin gündüz')->json())->first()['sahipli']);
        $this->assertSame([], $this->getJson('/site/bakimevleri/kurum-bul?q=se')->json());

        $this->get('/site/bakimevleri/aile/giris')->assertOk()->assertSee('Kurum yetkilisi misiniz?');
        $this->get('/site/bakimevleri/aile/kayit')->assertOk()->assertSee('Kurum yetkilisi misiniz?');
        $this->get('/site/bakimevleri/kurum-panel/giris')->assertOk()->assertSee('id="kurum-bul"', false)->assertDontSee('>Aile Girişi<', false);
    }

    public function test_kurum_paneli_kurum_bilgilerini_duzenle_one_cikar(): void
    {
        $kurum = $this->kurum(['is_claimed' => true, 'claimed_at' => now()->subDay()]);
        $u = FacilityUser::create(['facility_id' => $kurum->id, 'name' => 'Yetkili', 'email' => 'yetkili@ornekkurum.com', 'password' => Hash::make('Kurum12345!'), 'status' => 'active', 'email_verified_at' => now(), 'must_change_password' => false, 'role' => 'owner']);
        foreach (['bakimevleri', 'bakimeviara', 'bakimevibul'] as $site) {
            $this->withSession(['facility_user_id' => $u->id])->get("/site/{$site}/kurum-panel/panel")->assertOk()
                ->assertSee('Kurum Bilgilerini Düzenle')->assertSee('Kurumunuzu Yönetin')->assertSee('Hoş geldiniz! İlk iş: kurum bilgilerinizi kontrol edin')
                ->assertSee('/kurum-panel/profil#fotograflar', false)->assertSee('Kurum Bilgilerim')->assertDontSee('>Profili Düzenle<', false);
        }
        $this->withSession(['facility_user_id' => $u->id])->get('/site/bakimevleri/kurum-panel/profil')->assertOk()
            ->assertSee('id="bilgiler"', false)->assertSee('id="ucretler"', false)->assertSee('id="fotograflar"', false)->assertSee('id="video"', false)->assertSee('id="bos-yer"', false);
        $kurum->update(['claimed_at' => now()->subDays(10)]);
        $this->withSession(['facility_user_id' => $u->id])->get('/site/bakimevleri/kurum-panel/panel')->assertOk()->assertDontSee('Hoş geldiniz! İlk iş');
    }

    public function test_zincir_sube_bilgisi_kurum_epostalarinda(): void
    {
        $kurum = $this->kurum(['name' => 'Bilfen Bademli Anaokulu', 'slug' => 'bilfen-bademli', 'district' => 'Nilüfer', 'email' => 'info@bilfen.com']);
        $this->assertSame('Nilüfer / Bursa', $kurum->subeEtiketi());
        $this->assertSame('Bilfen Bademli Anaokulu (Nilüfer / Bursa)', $kurum->adSubeli());
        $lead = \App\Models\FacilityInterestLead::create(['facility_id' => $kurum->id, 'brand' => 'bakimevleri', 'full_name' => 'Ayşe Yılmaz', 'phone' => '05321112233', 'message' => 'Bilgi almak istiyorum.', 'status' => 'yeni']);
        $yeni = new \App\Mail\KurumYeniTalepMail($kurum, $lead, 'https://bakimevleri.com/kurum-panel', 'https://bakimevleri.com/iptal');
        $this->assertStringContainsString('(Nilüfer / Bursa)', $yeni->build()->subject);
        $this->assertStringContainsString('Şube:</strong> Bilfen Bademli Anaokulu — Nilüfer / Bursa', $yeni->render());
        $ozet = new \App\Mail\KurumTalepOzetMail($kurum, collect([$lead]), 'https://bakimevleri.com/kurum-panel', 'https://bakimevleri.com/iptal');
        $this->assertStringContainsString('(Nilüfer / Bursa)', $ozet->build()->subject);
        $this->assertStringContainsString('Şube:</strong>', $ozet->render());
        // İlçesi de ili de olmayan kurumda kutu çıkmaz.
        $this->assertStringNotContainsString('Şube:', view('emails._sube', ['facility' => new Facility(['name' => 'Adsız', 'district' => null])])->render());
        foreach (['kurum-aylik-ilgi', 'kurum-aylik-ziyaret', 'kurum-deneme-hatirlatma', 'kurum-kilitli-talep', 'kurum-talep-davet', 'kurum-talep-ozet', 'kurum-yeni-talep'] as $sablon) {
            $this->assertStringContainsString("@include('emails._sube')", file_get_contents(resource_path("views/emails/{$sablon}.blade.php")), $sablon);
        }
    }

    public function test_site_acilmiyor_durumu_admin_ve_crmde(): void
    {
        $kurum = $this->kurum(['website_status' => 'acilmiyor', 'website_url' => 'https://kapali-site.example', 'website_source' => 'tarama']);
        $this->assertSame('İnternet sitesi açılmıyor', Facility::WEBSITE_STATUSES['acilmiyor']);
        $this->assertContains('acilmiyor', Facility::WEBSITE_MISSING_STATUSES);
        $this->assertTrue(Facility::websiteFilter('acilmiyor')->whereKey($kurum->id)->exists());
        $this->assertTrue(Facility::websiteFilter('eksik')->whereKey($kurum->id)->exists(), 'site satışı hedefinde olmalı');
        $rozet = view('partials.website-status-badge', ['facility' => $kurum->fresh()])->render();
        $this->assertStringContainsString('İnternet sitesi açılmıyor', $rozet);
        $this->assertStringContainsString('Otomatik site taramasında kontrol edildi', $rozet);
        $this->assertStringContainsString('https://kapali-site.example', $rozet);
    }

    public function test_kurum_mailleri_sayfasi_filtre_ve_sayfalama(): void
    {
        $admin = Admin::firstOrFail();
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        for ($i = 1; $i <= 30; $i++) {
            $f = Facility::create(['name' => "Mail Kurumu $i", 'slug' => "mail-kurumu-$i", 'city_id' => $this->sehir->id, 'facility_category_id' => $kat->id,
                'district' => 'Nilüfer', 'address' => 'A', 'phone' => '0224 555 00 '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'is_published' => true, 'is_claimed' => false, 'services' => ['bakim']]);
            \App\Models\KurumMailKaydi::create(['facility_id' => $f->id, 'tur' => 'aylik_ilgi', 'ay' => '2026-11', 'email' => "k$i@ornek.com", 'token' => "tok$i",
                'talep_sayisi' => 1, 'gonderildi_at' => now()->subDay(), 'acildi_at' => $i <= 5 ? now() : null, 'tiklandi_at' => $i <= 2 ? now() : null]);
        }
        $html = $this->withSession(['admin_id' => $admin->id])->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('/admin/kurum-mailleri?ay=2026-11&amp;filtre=tiklayan', $html);
        $this->assertStringNotContainsString('Mail Kurumu 30', $html, 'uzun liste ana sayfada olmamalı');

        $this->withSession(['admin_id' => $admin->id])->get('/admin/kurum-mailleri?ay=2026-11')->assertOk()
            ->assertSee('Mail Kurumu 1')->assertSee('1–25 arası gösteriliyor', false)->assertDontSee('Mail Kurumu 26');
        $this->withSession(['admin_id' => $admin->id])->get('/admin/kurum-mailleri?ay=2026-11&page=2')->assertOk()->assertSee('Mail Kurumu 30');
        $this->withSession(['admin_id' => $admin->id])->get('/admin/kurum-mailleri?ay=2026-11&filtre=tiklayan')->assertOk()
            ->assertSee('Mail Kurumu 2')->assertDontSee('Mail Kurumu 3<', false)->assertSee('2 kurum');
        $this->withSession(['admin_id' => $admin->id])->get('/admin/kurum-mailleri?ay=2026-11&filtre=acan&q=Kurumu 4')->assertOk()->assertSee('Mail Kurumu 4')->assertSee('1 kurum');
    }

    public function test_mail_tiklamasi_yalniz_gercek_harekette_ve_benzer_yedek_kurum(): void
    {
        $kurum = $this->kurum();
        $k = \App\Models\KurumMailKaydi::create(['facility_id' => $kurum->id, 'tur' => 'aylik_ilgi', 'ay' => '2026-11', 'email' => 'x@ornek.com',
            'token' => str_repeat('a', 32), 'talep_sayisi' => 1, 'gonderildi_at' => now()]);
        // Bağlantı açılınca (e-posta tarayıcısı da açar) tıklama SAYILMAZ, sayfaya token taşınır.
        $this->get('/site/bakimevleri/kurum-mail/t/'.str_repeat('a', 32))->assertRedirect()->assertRedirectContains('mk='.str_repeat('a', 32));
        $this->assertNull($k->fresh()->tiklandi_at);
        $this->get('/site/bakimevleri/kurumlar/'.$kurum->slug.'/sahiplen?mk='.str_repeat('a', 32))->assertOk()->assertSee('kurum-mail\/g\/', false);
        // Bot imzalı istek sayılmaz, gerçek tarayıcı sayılır.
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; bingbot/2.0)')->get('/site/bakimevleri/kurum-mail/g/'.str_repeat('a', 32))->assertNoContent();
        $this->assertNull($k->fresh()->tiklandi_at);
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/131')->get('/site/bakimevleri/kurum-mail/g/'.str_repeat('a', 32))->assertNoContent();
        $this->assertNotNull($k->fresh()->tiklandi_at);

        // Benzer kopya: aynı aileden talep almış kurum atlanır, yerine sıradaki kurum seçilir (3'e tamamlanır).
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $digerler = [];
        for ($i = 1; $i <= 4; $i++) {
            $digerler[] = Facility::create(['name' => "Benzer $i", 'slug' => "benzer-$i", 'city_id' => $this->sehir->id, 'facility_category_id' => $kat->id,
                'district' => 'Nilüfer', 'address' => 'A', 'phone' => '0224 444 00 0'.$i, 'is_published' => true, 'is_claimed' => false, 'services' => ['bakim']]);
        }
        $kapsam = config('brands.brands.bakimevleri.category_scope');
        $ilk = \App\Support\KurumTalepBildirimi::benzerKurumlar($kurum, $kapsam)->first();
        \App\Models\FacilityInterestLead::create(['facility_id' => $ilk->id, 'brand' => 'bakimevleri', 'full_name' => 'Aile', 'phone' => '05321112233', 'status' => 'yeni']);
        $talep = \App\Models\FacilityInterestLead::create(['facility_id' => $kurum->id, 'brand' => 'bakimevleri', 'full_name' => 'Aile', 'phone' => '05321112233', 'message' => 'Bilgi', 'status' => 'yeni']);
        $kopyalar = \App\Support\KurumTalepBildirimi::benzerKurumlaraKopyala($talep, $kapsam);
        $this->assertCount(3, $kopyalar);
        $this->assertNotContains($ilk->id, $kopyalar->pluck('facility_id')->all());
    }

    public function test_yardimcilar(): void
    {
        foreach (['Güneş Huzurevi', 'ÖZEL BAKIMEVİ', 'Minik Kreş', 'Umut Rehabilitasyon Merkezi', 'Sağlık Ltd. Şti.'] as $ad) {
            $this->assertTrue(aile_adi_kurum_gibi_mi($ad), $ad);
        }
        foreach (['Ayşe Yılmaz', 'Mehmet Okulmuş', 'Kursat Demir', 'Merkezoğlu Ali'] as $ad) {
            $this->assertFalse(aile_adi_kurum_gibi_mi($ad), $ad);
        }
        $this->kurum(['is_published' => false]);
        $this->assertNull(aile_kaydi_kurum_eslesmesi('02245551234', null), 'yayında olmayan kurum eşleşmemeli');
    }
}
