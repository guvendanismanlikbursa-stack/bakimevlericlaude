<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// 31 Aralık 2026: Search Console 404 uyarısı - eski adresler 301 olur, simge açılır.
class EskiAdres404Test extends TestCase
{
    use RefreshDatabase;

    private function kurum(string $slug, bool $sahipli = false, ?string $eski = null): Facility
    {
        $il = City::firstOrCreate(['slug' => 'istanbul'], ['name' => 'Istanbul']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'ozel-egitim-merkezi'], ['name' => 'Ozel Egitim Merkezi', 'brand_scope' => 'ozel-egitim']);

        return Facility::create([
            'name' => $slug, 'slug' => $slug, 'old_slug' => $eski, 'city_id' => $il->id, 'facility_category_id' => $kat->id,
            'district' => 'Merkez', 'address' => 'Adres', 'phone' => '02120000000', 'description' => 'Aciklama',
            'is_published' => true, 'is_claimed' => $sahipli, 'claimed_at' => $sahipli ? now() : null, 'balance' => 0,
        ]);
    }

    public function test_eski_slug_sahiplen_adresi_yeni_adrese_gider(): void
    {
        $this->kurum('nese-anaokulu-1', false, 'nese-anaokulu');
        $this->get('/site/bakimevleri/kurumlar/nese-anaokulu/sahiplen')->assertStatus(301)->assertRedirectContains('/kurumlar/nese-anaokulu-1/sahiplen');
        $this->get('/site/bakimevleri/kurumlar/nese-anaokulu-1/sahiplen')->assertOk();
    }

    public function test_sahipli_kurumun_sahiplen_sayfasi_kurum_sayfasina_gider(): void
    {
        $this->kurum('dolu-kurum', true);
        $this->get('/site/bakimevleri/kurumlar/dolu-kurum/sahiplen')->assertStatus(302)->assertRedirectContains('/kurumlar/dolu-kurum');
    }

    public function test_eski_kategori_fiyat_ve_ilce_adresleri_yonlenir(): void
    {
        $this->get('/site/bakimevleri/kresler')->assertStatus(301)->assertRedirectContains('/kurumlar?bolum=cocuk');
        $this->get('/site/bakimevleri/gunduz-bakimevleri/balikesir')->assertStatus(301)->assertRedirectContains('/rehber/cocuk/balikesir');
        $this->get('/site/bakimevleri/huzurevleri/artvin')->assertStatus(301)->assertRedirectContains('/rehber/yasli-bakim/artvin');
        $this->get('/site/bakimevleri/fiyatlar/kresler/aydin')->assertStatus(301)->assertRedirectContains('/fiyat-rehberi/cocuk/aydin');
        $this->get('/site/bakimevleri/fiyatlar')->assertStatus(301)->assertRedirectContains('/fiyat-rehberi');
        $this->get('/site/bakimevleri/kurum/abc-kurum')->assertStatus(301)->assertRedirectContains('/kurumlar/abc-kurum');
        $this->get('/site/bakimevleri/bakim-asistani')->assertStatus(301)->assertRedirectContains('/bakim-danismani');
        $this->get('/site/bakimevleri/rehber/cocuk/istanbul/olmayan-ilce')->assertStatus(301)->assertRedirectContains('/rehber/cocuk/istanbul');
        $this->get('/site/bakimevleri/fiyat-rehberi/cocuk/istanbul/olmayan-ilce')->assertStatus(301)->assertRedirectContains('/fiyat-rehberi/cocuk/istanbul');
    }

    public function test_sonuna_sayi_eklenmis_tek_kuruma_yonlenir(): void
    {
        $this->kurum('kalamis-dinlenme-evi-4');
        $this->get('/site/bakimevleri/kurumlar/kalamis-dinlenme-evi')->assertStatus(301)->assertRedirectContains('/kurumlar/kalamis-dinlenme-evi-4');
        $this->kurum('iki-kurum-adi-1');
        $this->kurum('iki-kurum-adi-2');
        $this->get('/site/bakimevleri/kurumlar/iki-kurum-adi')->assertNotFound();
    }

    public function test_form_adresleri_405_yerine_yonlenir(): void
    {
        foreach (['soru-sor', 'yorum', 'ziyaret-talebi', 'olay'] as $islem) {
            $this->get('/site/bakimevleri/kurumlar/ornek-kurum/'.$islem)->assertStatus(301)->assertRedirectContains('/kurumlar/ornek-kurum');
        }
        $this->get('/site/bakimevleri/sanal-tur-olay')->assertStatus(301);
    }

    public function test_simge_acilir(): void
    {
        $this->get('/favicon.ico')->assertOk()->assertHeader('Content-Type', 'image/png');
    }
}
