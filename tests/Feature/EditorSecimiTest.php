<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

// 21 Aralık 2026 (kullanıcı kararı): "Editör Seçimi"nde en son 360° sanal tur eklenen kurum en başta.
class EditorSecimiTest extends TestCase
{
    use RefreshDatabase;

    public function test_en_son_tur_eklenen_kurum_basta_gorunur(): void
    {
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'yasli-bakim-evi'], ['name' => 'Yaşlı Bakım Evi', 'brand_scope' => 'yasli-bakim']);
        $kres = FacilityCategory::firstOrCreate(['slug' => 'kres'], ['name' => 'Kreş', 'brand_scope' => 'cocuk-bakim']);
        $kok = public_path('sanal-tur');
        $vardi = is_dir($kok);
        try {
            foreach (['deneme-eski-tur' => '2098-01-01', 'deneme-yeni-tur' => '2099-01-01', 'deneme-kres-tur' => '2099-02-01'] as $slug => $tarih) {
                Facility::create(['name' => $slug, 'slug' => $slug, 'city_id' => $sehir->id, 'facility_category_id' => $slug === 'deneme-kres-tur' ? $kres->id : $kat->id,
                    'district' => 'Nilüfer', 'is_published' => true, 'is_claimed' => true, 'rating' => 4]);
                File::ensureDirectoryExists($kok.'/'.$slug);
                File::put($kok.'/'.$slug.'/index.html', 'x');
                File::put($kok.'/'.$slug.'/eklendi.txt', $tarih);
            }
            $yanit = $this->get('/?bolum=yasli-bakim')->assertOk()->assertSee('360° sanal turu en son eklenen kurumlar');
            $this->assertSame(['deneme-yeni-tur', 'deneme-eski-tur'], $yanit->viewData('editorsPicks')->pluck('slug')->all());
            $yanit->assertSee('tur-el-ikon', false);
            $cocuk = $this->get('/?bolum=cocuk')->assertOk();
            $this->assertSame(['deneme-kres-tur'], $cocuk->viewData('editorsPicks')->pluck('slug')->all());
        } finally {
            File::deleteDirectory($kok.'/deneme-eski-tur');
            File::deleteDirectory($kok.'/deneme-yeni-tur');
            File::deleteDirectory($kok.'/deneme-kres-tur');
            if (! $vardi) {
                @rmdir($kok);
            }
        }
    }
}
