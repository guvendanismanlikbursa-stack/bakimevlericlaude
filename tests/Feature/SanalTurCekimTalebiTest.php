<?php

namespace Tests\Feature;

use App\Http\Controllers\Public\SanalTurCekimController;
use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 29 Aralık 2026 (kullanıcının talebi): kuruma giden maillerde 360° tur çekimi daveti ve tek tıkla çekim talebi.
class SanalTurCekimTalebiTest extends TestCase
{
    use RefreshDatabase;

    private Facility $kurum;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $this->kurum = Facility::create(['city_id' => $sehir->id, 'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres',
            'is_published' => true, 'services' => ['bakim'], 'name' => 'Deneme Çekim Huzurevi', 'slug' => 'zz-test-cekim-huzurevi', 'phone' => '05550001166']);
    }

    private function mail(): string
    {
        return view('emails.kurum-mesaj', ['facility' => $this->kurum->fresh(), 'mesaj' => 'Merhaba', 'marka' => 'bakimevleri'])->render();
    }

    public function test_mailde_davet_kutusu_ve_tek_tikla_talep(): void
    {
        Mail::fake();
        Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
        DB::table('sanal_tur_talepleri')->insert(['facility_id' => $this->kurum->id, 'iz' => 'a', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->mail();
        $this->assertStringContainsString('Kurumuma 360° sanal tur çektirmek istiyorum', $html);
        $this->assertStringContainsString('1 aile', $html);

        // İmzasız bağlantı açılmaz; imzalı bağlantı açılınca kayıt yazılmaz (mail programı önceden açarsa sahte talep olmasın).
        $this->get('/tur-cekimi/'.$this->kurum->id)->assertForbidden();
        $this->get('/tur-cekimi/'.$this->kurum->slug.'-0000')->assertNotFound();
        $link = SanalTurCekimController::baglanti($this->kurum, 'kurum-mesaj');
        // Okunur kısa bağlantı: kurum adı + 4 haneli kod, imza parametresi yok.
        $this->assertMatchesRegularExpression('~/tur-cekimi/zz-test-cekim-[a-z]+-\d{4}$~', $link);
        $this->assertStringNotContainsString('signature', $link);
        $this->get($link)->assertOk()->assertSee('Evet, kurumuma 360° sanal tur çektirmek istiyorum', false);
        $this->assertSame(0, DB::table('sanal_tur_cekim_talepleri')->count());

        $this->post($link)->assertRedirect();
        $this->assertDatabaseHas('sanal_tur_cekim_talepleri', ['facility_id' => $this->kurum->id, 'tiklama' => 1]);
        $this->assertDatabaseHas('platform_notifications', ['type' => 'tur_cekim_talebi']);
        $this->get($link)->assertOk()->assertSee('Talebiniz alındı', false);

        // Tekrar basınca ikinci kayıt ve ikinci bildirim olmaz.
        $this->post($link)->assertRedirect();
        $this->assertSame(1, DB::table('sanal_tur_cekim_talepleri')->count());
        $this->assertSame(2, (int) DB::table('sanal_tur_cekim_talepleri')->value('tiklama'));
        $this->assertSame(1, DB::table('platform_notifications')->where('type', 'tur_cekim_talebi')->count());

        // Talep gönderen kuruma kutu artık gösterilmez; admin sayfasında görünür.
        $this->assertStringNotContainsString('Kurumuma 360° sanal tur çektirmek istiyorum', $this->mail());
    }

    public function test_whatsapp_talep_mesajinda_tur_daveti(): void
    {
        $lead = \App\Models\FacilityInterestLead::create(['facility_id' => $this->kurum->id, 'brand' => 'bakimevleri', 'full_name' => 'Ayşe Yılmaz', 'phone' => '0533 444 55 66', 'source' => 'form', 'status' => 'yeni']);
        $wa = \App\Support\KurumTalepBildirimi::whatsappMetni($lead->fresh('facility'), 'https://ornek/baglanti');
        $this->assertStringContainsString('Sanal tur çektirmek istiyorsanız aşağıdaki bağlantıya tıklayıp', $wa);
        $this->assertStringContainsString(SanalTurCekimController::kisaYol($this->kurum), $wa);

        DB::table('sanal_tur_cekim_talepleri')->insert(['facility_id' => $this->kurum->id, 'kaynak' => 'whatsapp-talep', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertStringNotContainsString('Sanal tur çektirmek istiyorsanız', \App\Support\KurumTalepBildirimi::whatsappMetni($lead->fresh('facility'), 'https://ornek/baglanti'));
    }

    public function test_kurum_daveti_whatsapp_mesajinda_tur_daveti(): void
    {
        \App\Models\Setting::set('facility_invitation_message', "Merhaba {kurum_adi}.\n   Sahiplenin.  \nBu mesajı almak istemiyorsanız \"istemiyorum\" yazın.");
        $this->assertStringNotContainsString("\n ", facility_invitation_message($this->kurum->fresh()), 'satır başında boşluk kalmamalı');
        $m = facility_invitation_message($this->kurum->fresh());
        $this->assertStringContainsString('Sanal tur çektirmek istiyorsanız', $m);
        $this->assertStringContainsString(SanalTurCekimController::kisaYol($this->kurum), $m);
        $this->assertStringNotContainsString('signature', $m);
        if (($kes = mb_strpos($m, 'Bu mesajı almak istemiyorsanız')) !== false) {
            $this->assertLessThan($kes, mb_strpos($m, 'Sanal tur çektirmek istiyorsanız'), 'tur daveti "istemiyorum" cümlesinden önce gelmeli');
        }

        DB::table('sanal_tur_cekim_talepleri')->insert(['facility_id' => $this->kurum->id, 'kaynak' => 'davet-whatsapp', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertStringNotContainsString('Sanal tur çektirmek istiyorsanız', facility_invitation_message($this->kurum->fresh()));
    }

    public function test_turu_olan_ve_saglik_kurumuna_kutu_gosterilmez(): void
    {
        $k = public_path('sanal-tur/'.$this->kurum->slug);
        @mkdir($k, 0777, true);
        file_put_contents($k.'/index.html', '<html></html>');
        Facility::sanalTurSluglariniSifirla();
        try {
            $this->assertStringNotContainsString('Kurumuma 360° sanal tur çektirmek istiyorum', $this->mail());
        } finally {
            @unlink($k.'/index.html');
            @rmdir($k);
            Facility::sanalTurSluglariniSifirla();
        }
        $this->assertTrue(SanalTurCekimController::davetGosterilsin($this->kurum));
    }

    // 31 Aralık 2026: kurum panelinde 360° Tur İstatistikleri; turu olmayan kurum örnek görünümü ve çekim talep düğmesini görür.
    public function test_panel_tur_istatistikleri_turu_olmayan_kurum_talep_eder(): void
    {
        Mail::fake();
        Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
        DB::table('sanal_tur_talepleri')->insert(['facility_id' => $this->kurum->id, 'iz' => 'a', 'created_at' => now(), 'updated_at' => now()]);
        $u = \App\Models\FacilityUser::create(['facility_id' => $this->kurum->id, 'name' => 'Yetkili', 'email' => 'yetkili@ornekkurum.com.tr',
            'phone' => '05552223344', 'password' => bcrypt('Kurum12345!'), 'must_change_password' => false, 'status' => 'active', 'email_verified_at' => now()]);
        $this->withSession(['facility_user_id' => $u->id]);

        $this->get('/kurum-panel/panel')->assertOk()->assertSee('360° Tur İstatistikleri', false);
        $this->get('/kurum-panel/tur-istatistikleri')->assertOk()
            ->assertSee('ÖRNEK GÖRÜNÜM', false)->assertSee('360° Tur Çekimi Talep Et', false)->assertSee('1 aile', false);

        $this->post('/kurum-panel/tur-istatistikleri/cekim-talebi')->assertRedirect();
        $this->assertDatabaseHas('sanal_tur_cekim_talepleri', ['facility_id' => $this->kurum->id, 'kaynak' => 'panel-tur-istatistik', 'tiklama' => 1]);
        $this->assertDatabaseHas('platform_notifications', ['type' => 'tur_cekim_talebi']);
        $this->get('/kurum-panel/tur-istatistikleri')->assertOk()->assertSee('Çekim talebiniz alındı', false)->assertDontSee('360° Tur Çekimi Talep Et', false);
    }
}
