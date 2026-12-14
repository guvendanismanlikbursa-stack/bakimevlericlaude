<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityGoogleReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// 14 Aralık 2026: aylık Google yorum turu - yeni yorum yoksa dokunulmaz, yalnız olumlular (4-5; yoksa 3) eklenir, eskiler korunur.
class AylikYorumTuruTest extends TestCase
{
    use RefreshDatabase;

    private function kurum(string $ad, int $goruntulenme = 0): Facility
    {
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);

        return Facility::create(['name' => $ad, 'slug' => \Illuminate\Support\Str::slug($ad), 'city_id' => $sehir->id, 'facility_category_id' => $kat->id,
            'district' => 'Nilüfer', 'address' => 'A|dres', 'phone' => '0224 555 00 00', 'is_published' => true, 'services' => ['bakim'], 'views_count' => $goruntulenme]);
    }

    private function icerAl(array $veri): string
    {
        $dosya = tempnam(sys_get_temp_dir(), 'yorum');
        file_put_contents($dosya, json_encode($veri));
        $this->artisan('yorum:turu', ['islem' => 'icer-al', '--dosya' => $dosya])->assertSuccessful();

        return $dosya;
    }

    public function test_hedef_listesi_cok_goruntulenen_once(): void
    {
        $az = $this->kurum('Az Huzurevi', 5);
        $cok = $this->kurum('Çok Huzurevi', 500);
        $this->artisan('yorum:turu', ['islem' => 'hedefler'])
            ->expectsOutputToContain($cok->id.'|Çok Huzurevi|A dres|Bursa|Nilüfer|')
            ->assertSuccessful();
    }

    public function test_yeni_yoksa_dokunulmaz_yeni_olumlu_eklenir_olumsuz_eklenmez(): void
    {
        $f = $this->kurum('Güneş Huzurevi');
        FacilityGoogleReview::create(['facility_id' => $f->id, 'author_name' => 'Ayşe', 'rating' => 5, 'body' => 'Çok ilgililer', 'position' => 0, 'fetched_at' => now()->subMonth()]);
        $eskiTarih = FacilityGoogleReview::first()->updated_at;

        // Aynı yorum tekrar geldi: hiçbir şey değişmez.
        $this->icerAl([['facility_id' => $f->id, 'maps_url' => 'https://maps.example/x', 'reviews' => [['author_name' => 'ayşe ', 'rating' => 5, 'body' => 'Çok  ilgililer']]]]);
        $this->assertSame(1, FacilityGoogleReview::where('facility_id', $f->id)->count());
        $this->assertEquals($eskiTarih, FacilityGoogleReview::first()->updated_at);
        $this->assertSame('https://maps.example/x', $f->fresh()->google_maps_url);

        // Yeni: 4 yıldız eklenir, 1 ve 3 yıldız eklenmez (kurumda 4-5 var); eski 5 yıldız korunur, yeni başta.
        $this->icerAl([['facility_id' => $f->id, 'reviews' => [
            ['author_name' => 'Mehmet', 'rating' => 1, 'body' => 'Kötü'],
            ['author_name' => 'Zeynep', 'rating' => 4, 'body' => 'Temiz ve düzenli'],
            ['author_name' => 'Ali', 'rating' => 3, 'body' => 'İdare eder'],
            ['author_name' => 'Ayşe', 'rating' => 5, 'body' => 'Çok ilgililer'],
        ]]]);
        $this->assertSame(['Zeynep', 'Ayşe'], FacilityGoogleReview::where('facility_id', $f->id)->orderBy('position')->pluck('author_name')->all());
        $this->assertNotNull($f->fresh()->google_reviews_fetched_at);

        // Yalnız olumsuz yeni yorum: dokunulmaz.
        $this->icerAl([['facility_id' => $f->id, 'reviews' => [['author_name' => 'Can', 'rating' => 2, 'body' => 'Olmadı'], ['author_name' => 'Zeynep', 'rating' => 4, 'body' => 'Temiz ve düzenli']]]]);
        $this->assertSame(2, FacilityGoogleReview::where('facility_id', $f->id)->count());
    }

    public function test_hic_4_5_yoksa_3_yildiz_kabul(): void
    {
        $f = $this->kurum('Ay Huzurevi');
        $this->icerAl([['facility_id' => $f->id, 'reviews' => [['author_name' => 'Ali', 'rating' => 3, 'body' => 'Fena değil'], ['author_name' => 'Can', 'rating' => 2, 'body' => 'Olmadı']]]]);
        $this->assertSame(['Ali'], FacilityGoogleReview::where('facility_id', $f->id)->pluck('author_name')->all());
    }

    public function test_yazisiz_yorum_alinmaz(): void
    {
        $f = $this->kurum('Yıldız Huzurevi');
        $this->icerAl([['facility_id' => $f->id, 'reviews' => [['author_name' => 'Boş', 'rating' => 5, 'body' => ''], ['author_name' => 'Kısa', 'rating' => 5, 'body' => ' iyi '], ['author_name' => 'Etiket', 'rating' => 5, 'body' => '11 ay önce düzenlendi'], ['author_name' => 'Etiket2', 'rating' => 5, 'body' => 'Okul öncesi (3-5 yaş)'], ['author_name' => 'Dolu', 'rating' => 5, 'body' => 'Çok temiz bir yer']]]]);
        $this->assertSame(['Dolu'], FacilityGoogleReview::where('facility_id', $f->id)->pluck('author_name')->all());
    }
}
