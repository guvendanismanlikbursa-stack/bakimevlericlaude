<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityGoogleReview;
use App\Models\FacilityInterestLead;
use App\Models\FacilityWebsite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// 15 Aralık 2026 (kullanıcının talebi): "Sıcak Yuva" kurum sitesi tasarımı. Şimdilik yalnızca
// önizlemede (?tasarim=sicak|sicak_yesil) açılır; ziyaret formundaki gün/saat talebe yazılır.
class KurumSitesiSicakYuvaTest extends TestCase
{
    use RefreshDatabase;

    private Facility $kurum;
    private FacilityWebsite $site;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'izmir'], ['name' => 'İzmir']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $this->kurum = Facility::create(['name' => 'Zeytin Dalı Huzurevi', 'slug' => 'zeytin-dali-huzurevi', 'city_id' => $sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Urla', 'address' => 'Kalabak Mah.', 'phone' => '02320000000',
            'is_published' => true, 'is_claimed' => false, 'services' => ['7/24 hemşire', 'Alzheimer bakımı'], 'description' => 'Urla’da bahçeli, sakin bir huzurevi.']);
        $this->site = FacilityWebsite::forFacility($this->kurum);
        $this->admin = Admin::create(['name' => 'Admin', 'email' => 'admin@ornekadmin.com.tr', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
    }

    public function test_yeni_tasarim_yalnizca_onizlemede_acilir(): void
    {
        $adres = '/siteler/'.$this->site->slug;

        $this->withSession(['admin_id' => $this->admin->id])->get($adres.'?onizleme=1&tasarim=sicak')->assertOk()
            ->assertSee('Hoş geldiniz', false)->assertSee('Ziyaret planlayın', false)->assertSee('Sıcak Yuva tasarım önizlemesi', false)
            ->assertSee('7/24 hemşire', false)->assertSee('#26245a', false);
        $this->withSession(['admin_id' => $this->admin->id])->get($adres.'?onizleme=1&tasarim=sicak_yesil')->assertOk()
            ->assertSee('#0d3b3e', false);

        // Yayındaki sitede ziyaretçi ?tasarim=sicak yazsa da tasarım değişmez.
        $this->site->forceFill(['status' => 'yayinda', 'published_at' => now()])->save();
        $this->flushSession();
        $this->get($adres.'?tasarim=sicak')->assertOk()->assertDontSee('Sıcak Yuva tasarım önizlemesi', false)->assertDontSee('ziyaret_gunu', false);
    }

    public function test_ziyaret_gunu_ve_saati_talebe_yazilir(): void
    {
        $this->site->forceFill(['status' => 'yayinda', 'published_at' => now()])->save();
        $gun = now()->addDays(3)->toDateString();

        $this->post('/siteler/'.$this->site->slug.'/iletisim', ['full_name' => 'Ayşe Aile', 'phone' => '05551112233',
            'ziyaret_gunu' => $gun, 'ziyaret_saati' => 'Öğleden sonra (14:00-18:00)', 'message' => 'Annem için'])->assertRedirect();

        $talep = FacilityInterestLead::where('facility_id', $this->kurum->id)->sole();
        $this->assertStringContainsString('Ziyaret isteği: '.\Illuminate\Support\Carbon::parse($gun)->locale('tr')->translatedFormat('j F Y l').', Öğleden sonra (14:00-18:00)', $talep->message);
        $this->assertStringContainsString('Annem için', $talep->message);

        // Geçmiş tarih ve listede olmayan saat kabul edilmez.
        $this->post('/siteler/'.$this->site->slug.'/iletisim', ['full_name' => 'Ayşe Aile', 'phone' => '05551112233',
            'ziyaret_gunu' => now()->subDay()->toDateString(), 'ziyaret_saati' => 'Gece'])->assertSessionHasErrors(['ziyaret_gunu', 'ziyaret_saati']);
        $this->assertSame(1, FacilityInterestLead::where('facility_id', $this->kurum->id)->count());
    }

    public function test_isletme_yaniti_etiketi_yorum_metninden_atilir(): void
    {
        FacilityGoogleReview::create(['facility_id' => $this->kurum->id, 'author_name' => 'Boş Yorum', 'rating' => 5, 'body' => 'İşletme sahibinin yanıtı', 'position' => 1, 'fetched_at' => now()]);
        FacilityGoogleReview::create(['facility_id' => $this->kurum->id, 'author_name' => 'Gerçek Yorum', 'rating' => 5,
            'body' => 'Babamız burada çok mutlu, personel çok ilgili. İşletme sahibinin yanıtı Teşekkür ederiz.', 'position' => 2, 'fetched_at' => now()]);

        $yorumlar = FacilityWebsite::siteReviews($this->kurum->fresh());

        $this->assertCount(1, $yorumlar);
        $this->assertSame('Babamız burada çok mutlu, personel çok ilgili.', $yorumlar->first()['metin']);
    }

    public function test_renk_secici_ve_tanitim_yazisi_yer_tutucusu(): void
    {
        $adres = '/siteler/'.$this->site->slug;
        $this->withSession(['admin_id' => $this->admin->id])->get($adres.'?onizleme=1&tasarim=sicak&renk=bordo')->assertOk()
            ->assertSee('#5a1f2b', false)->assertSee('Renk seçin', false)->assertSee('renk=murdum', false)
            ->assertSee('Kurumunuzun hikâyesi burada yer alacak', false)
            // Profil açıklaması (yorumlardan üretilen) Sıcak Yuva'da kullanılmaz.
            ->assertDontSee('<p style="margin-top:18px;">Urla’da bahçeli', false);

        $this->site->forceFill(['about_text' => 'Kurumumuz 2012 yılında Urla’da kuruldu, bahçemizde sebze yetiştiriyoruz.'])->save();
        $this->withSession(['admin_id' => $this->admin->id])->get($adres.'?onizleme=1&tasarim=sicak')->assertOk()
            ->assertSee('bahçemizde sebze', false)->assertDontSee('Kurumunuzun hikâyesi burada yer alacak', false);
    }

    public function test_admin_sicak_secerse_yayinda_acilir_yazisizsa_hakkimizda_gizlenir(): void
    {
        $adres = '/siteler/'.$this->site->slug;
        $this->site->forceFill(['status' => 'yayinda', 'published_at' => now(), 'plan' => 'profesyonel', 'pro_tasarim' => 'sicak', 'sicak_renk' => 'turkuaz'])->save();

        $this->get($adres)->assertOk()->assertSee(FacilityWebsite::SICAK_RENKLER['turkuaz']['koyu'], false)
            ->assertSee('ziyaret_gunu', false)->assertSee('"@context":"https://schema.org"', false)->assertDontSee('Renk seçin', false)
            ->assertDontSee('Kurumunuzun hikâyesi', false)->assertDontSee($adres.'/hakkimizda', false);
        $this->get($adres.'/hakkimizda')->assertNotFound();
        // Ziyaretçi ?renk= ile rengi değiştiremez.
        $this->get($adres.'?renk=bordo')->assertDontSee('#5a1f2b', false);

        $this->site->forceFill(['about_text' => str_repeat('Bakım anlayışımız sevgi ve saygıya dayanır. ', 8)])->save();
        $this->get($adres.'/hakkimizda')->assertOk()->assertSee('Bakım anlayışımız', false);
    }
}
