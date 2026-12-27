<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityInterestLead;
use App\Models\FacilityUser;
use App\Models\OfferRequest;
use App\Models\SubscriptionPackage;
use App\Models\VisitRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// 27 Aralık 2026 (mantık denetimi): aile / kurum paneli / admin akışlarında bulunan hataların düzeltmeleri.
class MantikDenetimiTest extends TestCase
{
    use RefreshDatabase;

    private City $sehir;

    private Admin $admin;

    private string $s = '/site/bakimevleri';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $this->admin = Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
    }

    private function kurum(array $ek = []): Facility
    {
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        static $n = 0;
        $n++;

        return Facility::create(array_merge(['name' => "Deneme Huzurevi $n", 'slug' => "deneme-huzurevi-$n", 'city_id' => $this->sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'phone' => '0224 555 12 34',
            'is_published' => true, 'is_claimed' => false, 'services' => ['bakim']], $ek));
    }

    private function yetkili(Facility $f, string $durum = 'active'): FacilityUser
    {
        return FacilityUser::create(['facility_id' => $f->id, 'name' => 'Yetkili', 'email' => 'yetkili'.$f->id.'@kurum-deneme.com.tr',
            'password' => Hash::make('Sifre12345!'), 'status' => $durum, 'email_verified_at' => now(), 'must_change_password' => false]);
    }

    private function paket(): SubscriptionPackage
    {
        return SubscriptionPackage::create(['kind' => 'membership', 'name' => 'Standart', 'price' => 12000, 'months' => 12, 'is_active' => true, 'sort_order' => 1]);
    }

    public function test_uyelik_donemindeki_talep_uyelik_bitince_de_acik_kalir(): void
    {
        $f = $this->kurum(['is_claimed' => true, 'is_subscribed' => true, 'subscription_started_at' => now()->subYear(), 'subscription_paid_until' => now()->subMonth()->toDateString()]);
        $icinde = FacilityInterestLead::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Üyelikte Gelen', 'phone' => '05321112233']);
        $icinde->forceFill(['created_at' => now()->subMonths(3)])->save();
        $sonra = FacilityInterestLead::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Sonra Gelen', 'phone' => '05321112234']);
        $f->refresh();
        $this->assertTrue($f->talepAcikMi($icinde->fresh()), 'Üyelik döneminde gelen talep açık kalmalı');
        $this->assertFalse($f->talepAcikMi($sonra->fresh()), 'Üyelik bittikten sonra gelen talep kilitli olmalı');
    }

    public function test_ziyaret_talebi_panelde_gorunur_tekrar_acilmaz_ve_kilit_kuralina_uyar(): void
    {
        $f = $this->kurum(['is_claimed' => true, 'trial_started_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6)]);
        $y = $this->yetkili($f);
        $veri = ['full_name' => 'Ziya Aile', 'phone' => '0532 111 22 33', 'preferred_day' => 'Cumartesi'];
        $this->post($this->s.'/kurumlar/'.$f->slug.'/ziyaret-talebi', $veri)->assertSessionHasNoErrors();
        $this->post($this->s.'/kurumlar/'.$f->slug.'/ziyaret-talebi', $veri)->assertSessionHasNoErrors();
        $this->assertSame(1, VisitRequest::where('facility_id', $f->id)->count(), '24 saatte aynı telefondan ikinci talep açılmamalı');
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo($y->email) && str_contains((string) $m->actionUrl, '#ziyaretler'));

        $panel = ['facility_user_id' => $y->id];
        $this->withSession($panel)->get($this->s.'/kurum-panel/panel')->assertOk()->assertSee('Ziyaret ve Kontenjan Talepleri')->assertSee('Ziya Aile')->assertSee('0532 111 22 33');
        $vr = VisitRequest::firstOrFail();
        $this->withSession($panel)->post($this->s.'/kurum-panel/ziyaret-talebi/'.$vr->id.'/arandi')->assertRedirect();
        $this->assertSame('contacted', $vr->fresh()->status);

        // Denemesi bitmiş kurum: kontenjan sorusu panelde kilitli, bildirimde telefon yok.
        $kilitli = $this->kurum(['is_claimed' => true, 'trial_started_at' => now()->subDays(20), 'trial_ends_at' => now()->subDays(13)]);
        $ky = $this->yetkili($kilitli);
        $this->post($this->s.'/kurumlar/'.$kilitli->slug.'/kontenjan-sor', ['full_name' => 'Kilit Aile', 'phone' => '0533 444 55 66'])->assertSessionHasNoErrors();
        Mail::assertNotSent(NotificationMail::class, fn ($m) => $m->hasTo($ky->email) && str_contains((string) $m->bodyText, '0533'));
        $this->withSession(['facility_user_id' => $ky->id])->get($this->s.'/kurum-panel/panel')->assertOk()
            ->assertSee('Bir aile')->assertDontSee('Kilit Aile')->assertDontSee('0533 444 55 66');
        $kvr = VisitRequest::where('facility_id', $kilitli->id)->firstOrFail();
        $this->withSession(['facility_user_id' => $ky->id])->post($this->s.'/kurum-panel/ziyaret-talebi/'.$kvr->id.'/arandi')->assertForbidden();
        // Başka kurumun talebine dokunulamaz.
        $this->withSession(['facility_user_id' => $ky->id])->post($this->s.'/kurum-panel/ziyaret-talebi/'.$vr->id.'/arandi')->assertNotFound();
    }

    public function test_son_yetkili_askiya_alininca_kurum_on_kayitliya_doner(): void
    {
        $f = $this->kurum(['is_claimed' => true, 'claimed_at' => now()]);
        $y = $this->yetkili($f);
        $y->update(['status' => 'suspended']);
        $this->assertFalse((bool) $f->fresh()->is_claimed);
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/kurumlar/'.$f->id.'/panelde-gor')->assertStatus(400);
        // Ön kayıtlı kurumun deneme hesabı açılınca kurum sahipli sayılmaz.
        $on = $this->kurum();
        $this->yetkili($on);
        $this->assertFalse((bool) $on->fresh()->is_claimed);
    }

    public function test_teklif_hakki_olmayan_kuruma_talep_ilgi_talebine_duser(): void
    {
        $f = $this->kurum(['is_claimed' => true, 'trial_started_at' => now()->subDays(20), 'trial_ends_at' => now()->subDays(13)]);
        $this->yetkili($f);
        $this->assertFalse($f->fresh()->canSendQuote());
        $this->post($this->s.'/teklif-talebi', ['facility_id' => $f->id, 'full_name' => 'Teklif Aile', 'phone' => '05329998877', 'patient_name' => 'Annem', 'message' => 'Fiyat bilgisi'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(0, OfferRequest::count());
        $lead = FacilityInterestLead::where('facility_id', $f->id)->firstOrFail();
        $this->assertSame('teklif', $lead->source);
        $this->assertStringContainsString('Annem', (string) $lead->message);

        // Anlaşmalı kurum üye olmasa da teklif verebilir.
        $this->assertTrue($this->kurum(['is_broker_managed' => true])->canSendQuote());
    }

    public function test_uye_yap_kalan_gunleri_korur_odeme_ve_iptal_donem_kaydeder(): void
    {
        $paket = $this->paket();
        $bas = now()->subMonths(2)->startOfDay();
        $f = $this->kurum(['is_claimed' => true, 'is_subscribed' => true, 'subscription_package_id' => $paket->id, 'subscription_plan' => 'yearly',
            'subscription_started_at' => $bas, 'subscription_paid_until' => now()->addMonths(10)->toDateString()]);
        $this->yetkili($f);
        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/kurum-ilgi-talepleri/kurum/'.$f->id.'/uye-yap', ['package_id' => $paket->id])->assertRedirect();
        $f->refresh();
        $this->assertTrue($f->subscription_paid_until->gte(now()->addMonths(21)->startOfDay()), 'Kalan günler korunmalı');
        $this->assertSame($bas->toDateString(), $f->subscription_started_at->toDateString(), 'İlk başlangıç korunmalı');
        $this->assertNotEmpty($f->uyelikDonemleri());

        $this->withSession(['admin_id' => $this->admin->id])->post('/admin/kurumlar/'.$f->id.'/abone-iptal')->assertRedirect();
        $f->refresh();
        $son = collect($f->uyelikDonemleri())->last();
        $this->assertTrue($son[1]->isToday(), 'İptalde dönem bugün kapanmalı');
    }

    public function test_onay_bekleyen_dekont_varken_ikincisi_alinmaz_ve_buyuk_dosya_reddedilir(): void
    {
        \App\Models\Setting::set('membership_live', '1');
        $paket = $this->paket();
        $f = $this->kurum(['is_claimed' => true]);
        $y = $this->yetkili($f);
        $panel = ['facility_user_id' => $y->id];
        $r = $this->withSession($panel)->post($this->s.'/kurum-panel/paketler/'.$paket->id, ['receipt' => UploadedFile::fake()->image('dekont.jpg')->size(3000)]);
        $r->assertSessionHasErrors('receipt');
        $this->withSession($panel)->post($this->s.'/kurum-panel/paketler/'.$paket->id, ['receipt' => UploadedFile::fake()->image('dekont.jpg', 600, 800)])->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\WalletTopup::where('facility_id', $f->id)->count());
        $this->withSession($panel)->post($this->s.'/kurum-panel/paketler/'.$paket->id, ['receipt' => UploadedFile::fake()->image('dekont2.jpg', 600, 800)])->assertSessionHas('info');
        $this->assertSame(1, \App\Models\WalletTopup::where('facility_id', $f->id)->count());
    }

    public function test_askidaki_hesaba_bildirim_gitmez_ve_kesme_isaretli_ad_onayi_bozmaz(): void
    {
        $f = $this->kurum(['name' => "Anne'nin Evi Huzurevi", 'is_claimed' => true, 'trial_started_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6)]);
        $aktif = $this->yetkili($f);
        $askida = FacilityUser::create(['facility_id' => $f->id, 'name' => 'Eski', 'email' => 'eski@kurum-deneme.com.tr', 'password' => Hash::make('Sifre12345!'), 'status' => 'suspended', 'email_verified_at' => now()]);
        $this->post($this->s.'/kurumlar/'.$f->slug.'/ziyaret-talebi', ['full_name' => 'Aile', 'phone' => '05320001122'])->assertSessionHasNoErrors();
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo($aktif->email));
        Mail::assertNotSent(NotificationMail::class, fn ($m) => $m->hasTo($askida->email));

        $html = $this->withSession(['admin_id' => $this->admin->id])->get('/admin/kurumlar?q=Anne')->assertOk()->getContent();
        $this->assertStringNotContainsString("confirm('Anne&#039;nin", $html, 'Kesme işareti onay penceresini bozmamalı');
    }

    public function test_teklif_hakki_biten_sahipli_kuruma_7_gun_verilir_sonra_on_kayitliya_doner(): void
    {
        $f = $this->kurum(['is_claimed' => true, 'claimed_at' => now()->subMonths(3), 'free_quote_credits' => 1]);
        $y = $this->yetkili($f);
        $f->refresh()->chargeForQuote();
        $f->refresh();
        $this->assertSame(0, (int) $f->free_quote_credits);
        $this->assertNotNull($f->teklif_hakki_bitti_at);
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo($y->email) && str_contains((string) $m->bodyText, 'üye olun'));
        $this->withSession(['facility_user_id' => $y->id])->get($this->s.'/kurum-panel/panel')->assertOk()
            ->assertSee('Ücretsiz teklif haklarınız doldu')->assertSee('Kalan süre: 7 gün');

        $this->artisan('kurum:teklif-hakki-suresi')->assertSuccessful();
        $this->assertTrue((bool) $f->fresh()->is_claimed, 'Süre dolmadan dönüş olmaz');

        $this->travel(8)->days();
        $this->artisan('kurum:teklif-hakki-suresi')->assertSuccessful();
        $f->refresh();
        $this->assertFalse((bool) $f->is_claimed);
        $this->assertNull($f->teklif_hakki_bitti_at);
        $this->assertSame('active', $y->fresh()->status, 'Panel hesabı açık kalır');
    }

    public function test_teklif_hakki_suresinde_uye_olan_kurum_sahipli_kalir(): void
    {
        $paket = $this->paket();
        $f = $this->kurum(['is_claimed' => true, 'claimed_at' => now()->subMonths(3), 'free_quote_credits' => 1]);
        $this->yetkili($f);
        $f->refresh()->chargeForQuote();
        $f->refresh()->activateMembership($paket);
        $this->assertNull($f->fresh()->teklif_hakki_bitti_at);
        $this->travel(8)->days();
        $this->artisan('kurum:teklif-hakki-suresi')->assertSuccessful();
        $this->assertTrue((bool) $f->fresh()->is_claimed);
    }

    public function test_listeleme_sirasi_premium_anlasmali_standart_ekonomik_sahipli_on_kayitli(): void
    {
        $eko = SubscriptionPackage::create(['kind' => 'membership', 'name' => 'Ekonomik', 'price' => 6000, 'months' => 12, 'is_active' => true, 'sort_order' => 1]);
        $std = SubscriptionPackage::create(['kind' => 'membership', 'name' => 'Standart', 'price' => 12000, 'months' => 12, 'is_active' => true, 'sort_order' => 2]);
        $pre = SubscriptionPackage::create(['kind' => 'membership', 'name' => 'Premium', 'price' => 24000, 'months' => 12, 'is_active' => true, 'sort_order' => 3, 'is_premium' => true]);
        $uye = fn ($p) => ['is_claimed' => true, 'is_subscribed' => true, 'subscription_package_id' => $p->id, 'subscription_paid_until' => now()->addMonths(6)->toDateString()];
        // Bilerek karışık sırada ve alt katmana avantaj (yüksek puan) verilerek oluşturulur.
        $ids = [
            'onkayitli' => $this->kurum(['rating' => 5, 'is_featured' => true])->id,
            'sahipli' => $this->kurum(['is_claimed' => true, 'rating' => 4.9])->id,
            'ekonomik' => $this->kurum($uye($eko) + ['rating' => 4.8])->id,
            'standart' => $this->kurum($uye($std) + ['rating' => 4.1])->id,
            'anlasmali' => $this->kurum(['is_broker_managed' => true, 'rating' => 3])->id,
            'premium' => $this->kurum($uye($pre) + ['rating' => 2])->id,
            'bitmis_premium' => $this->kurum(['is_claimed' => true, 'is_subscribed' => true, 'subscription_package_id' => $pre->id, 'subscription_paid_until' => now()->subDay()->toDateString(), 'rating' => 1])->id,
        ];
        $sira = Facility::query()->orderByListingPriority()->pluck('id')->all();
        $this->assertSame(
            [$ids['premium'], $ids['anlasmali'], $ids['standart'], $ids['ekonomik'], $ids['sahipli'], $ids['bitmis_premium'], $ids['onkayitli']],
            $sira
        );
    }
}
