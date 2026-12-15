<?php

namespace Tests\Feature;

use App\Mail\KurumYeniYorumMail;
use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityReview;
use App\Models\FamilyUser;
use App\Models\KurumMailKaydi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 15 Aralık 2026 (kullanıcı kararı): ön kayıtlı kuruma, giriş yapmış ve e-postası doğrulanmış aile yorum yazabilir;
// admin onaylayınca kuruma "cevap için sahiplenin" maili gider (kurum başı 7 günde 1).
class OnKayitliAileYorumuTest extends TestCase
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
        $this->kurum = Facility::create(['name' => 'Papatya Huzurevi', 'slug' => 'papatya-huzurevi', 'city_id' => $sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'phone' => '02240000000',
            'is_published' => true, 'is_claimed' => false, 'services' => ['bakim']]);
        $this->kurum->forceFill(['email' => 'papatya@ornekkurum.com.tr'])->save();
        $this->aile = FamilyUser::create(['registered_brand' => 'bakimevleri', 'name' => 'Belgin U.', 'email' => 'belgin@ornekaile.com.tr',
            'phone' => '05380000000', 'password' => Hash::make('Aile12345!'), 'email_verified_at' => now()]);
        $this->admin = Admin::create(['name' => 'Admin', 'email' => 'admin@ornekadmin.com.tr', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
    }

    private function yorumYaz(?FamilyUser $aile = null, int $puan = 5)
    {
        $istek = $aile ? $this->withSession(['family_user_id' => $aile->id]) : $this;

        return $istek->post('/site/bakimevleri/kurumlar/papatya-huzurevi/yorum', ['rating' => $puan, 'body' => 'Çok ilgililer, annem çok memnun.']);
    }

    private function onayla(FacilityReview $r)
    {
        return $this->withSession(['admin_id' => $this->admin->id])->put('/admin/yorumlar/'.$r->id, ['status' => 'approved']);
    }

    public function test_dogrulanmis_aile_yorum_yazar_onayda_kuruma_mail_gider_haftada_bir(): void
    {
        Mail::fake();
        $this->yorumYaz($this->aile)->assertSessionHasNoErrors()->assertSessionHas('success');
        $r = FacilityReview::firstOrFail();
        $this->assertSame('pending', $r->status);
        $this->assertSame('Belgin U.', $r->reviewer_name);

        $this->onayla($r)->assertRedirect();
        Mail::assertSent(KurumYeniYorumMail::class, fn ($m) => $m->hasTo('papatya@ornekkurum.com.tr') && $m->review->is($r));
        $kayit = KurumMailKaydi::where('tur', 'aile_yorumu')->firstOrFail();
        $this->assertNotNull($kayit->gonderildi_at);
        $this->assertSame(0, KurumMailKaydi::aylik()->count(), 'aylık sayımlara karışmamalı');

        // Aynı hafta ikinci onaylı yorum: ikinci mail gitmez.
        $ikinci = FamilyUser::create(['registered_brand' => 'bakimevleri', 'name' => 'Can', 'email' => 'can@ornekaile.com.tr',
            'phone' => '05380000001', 'password' => Hash::make('Aile12345!'), 'email_verified_at' => now()]);
        $this->yorumYaz($ikinci, 2)->assertSessionHasNoErrors();
        $this->onayla(FacilityReview::where('family_user_id', $ikinci->id)->firstOrFail());
        Mail::assertSent(KurumYeniYorumMail::class, 1);

        // Yayınlanan yorum sayfada görünür.
        $this->get('/site/bakimevleri/kurumlar/papatya-huzurevi')->assertOk()->assertSee('Çok ilgililer, annem çok memnun.');
    }

    public function test_girissiz_ve_dogrulanmamis_aile_yazamaz(): void
    {
        $this->yorumYaz()->assertSessionHasErrors('review');
        $this->aile->update(['email_verified_at' => null]);
        $this->yorumYaz($this->aile)->assertSessionHasErrors('review');
        $this->assertSame(0, FacilityReview::count());
    }

    public function test_sahipli_ya_da_bildirim_istemeyen_kuruma_mail_gitmez(): void
    {
        Mail::fake();
        $this->kurum->forceFill(['talep_bildirim_iptal_at' => now()])->save();
        $this->yorumYaz($this->aile);
        $this->onayla(FacilityReview::firstOrFail());
        Mail::assertNotSent(KurumYeniYorumMail::class);
        $this->assertSame(0, KurumMailKaydi::count());
    }

    public function test_sayfada_hesap_ac_baglantisi_ve_giristen_sonra_ayni_sayfaya_donus(): void
    {
        $this->get('/site/bakimevleri/kurumlar/papatya-huzurevi')->assertOk()
            ->assertSee('Ücretsiz Hesap Aç')->assertSee('donus=', false);

        $this->get('/site/bakimevleri/aile/giris?donus='.urlencode('/site/bakimevleri/kurumlar/papatya-huzurevi#yorumlar'))
            ->assertSessionHas('intended_url', '/site/bakimevleri/kurumlar/papatya-huzurevi#yorumlar');
        $this->post('/site/bakimevleri/aile/giris', ['email' => 'belgin@ornekaile.com.tr', 'password' => 'Aile12345!'])
            ->assertRedirect('/site/bakimevleri/kurumlar/papatya-huzurevi#yorumlar');

        // Dış adrese yönlendirme kabul edilmez.
        $this->flushSession();
        $this->get('/site/bakimevleri/aile/giris?donus='.urlencode('//kotu-site.com'))->assertSessionMissing('intended_url');
    }
}
