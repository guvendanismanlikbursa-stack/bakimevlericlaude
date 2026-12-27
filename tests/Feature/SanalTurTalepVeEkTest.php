<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// 27 Aralık 2026 (kullanıcının talebi, Elitokullar'dan taşındı): turu olmayan kurumda "Bu kurumu 360° gezmek istiyorum" talebi;
// tur içi iletişim, oda sayacı ve kurumun oda açıklamaları.
class SanalTurTalepVeEkTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'zz-test-tur-ek-kurumu';

    private const UA = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120'];

    private Facility $kurum;

    private Facility $tursuz;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $ortak = ['city_id' => $sehir->id, 'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'is_published' => true, 'services' => ['bakim']];
        $this->kurum = Facility::create($ortak + ['name' => 'Deneme Turlu Huzurevi', 'slug' => self::SLUG, 'phone' => '05550001144']);
        $this->tursuz = Facility::create($ortak + ['name' => 'Deneme Tursuz Huzurevi', 'slug' => 'zz-test-tursuz-huzurevi', 'phone' => '05550001155']);
        $k = public_path('sanal-tur/'.self::SLUG);
        @mkdir($k, 0777, true);
        file_put_contents($k.'/index.html', '<html></html>');
        file_put_contents($k.'/tur-verisi.js', "window.TUR_VERISI = {\n \"points\": [{\"id\": \"001\", \"name\": \"Bahçe\", \"floor\": \"z\"}, {\"id\": \"002\", \"name\": \"Oda 1\", \"floor\": \"1\"}]\n};\n");
    }

    protected function tearDown(): void
    {
        $k = public_path('sanal-tur/'.self::SLUG);
        @unlink($k.'/index.html');
        @unlink($k.'/tur-verisi.js');
        @rmdir($k);
        parent::tearDown();
    }

    private function talep(array $veri = [], array $sunucu = [])
    {
        return $this->withServerVariables($sunucu + self::UA)->postJson(route('sanal-tur.talep'), $veri + ['facility_id' => $this->tursuz->id]);
    }

    public function test_tursuz_kurumda_talep_karti_ve_sayim(): void
    {
        $this->followingRedirects()->get('/site/bakimevleri/kurumlar/'.$this->tursuz->slug)->assertOk()
            ->assertSee('Bu kurumun sanal turu henüz eklenmedi', false)->assertSee('Bu kurumu 360° gezmek istiyorum', false)
            ->assertSee('Telefonunuzu bırakırsanız tur eklendiğinde bilgilendirilirsiniz', false)->assertDontSee('Sanal Turu Başlat', false);

        $this->talep()->assertOk()->assertJson(['ok' => true, 'sayi' => 1]);
        $this->talep()->assertJson(['sayi' => 1]);
        $this->talep(['telefon' => '0555 111 22 33'], ['REMOTE_ADDR' => '10.0.0.9'])->assertStatus(422);
        $this->talep(['telefon' => '0555 111 22 33', 'kvkk_onay' => 1], ['REMOTE_ADDR' => '10.0.0.9'])->assertJson(['sayi' => 2]);
        $this->talep([], ['HTTP_USER_AGENT' => 'Googlebot/2.1', 'REMOTE_ADDR' => '10.0.0.7'])->assertOk();
        $this->talep(['web_adresi' => 'x'], ['REMOTE_ADDR' => '10.0.0.6'])->assertOk();
        $this->assertSame(2, DB::table('sanal_tur_talepleri')->count());

        $u = FacilityUser::create(['facility_id' => $this->tursuz->id, 'name' => 'Yetkili', 'email' => 'tursuz@ornek.com', 'password' => Hash::make('Kurum12345!'), 'status' => 'active', 'email_verified_at' => now(), 'must_change_password' => false]);
        $this->withSession(['facility_user_id' => $u->id])->get('/site/bakimevleri/kurum-panel/panel')->assertOk()
            ->assertSee('Aileler kurumunuzu 360° gezmek istiyor: 2 talep', false);
        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
        $this->withSession(['admin_id' => $admin->id])->get(route('admin.tur-talepleri.index'))->assertOk()
            ->assertSee('Deneme Tursuz Huzurevi', false)->assertSee('2 talep', false)->assertSee('05551112233', false);
    }

    public function test_tur_ici_sayac_iletisim_ve_kurum_notlari(): void
    {
        $this->withServerVariables(self::UA)->post('/sanal-tur-olay', ['t' => self::SLUG, 'n' => json_encode(['001' => [2, 40], 'yok' => [5, 5]])])->assertNoContent();
        $this->withServerVariables(self::UA)->post('/sanal-tur-olay', ['t' => self::SLUG, 'i' => 'whatsapp'])->assertNoContent();
        $this->withServerVariables(['HTTP_USER_AGENT' => 'Googlebot/2.1'])->post('/sanal-tur-olay', ['t' => self::SLUG, 'i' => 'ara'])->assertNoContent();
        $ist = \App\Http\Controllers\Public\SanalTurEkController::istatistik(self::SLUG);
        $this->assertSame([0, 1, 0], [$ist['ara'], $ist['whatsapp'], $ist['bilgi']]);
        $this->assertSame(['ad' => 'Bahçe', 'gorulme' => 2, 'ort_sn' => 20], $ist['odalar'][0]);

        $u = FacilityUser::create(['facility_id' => $this->kurum->id, 'name' => 'Yetkili', 'email' => 'turlu@ornek.com', 'password' => Hash::make('Kurum12345!'), 'status' => 'active', 'email_verified_at' => now(), 'must_change_password' => false]);
        $oturum = ['facility_user_id' => $u->id];
        $this->withSession($oturum)->get('/site/bakimevleri/kurum-panel/panel')->assertOk()
            ->assertSee('Turunuzda bu ay en çok bakılan yerler', false)->assertSee('Turdaki odalar için açıklamanız', false)->assertSee('Oda 1', false);
        $this->withSession($oturum)->post(route('facility.sanal-tur.notlar'), ['not' => ['002' => 'Odalar iki kişilik.', 'yok' => 'x']])->assertRedirect();
        $this->getJson('/sanal-tur-bilgi/'.self::SLUG)->assertOk()
            ->assertJson(['ok' => true, 'okul' => 'Deneme Turlu Huzurevi', 'notlar' => ['002' => 'Odalar iki kişilik.']]);
        $this->assertSame(1, DB::table('sanal_tur_notlari')->count());
    }
}
