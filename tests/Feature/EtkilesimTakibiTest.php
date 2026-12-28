<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// 28 Aralık 2026 (kullanıcının talebi): kurum ve ailelerin bütün etkileşimleri tek sayfada; kurum ve kişi geçmişi,
// cevapsız ve 48 saati geçen işaretleri, varsayılan olarak yalnız birlikte çalışılan (üye/deneme/sahipli/anlaşmalı) kurumlar.
class EtkilesimTakibiTest extends TestCase
{
    use RefreshDatabase;

    private Facility $sahipli;

    private Facility $anlasmali;

    private Facility $onKayitli;

    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $ortak = ['city_id' => $sehir->id, 'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'is_published' => true, 'services' => ['bakim'], 'phone' => '05550001144'];
        $this->sahipli = Facility::create($ortak + ['name' => 'Etkilesim Sahipli Huzurevi', 'slug' => 'zz-etk-sahipli', 'is_claimed' => true]);
        $this->anlasmali = Facility::create($ortak + ['name' => 'Etkilesim Anlasmali Huzurevi', 'slug' => 'zz-etk-anlasmali', 'is_broker_managed' => true]);
        $this->onKayitli = Facility::create($ortak + ['name' => 'Etkilesim Onkayit Huzurevi', 'slug' => 'zz-etk-onkayit']);
        $this->adminId = Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin'])->id;

        $simdi = now();
        DB::table('offer_requests')->insert([
            ['facility_id' => $this->sahipli->id, 'brand' => 'bakimevibul', 'full_name' => 'Ayşe Aile', 'phone' => '0532 111 22 33', 'message' => 'Annem için oda bakıyoruz',
                'status' => 'pending', 'created_at' => $simdi->copy()->subDays(3), 'updated_at' => $simdi],
            ['facility_id' => $this->anlasmali->id, 'brand' => 'bakimevibul', 'full_name' => 'Ali Aile', 'phone' => '05339998877', 'message' => 'Babam için fiyat',
                'status' => 'contacted', 'created_at' => $simdi->copy()->subDays(4), 'updated_at' => $simdi],
        ]);
        DB::table('facility_interest_leads')->insert(['facility_id' => $this->onKayitli->id, 'brand' => 'bakimevibul', 'full_name' => 'Ayşe Aile', 'phone' => '05321112233',
            'message' => null, 'status' => 'yeni', 'source' => 'whatsapp', 'created_at' => $simdi->copy()->subHours(2), 'updated_at' => $simdi]);
    }

    private function sayfa(array $q = [])
    {
        return $this->withSession(['admin_id' => $this->adminId])->get(route('admin.etkilesim-takibi.index', $q))->assertOk();
    }

    public function test_varsayilan_liste_ve_durumlar(): void
    {
        $this->sayfa()
            ->assertSee('Etkileşim Takibi')->assertSee('Etkilesim Sahipli Huzurevi')->assertSee('Sahipli')
            ->assertSee('Annem için oda bakıyoruz')->assertSee('48 saati geçti')
            ->assertSee('Babam için fiyat')->assertSee('İletişime geçildi')->assertSee('Anlaşmalı')
            ->assertDontSee('Etkilesim Onkayit Huzurevi');
        $this->sayfa(['kurum_turu' => 'hepsi'])->assertSee('Etkilesim Onkayit Huzurevi')->assertSee('WhatsApp&#039;tan yazmak istedi', false);
        $this->sayfa(['cevapsiz' => 1])->assertSee('Annem için oda bakıyoruz')->assertDontSee('Babam için fiyat');
        $this->sayfa(['kurum_turu' => 'anlasmali'])->assertSee('Babam için fiyat')->assertDontSee('Annem için oda bakıyoruz');
        // Statüye göre: sahipliden cevap beklenir; anlaşmalı / ön kayıtlıda gönderim durumu yazar, cevap beklenmez.
        $this->sayfa(['kurum_turu' => 'hepsi'])->assertSee('Kurumun cevabı bekleniyor')->assertSee('Kuruma henüz gönderilmedi')->assertSee('cevap beklenmez');
        $this->sayfa(['gonderilmedi' => 1, 'kurum_turu' => 'hepsi'])->assertSee('Etkilesim Onkayit Huzurevi')->assertDontSee('Annem için oda bakıyoruz');
        // Gönderim kanalı ayrı ayrı: WhatsApp gitti, mail gitmedi.
        DB::table('facility_interest_leads')->update(['admin_whatsapp_at' => now(), 'sent_to_facility_at' => now(), 'kurum_mail_hata' => 'kurumun maili yok']);
        $this->sayfa(['kurum_turu' => 'hepsi', 'kanal' => 'wa_mail_hata'])->assertSee('WhatsApp ile gönderildi')->assertSee('Mail gitmedi (kurumun maili yok)');
        $this->sayfa(['kurum_turu' => 'hepsi', 'kanal' => 'telefon'])->assertDontSee('Etkilesim Onkayit Huzurevi</a>', false);
        // Silinen kurumun kayıtları bu bölümde hiç görünmez.
        DB::table('facility_interest_leads')->update(['admin_whatsapp_at' => null, 'sent_to_facility_at' => null, 'kurum_mail_hata' => null]);
        $this->onKayitli->delete();
        $this->sayfa(['kurum_turu' => 'hepsi'])->assertDontSee('Kurum silindiği için')->assertDontSee('Etkilesim Onkayit Huzurevi</a>', false);
        $this->sayfa(['kurum_turu' => 'hepsi', 'gonderilmedi' => 1])->assertDontSee('Kurum silindiği için');
        $this->sayfa(['gorunum' => 'kurumlar', 'kurum_turu' => 'hepsi'])->assertSee('Kurumlar listeleniyor')->assertSee('tanesi 48 saati geçti')
            ->assertSee('onchange="this.form.submit()"', false)->assertDontSee('>Süz</button>', false);
    }

    public function test_kurum_ve_aile_gecmisi(): void
    {
        $this->sayfa(['facility_id' => $this->onKayitli->id])->assertSee('Kurum süzgecini kaldır')->assertDontSee('Annem için oda bakıyoruz');
        $this->sayfa(['telefon' => '0532 111 22 33'])->assertSee('Kişi süzgecini kaldır')
            ->assertSee('Annem için oda bakıyoruz')->assertSee('Etkilesim Onkayit Huzurevi')->assertDontSee('Babam için fiyat');
        $this->flushSession();
        $durum = $this->get(route('admin.etkilesim-takibi.index'))->getStatusCode();
        $this->assertNotSame(200, $durum, "Girişsiz açılmamalı ($durum)");
    }
}
