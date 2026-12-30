<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\ContentPage;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $brand = current_brand();

        $xml = Cache::remember("sitemap:{$brand['slug']}", now()->addHours(6), function () use ($brand) {
            return $this->buildXml($brand);
        });

        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /**
     * 22 Aralık 2026: önbellek boşken bakimevleri.com haritası ~21 sn sürüyordu (Bing'de bakimevibul.com haritası
     * "indirilemedi" hatasındaydı). seo:harita-hazirla her 4 saatte bu metotla haritayı önceden üretir; önbellek
     * 7 saat tutulur, arama motoru her zaman hazır haritayı alır.
     */
    public function onbellegeHazirla(array $brand): int
    {
        $xml = $this->buildXml($brand);
        Cache::put("sitemap:{$brand['slug']}", $xml, now()->addHours(7));

        return substr_count($xml, '<loc>');
    }

    private function buildXml(array $brand): string
    {
        $urls = collect();
        $brandSlug = $brand['slug'];
        $prefix = $this->brandBaseUrl($brandSlug);
        $sections = service_sections();
        $cities = City::orderBy('slug')->get(['id', 'slug', 'name', 'updated_at']);

        // 12 Agustos 2026: kullanicinin talebi - "3 farkli bolum 3 farkli
        // siteden toplansin, birebir ayni SEO/kopya tehlikesi olmasin". 3
        // marka AYNI envanteri (category_scope hepsinde full) paylastigi
        // icin, bir markanin KENDI bolumu DISINDAKI il/ilce rehberi, fiyat
        // rehberi, vitrin ve kurum sayfalarini sitemap'e eklemek digerinde
        // BIREBIR AYNI icerigi iki kez Google'a bildirmek anlamina gelirdi.
        // Bu yuzden sitemap'teki bolum-bazli URL'ler SADECE markanin kendi
        // varsayilan bolumunu kapsar (digerleri hala sitede gezilebilir,
        // sadece Google'a ayrica bildirilmez - ayrica bkz.
        // layouts/brand.blade.php'deki noindex korumasi, otoriter katman
        // odur, bu sadece kesif/oncelik katmanidir).
        $ownSection = $sections[$brand['default_section']] ?? null;
        $sectionsForSitemap = $ownSection ? [$ownSection] : [];
        $ownScopes = $ownSection['scopes'] ?? $brand['category_scope'];
        $categories = FacilityCategory::cachedPublic()->whereIn('brand_scope', $ownScopes)->values();
        $bolumQuery = $ownSection ? '?bolum='.$ownSection['slug'] : '';

        $urls->push($this->url($prefix, 'daily', '1.0'));
        $urls->push($this->url($prefix.'/kurumlar', 'daily', '0.9'));
        $urls->push($this->url($prefix.'/karar-sihirbazi', 'weekly', '0.8'));
        $urls->push($this->url($prefix.'/bakim-danismani', 'weekly', '0.8'));
        $urls->push($this->url($prefix.'/karsilastir', 'weekly', '0.7'));
        // 9 Kasım 2026 (SEO denetimi): /favoriler oturum ister, giriş sayfasına yönlendiriyordu; haritadan çıkarıldı.
        $urls->push($this->url($prefix.'/sss', 'monthly', '0.6'));
        // 18 Ekim 2026: İyilik Hareketi sayfası yalnızca yayına alındıktan sonra.
        if (membership_live()) {
            $urls->push($this->url($prefix.'/iyilik-hareketi', 'monthly', '0.6'));
        }
        $urls->push($this->url($prefix.'/bakim-rehberi', 'weekly', '0.7'));
        $urls->push($this->url($prefix.'/fiyat-rehberi', 'weekly', '0.7'));
        $urls->push($this->url($prefix.'/istatistikler', 'weekly', '0.5'));
        // Vitrin (kesif) sayfalari: bolumsuz hali TUM kategorileri karistirip
        // 3 markada da ayni cikardigi icin artik markanin KENDI bolumune
        // qualifiy edilmis halde sitemap'e giriyor (bkz. grid-page.blade.php
        // ve recent-photos.blade.php'deki noindex esleseni).
        $urls->push($this->url($prefix.'/dogrulanmis-kurumlar'.$bolumQuery, 'daily', '0.6'));
        $urls->push($this->url($prefix.'/son-guncellenen-kurumlar'.$bolumQuery, 'daily', '0.6'));
        $urls->push($this->url($prefix.'/yeni-eklenen-kurumlar'.$bolumQuery, 'daily', '0.6'));
        $urls->push($this->url($prefix.'/son-sahiplenilen-kurumlar'.$bolumQuery, 'daily', '0.5'));
        $urls->push($this->url($prefix.'/en-cok-goruntulenen-kurumlar'.$bolumQuery, 'daily', '0.5'));
        $urls->push($this->url($prefix.'/son-eklenen-fotograflar'.$bolumQuery, 'daily', '0.4'));

        $districtCombos = $this->districtCombosBySection();
        $categoryCityCombos = $this->categoryCityCombos();
        $categoryDistrictCombos = $this->categoryCityDistrictCombos();

        // 15 Eylul 2026: kullanicinin talebi - il/ilce rehberi sayfalarinin
        // lastmod'u $city->updated_at kullaniyordu, ama City kaydi neredeyse
        // hic degismiyor (isim/slug sabit) - sayfanin GERCEK icerigi (kurum
        // sayisi/fiyat araligi) surekli degistigi halde Google'a "bu sayfa
        // aylardir ayni" sinyali veriliyordu, yeniden taranma sıklığını
        // azaltiyordu. O ildeki kurumlarin EN SON guncellenme tarihi cok
        // daha dogru bir tazelik sinyali - tek gruplu sorguyla (N+1 degil)
        // hesaplanir, zaten 6 saatlik sitemap onbellegi icinde calisir.
        $cityFreshness = Facility::discoverable()->forBrand($ownScopes)
            ->selectRaw('city_id, MAX(updated_at) as last_updated')
            ->groupBy('city_id')
            ->pluck('last_updated', 'city_id');

        foreach ($sectionsForSitemap as $section) {
            // 2 Aralık 2026 (URL denetimi): "?bolum=<kendi bölümü>" ana sayfa ve /kurumlar kopyalarıydı - Google ana sayfayı
            // "kopya", /kurumlar?bolum= sayfasını "noindex" diye dışlıyordu. Haritadan çıkarıldı (bkz. canonical_url()).
            $urls->push($this->url($prefix.'/rehber/'.$section['slug'], 'weekly', '0.7'));
            // 18 Kasım 2026: ülke geneli fiyat sayfaları ("kreş fiyatları", "fizik tedavi fiyatları" gibi il belirtilmeyen aramalar).
            $urls->push($this->url($prefix.'/fiyat-rehberi/'.$section['slug'], 'weekly', '0.8'));
            // 16 Aralık 2026: yıllık fiyat raporu (bkz. PriceGuideController::rapor).
            $urls->push($this->url($prefix.'/fiyat-raporu/'.$section['slug'], 'weekly', '0.8'));
            // 30 Aralık 2026: Okul Yaşı Hesaplama yalnız çocuk bölümünün sahibi olan sitenin haritasında.
            if ($section['slug'] === 'cocuk') {
                $urls->push($this->url($prefix.'/okul-yasi-hesaplama', 'monthly', '0.7'));
            }
            foreach ($categories as $category) {
                // 2 Aralık 2026: ana kategorinin fiyat sayfası bölüm sayfasının kopyası (asıl adresi bölüm sayfası) - haritada yok.
                if (fiyat_kategori_kopyasi($section, $category->slug)) {
                    continue;
                }
                $urls->push($this->url($prefix.'/fiyat-rehberi/'.$section['slug'].'/kategori/'.$category->slug, 'weekly', '0.7'));
            }

            foreach ($cities as $city) {
                // 15 Eylul 2026: selectRaw ile gelen MAX(updated_at) ham bir
                // metin (string) olarak donuyor, Facility::updated_at gibi
                // otomatik Carbon'a cevrilmiyor - url() metodu Carbon
                // bekledigi icin (->toAtomString() cagiriyor) burada acikca
                // Carbon::parse() ile cevirmezsek "string uzerinde metot
                // cagirilamaz" hatasi cikardi.
                $cityLastmod = isset($cityFreshness[$city->id])
                    ? \Illuminate\Support\Carbon::parse($cityFreshness[$city->id])
                    : $city->updated_at;
                $urls->push($this->url($prefix.'/rehber/'.$section['slug'].'/'.$city->slug, 'weekly', '0.6', $cityLastmod));
                $urls->push($this->url($prefix.'/fiyat-rehberi/'.$section['slug'].'/'.$city->slug, 'weekly', '0.6', $cityLastmod));

                foreach ($districtCombos[$section['slug']][$city->slug] ?? [] as $district) {
                    // 9 Kasım 2026: kullanıcının kararı (SEO denetimi) - kurumu olmayan ilçe sayfaları
                    // haritaya girmez; Google boş sayfa çokluğunu "zayıf içerik" sayıyordu.
                    if (! $district['has_facilities']) {
                        continue;
                    }
                    $urls->push($this->url(
                        $prefix.'/rehber/'.$section['slug'].'/'.$city->slug.'/'.$district['slug'],
                        $district['has_facilities'] ? 'weekly' : 'monthly',
                        $district['has_facilities'] ? '0.55' : '0.35',
                        $cityLastmod
                    ));
                    // 26 Agustos 2026: kullanicinin talebi - "il+ilce olarak
                    // maksimum kapsamli olmali", ozellikle fiyat odakli
                    // aramalar icin (aileler once fiyat arastiriyor). Bu
                    // ilce-seviye fiyat-rehberi URL'leri eskiden HIC
                    // eklenmiyordu (sadece il-seviye + kategori+ilce
                    // kombinasyonu vardi) - rehber/... ile BIREBIR ayni
                    // kapsamda esitlendi.
                    $urls->push($this->url(
                        $prefix.'/fiyat-rehberi/'.$section['slug'].'/'.$city->slug.'/'.$district['slug'],
                        $district['has_facilities'] ? 'weekly' : 'monthly',
                        $district['has_facilities'] ? '0.55' : '0.35',
                        $cityLastmod
                    ));
                }
            }

            foreach (config("site_content.brands.{$brandSlug}.pages", []) as $slug => $page) {
                if (str_starts_with($slug, $section['slug'].'-')) {
                    $urls->push($this->url($prefix.'/sayfa/'.$slug, 'monthly', '0.6'));
                }
            }

            // 13 Ekim 2026: kullanicinin talebi - "turkiye genelli olacak il
            // ilce bazli" tani-rehberi sayfalari (Disleksi, Otizm, Ergoterapi,
            // Dil ve Konusma Terapisi, Duyu Butunleme). Bu sayfalar AYNI
            // kurum kumesini (ozel-egitim+rehabilitasyon+fizik-tedavi) listeler,
            // bu yuzden yukarida zaten hesaplanmis districtCombos['rehabilitasyon']
            // DOGRUDAN tekrar kullanilir - ayri bir sorgu gerekmez. Diger
            // bolumlerle AYNI "sadece markanin kendi bolumu" politikasi.
            if ($section['slug'] === 'rehabilitasyon') {
                foreach (array_keys(\App\Http\Controllers\Public\TaniRehberiController::TANILAR) as $taniSlug) {
                    foreach ($cities as $city) {
                        $cityLastmod = isset($cityFreshness[$city->id])
                            ? \Illuminate\Support\Carbon::parse($cityFreshness[$city->id])
                            : $city->updated_at;
                        $urls->push($this->url($prefix.'/tani-rehberi/'.$taniSlug.'/'.$city->slug, 'weekly', '0.6', $cityLastmod));

                        foreach ($districtCombos['rehabilitasyon'][$city->slug] ?? [] as $district) {
                            if (! $district['has_facilities']) {
                                continue;
                            }
                            $urls->push($this->url(
                                $prefix.'/tani-rehberi/'.$taniSlug.'/'.$city->slug.'/'.$district['slug'],
                                'weekly', '0.5', $cityLastmod
                            ));
                        }
                    }
                }
            }
        }

        foreach ($categories as $category) {
            $section = service_section_for_scope($category->brand_scope);
            if (! $section || $section['slug'] !== ($ownSection['slug'] ?? null)) {
                continue;
            }

            // 2 Aralık 2026 (URL denetimi): 23 Kasım'dan beri ana kategorinin fiyat sayfası (her bölümde) ve kreşte şehir
            // rehberi sayfası, bölüm sayfasının kopyası olarak asıl adresi bölüm sayfasını gösteriyor (bkz. price-guide /
            // location-guide.blade.php). Harita bu ~900 kopyayı ayrı sayfa diye bildiriyordu - çelişkili sinyal, çıkarıldı.
            // 15 Aralık 2026: yaşlı bakımda huzurevi / yaşlı bakım evi fiyat sayfaları ve rehabilitasyonda ana kategori rehber sayfası da kopya.
            $anaKategori = fiyat_kategori_kopyasi($section, $category->slug);
            $rehberKopya = rehber_kategori_kopyasi($section, $category->slug);

            foreach ($categoryCityCombos[$category->slug] ?? [] as $citySlug) {
                if (! $rehberKopya) {
                    $urls->push($this->url($prefix.'/rehber/'.$section['slug'].'/'.$citySlug.'/kategori/'.$category->slug, 'weekly', '0.6'));
                }
                if (! $anaKategori) {
                    $urls->push($this->url($prefix.'/fiyat-rehberi/'.$section['slug'].'/'.$citySlug.'/kategori/'.$category->slug, 'weekly', '0.6'));
                }
            }

            foreach ($categoryDistrictCombos[$category->slug] ?? [] as $combo) {
                if (! $rehberKopya) {
                    $urls->push($this->url($prefix.'/rehber/'.$section['slug'].'/'.$combo['city_slug'].'/kategori/'.$category->slug.'/'.$combo['district_slug'], 'weekly', '0.5'));
                }
                if (! $anaKategori) {
                    $urls->push($this->url($prefix.'/fiyat-rehberi/'.$section['slug'].'/'.$combo['city_slug'].'/kategori/'.$category->slug.'/'.$combo['district_slug'], 'weekly', '0.5'));
                }
            }
        }

        // 5 Kasım 2026: yayın tarihi gelmemiş rehber yazıları haritada yok.
        ContentPage::where('brand', $brandSlug)->yayinda()->get(['slug', 'updated_at'])->each(function ($page) use ($urls, $prefix) {
            $urls->push($this->url($prefix.'/sayfa/'.$page->slug, 'monthly', '0.6', $page->updated_at));
        });

        // 12 Agustos 2026: kullanicinin talebi - kopya icerik korumasi kurum
        // detay sayfalarina da genisletildi: sitemap artik markanin KENDI
        // bolumune ait kurumlari bildirir (digerleri hala calisir/gezilebilir,
        // sadece noindex - bkz. facilities/show.blade.php).
        Facility::discoverable()->forBrand($ownScopes)->orderBy('updated_at', 'desc')
            ->chunk(200, function ($facilities) use ($urls, $prefix) {
                foreach ($facilities as $facility) {
                    $urls->push($this->url($prefix.'/kurumlar/'.$facility->slug, 'weekly', '0.8', $facility->updated_at));
                }
            });

        // 25 Ekim 2026: kullanıcının talebi - Doktorlar bölümü ve kurum/doktor siteleri için
        // maksimum görünürlük. Asıl adres bakimevleri.com olduğundan yalnızca onun haritasında.
        if ($brandSlug === 'bakimevleri') {
            $this->doktorAdresleri($urls, $prefix);
        }

        return view('sitemap', ['urls' => $urls->unique('loc')->values()])->render();
    }

    /** Doktorlar bölümü (il / ilçe / branş sayfaları, doktor profilleri) + yayındaki kurum ve doktor siteleri. */
    private function doktorAdresleri($urls, string $prefix): void
    {
        if (doctors_live()) {
            $urls->push($this->url($prefix.'/uzmanlar', 'daily', '0.8'));
            $dagilim = \App\Support\DoktorSeo::dagilim();
            $ekle = function (string $yol, string $oncelik) use ($urls, $prefix) {
                $urls->push($this->url($prefix.'/uzmanlar/'.$yol, 'weekly', $oncelik));
            };
            $dagilim->pluck('il_slug')->unique()->each(fn ($il) => $ekle($il, '0.7'));
            $dagilim->whereNotNull('brans_slug')->map(fn ($r) => $r['il_slug'].'/'.$r['brans_slug'])->unique()->each(fn ($y) => $ekle($y, '0.7'));
            $dagilim->whereNotNull('ilce_slug')->map(fn ($r) => $r['il_slug'].'/'.$r['ilce_slug'])->unique()->each(fn ($y) => $ekle($y, '0.6'));
            $dagilim->whereNotNull('ilce_slug')->whereNotNull('brans_slug')->map(fn ($r) => $r['il_slug'].'/'.$r['ilce_slug'].'/'.$r['brans_slug'])->unique()->each(fn ($y) => $ekle($y, '0.7'));

            \App\Models\Expert::query()->where('is_published', true)->select(['id', 'slug', 'updated_at'])->orderBy('id')
                ->chunk(500, function ($doktorlar) use ($urls, $prefix) {
                    foreach ($doktorlar as $d) {
                        $urls->push($this->url($prefix.'/doktor/'.$d->slug, 'weekly', '0.6', $d->updated_at));
                    }
                });
        }

        // Kendi alan adı olmayan, yayındaki kurum ve doktor siteleri bakimevleri.com altında yayınlanır.
        $kurumSitesi = app(\App\Http\Controllers\Public\KurumSitesiController::class);
        \App\Models\FacilityWebsite::query()->with('facility')->where('status', 'yayinda')->where(fn ($q) => $q->whereNull('custom_domain')->orWhere('custom_domain', ''))->get()
            ->each(function ($s) use ($urls, $prefix, $kurumSitesi) {
                $urls->push($this->url($prefix.'/siteler/'.$s->slug, 'weekly', '0.7', $s->updated_at));
                foreach ($kurumSitesi->sayfaListesi($s) as $sayfa) {
                    $urls->push($this->url($prefix.'/siteler/'.$s->slug.'/'.$sayfa, 'weekly', '0.5', $s->updated_at));
                }
            });
        \App\Models\ExpertWebsite::query()->where('status', 'yayinda')->where(fn ($q) => $q->whereNull('custom_domain')->orWhere('custom_domain', ''))->get(['slug', 'updated_at'])
            ->each(fn ($s) => $urls->push($this->url($prefix.'/dr/'.$s->slug, 'weekly', '0.7', $s->updated_at)));
    }

    /**
     * Il+ilce (bolum bazli) kombinasyonlari.
     *
     * 12 Agustos 2026: kullanicinin acik talebi - "81 il ve ilcelerinde
     * gecerli olacak": eskiden SADECE gercek kurumu (>=3) olan ilceler
     * sitemap'e giriyordu, geri kalan ~973 ilcenin buyuk cogunlugu Google'a
     * hic bildirilmiyordu (LocationGuideController::show() sayfayi 0 kurumla
     * da render eder, ama sitemap'te olmayan bir sayfayi Google kolay kolay
     * kesfetmez). Artik HER (bolum x il x gercek ilce) kombinasyonu sitemap'e
     * giriyor - gercek kurumu olanlar onceki gibi 'weekly'/0.55 ile, kurumu
     * olmayanlar (henuz) daha dusuk sinyalli 'monthly'/0.35 ile. Boylece
     * mevcut guclu sayfalarin onceligi ASLA dusurulmez, sadece eksik il/ilce
     * kapsami tamamlanir (bkz. buildXml() cagrisi).
     *
     * @return array<string, array<string, array<int, array{slug: string, has_facilities: bool}>>> [sectionSlug => [citySlug => [{slug, has_facilities}, ...]]]
     */
    private function districtCombosBySection(): array
    {
        $rows = DB::table('facilities')
            ->join('facility_categories', 'facilities.facility_category_id', '=', 'facility_categories.id')
            ->join('cities', 'facilities.city_id', '=', 'cities.id')
            ->where('facilities.is_published', true)
            ->whereNotNull('facilities.district')
            ->where('facilities.district', '!=', '')
            ->select('cities.slug as city_slug', 'cities.name as city_name', 'facilities.district', 'facility_categories.brand_scope', DB::raw('count(*) as cnt'))
            ->groupBy('cities.slug', 'cities.name', 'facilities.district', 'facility_categories.brand_scope')
            ->get();

        $bucketed = [];
        foreach ($rows as $row) {
            $section = service_section_for_scope($row->brand_scope);
            if (! $section) {
                continue;
            }

            $key = $section['slug'].'|'.$row->city_slug;
            $bucketed[$key]['city_name'] = $row->city_name;
            $bucketed[$key]['districts'][$row->district] = ($bucketed[$key]['districts'][$row->district] ?? 0) + $row->cnt;
        }

        // Gercek kurumu olan ilceler: [sectionSlug|citySlug][districtSlug] = true
        // 9 Kasım 2026: eşik 3'ten 1'e indi - haritaya artık yalnız kurumu olan ilçeler giriyor,
        // 1-2 kurumlu ilçe de gerçek içerik taşıdığı için dışarıda kalmamalı.
        $withFacilities = [];
        foreach ($bucketed as $key => $data) {
            $validDistricts = collect(districts_for_city($data['city_name']));

            foreach ($data['districts'] as $districtName => $count) {
                if ($count < 1) {
                    continue;
                }

                $slug = Str::slug($districtName);
                if (! $validDistricts->first(fn ($d) => Str::slug($d) === $slug)) {
                    continue;
                }

                $withFacilities[$key][$slug] = true;
            }
        }

        $sections = service_sections();
        $cities = City::orderBy('slug')->get(['slug', 'name']);

        $result = [];
        foreach ($sections as $section) {
            foreach ($cities as $city) {
                $key = $section['slug'].'|'.$city->slug;

                foreach (districts_for_city($city->name) as $districtName) {
                    $slug = Str::slug($districtName);
                    $result[$section['slug']][$city->slug][] = [
                        'slug' => $slug,
                        'has_facilities' => isset($withFacilities[$key][$slug]),
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * Il+kategori kombinasyonlari (>= 3 kurum).
     *
     * @return array<string, array<int, string>> [categorySlug => [citySlug, ...]]
     */
    private function categoryCityCombos(): array
    {
        $rows = DB::table('facilities')
            ->join('facility_categories', 'facilities.facility_category_id', '=', 'facility_categories.id')
            ->join('cities', 'facilities.city_id', '=', 'cities.id')
            ->where('facilities.is_published', true)
            ->select('cities.slug as city_slug', 'facility_categories.slug as category_slug', DB::raw('count(*) as cnt'))
            ->groupBy('cities.slug', 'facility_categories.slug')
            ->havingRaw('count(*) >= 3')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->category_slug][] = $row->city_slug;
        }

        return $result;
    }

    /**
     * Il+ilce+kategori kombinasyonlari (>= 3 kurum, en uzun-kuyruk katman).
     *
     * @return array<string, array<int, array{city_slug: string, district_slug: string}>>
     */
    private function categoryCityDistrictCombos(): array
    {
        $rows = DB::table('facilities')
            ->join('facility_categories', 'facilities.facility_category_id', '=', 'facility_categories.id')
            ->join('cities', 'facilities.city_id', '=', 'cities.id')
            ->where('facilities.is_published', true)
            ->whereNotNull('facilities.district')
            ->where('facilities.district', '!=', '')
            ->select('cities.slug as city_slug', 'cities.name as city_name', 'facilities.district', 'facility_categories.slug as category_slug', DB::raw('count(*) as cnt'))
            ->groupBy('cities.slug', 'cities.name', 'facilities.district', 'facility_categories.slug')
            ->havingRaw('count(*) >= 3')
            ->get();

        $result = [];
        $cityDistrictCache = [];
        foreach ($rows as $row) {
            if (! array_key_exists($row->city_name, $cityDistrictCache)) {
                $cityDistrictCache[$row->city_name] = collect(districts_for_city($row->city_name));
            }

            $slug = Str::slug($row->district);
            if (! $cityDistrictCache[$row->city_name]->first(fn ($d) => Str::slug($d) === $slug)) {
                continue;
            }

            $result[$row->category_slug][] = ['city_slug' => $row->city_slug, 'district_slug' => $slug];
        }

        return $result;
    }

    /**
     * 2 Aralık 2026 (Search Console URL denetimi): kurum sayfalarının ~%36'sını Google en son Ağustos-Eylül'de, sayfa
     * henüz noindex iken taramış ve geri gelmemişti ("noindex ile hariç tutuldu"). Site haritası kurumun kendi güncellenme
     * tarihini bildirdiği için Google sayfanın değiştiğini bilmiyordu - oysa bu sayfa türlerinin şablonu (başlık, açıklama,
     * içerik bölümleri) gerçekten değişti. Kurum / fiyat / şehir rehberi sayfalarında tarih, son şablon değişikliğinden
     * eskiyse o tarih bildirilir. Bu sayfa türlerinin şablonunda anlamlı bir değişiklik yapınca bu tarihi güncelle.
     */
    private const SABLON_DEGISIM = '2026-12-02 12:00:00';

    private function url(string $loc, string $changefreq, string $priority, $lastmod = null): array
    {
        if ($lastmod && preg_match('#/(kurumlar/|fiyat-rehberi|rehber/)#', $loc)) {
            $sablon = \Illuminate\Support\Carbon::parse(self::SABLON_DEGISIM, 'Europe/Istanbul');
            $lastmod = $lastmod->lt($sablon) ? $sablon : $lastmod;
        }

        return [
            'loc' => $loc,
            // 22 Aralık 2026: gerçek değişiklik tarihi olmayan sayfaya "şimdi" yazılmaz. Her harita üretiminde
            // sabit sayfalar "bugün değişti" görünüyordu; Bing lastmod'a güvenmiyor, IndexNow da her gün aynı
            // sayfaları gönderiyordu (Bing uyarısı: "IndexNow is in batch mode").
            'lastmod' => optional($lastmod)->toAtomString(),
            'changefreq' => $changefreq,
            'priority' => $priority,
        ];
    }

    private function brandBaseUrl(string $brandSlug): string
    {
        $brand = config("brands.brands.{$brandSlug}", []);
        $domain = $brand['domains'][0] ?? null;

        if (! $domain) {
            return url('/site/'.$brandSlug);
        }

        if (preg_match('#^https?://#i', $domain)) {
            return rtrim($domain, '/');
        }

        $scheme = parse_url(config('app.url'), PHP_URL_SCHEME) ?: request()->getScheme();
        return $scheme.'://'.rtrim($domain, '/');
    }
}
