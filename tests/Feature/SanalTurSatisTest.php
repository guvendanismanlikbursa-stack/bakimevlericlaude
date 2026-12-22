<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\SiteSale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 22 Aralık 2026 (kullanıcı kararı): sanal tur / tanıtım videosu üyelikten ayrı satılır; satılan turun
// süresi bitince yayından kalkar, yenilenince açılır; tur açılmaları sayılır.
class SanalTurSatisTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'zz-test-sanal-tur-kurumu';

    private Facility $kurum;

    private Admin $admin;

    private bool $kokuBizYarattik = false;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $this->kurum = Facility::create(['name' => 'Deneme Turlu Huzurevi', 'slug' => self::SLUG, 'city_id' => $sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'phone' => '05550001122',
            'is_published' => true, 'services' => ['bakim']]);
        $this->admin = Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);

        $kok = public_path('sanal-tur');
        if (! is_dir($kok)) {
            mkdir($kok, 0755, true);
            $this->kokuBizYarattik = true;
        }
        $this->temizle();
        mkdir($kok.'/'.self::SLUG);
        file_put_contents($kok.'/'.self::SLUG.'/index.html', '<html><body>tur</body></html>');
    }

    protected function tearDown(): void
    {
        $this->temizle();
        if ($this->kokuBizYarattik) {
            @rmdir(public_path('sanal-tur'));
        }
        parent::tearDown();
    }

    private function temizle(): void
    {
        foreach ([self::SLUG, '.kapali-'.self::SLUG] as $ad) {
            $k = public_path('sanal-tur/'.$ad);
            @unlink($k.'/index.html');
            @rmdir($k);
        }
    }

    private function satis(array $ek = []): array
    {
        return $ek + ['owner_type' => 'kurum', 'owner_id' => $this->kurum->id, 'plan' => 'tur_video',
            'baslangic' => now()->subYear()->toDateString(), 'bitis' => now()->addDays(30)->toDateString(), 'ucret' => 25000, 'odeme' => 'odendi'];
    }

    public function test_tur_satisi_kaydedilir_doktora_satilmaz_formda_fiyat_tablosu_var(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $this->withSession($admin)->get(route('admin.site-sales.create', ['tur' => 'kurum', 'id' => $this->kurum->id, 'plan' => 'sanal_tur']))
            ->assertOk()->assertSee('Ayrı hizmetler (yalnız kurum)', false)->assertSee('"tur_yenileme":{"kucuk":10000,"buyuk":15000}', false);

        $this->withSession($admin)->post(route('admin.site-sales.store'), $this->satis(['siteye_uygula' => 1]))
            ->assertRedirect(route('admin.site-sales.index'));
        $this->assertDatabaseHas('site_sales', ['owner_id' => $this->kurum->id, 'plan' => 'tur_video']);
        // Tur satışı kurum sitesini yayına almaz.
        $this->assertDatabaseMissing('facility_websites', ['facility_id' => $this->kurum->id]);

        $this->withSession($admin)->get(route('admin.site-sales.index'))->assertOk()
            ->assertSee('Sanal Tur + Tanıtım Videosu', false)->assertSee('/sanal-tur/'.self::SLUG.'/', false);

        $expert = \App\Models\Expert::create(['name' => 'Can Er', 'slug' => 'can-er', 'title' => 'Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk',
            'city_id' => $this->kurum->city_id, 'district' => 'Nilüfer', 'phone' => '0533 444 55 77', 'is_published' => true]);
        $this->withSession($admin)->post(route('admin.site-sales.store'), $this->satis(['owner_type' => 'doktor', 'owner_id' => $expert->id, 'plan' => 'sanal_tur']))
            ->assertSessionHasErrors('plan');
    }

    public function test_sure_bitince_tur_kapanir_yenilenince_acilir_hatirlatma_admine_gider(): void
    {
        Mail::fake();
        $klasor = public_path('sanal-tur/'.self::SLUG);
        $kapali = public_path('sanal-tur/.kapali-'.self::SLUG);

        // Satış kaydı olmayan tura dokunulmaz.
        $this->artisan('sanal-tur:sure-kontrol')->assertSuccessful();
        $this->assertDirectoryExists($klasor);

        // Bitişe 30 gün: hatırlatma, tur açık.
        $satis = SiteSale::create($this->satis(['owner_name' => $this->kurum->name]));
        $this->artisan('sanal-tur:sure-kontrol')->expectsOutputToContain('30 gün sonra')->assertSuccessful();
        $this->assertDirectoryExists($klasor);

        // Süre bitti: tur kalkar (silinmez), sitede görünmez.
        $satis->update(['bitis' => now()->subDay()->toDateString()]);
        $this->artisan('sanal-tur:sure-kontrol')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($klasor);
        $this->assertFileExists($kapali.'/index.html');
        $this->assertNotContains(self::SLUG, Facility::sanalTurSluglari());

        // Yenileme girilince geri açılır.
        SiteSale::create($this->satis(['owner_name' => $this->kurum->name, 'plan' => 'tur_yenileme', 'baslangic' => now()->toDateString(),
            'bitis' => now()->addYear()->toDateString(), 'ucret' => 10000]));
        $this->artisan('sanal-tur:sure-kontrol')->assertSuccessful();
        $this->assertFileExists($klasor.'/index.html');
        $this->assertDirectoryDoesNotExist($kapali);
    }

    public function test_tur_sayaci_botlari_ve_bilinmeyen_turu_saymaz_dis_siteyi_ayirir(): void
    {
        $tarayici = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0 Safari/537.36'];
        $this->post('/sanal-tur-say', ['t' => self::SLUG, 'k' => 'https://bakimevleri.com/kurum/x'], $tarayici)->assertNoContent();
        $this->post('/sanal-tur-say', ['t' => self::SLUG, 'k' => 'https://www.deneme-huzurevi.com.tr/'], $tarayici)->assertNoContent();
        $this->post('/sanal-tur-say', ['t' => self::SLUG], ['HTTP_USER_AGENT' => 'Googlebot/2.1'])->assertNoContent();
        $this->post('/sanal-tur-say', ['t' => 'olmayan-tur'], $tarayici)->assertNoContent();
        $this->post('/sanal-tur-say', ['t' => '../../.env'], $tarayici)->assertNoContent();

        $satir = DB::table('sanal_tur_sayaclari')->where('slug', self::SLUG)->first();
        $this->assertSame(2, (int) $satir->toplam);
        $this->assertSame(1, (int) $satir->dis_site);
        $this->assertSame(1, DB::table('sanal_tur_sayaclari')->count());

        $ozet = \App\Http\Controllers\Public\SanalTurSayacController::ozet(self::SLUG);
        $this->assertSame(['bu_ay' => 2, 'bu_ay_dis' => 1, 'toplam' => 2], $ozet);
    }

    public function test_teklif_sayfasinda_ayri_hizmet_fiyatlari_kdv_ile_gorunur(): void
    {
        $url = membership_signed_preview_url('membership.offer', ['token' => $this->kurum->ensureOfferToken()]);
        $this->get($url)->assertOk()
            ->assertSee('Üyelik istemiyorsanız: 360° sanal tur ve tanıtım videosu', false)
            ->assertSee('20.000 TL', false)->assertSee('35.000 TL', false)->assertSee('+ KDV', false)
            ->assertSee('güncel tur fiyatının yarısıyla', false);
    }

    public function test_site_ve_tur_paketi_satilir_site_profesyonel_sicak_yuva_acilir_doktora_satilmaz(): void
    {
        $admin = ['admin_id' => $this->admin->id];
        $this->withSession($admin)->get(route('admin.site-sales.create', ['tur' => 'kurum', 'id' => $this->kurum->id, 'plan' => 'site_tur']))
            ->assertOk()->assertSee('İnternet Sitesi + Sanal Tur + Tanıtım Videosu', false)
            ->assertSee('"site_tur":{"kucuk":30000,"buyuk":40000}', false)->assertSee('"profesyonel":{"kucuk":15000,"buyuk":15000}', false);

        $this->withSession($admin)->post(route('admin.site-sales.store'), $this->satis(['plan' => 'site_tur', 'ucret' => 30000, 'siteye_uygula' => 1]))
            ->assertRedirect(route('admin.site-sales.index'));
        $site = \App\Models\FacilityWebsite::where('facility_id', $this->kurum->id)->firstOrFail();
        $this->assertSame('profesyonel', $site->plan);
        $this->assertSame('sicak', $site->pro_tasarim);
        $this->assertSame(now()->addDays(30)->toDateString(), $site->pro_until->toDateString());

        // Site + tur paketi de turun süresini belirler: bitiş geçince tur kapanır.
        SiteSale::query()->update(['bitis' => now()->subDay()->toDateString()]);
        $this->artisan('sanal-tur:sure-kontrol')->assertSuccessful();
        $this->assertFalse(is_file(public_path('sanal-tur/'.self::SLUG.'/index.html')));

        $expert = \App\Models\Expert::create(['name' => 'Can Er', 'slug' => 'can-er', 'title' => 'Dr.', 'branch' => 'Pediatri', 'branch_label' => 'Çocuk',
            'city_id' => $this->kurum->city_id, 'district' => 'Nilüfer', 'phone' => '0533 444 55 77', 'is_published' => true]);
        $this->withSession($admin)->post(route('admin.site-sales.store'), $this->satis(['owner_type' => 'doktor', 'owner_id' => $expert->id, 'plan' => 'site_tur']))
            ->assertSessionHasErrors('plan');
    }

    public function test_teklif_sayfasinda_site_paketleri_ornek_site_ve_ornek_video_gorunur(): void
    {
        Facility::create(['name' => 'Simya Örnek', 'slug' => 'bursa-simya-koleji-anaokulu-ucevler-nilufer', 'city_id' => $this->kurum->city_id,
            'facility_category_id' => $this->kurum->facility_category_id, 'district' => 'Nilüfer', 'phone' => '05550001199',
            'is_published' => true, 'video_path' => 'facilities/videos/ornek.mp4']);
        $url = membership_signed_preview_url('membership.offer', ['token' => $this->kurum->ensureOfferToken()]);
        $this->get($url)->assertOk()
            ->assertSee('Üyelik istemiyorsanız sadece internet sitesi ya da internet sitesi + sanal tur', false)
            ->assertSee('15.000 TL', false)->assertSee('30.000 TL', false)->assertSee('45.000 TL', false)
            ->assertSee('Alan adı fiyata dahildir', false)
            ->assertSee('Kurumunuzun sitesi böyle görünür', false)->assertSee('/kurum-teklifi/'.$this->kurum->offer_token.'/ornek-site', false)
            ->assertSee('Örnek tanıtım videosu', false)->assertSee('facilities/videos/ornek.mp4', false)
            ->assertSee('<details class="pbb-akordiyon">', false)->assertSee('@media (max-width:767px){.pbb-akordiyon{display:none}}', false)
            ->assertDontSee('Örnek 360° sanal tur', false);

        // Sayfayı açmak deneme sitesi kaydı oluşturmaz; yalnız örnek site düğmesi oluşturur.
        $this->assertDatabaseMissing('facility_websites', ['facility_id' => $this->kurum->id]);
        $git = $this->get('/kurum-teklifi/'.$this->kurum->offer_token.'/ornek-site');
        $git->assertRedirect();
        $this->assertStringContainsString('tasarim=sicak', $git->headers->get('Location'));
        $this->assertDatabaseHas('facility_websites', ['facility_id' => $this->kurum->id]);
        $this->get('/kurum-teklifi/kisa/ornek-site')->assertNotFound();

        // Örnek turun kart görseli varsa kapak (kayan görsel + el ikonu) görünür.
        $k = public_path('sanal-tur/bursa-simya-koleji-anaokulu-ucevler-nilufer');
        @mkdir($k, 0755, true);
        file_put_contents($k.'/index.html', 'tur');
        file_put_contents($k.'/kart.jpg', 'x');
        try {
            $this->get($url)->assertOk()->assertSee('Örnek 360° sanal tur', false)
                ->assertSee('/sanal-tur/bursa-simya-koleji-anaokulu-ucevler-nilufer/kart.jpg?v=', false)->assertSee('tur-el-ikon', false)->assertSee('ornekTurKay', false);
        } finally {
            @unlink($k.'/index.html');
            @unlink($k.'/kart.jpg');
            @rmdir($k);
        }
    }

    public function test_teklif_sayfasi_eklenen_goruntulemeleri_de_gosterir(): void
    {
        $this->kurum->forceFill(['views_count' => 10, 'views_count_at_month_start' => 4, 'boosted_views_count' => 47])->saveQuietly();
        $url = membership_signed_preview_url('membership.offer', ['token' => $this->kurum->ensureOfferToken()]);
        $this->get($url)->assertOk()->assertSee('>53<', false);
    }
}
