<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LocationGuideController extends Controller
{
    /**
     * "Tum iller" rehber hub sayfasi: /rehber/{sectionSlug}/{citySlug} sayfalari
     * sitemap'te olsa da, siteyi gezen gercek bir ziyaretci (ve normal crawl
     * yapan Googlebot) onlara TIKLAYARAK ulasabilecegi bir sayfa yoktu -
     * sadece sitemap.xml'den bilinebiliyorlardi. 12 Agustos 2026: kullanicinin
     * talebi uzerine, 81 ilin TAMAMINA gercek <a href> linki veren bu hub
     * eklendi (footer'daki "Kesfet" bolumunden her sayfadan erisilebilir).
     */
    public function index(Request $request)
    {
        $brand = current_brand();
        $sectionSlug = $request->route('sectionSlug');

        $section = active_service_section($sectionSlug, $brand);
        abort_if(($section['slug'] ?? null) !== $sectionSlug, 404);
        // 2 Aralık 2026 (kullanıcı onayı): bölümün sahibi başka siteyse kalıcı yönlendirme (canonical yetmedi -
        // Google Ekim'de taradığı kopyaları ayrı sayfa olarak tutup aynı aramada sahip siteyle yarıştırıyordu).
        if ($__sahip = bolum_sahibi_url($sectionSlug)) {
            return redirect()->away($__sahip, 301);
        }

        $cities = City::cachedAll();
        $sections = service_sections();

        return view("themes.{$brand['theme']}.location-guide-index", compact('brand', 'section', 'sections', 'cities'));
    }

    public function show(Request $request)
    {
        $brand = current_brand();
        $sectionSlug = $request->route('sectionSlug');
        $citySlug = $request->route('citySlug');
        $districtSlug = $request->route('districtSlug');

        $section = active_service_section($sectionSlug, $brand);
        abort_if(($section['slug'] ?? null) !== $sectionSlug, 404);
        // 2 Aralık 2026 (kullanıcı onayı): bölümün sahibi başka siteyse kalıcı yönlendirme (canonical yetmedi -
        // Google Ekim'de taradığı kopyaları ayrı sayfa olarak tutup aynı aramada sahip siteyle yarıştırıyordu).
        if ($__sahip = bolum_sahibi_url($sectionSlug)) {
            return redirect()->away($__sahip, 301);
        }

        $city = (City::findBySlugCached($citySlug) ?? abort(404));
        $districts = districts_for_city($city->name);
        $districtName = $this->resolveDistrict($districts, $districtSlug);

        // 11 Eylul 2026: kullanicinin bildirdigi tekrarlayan "Too many
        // connections" hatasi - bu sayfa Turkiye'deki 81 il x binlerce ilce
        // kombinasyonunu kapsiyor, Googlebot gibi botlar kisa surede pek
        // cok farkli kombinasyonu art arda geziyor. Her ziyarette 2 ayri
        // sorgu (sayim + liste) calisiyordu; sonuc 15 dakikalik kisa sureli
        // onbellege alindi - ayni il/ilce tekrar ziyaret edilirse veritabanina
        // hic gidilmiyor.
        $guideCacheKey = 'location-guide:v3:'.md5(implode('|', [
            $brand['slug'], $section['slug'], $city->id, $districtName ?? '',
        ]));

        ['facilityCount' => $facilityCount, 'facilities' => $facilities, 'priceRange' => $priceRange, 'tumKurumlar' => $tumKurumlar] = $this->cachedGuide(
            $guideCacheKey, function () use ($section, $city, $districtName) {
                // 30 Eylul 2026: paylasilan scope'a tasindi (bkz. Facility::
                // scopeOrderByListingPriority ayni tarihli yorum).
                // 23 Kasım 2026: bkz. config/brands.php seo_scopes ("Bursa Kreşleri" sayfasında yalnız kreşler).
                $query = Facility::discoverable()
                    ->forBrand($section['seo_scopes'] ?? $section['scopes'])
                    ->where('city_id', $city->id)
                    ->with(['city', 'category', 'images'])
                    ->orderByListingPriority();

                if ($districtName) {
                    $query->where('district', $districtName);
                }

                $facilityCount = (clone $query)->count();
                // 2 Aralık 2026 (URL denetimi): ilçe sayfası yalnız 12 kuruma bağlanıyordu (ör. Pendik: 162 kurumdan 12);
                // kalan kurum sayfalarını Google aylardır yeniden taramıyordu. İlçedeki tüm kurumlara sade A-Z bağlantı listesi.
                $tumKurumlar = $districtName
                    ? (clone $query)->setEagerLoads([])->reorder()->orderBy('name')->limit(400)->get(['slug', 'name'])
                        ->map(fn ($f) => ['slug' => $f->slug, 'ad' => $f->name])->all()
                    : [];
                $facilities = $query->limit(12)->get();
                $priceRange = $this->priceRangeFor($section['seo_scopes'] ?? $section['scopes'], $city->id, $districtName);

                return compact('facilityCount', 'facilities', 'priceRange', 'tumKurumlar');
            }
        );

        $nearDistricts = collect($districts)->take(18)->values();
        $content = site_section_content($brand['slug'], $section['slug']);
        $sectionCategories = FacilityCategory::cachedPublic()->whereIn('brand_scope', $section['scopes'])->values();
        $category = null;
        $topicTitle = $section['seo_title'] ?? $section['title'];
        $guideContent = guide_page_content($brand, $city->name, $districtName, $section['title'].' kurumları', $facilityCount);
        $content['faq_preview'] = $this->withLocalFaq($content['faq_preview'] ?? [], $city->name, $districtName, $topicTitle, $priceRange, $facilityCount, $section['slug']);

        return view("themes.{$brand['theme']}.location-guide", compact(
            'brand',
            'section',
            'city',
            'districtName',
            'nearDistricts',
            'facilities',
            'facilityCount',
            'content',
            'category',
            'sectionCategories',
            'guideContent',
            'priceRange',
            'tumKurumlar'
        ));
    }

    /**
     * Kategori-ozel rehber sayfasi: "Istanbul Huzurevi Rehberi" gibi,
     * genis bolum yerine tek bir alt-kategoriye daralan sayfa.
     */
    public function showCategory(Request $request)
    {
        $brand = current_brand();
        $sectionSlug = $request->route('sectionSlug');
        $citySlug = $request->route('citySlug');
        $categorySlug = $request->route('categorySlug');
        $districtSlug = $request->route('districtSlug');

        $section = active_service_section($sectionSlug, $brand);
        abort_if(($section['slug'] ?? null) !== $sectionSlug, 404);
        // 2 Aralık 2026 (kullanıcı onayı): bölümün sahibi başka siteyse kalıcı yönlendirme (canonical yetmedi -
        // Google Ekim'de taradığı kopyaları ayrı sayfa olarak tutup aynı aramada sahip siteyle yarıştırıyordu).
        if ($__sahip = bolum_sahibi_url($sectionSlug)) {
            return redirect()->away($__sahip, 301);
        }

        $category = FacilityCategory::findBySlugCached($categorySlug, $brand['category_scope']) ?? abort(404);
        abort_if((service_section_for_scope($category->brand_scope)['slug'] ?? null) !== $sectionSlug, 404);

        $city = (City::findBySlugCached($citySlug) ?? abort(404));
        $districts = districts_for_city($city->name);
        $districtName = $this->resolveDistrict($districts, $districtSlug);

        $guideCacheKey = 'location-guide-cat:v2:'.md5(implode('|', [
            $brand['slug'], $section['slug'], $category->id, $city->id, $districtName ?? '',
        ]));

        ['facilityCount' => $facilityCount, 'facilities' => $facilities, 'priceRange' => $priceRange, 'tumKurumlar' => $tumKurumlar] = $this->cachedGuide(
            $guideCacheKey, function () use ($section, $category, $city, $districtName) {
                $query = Facility::discoverable()
                    ->where('facility_category_id', $category->id)
                    ->where('city_id', $city->id)
                    ->with(['city', 'category', 'images'])
                    ->orderByListingPriority();

                if ($districtName) {
                    $query->where('district', $districtName);
                }

                $facilityCount = (clone $query)->count();
                // 2 Aralık 2026 (URL denetimi): ilçe sayfası yalnız 12 kuruma bağlanıyordu (ör. Pendik: 162 kurumdan 12);
                // kalan kurum sayfalarını Google aylardır yeniden taramıyordu. İlçedeki tüm kurumlara sade A-Z bağlantı listesi.
                $tumKurumlar = $districtName
                    ? (clone $query)->setEagerLoads([])->reorder()->orderBy('name')->limit(400)->get(['slug', 'name'])
                        ->map(fn ($f) => ['slug' => $f->slug, 'ad' => $f->name])->all()
                    : [];
                $facilities = $query->limit(12)->get();
                $priceRange = $this->priceRangeFor($section['scopes'], $city->id, $districtName, $category->id);

                return compact('facilityCount', 'facilities', 'priceRange', 'tumKurumlar');
            }
        );

        $nearDistricts = collect($districts)->take(18)->values();
        $content = site_section_content($brand['slug'], $section['slug']);
        $sectionCategories = FacilityCategory::cachedPublic()->whereIn('brand_scope', $section['scopes'])->values();
        $guideContent = guide_page_content($brand, $city->name, $districtName, $category->name, $facilityCount);
        $content['faq_preview'] = $this->withLocalFaq($content['faq_preview'] ?? [], $city->name, $districtName, $category->name, $priceRange, $facilityCount, $section['slug']);

        return view("themes.{$brand['theme']}.location-guide", compact(
            'brand',
            'section',
            'city',
            'districtName',
            'nearDistricts',
            'facilities',
            'facilityCount',
            'content',
            'category',
            'sectionCategories',
            'guideContent',
            'priceRange',
            'tumKurumlar'
        ));
    }

    /**
     * 26 Agustos 2026: kullanicinin talebi - "il+kategori" Google
     * aramalarinda gorunmememizin bir nedeni de bu sayfanin govde
     * metninin (kontrol listesi + SSS) TAMAMEN bolum-bazli (config/
     * site_content.php) olup, binlerce il/ilce sayfasinda BIREBIR ayni
     * olmasiydi - sadece baslik/sehir adi degisiyordu. Google bu turde
     * "govde metni neredeyse ayni, sadece degisken yer tutucu farkli"
     * sayfalari dusuk kaliteli/kopya icerik olarak degerlendirebilir.
     * Bu metot GERCEK veriden (o sehir/ilcedeki kurumlarin gercek
     * fiyatlari) sayfaya OZGU, gercek bir fiyat araligi hesaplar - hicbir
     * iki sayfa (farkli il/ilce/kategori kombinasyonu oldugu surece) ayni
     * degeri gostermez.
     */
    // Rehber sayfalari nadiren degisir: 6 saat taze onbellek + "son bilinen iyi" kopya.
    // Veritabani gecici erisilemezse (hosting kesintisi) sayfa hata vermek yerine son iyi kopyayi gosterir.
    private function cachedGuide(string $key, \Closure $build): array
    {
        $fresh = Cache::get($key);
        if ($fresh !== null) {
            return $fresh;
        }
        try {
            $value = $build();
        } catch (\Illuminate\Database\QueryException $e) {
            $stale = Cache::get($key.':stale');
            if ($stale !== null) {
                return $stale;
            }
            throw $e;
        }
        Cache::put($key, $value, now()->addHours(6));
        Cache::forever($key.':stale', $value);

        return $value;
    }

    private function priceRangeFor(array $scopes, int $cityId, ?string $districtName, ?int $categoryId = null): ?array
    {
        $query = Facility::discoverable()
            ->where('city_id', $cityId)
            ->whereNotNull('price_min')
            ->where('price_min', '>', 0);

        if ($categoryId) {
            $query->where('facility_category_id', $categoryId);
        } else {
            $query->forBrand($scopes);
        }

        if ($districtName) {
            $query->where('district', $districtName);
        }

        $stats = $query->selectRaw('MIN(price_min) as min_price, MAX(COALESCE(price_max, price_min)) as max_price, COUNT(*) as priced_count')->first();

        if (! $stats || ! $stats->priced_count || ! $stats->min_price) {
            return null;
        }

        return [
            'min' => (float) $stats->min_price,
            'max' => (float) $stats->max_price,
            'priced_count' => (int) $stats->priced_count,
        ];
    }

    /**
     * bkz. priceRangeFor() ayni tarihli yorum - bolum-bazli sabit SSS
     * listesinin BASINA, o sayfaya ozgu (gercek fiyat/kurum sayisi
     * iceren) 1-2 soru-cevap ekler. Fiyat verisi yoksa (bu bolgede henuz
     * fiyat girilmis kurum yoksa) sadece kurum sayisina dayanan tek bir
     * soru eklenir - hicbir zaman uydurma/genellenmis bir rakam kullanilmaz.
     */
    private function withLocalFaq(array $baseFaq, string $cityName, ?string $districtName, string $topicTitle, ?array $priceRange, int $facilityCount, ?string $sectionSlug = null): array
    {
        $location = trim(($districtName ? $districtName.', ' : '').$cityName);
        $local = [];

        if ($priceRange) {
            $min = number_format($priceRange['min'], 0, ',', '.');
            $max = number_format($priceRange['max'], 0, ',', '.');
            $answer = $priceRange['min'] === $priceRange['max']
                ? "{$location} bölgesinde {$topicTitle} fiyatları platformumuzdaki güncel verilere göre aylık {$min} TL civarındadır."
                : "{$location} bölgesinde {$topicTitle} fiyatları platformumuzdaki güncel verilere göre aylık {$min} TL ile {$max} TL arasında değişmektedir. Kesin fiyat için kuruma doğrudan teklif talebi göndermenizi öneririz.";
            $local[] = ["{$location} bölgesinde {$topicTitle} fiyatları ne kadar?", $answer];
        }

        if ($facilityCount > 0) {
            $local[] = [
                "{$location} bölgesinde kaç {$topicTitle} kurumu var?",
                "Şu anda platformumuzda {$location} bölgesinde {$facilityCount} adet {$topicTitle} kurumu listelenmektedir, güncel listeye sayfadaki kurum kartlarından ulaşabilirsiniz.",
            ];
        }

        // 13 Ekim 2026: kullanicinin talebi - pazar arastirmasinda tespit
        // edilen, sik aranan ama platformda hic karsiligi olmayan uzun
        // kuyruklu ifadeler (ornegin "calisan anne kres destegi", "7/24
        // hemsireli yasli bakim evi") buraya bolume ozel, GERCEK bir
        // bilgilendirme cumlesiyle eklenir - uydurma veri degil, genel
        // dogru bilgi.
        if ($sectionSlug === 'cocuk-bakim' || $sectionSlug === 'cocuk') {
            $local[] = [
                "{$location} bölgesinde çalışan anne/baba için kreş desteği var mı?",
                "Bazı belediyeler ve işletmeler çalışan ebeveynler için kreş desteği/indirimi sunabilir; bu, kurumdan kuruma ve dönemden döneme değişir. {$location} bölgesindeki kurumlarla doğrudan görüşerek güncel kreş desteği ve erken kayıt fırsatlarını öğrenebilirsiniz.",
            ];
        }
        if ($sectionSlug === 'yasli-bakim') {
            $local[] = [
                "{$location} bölgesinde 7/24 hemşireli yaşlı bakım evi var mı?",
                "{$location} bölgesindeki kurumların çoğu 7/24 hemşire/bakım personeli desteği sunar; Alzheimer/demans veya yatalak hasta bakımı gibi özel ihtiyaçlar için bu hizmetin kapsamını kuruma doğrudan sormanızı öneririz.",
            ];
        }

        return [...$local, ...$baseFaq];
    }

    private function resolveDistrict(array $districts, ?string $districtSlug): ?string
    {
        if (! $districtSlug) {
            return null;
        }

        foreach ($districts as $candidate) {
            if (Str::slug($candidate) === $districtSlug) {
                return $candidate;
            }
        }

        // 31 Aralık 2026: tanınmayan ilçe adresi (eski/yanlış yazım) 404 yerine ilin sayfasına 301 olur.
        throw new \Illuminate\Http\Exceptions\HttpResponseException(
            redirect('/'.\Illuminate\Support\Str::beforeLast(request()->path(), '/'), 301)
        );
    }
}
