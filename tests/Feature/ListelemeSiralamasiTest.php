<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 21 Aralık 2026: kullanıcının talebi - kurum türü sırası (anlaşmalı > üye > sahipli >
 * ön kayıtlı) korunur; her türün kendi içinde video olan, sonra görseli çok olan öne geçer.
 */
class ListelemeSiralamasiTest extends TestCase
{
    use RefreshDatabase;

    private function kurum(string $ad, array $ek = [], int $gorsel = 0): Facility
    {
        $sehir = City::firstOrCreate(['slug' => 'istanbul'], ['name' => 'Istanbul']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'yasli-bakim-evi'], ['name' => 'Yasli Bakim Evi', 'brand_scope' => 'yasli-bakim']);
        $f = Facility::create(array_merge([
            'name' => $ad, 'slug' => Str::slug($ad), 'city_id' => $sehir->id, 'facility_category_id' => $kat->id,
            'district' => 'Merkez', 'address' => 'Adres', 'phone' => '02120000000', 'description' => 'Aciklama',
            'capacity' => 20, 'price_min' => 1000, 'price_max' => 2000, 'services' => ['bakim'],
            'is_published' => true, 'is_featured' => false, 'is_claimed' => true, 'claimed_at' => now(),
            'free_quote_credits' => 0, 'balance' => 0, 'rating' => 4.0,
        ], $ek));
        for ($i = 0; $i < $gorsel; $i++) {
            FacilityImage::create(['facility_id' => $f->id, 'path' => "facilities/test-{$f->id}-{$i}.webp", 'sort_order' => $i]);
        }

        return $f;
    }

    public function test_tur_icinde_video_sonra_gorsel_sayisi_ama_tur_sirasi_once(): void
    {
        $azGorsel = $this->kurum('Sahipli Az Gorsel', [], 1);
        $cokGorsel = $this->kurum('Sahipli Cok Gorsel', [], 6);
        $videolu = $this->kurum('Sahipli Videolu', ['video_path' => 'facilities/videos/x.mp4'], 0);
        $anlasmali = $this->kurum('Anlasmali Uc Gorsel', ['is_broker_managed' => true], 3);
        $onKayitli = $this->kurum('On Kayitli Bes Gorsel', ['is_claimed' => false, 'claimed_at' => null], 5);

        $sira = Facility::query()->orderByListingPriority()->pluck('id')->all();

        $this->assertSame([$anlasmali->id, $videolu->id, $cokGorsel->id, $azGorsel->id, $onKayitli->id], $sira);
    }
}
