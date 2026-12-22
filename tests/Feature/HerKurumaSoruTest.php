<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityInterestLead;
use App\Models\FacilityQuestion;
use App\Models\FacilityUser;
use App\Models\FamilyUser;
use App\Models\PlatformNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 15 Aralık 2026 (kullanıcı kararı): "Soru Sor" her kurumda (ön kayıtlı dahil) giriş yapmış aileye açık;
// soru yöneticiye ilgi talebi olarak da düşer, sahipli kurumda ayrıca kurumun paneline gider.
class HerKurumaSoruTest extends TestCase
{
    use RefreshDatabase;

    private Facility $kurum;
    private FamilyUser $aile;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $this->kurum = $this->kurumOlustur('papatya-huzurevi', $sehir, $kat);
        $this->aile = FamilyUser::create(['registered_brand' => 'bakimevleri', 'name' => 'Belgin U.', 'email' => 'belgin@ornekaile.com.tr',
            'phone' => '05380000000', 'password' => Hash::make('Aile12345!'), 'email_verified_at' => now()]);
        $this->admin = Admin::create(['name' => 'Admin', 'email' => 'admin@ornekadmin.com.tr', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
    }

    private function kurumOlustur(string $slug, City $sehir, FacilityCategory $kat): Facility
    {
        $k = Facility::create(['name' => ucwords(str_replace('-', ' ', $slug)), 'slug' => $slug, 'city_id' => $sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'phone' => '02240000000',
            'is_published' => true, 'is_claimed' => false, 'services' => ['bakim']]);
        $k->forceFill(['email' => $slug.'@ornekkurum.com.tr'])->save();

        return $k;
    }

    private function sor(string $slug = 'papatya-huzurevi', string $soru = 'Alzheimer hastası kabul ediyor musunuz?')
    {
        return $this->withSession(['family_user_id' => $this->aile->id])
            ->from('/site/bakimevleri/kurumlar/'.$slug)
            ->post('/site/bakimevleri/kurumlar/'.$slug.'/soru-sor', ['question' => $soru]);
    }

    // 17 Aralık 2026 (kullanıcı kararı): Soru Sor girişsiz açık; misafir ad soyad + telefon yazmadan soru gönderemez,
    // yazınca soru kaydedilir ve hiçbir aile hesabına bağlanmaz. Hatalar ayrı "soru" torbasında.
    public function test_misafir_ad_telefonla_soru_sorar_eksikse_uyari_alir(): void
    {
        $this->from('/site/bakimevleri/kurumlar/papatya-huzurevi')
            ->post('/site/bakimevleri/kurumlar/papatya-huzurevi/soru-sor', ['question' => 'Boş yeriniz var mı?'])
            ->assertSessionHasErrors(['full_name', 'phone'], null, 'soru');
        $this->assertSame(0, FacilityQuestion::count());

        $this->get('/site/bakimevleri/kurumlar/papatya-huzurevi')->assertOk()
            ->assertSee('id="sorular"', false)
            ->assertSee('placeholder="Telefon (05xx xxx xx xx)"', false);

        $this->from('/site/bakimevleri/kurumlar/papatya-huzurevi')
            ->post('/site/bakimevleri/kurumlar/papatya-huzurevi/soru-sor', ['question' => 'Boş yeriniz var mı?', 'full_name' => 'Misafir Aile', 'phone' => '0555 444 33 22'])
            ->assertSessionHas('success');
        $this->assertSame(1, FacilityQuestion::count());
        $this->assertNull(FacilityQuestion::first()->family_user_id);
        $this->assertNull(FacilityInterestLead::where('source', 'soru')->firstOrFail()->family_user_id);
    }

    public function test_on_kayitli_kuruma_soru_admin_listesine_talep_olarak_duser(): void
    {
        Mail::fake();
        $this->withSession(['family_user_id' => $this->aile->id])->get('/site/bakimevleri/kurumlar/papatya-huzurevi')
            ->assertSee('Soru Sor</button>', false);

        $this->sor()->assertRedirect('/site/bakimevleri/kurumlar/papatya-huzurevi#sorular')->assertSessionHas('success');

        $soru = FacilityQuestion::firstOrFail();
        $this->assertSame('Belgin U.', $soru->asker_name);
        $this->assertSame($this->aile->id, $soru->family_user_id);
        $talep = FacilityInterestLead::firstOrFail();
        $this->assertSame('soru', $talep->source);
        $this->assertSame('05380000000', $talep->phone);
        $this->assertSame('belgin@ornekaile.com.tr', $talep->email);
        $this->assertStringContainsString('Alzheimer hastası', $talep->message);
        $this->assertNull($talep->sent_to_facility_at, 'ön kayıtlı kuruma yönetici iletir');
        $this->assertTrue(PlatformNotification::where('notifiable_type', Admin::class)->where('type', 'facility_interest_lead')->exists());

        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri')
            ->assertOk()->assertSee('"Soru Sor" bölümünden', false)->assertSee('Belgin U.');
        $this->withSession(['admin_id' => $this->admin->id])->get('/admin/ucret-bilgi-talepleri?kaynak=soru')
            ->assertOk()->assertSee('Belgin U.');
    }

    public function test_sahipli_kurumda_soru_kurum_paneline_gider_ve_iletildi_sayilir(): void
    {
        $this->kurum->update(['is_claimed' => true]);
        FacilityUser::create(['facility_id' => $this->kurum->id, 'name' => 'Yetkili', 'email' => 'yetkili@ornekkurum.com.tr',
            'phone' => '05552223344', 'password' => Hash::make('Kurum12345!'), 'must_change_password' => false,
            'status' => 'active', 'email_verified_at' => now()]);

        $this->sor()->assertSessionHas('success');

        $this->assertTrue(PlatformNotification::where('notifiable_type', FacilityUser::class)->where('type', 'new_question')->exists());
        $talep = FacilityInterestLead::firstOrFail();
        $this->assertNotNull($talep->sent_to_facility_at);
        $this->assertTrue(PlatformNotification::where('notifiable_type', Admin::class)->where('type', 'facility_interest_lead')->exists());
    }

    public function test_art_arda_gonderim_ve_gunluk_sinir(): void
    {
        $this->sor()->assertSessionHas('success');
        $this->sor('papatya-huzurevi', 'İkinci soru, fiyatlar nedir?')->assertSessionHas('success');
        $this->assertSame(1, FacilityQuestion::count(), 'aynı kuruma 24 saatte ikinci soru kaydedilmez');
        $this->assertSame(1, FacilityInterestLead::count());

        $sehir = City::first();
        $kat = FacilityCategory::first();
        foreach (range(2, 5) as $i) {
            $this->kurumOlustur("kurum-$i", $sehir, $kat);
            $this->sor("kurum-$i")->assertSessionHasNoErrors();
        }
        $this->assertSame(5, FacilityQuestion::count());

        $this->kurumOlustur('kurum-6', $sehir, $kat);
        $this->sor('kurum-6')->assertSessionHasErrors('question', null, 'soru');
        $this->assertSame(5, FacilityQuestion::count());
    }

    public function test_denemedeki_on_kayitli_kuruma_soru_kendiliginden_mail_gider(): void
    {
        Mail::fake();
        $this->kurum->forceFill(['trial_started_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6)])->save();
        FacilityUser::create(['facility_id' => $this->kurum->id, 'name' => 'Yetkili', 'email' => 'yetkili@ornekkurum.com.tr',
            'phone' => '05552223344', 'password' => Hash::make('Kurum12345!'), 'must_change_password' => false,
            'status' => 'active', 'email_verified_at' => now()]);

        $this->sor()->assertSessionHas('success');
        $this->assertNotNull(FacilityInterestLead::firstOrFail()->kurum_mail_at);
        Mail::assertSent(\App\Mail\KurumYeniTalepMail::class);
    }
}
