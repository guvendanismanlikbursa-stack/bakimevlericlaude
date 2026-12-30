<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Support\OkulYasi;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// 30 Aralık 2026: Okul Yaşı Hesaplama - MEB md. 11 ay sınırları ve kartın yalnız çocuk bölümü listesinde görünmesi.
class OkulYasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_ay_hesabi_ve_sinirlar(): void
    {
        $ref = OkulYasi::referans(2027);
        $this->assertSame(69, OkulYasi::ay(Carbon::parse('2021-12-30'), $ref));
        $this->assertSame(68, OkulYasi::ay(Carbon::parse('2021-12-31'), $ref));
        $this->assertSame('kres', OkulYasi::durum(35)[0]);
        $this->assertSame('anasinifi', OkulYasi::durum(57)[0]);
        $this->assertSame('ilkokul-ertelenebilir', OkulYasi::durum(69)[0]);
        $this->assertSame(2027, OkulYasi::varsayilanYil(Carbon::parse('2026-12-30')));
        $this->assertSame(2028, OkulYasi::varsayilanYil(Carbon::parse('2027-10-01')));
    }

    public function test_sayfa_ve_kart(): void
    {
        Carbon::setTestNow('2026-12-30');
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kres = FacilityCategory::firstOrCreate(['slug' => 'kres'], ['name' => 'Kreş', 'brand_scope' => 'cocuk-bakim']);
        $yasli = FacilityCategory::firstOrCreate(['slug' => 'yasli-bakim-evi'], ['name' => 'Yaşlı Bakım Evi', 'brand_scope' => 'yasli-bakim']);
        foreach ([['deneme-kres', $kres], ['deneme-yasli', $yasli]] as [$slug, $kat]) {
            Facility::create(['name' => $slug, 'slug' => $slug, 'city_id' => $sehir->id, 'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'is_published' => true, 'is_claimed' => true]);
        }

        $this->get('/okul-yasi-hesaplama')->assertOk()->assertSee('Okul Yaşı Hesaplama 2027-2028')->assertSee('FAQPage', false);
        $this->get('/okul-yasi-hesaplama?dogum=2021-12-30&yil=2027')->assertOk()
            ->assertSee('İlkokul 1. sınıfa başlar (ertelenebilir)')->assertSee('69 aylık')->assertSee('noindex,follow', false);
        $this->get('/okul-yasi-hesaplama?dogum=abc')->assertOk()->assertSee('Lütfen geçerli bir doğum tarihi girin.');

        $this->get('/kurumlar?bolum=cocuk')->assertOk()->assertSee('Okul Yaşı Hesapla');
        $this->get('/kurumlar?bolum=yasli-bakim')->assertOk()->assertDontSee('Okul Yaşı Hesapla');
        $this->get('/kurumlar?bolum=rehabilitasyon')->assertOk()->assertDontSee('Okul Yaşı Hesapla');
        Carbon::setTestNow();
    }
}
