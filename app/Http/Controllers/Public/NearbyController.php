<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Facility;
use App\Models\NearbySearch;
use App\Services\GeoLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

// "Yakinimdaki Kurumlar": once tarayici konumunu en yakin il merkezine
// eslestirip o ilin kurum listesine yonlendirir (koordinati olmayan
// kurumlar icin il-bazli yaklasiklik). Ayrica, veri cekici/admin formundan
// gercek lat/lng girilmis kurumlar varsa bunlarin gercek mesafesi de
// hesaplanip redirect URL'ine eklenir; hedef sayfa (facilities.index) bu
// durumda "gercek yakinimdaki kurumlar" seridini gosterir.
class NearbyController extends Controller
{
    public function locate(Request $request, GeoLookupService $geo)
    {
        $data = $request->validate([
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
            // 10 Aralık 2026: kreş sayfalarındaki "Size en yakın kreşleri gösterin" düğmesi bölümü de gönderir.
            'bolum' => 'nullable|string|max:40',
        ]);

        $nearest = $geo->nearestCity($data['lat'], $data['lng']);

        if (! $nearest) {
            return response()->json(['ok' => false], 404);
        }

        $city = City::where('slug', Str::slug($nearest['city']))->first();

        if (! $city) {
            return response()->json(['ok' => false], 404);
        }

        $brand = current_brand();

        // Kayitli olsun olmasin, "Yakinimda Ara" tiklamasi yapan HERKESIN
        // konumu kaydedilir - admin talep yogunlugunun gercekte nerelerden
        // geldigini gorebilsin diye (bkz. admin.nearby-searches.index).
        // Bu kayit basarisiz olsa bile ozelligin kendisi (yonlendirme) calismaya
        // devam etmeli, bu yuzden hata sadece loglanir.
        try {
            NearbySearch::create([
                'brand' => $brand['slug'],
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'city_name' => $city->name,
                'ip' => $request->ip(),
                'family_user_id' => session('family_user_id'),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Yakinimda ara kaydi olusturulamadi: ' . $e->getMessage());
        }
        $hasNearbyFacilities = Facility::discoverable()
            ->forBrand($brand['category_scope'])
            ->whereNotNull('lat')->whereNotNull('lng')
            ->exists();

        $redirectParams = ['city' => $city->slug];
        if (! empty($data['bolum']) && array_key_exists($data['bolum'], service_sections())) {
            $redirectParams = ['bolum' => $data['bolum']] + $redirectParams;
        }
        if ($hasNearbyFacilities) {
            $redirectParams['lat'] = $data['lat'];
            $redirectParams['lng'] = $data['lng'];
        }

        return response()->json([
            'ok' => true,
            'city_slug' => $city->slug,
            'city_name' => $city->name,
            'distance_km' => round($nearest['distance_km']),
            'redirect_url' => brand_route('facilities.index', $redirectParams),
        ]);
    }
}
