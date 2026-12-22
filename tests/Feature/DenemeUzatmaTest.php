<?php

namespace Tests\Feature;

use App\Mail\KurumDenemeHatirlatmaMail;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityInterestLead;
use App\Models\FacilityQuestion;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 15 Aralık 2026 (kullanıcı kararı): denemede talep gelmezse deneme ilk talebe kadar uzar (sınırsız);
// ilk talep / soru / yorum gelince 5 gün sonra biter ve kuruma uyarı maili gider.
class DenemeUzatmaTest extends TestCase
{
    use RefreshDatabase;

    private Facility $kurum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $this->kurum = Facility::create(['name' => 'Papatya Huzurevi', 'slug' => 'papatya-huzurevi', 'city_id' => $sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'phone' => '02240000000',
            'is_published' => true, 'is_claimed' => true, 'services' => ['bakim']]);
        $this->kurum->forceFill(['trial_started_at' => now()->subDays(6), 'trial_ends_at' => now()->addDay()])->save();
        FacilityUser::create(['facility_id' => $this->kurum->id, 'name' => 'Yetkili', 'email' => 'yetkili@ornekkurum.com.tr',
            'phone' => '05552223344', 'password' => Hash::make('Kurum12345!'), 'must_change_password' => false,
            'status' => 'active', 'email_verified_at' => now()]);
    }

    public function test_talepsiz_deneme_uzar_ilk_soruda_5_gun_kalir(): void
    {
        Mail::fake();
        $this->artisan('kurum:deneme-gorevleri')->assertSuccessful();

        $f = $this->kurum->fresh();
        $this->assertNotNull($f->deneme_uzatma_at);
        $this->assertTrue($f->denemeIlkTalebiBekliyor());
        // 16 Aralık 2026: TIMESTAMP sınırı yüzünden uzatma bitişi 2099 değil 2037 sonu (bkz. DenemeUzatma::UZATMA_BITIS).
        $this->assertSame(2037, $f->trial_ends_at->year);
        Mail::assertSent(KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'uzatildi');
        Mail::assertNotSent(KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'kaldi');

        // Ertesi gün tekrar çalışınca ikinci uzatma maili gitmez.
        $this->artisan('kurum:deneme-gorevleri')->assertSuccessful();
        Mail::assertSent(KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'uzatildi', 1);

        // İlk aile sorusu gelir: deneme 5 gün sonra biter, uyarı maili gider.
        FacilityQuestion::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'asker_name' => 'Aile', 'question' => 'Boş yer var mı?', 'status' => 'pending']);
        $f->refresh();
        $this->assertNotNull($f->deneme_ilk_talep_at);
        $this->assertFalse($f->denemeIlkTalebiBekliyor());
        $this->assertEqualsWithDelta(now()->addDays(5)->timestamp, $f->trial_ends_at->timestamp, 5);
        Mail::assertSent(KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'ilk_talep');

        // İkinci talep denemeyi değiştirmez.
        FacilityInterestLead::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Aile 2', 'phone' => '05000000000', 'source' => 'form', 'status' => 'yeni']);
        $this->assertEqualsWithDelta(now()->addDays(5)->timestamp, $f->fresh()->trial_ends_at->timestamp, 5);
        Mail::assertSent(KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'ilk_talep', 1);

        // 5 gün dolunca deneme biter.
        $this->travel(6)->days();
        $this->assertFalse($f->fresh()->isTrialActive());
    }

    public function test_denemede_talep_gelen_kurum_uzamaz(): void
    {
        Mail::fake();
        FacilityInterestLead::create(['facility_id' => $this->kurum->id, 'brand' => 'bakimevleri', 'full_name' => 'Aile', 'phone' => '05000000000', 'source' => 'form', 'status' => 'yeni']);
        $this->artisan('kurum:deneme-gorevleri')->assertSuccessful();
        $f = $this->kurum->fresh();
        $this->assertNull($f->deneme_uzatma_at);
        $this->assertSame(now()->addDay()->toDateString(), $f->trial_ends_at->toDateString());
        Mail::assertNotSent(KurumDenemeHatirlatmaMail::class, fn ($m) => $m->tur === 'uzatildi');
    }

    public function test_panel_ve_admin_uzatmayi_tarih_yerine_aciklamayla_gosterir(): void
    {
        $this->artisan('kurum:deneme-gorevleri');
        $user = FacilityUser::firstOrFail();
        $this->withSession(['facility_user_id' => $user->id])->get('/site/bakimevleri/kurum-panel/talepler')
            ->assertOk()->assertSee('ilk aile talebi gelene kadar', false)->assertDontSee('2099');
    }
}
