<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RedirectsOutOfRangePagination;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\District;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityAgeGroup;
use App\Models\FacilityImage;
use App\Models\FacilityProgramType;
use App\Models\FacilityRoomType;
use App\Services\FacilityArchiveService;
use App\Services\FacilityImportImageService;
use App\Services\GeocodingService;
use App\Services\ImageCompressionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacilityController extends Controller
{
    use RedirectsOutOfRangePagination;

    private const MAX_GALLERY_IMAGES = 10;
    public function index(Request $request)
    {
        $query = $this->filteredQuery($request, includeCategory: true)->with(['city', 'category', 'images', 'facilityUsers', 'website']);

        // 30 Eylul 2026: kullanicinin talebi - "hangi kurum ne kadar
        // GERCEKTEN goruntulenme almis" sorusuna cevap: siralama HER ZAMAN
        // gercek (lifetime) views_count'a gore yapilir, otomatik eklenen
        // (boosted_views_count) siralamayi ASLA etkilemez.
        match ($request->query('sort')) {
            'views_desc' => $query->orderByDesc('views_count'),
            'views_asc' => $query->orderBy('views_count'),
            default => $query->latest(),
        };

        $facilities = $query->paginate(15)->withQueryString();
        $ownershipTypes = ['ozel' => 'Özel', 'kamu' => 'Kamu', 'belediye' => 'Belediye', 'vakif' => 'Vakıf'];

        if ($redirect = $this->redirectIfPageOutOfRange($request, $facilities)) {
            return $redirect;
        }

        // 12 Agustos 2026: admin panelindeki arama/filtre kutulari da (aynen
        // site tarafi gibi) sayfa yenilenmeden aninda sonuc guncelliyor -
        // kategori kirilimi gibi agir aggregate'i her tus vurusunda tekrar
        // hesaplamamak icin bu yolda atlaniyor, sadece tablo+sayfalama doner.
        if ($request->ajax()) {
            // 18 Agustos 2026: kullanicinin bildirdigi gercek hata - kurum
            // gorseli eklerken tarayici GERI tusuna basinca ekranda ham
            // JSON metni ({"count":...,"html":"..."}) goruldu. Kok neden:
            // bu AJAX (fetch) yaniti hicbir cache basligi tasimiyordu,
            // adres cubugu location-filter-script.blade.php'de
            // history.replaceState ile URL'i degistiriyor - tarayici GERI
            // tusuna basinca o URL'e AYNI (fetch'ten kalma) yaniti
            // sunucuya sormadan onbellekten geri getirebiliyordu. no-store
            // bu onbelleklemeyi tamamen engeller.
            return response()->json([
                'count' => $facilities->total(),
                'html' => view('admin.facilities._results', compact('facilities', 'ownershipTypes'))->render(),
            ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        $brands = config('brands.brands');
        $cities = City::orderBy('name')->get();
        $categories = FacilityCategory::orderBy('name')->get();
        $districtMap = $cities->mapWithKeys(fn ($city) => [$city->slug => districts_for_city($city->name)]);

        // Secilen kategori disindaki tum filtreler uygulanmis haliyle, kategori
        // bazinda kirilim: admin "Tum Kategoriler" secili iken bile bu filtreye
        // (il/ilce/marka/kurulus turu/sahiplenme) uyan kurumlarin kategoriye gore
        // dagilimini gorebilsin.
        $categoryBreakdown = $this->filteredQuery($request, includeCategory: false)
            ->selectRaw('facility_category_id, count(*) as total')
            ->groupBy('facility_category_id')
            ->get()
            ->mapWithKeys(fn ($row) => [$categories->firstWhere('id', $row->facility_category_id)?->name ?? 'Diğer' => $row->total])
            ->sortByDesc(fn ($count) => $count)
            ->all();

        return view('admin.facilities.index', compact('facilities', 'brands', 'cities', 'categories', 'districtMap', 'ownershipTypes', 'categoryBreakdown'));
    }

    private function filteredQuery(Request $request, bool $includeCategory)
    {
        $query = Facility::query();

        // 30 Eylul 2026: kullanicinin bildirdigi gercek sikayet - platform:
        // check-user-flows'un GUNLUK olarak yeniden kullandigi kalici test
        // kurumlari (qatest-daily-{brand}-claimed/-unclaimed/-broker, bkz.
        // CheckUserFlows.php ensureClaimedFacility/ensureUnclaimedFacility)
        // BILEREK HIC SILINMIYOR (testler onlara guvenir) ama admin kurum
        // listesinde GERCEK kurumlarin arasinda goruntu kirliligi yapiyordu.
        // Veri silinmiyor, sadece bu listeden gizleniyor.
        $query->where('name', 'not like', 'QATEST%');

        if ($request->filled('brand')) {
            $scope = config("brands.brands.{$request->brand}.category_scope", []);
            $query->forBrand($scope);
        }

        // 3 Eylul 2026: kullanicinin talebi - eskiden ayri iki filtre vardi
        // ("Kuruluş Türleri" ozel/kamu/belediye/vakif VE "Sahiplenme"
        // claimed/unclaimed). Kamu/belediye/vakif kurumlari zaten veritabanindan
        // ayiklandigi icin o filtre artik anlamsizdi - kullanicinin gercekten
        // ihtiyaci olan 3 durum (Ön Kayıt / Anlaşmalı / Sahipli) tek bir
        // filtrede birlestirildi. is_claimed ve is_broker_managed BIRBIRINDEN
        // BAGIMSIZ oldugu icin (bkz. Admin\BrokerController::toggleFacility()
        // yorumu) "Anlaşmalı" her iki durumda da (sahiplenilmis veya
        // sahiplenilmemis) olabilir - bu yuzden once o kontrol edilir.
        if ($request->filled('status')) {
            match ($request->status) {
                'broker_managed' => $query->where('is_broker_managed', true),
                'claimed' => $query->where('is_claimed', true)->where('is_broker_managed', false),
                'pre_registered' => $query->where('is_claimed', false)->where('is_broker_managed', false),
                default => null,
            };
        }

        if ($request->filled('city')) {
            $query->whereHas('city', fn ($q) => $q->where('slug', $request->city));
        }

        if ($request->filled('district')) {
            $query->where('district', $request->district);
        }

        // 11 Ekim 2026: kullanicinin talebi - il/ilce gibi mahalleye gore de
        // filtreleme yapilabilsin. Mahalle serbest metin (facility-neighborhood-fill
        // tarafindan dolduruluyor, sabit bir liste degil), bu yuzden il/ilce
        // dropdown'lari gibi secim degil, isim arama gibi LIKE ile calisir.
        if ($request->filled('mahalle')) {
            $query->whereTrLike('neighborhood', $request->string('mahalle'));
        }

        if ($includeCategory && $request->filled('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->category));
        }

        // 28 Temmuz 2026: kurum ismiyle arama - toplu Excel ice aktarmada
        // yanlis kategoriye dusmus kurumlari (ör. "kres"/"rehabilitasyon"
        // gecen bir isim Yasli Bakim Evi kategorisinde) admin'in yapisal
        // filtrelerle degil, isim/anahtar kelimeyle bulup duzeltebilmesi
        // icin (bkz. miscategory-scan/-fix ops uclariyla ayni ihtiyac).
        if ($request->filled('q')) {
            $query->whereTrLike('name', $request->string('q'));
        }

        // 22 Eylul 2026: kullanicinin talebi - Google Haritalar'dan otomatik
        // koordinat cekilirken (konumvericekici) bazi kurumlar Google'da
        // net/tekil bir eslesme bulunamadigi icin BILEREK atlandi (yanlis
        // konum yazmamak icin) - kullanici bunlari admin panelinde gorup
        // elle tamamlamak istiyor.
        //
        // 11 Ekim 2026: kullanicinin talebi - ayri konum/telefon/gorsel
        // kutulari yerine TEK bir "Eksiklik" dropdown'u (arayuz sadelesti).
        // Eski 'konum=eksik' parametresi geriye donuk calismaya devam eder.
        $eksiklik = $request->filled('eksik') ? $request->eksik : ($request->filled('konum') && $request->konum === 'eksik' ? 'konum' : null);
        if ($eksiklik === 'konum') {
            $query->whereNull('lat');
        } elseif ($eksiklik === 'telefon') {
            $query->where(function ($q) {
                $q->whereNull('phone')->orWhere('phone', '')->orWhereRaw("phone REGEXP '[0-9]' = 0");
            });
        } elseif ($eksiklik === 'gorsel') {
            $query->whereNotExists(function ($sq) {
                $sq->select(\Illuminate\Support\Facades\DB::raw(1))->from('facility_images')
                    ->whereColumn('facility_images.facility_id', 'facilities.id')
                    ->where('facility_images.path', 'not like', 'facilities/demo/%');
            });
        } elseif ($eksiklik === 'mahalle') {
            // 11 Ekim 2026: kullanicinin talebi - site capinda mahalle
            // taramasi (facility-neighborhood-fill) adres/koordinat
            // eslesmedigi icin bos biraktigi kurumlari admin elle
            // tamamlayabilsin diye.
            $query->where(function ($q) {
                $q->whereNull('neighborhood')->orWhere('neighborhood', '');
            });
        }

        // 30 Eylul 2026: kullanicinin talebi - "hangi kurum ne kadar
        // GERCEKTEN goruntulenme almis" sorusuna cevap: bu filtre otomatik
        // eklenen (boosted_views_count) DEGIL, sadece gercek (lifetime)
        // views_count uzerinden calisir.
        if ($request->filled('views_min')) {
            $query->where('views_count', '>=', (int) $request->views_min);
        }

        // 1 Ekim 2026: kullanicinin talebi - geri eklenen "Kuruluş Türü"
        // filtresi (bkz. index.blade.php ayni tarihli yorum).
        if ($request->filled('ownership')) {
            if ($request->ownership === 'isaretsiz') {
                $query->whereNull('ownership_type');
            } else {
                $query->where('ownership_type', $request->ownership);
            }
        }

        // 19 Ekim 2026: kullanıcının talebi - internet sitesi olmayan kurumlar
        // admin listesinde de ayrılabilsin (bkz. Facility::scopeWebsiteFilter).
        if ($request->filled('site')) {
            $query->websiteFilter($request->string('site')->toString());
        }

        return $query;
    }

    public function create(Request $request)
    {
        $cities = City::orderBy('name')->get();
        $categories = FacilityCategory::orderBy('name')->get();
        $serviceSections = service_sections();

        $facility = new Facility($request->only([
            'name',
            'city_id',
            'district',
            'address',
            'lat',
            'lng',
            'phone',
            'email',
            'description',
            'capacity',
            'price_min',
            'price_max',
            'cover_image',
            'facility_category_id',
        ]));

        return view('admin.facilities.form', [
            'facility' => $facility,
            'cities' => $cities,
            'categories' => $categories,
            'serviceSections' => $serviceSections,
        ]);
    }

    public function store(Request $request, GeocodingService $geocodingService, FacilityImportImageService $importImageService)
    {
        $data = $this->validateData($request);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['services'] = $this->parseServices($request->input('services_raw'), $request->input('services', []));
        $data['is_published'] = $request->boolean('is_published');
        $data['is_featured'] = $request->boolean('is_featured');
        $data['allows_visit_service'] = $request->boolean('allows_visit_service');
        $data['site_visited_at'] = $request->boolean('site_visited') ? now() : null;
        $data['is_claimed'] = false;
        $data['district_id'] = $this->resolveDistrictId($data['district'] ?? null, $data['city_id']);

        // 17 Agustos 2026: kullanicinin talebi - admin panelden elle kurum
        // eklerken koordinat girmez, sadece adres yazar; girilen adrese gore
        // otomatik konumlandirilmazsa kurum sayfasinda Google Haritalar hic
        // gorunmez (bkz. Facility::hasPreciseLocation()).
        if (! filled($data['lat'] ?? null) && ! filled($data['lng'] ?? null) && filled($data['address'] ?? null)) {
            $cityName = City::find($data['city_id'])?->name;
            $coords = $geocodingService->geocodeAddress($data['address'], $data['district'] ?? null, $cityName);
            if ($coords) {
                $data['lat'] = $coords['lat'];
                $data['lng'] = $coords['lng'];
            }
        }

        $facility = new Facility;
        // 30 Ekim 2026: internet sitesi adresi girilip durum boş bırakıldıysa "var" sayılır.
        if (filled($data['website_url'] ?? null) && ! filled($data['website_status'] ?? null)) {
            $data['website_status'] = 'var';
        }
        if (array_key_exists('website_url', $data) && filled($data['website_url'] ?? null) && ! preg_match('#^https?://#i', $data['website_url'])) {
            $data['website_url'] = 'https://'.ltrim($data['website_url'], '/');
        }
        if (array_key_exists('website_status', $data) && (($data['website_status'] ?? null) !== $facility->website_status || ($data['website_url'] ?? null) !== $facility->website_url)) {
            $data['website_checked_at'] = now();
        }
        if ($request->has('opening_hours')) {
            $data['opening_hours'] = Facility::formdanSaatler($data['opening_hours'] ?? null);
        }
        $facility = Facility::create($data);

        $this->storeUploadedImages($request, $facility);
        $this->storeUploadedVideo($request, $facility);
        $this->syncPriceOptions($request, 'room_types', $facility, 'roomTypes', FacilityRoomType::TYPES, 'room_type');
        $this->syncPriceOptions($request, 'age_groups', $facility, 'ageGroups', FacilityAgeGroup::TYPES, 'age_group');
        $this->syncPriceOptions($request, 'program_types', $facility, 'programTypes', FacilityProgramType::TYPES, 'program_type');
        // 1 Eylul 2026: kullanicinin talebi - "yeni kurum eklendiginde
        // otomatik ornek yemek listesi gorseli eklensin, Turkiye geneli" -
        // bkz. FacilityImportImageService::attachDefaultMenuImage() yorumu.
        $importImageService->attachDefaultMenuImage($facility);

        return redirect()->route('admin.facilities.edit', $facility)->with('success', 'Kurum ön kayıt olarak eklendi. Şimdi demo görseller ekleyebilirsiniz.');
    }

    public function edit(Request $request, Facility $facility)
    {
        $cities = City::orderBy('name')->get();
        $categories = FacilityCategory::orderBy('name')->get();
        $serviceSections = service_sections();
        $facility->load(['images', 'facilityUsers', 'marketingNotes', 'claims' => fn ($q) => $q->latest(), 'balanceLogs', 'category', 'roomTypes', 'ageGroups', 'programTypes']);
        // 18 Agustos 2026: kullanicinin talebi - filtrelenmis listeden gelip
        // ayni kurumda birden fazla gorsel ekleyip/silen admin artik HER
        // kayittan sonra listeye geri atilmiyor (bkz. update() ayni tarihli
        // yorum) - bu yuzden "hangi filtreli listeden geldi" bilgisi artik
        // query string uzerinden (?return_to=...) TASINIYOR, aksi halde
        // ikinci kayittan sonra url()->previous() bu DUZENLEME sayfasinin
        // kendisini gosterir ve orijinal liste linki kaybolurdu.
        $returnTo = $this->safeReturnTo($request->query('return_to')) ?? $this->safeReturnTo(url()->previous());

        return view('admin.facilities.form', compact('facility', 'cities', 'categories', 'serviceSections', 'returnTo'));
    }

    public function update(Request $request, Facility $facility, GeocodingService $geocodingService)
    {
        $data = $this->validateData($request, $facility->id);

        if ($data['name'] !== $facility->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $facility->id);
            // 17 Agustos 2026: kullanicinin talebi - eski, artik canli
            // gorulmeyecek bir slug (ör. "-curltest" gibi teknik bir ek
            // tasiyan eski bir kayit) Google'da indekslenmis/paylasilmis
            // olabilir; isim degisip slug yenilenince eski adres sessizce
            // 404 vermesin diye SADECE en son eski slug saklanir (tam
            // gecmis degil - basit tutmak icin) ve Public\FacilityController::
            // show() bulamayinca buraya bakip 301 ile yeni adrese yonlendirir.
            $data['old_slug'] = $facility->slug;
        }

        // 17 Agustos 2026: kullanicinin talebi (bkz. store() ayni tarihli
        // yorum) - admin koordinati elle degistirmemis (lat/lng bos
        // birakilmis) ama adresi guncellemis/ilk kez girmisse, otomatik
        // yeniden konumlandir. Admin daha once elle veya otomatik dogru bir
        // koordinat girmisse DOKUNULMAZ (lat/lng doluysa bu blok hic calismaz).
        // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - "adres
        // degismis olmali" sarti (eski: $data['address'] !== $facility->address)
        // yuzunden, ilk geocode denemesi HERHANGI bir sebeple basarisiz olan
        // (ör. Nominatim o an yanit vermedi) bir kurum, adres metni bir daha
        // hic degistirilmezse SONSUZA KADAR yeniden denenmiyordu - lat/lng
        // hala bos oldugu icin kurum haritada hic gorunmuyordu. Kosul
        // basitlestirildi: lat/lng bos VE adres doluysa, her kayitta yeniden
        // dener (zaten lat/lng doluysa bu blok hic calismiyor, gereksiz API
        // cagrisi riski yok).
        if (! filled($data['lat'] ?? null) && ! filled($data['lng'] ?? null)
            && filled($data['address'] ?? null)) {
            $cityName = City::find($data['city_id'])?->name;
            $coords = $geocodingService->geocodeAddress($data['address'], $data['district'] ?? null, $cityName);
            if ($coords) {
                $data['lat'] = $coords['lat'];
                $data['lng'] = $coords['lng'];
            }
        }

        $data['services'] = $this->parseServices($request->input('services_raw'), $request->input('services', []));
        $data['is_published'] = $request->boolean('is_published');
        $data['is_featured'] = $request->boolean('is_featured');
        $data['allows_visit_service'] = $request->boolean('allows_visit_service');
        // 29 Agustos 2026: kullanicinin talebi - ziyaret tarihi sadece
        // ISARETSIZ -> ISARETLI GECISTE simdiki zamana yazilir, zaten
        // isaretliyken her kayitta tarihin "sifirlanmamasi" icin mevcut
        // deger korunur - checkbox'i her form kaydinda yeniden isaretlemek
        // gercek ziyaret tarihini surekli "bugune" tasimamali.
        $data['site_visited_at'] = $request->boolean('site_visited')
            ? ($facility->site_visited_at ?? now())
            : null;
        // 14 Agustos 2026: kullanicinin talebi - "ilce senkronizasyonu"
        // (bkz. DataQualityService::districtAudit() - metin/FK uyumsuzlugu
        // sorunu). Eslesme bulunamazsa MEVCUT district_id'ye DOKUNULMAZ -
        // yanlislikla daha once dogru kurulmus bir baglantiyi kirmamak icin.
        $resolvedDistrictId = $this->resolveDistrictId($data['district'] ?? null, $data['city_id']);
        if ($resolvedDistrictId !== null) {
            $data['district_id'] = $resolvedDistrictId;
        }
        // 14 Agustos 2026: kullanicinin talebi - admin telefon numarasi
        // ekleyip/degistirip kaydettiginde, kurum otomatik olarak dogru
        // gruba (cep/sabit hat) siniflandirilsin - bu alan WhatsApp davet
        // kuyrugunu belirliyor (bkz. helpers.php classify_phone_type()),
        // once sadece toplu "Veri Denetimi" taramasiyla duzeltiliyordu.
        $data['phone_type'] = classify_phone_type($data['phone'] ?? null);
        if (array_key_exists('email', $data)) {
            $data['email'] = filled($data['email']) ? mb_strtolower(trim($data['email'])) : null;
        }
        if (array_key_exists('whatsapp_phone', $data)) {
            $data['whatsapp_phone'] = filled($data['whatsapp_phone']) ? trim($data['whatsapp_phone']) : null;
        }
        // 30 Ekim 2026: internet sitesi adresi girilip durum boş bırakıldıysa "var" sayılır.
        if (filled($data['website_url'] ?? null) && ! filled($data['website_status'] ?? null)) {
            $data['website_status'] = 'var';
        }
        if (array_key_exists('website_url', $data) && filled($data['website_url'] ?? null) && ! preg_match('#^https?://#i', $data['website_url'])) {
            $data['website_url'] = 'https://'.ltrim($data['website_url'], '/');
        }
        if (array_key_exists('website_status', $data) && (($data['website_status'] ?? null) !== $facility->website_status || ($data['website_url'] ?? null) !== $facility->website_url)) {
            $data['website_checked_at'] = now();
        }

        // 1 Eylul 2026: kullanicinin bildirdigi denetimde bulunan gercek
        // hata - "Boş Yer Durumu" SADECE kurumun kendi panelinden
        // (oturum acmis bir FacilityUser gerektirir) guncellenebiliyordu.
        // Sahiplenilmemis (ozellikle hic FacilityUser hesabi olmayan
        // anlasmali-ama-sahiplenilmemis) kurumlarda bu bilgiyi
        // guncelleyecek HICBIR yol yoktu. Sadece formda GERCEKTEN bu
        // alanlardan biri gonderilmisse islenir (boylece bu alanlarin hic
        // olmadigi eski/farkli formlar yanlislikla vacancy'yi sifirlamaz).
        if ($request->hasAny(['vacancy_male', 'vacancy_female', 'vacancy_general'])) {
            $vacancyData = $this->vacancyFieldsFromRequest($request);
            $vacancyData['vacancy_updated_at'] = now();
            $data = array_merge($data, $vacancyData);
        }

        if ($request->has('opening_hours')) {
            $data['opening_hours'] = Facility::formdanSaatler($data['opening_hours'] ?? null);
        }

        $facility->update($data);

        $this->storeUploadedImages($request, $facility);
        $this->storeUploadedVideo($request, $facility);
        $this->syncPriceOptions($request, 'room_types', $facility, 'roomTypes', FacilityRoomType::TYPES, 'room_type');
        $this->syncPriceOptions($request, 'age_groups', $facility, 'ageGroups', FacilityAgeGroup::TYPES, 'age_group');
        $this->syncPriceOptions($request, 'program_types', $facility, 'programTypes', FacilityProgramType::TYPES, 'program_type');

        // 14 Agustos 2026: kullanicinin talebi - "kaydet'e basinca 2 defa
        // geri tusuna basmam gerekiyor" -> ilk cozum: her zaman dogrudan
        // filtrelenmis listeye donmekti.
        //
        // 18 Agustos 2026: kullanicinin talebi uzerine bu GERI ALINDI - bir
        // kuruma gorsel ekleyip ayni ziyarette baska bir gorseli SILMEK
        // isteyen admin, kaydettikten sonra listeye atilinca ayni kurumun
        // duzenleme sayfasina TEKRAR girmek zorunda kaliyordu. Artik kayittan
        // sonra HER ZAMAN ayni duzenleme sayfasinda kalinir (birden fazla
        // gorsel islemi tek ziyarette rahatca yapilabilir); filtrelenmis
        // listeye donus artik sayfadaki GORUNUR "◀ Listeye dön" butonuyla,
        // admin isini bitirdiginde kendi kontrolunde yapilir - orijinal
        // "2 defa geri tusu" sikayeti de boylece cozulmus olur (tarayici
        // geri tusuna hic gerek kalmiyor).
        $returnTo = $this->safeReturnTo($request->input('return_to'));
        // 9 Aralık 2026: kurumun kartının göründüğü önbellekli sayfalar (ana sayfa, rehber, listeler) hemen yenilenir.
        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($facility->fresh());

        return redirect(route('admin.facilities.edit', $facility).($returnTo ? '?return_to='.urlencode($returnTo) : ''))
            ->with('success', 'Kurum güncellendi.');
    }

    /**
     * 14 Agustos 2026: kullanicinin talebi - kurumun serbest metin "district"
     * alaniyla "districts" tablosundaki district_id FK'i senkron tutar (bkz.
     * DataQualityService::districtAudit() - "metin dolu, FK bos/uyumsuz"
     * sorunu). Kucuk/buyuk harf farkini yoksayar; eslesme yoksa null doner
     * (cagiran taraf bu durumda mevcut degere DOKUNMAZ).
     */
    private function resolveDistrictId(?string $districtText, int $cityId): ?int
    {
        $districtText = trim((string) $districtText);
        if ($districtText === '') {
            return null;
        }

        return District::where('city_id', $cityId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($districtText)])
            ->value('id');
    }

    /**
     * Sadece /admin/kurumlar (filtreli liste) ile baslayan, ayni siteye ait
     * URL'leri gecerli sayar - acik yonlendirme (open redirect) riskini
     * onlemek icin disaridan gelen return_to degeri asla dogrudan
     * guvenilmez.
     */
    private function safeReturnTo(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $allowed = route('admin.facilities.index');

        return str_starts_with($url, $allowed) ? $url : null;
    }

    public function destroy(Facility $facility, FacilityArchiveService $archiveService, \App\Services\FacilityCascadeService $cascadeService)
    {
        $archivePath = $archiveService->archiveBeforeDelete($facility);

        // 21 Temmuz 2026: Facility soft-delete edilince ('deleted_at' set
        // edilince), SoftDeletes'in global scope'u yuzunden $user->facility
        // iliskisi artik null doner - o kurumun yetkilisi panele girmeye
        // calisinca "isInBrandScope() on null" ile 500 hatasi aliyordu
        // (temiz bir "hesabiniz aktif degil" mesaji yerine). Kurum silinince
        // yetkilileri de askiya alinir - ayni suspend deseni OfferRequest
        // Controller::suspendFacility'de zaten kullaniliyor.
        \App\Models\FacilityUser::where('facility_id', $facility->id)->update(['status' => 'suspended']);

        // 17 Agustos 2026: kullanicinin bildirdigi hata - kurum silinince
        // bagli sahiplenme basvurusu/teklif talebi/bakiye yuklemesi kayitlari
        // kendi admin listelerinde "kurum silinmemis gibi" gorunmeye devam
        // ediyordu. Bkz. FacilityCascadeService ayni tarihli yorum.
        $cascadeService->softDeleteRelated($facility);

        $facility->delete();

        return back()->with('success', 'Kurum silindi ve silinenler arşivine taşındı: '.$archivePath);
    }

    public function revertToPreRegistered(Facility $facility)
    {
        // 25 Agustos 2026: kullanicinin bildirdigi gercek hata - "Yerinde
        // Sahiplendirme" denemeleri sonrasi buradan "ön kayıtlı"ya
        // dondurulen bir kurum, her sahiplendirme+geri alma turunde
        // kazandigi sahiplenme bonus hakkini (free_quote_credits) ASLA
        // kaybetmiyordu - ayni kurum tekrar sahiplendirildiginde ustune
        // tekrar bonus ekleniyor, sayi sinirsiz birikiyordu (5 -> 10 -> 15...).
        // "Ön kayıtlı" bir kurumun temel hali her zaman free_quote_credits=0/
        // balance=0'dir (bkz. DataImportRowApprovalService, DataExtractorImportService),
        // bu yuzden geri alirken de ayni temele donulur - kaybolan tutar
        // Bakiye/Hak Gecmisi'ne ayri bir kayit olarak dusulur ki iz kaybolmasin.
        \Illuminate\Support\Facades\DB::transaction(function () use ($facility) {
            $locked = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();

            if ((float) $locked->balance != 0 || (int) $locked->free_quote_credits != 0) {
                \App\Models\BalanceLog::create([
                    'facility_id' => $locked->id,
                    'type' => 'claim_reverted',
                    'amount' => -1 * (float) $locked->balance,
                    'credits_amount' => -1 * (int) $locked->free_quote_credits,
                    'balance_after' => 0,
                    'credits_after' => 0,
                    'admin_id' => session('admin_id'),
                    'note' => 'Kurum ön kayıtlıya döndürüldü, sahiplenme bonusu geri alındı.',
                ]);
            }

            $locked->update([
                'is_claimed' => false,
                'claimed_at' => null,
                'source' => 'google_maps_veri_cekici',
                'balance' => 0,
                'free_quote_credits' => 0,
            ]);
        });

        // 30 Temmuz 2026: bir kurum yanlislikla/deneme amacli sahiplenilip
        // sonra buradan "ön kayıtlı"ya döndürüldüğünde, o sahiplenmeyle
        // acilan FacilityUser hesabi(lari) askiya alinmiyordu - kurum artik
        // "sahipsiz" gorunse bile o hesap Kurum Yetkilileri'nde "Aktif"
        // kalmaya ve kurum panelinden giris yapip yonetmeye devam
        // edebiliyordu. destroy()'daki ayni suspend deseni burada da
        // uygulanir.
        \App\Models\FacilityUser::where('facility_id', $facility->id)->update(['status' => 'suspended']);
        $facility->panelDurumunuEsitle(); // 27 Aralık 2026

        return back()->with('success', 'Kurum ön kayıtlı hale getirildi, sahiplenme bonusu sıfırlandı ve bağlı kurum yetkilisi hesapları askıya alındı.');
    }

    /**
     * 9 Eylul 2026: kullanicinin talebi - "Ön Kayıt" butonu hesabi sadece
     * ASKIYA ALIYOR (bkz. revertToPreRegistered), SILMIYOR - kurum sahibi
     * veya admin sahiplendirme sirasinda e-posta/telefon gibi bir bilgiyi
     * yanlis girdiyse, o yanlis veri askida da olsa ORTADA KALIYORDU ve
     * yeniden sahiplendirmede karisikliga yol aciyordu (bkz. bugunku
     * Akıllı Afacanlar e-posta duzeltme vakasi). Bu, revertToPreRegistered
     * ile AYNI temel sifirlamayi yapar, TEK FARKI: hesabi askiya almak
     * yerine TAMAMEN SILER - boylece "Yerinde Sahiplendirme" sifirdan,
     * hicbir eski/yanlis veri kalintisi olmadan tekrar calistirilabilir.
     * GUVENLIK: sadece SAHIPLENILMIS kurumlar icin calisir, yanlislikla
     * bos/on-kayitli bir kuruma calisip hicbir sey silmemesi saglanir.
     */
    public function resetRegistration(Facility $facility)
    {
        // 27 Aralık 2026: askıdaki eski hesapları temizlemek için hesap varsa da sıfırlanabilir.
        abort_if(! $facility->is_claimed && ! \App\Models\FacilityUser::where('facility_id', $facility->id)->exists(), 400, 'Bu kurum zaten sahiplenilmemiş, sıfırlanacak bir kayıt yok.');

        $deletedCount = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($facility, &$deletedCount) {
            $locked = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();

            if ((float) $locked->balance != 0 || (int) $locked->free_quote_credits != 0) {
                \App\Models\BalanceLog::create([
                    'facility_id' => $locked->id,
                    'type' => 'claim_reverted',
                    'amount' => -1 * (float) $locked->balance,
                    'credits_amount' => -1 * (int) $locked->free_quote_credits,
                    'balance_after' => 0,
                    'credits_after' => 0,
                    'admin_id' => session('admin_id'),
                    'note' => 'Kurum kaydı sıfırlandı (yanlış girilen bilgiler yüzünden yeniden sahiplendirme için).',
                ]);
            }

            $locked->update([
                'is_claimed' => false,
                'claimed_at' => null,
                'source' => 'google_maps_veri_cekici',
                'balance' => 0,
                'free_quote_credits' => 0,
            ]);

            $deletedCount = \App\Models\FacilityUser::where('facility_id', $facility->id)->count();
            \App\Models\FacilityUser::where('facility_id', $facility->id)->delete();
        });
        $facility->panelDurumunuEsitle(); // 27 Aralık 2026: kullanılmamış deneme de sıfırlanır.

        log_admin_event('facility_registration_reset', $facility);

        return back()->with('success', "Kurum kaydı sıfırlandı: sahiplenme bonusu geri alındı, {$deletedCount} kurum yetkilisi hesabı kalıcı olarak silindi. Kurum artık ön kayıtlı, yeniden sahiplendirilebilir.");
    }

    /**
     * 19 Agustos 2026: kullanicinin talebi - kurumlari yerinde ziyaret edip
     * fotograf/durum kontrolu yapan admin, kurum yetkilisi o an sahiplenmek
     * isterse normal akistaki (basvuru + belge yukleme + admin onayi + mail
     * bekleme) surece GEREK DUYMADAN dogrudan buradan gecici sifre
     * verebilsin diye. GUVENLIK: belge/online basvuru burada YOKTUR cunku
     * kimlik dogrulamasi zaten YUZ YUZE (admin bizzat orada) yapiliyor - bu
     * normal FacilityClaim akisinin YERINE degil, ONA ALTERNATIF, sadece
     * admin oturumundan tetiklenebilen ayri bir yoldur. Islem audit log'a
     * "yerinde sahiplendirme" olarak acikca isaretlenir.
     */
    public function instantClaim(Request $request, Facility $facility)
    {
        abort_if($facility->is_claimed, 400, 'Bu kurum zaten sahiplenilmiş.');

        $data = $request->validate([
            'applicant_name' => 'required|string|max:120',
            'applicant_email' => 'required|email|max:150',
            'applicant_phone' => 'required|string|max:30',
        ]);

        if ($error = email_taken_by_other_account_type($data['applicant_email'])) {
            return back()->withErrors(['applicant_email' => $error]);
        }

        if (\App\Models\FacilityUser::where('email', $data['applicant_email'])->exists()) {
            return back()->withErrors(['applicant_email' => 'Bu e-posta zaten bir kurum hesabına ait. Başka bir e-posta gerekiyor.']);
        }

        // 25 Agustos 2026: bkz. Facility\TeamController::invite() ayni
        // tarihli yorum - sembolsuz sifre, mailde tam secilebilir/kopyalanabilir.
        $temporaryPassword = Str::password(14, symbols: false);
        // 9 Aralık 2026 (kullanıcı kararı): yerinde sahiplendirmede de hediye teklif hakkı yok, 7 günlük deneme başlar.
        $freeCredits = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($facility, $data, $temporaryPassword, $freeCredits) {
            $facility = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();
            abort_if($facility->is_claimed, 400, 'Bu kurum zaten sahiplenilmiş.');

            // 7 Eylul 2026: kullanicinin bildirdigi gercek hata - "Panelde
            // Gör" (impersonate()) anlaşmalı bir kurumda hesap yoksa otomatik
            // gorunmez bir yer-tutucu hesap ('...@panel.bakimevleri.internal')
            // olusturuyordu. Sonra ayni kurum GERCEKTEN yerinde sahiplendirilince
            // burasi bunu bilmeden IKINCI bir facility_user daha olusturuyordu -
            // kurumun 2 hesabi oluyordu, "Panelde Gör" hangisinin ilk
            // olusturuldugunu (genelde yer-tutucu, kucuk id) kullanmaya devam
            // ediyordu, yeni gercek hesap gormezden geliniyordu. Artik boyle
            // bir yer-tutucu varsa YENI hesap YARATILMIYOR, o hesap GERCEK
            // bilgilerle GUNCELLENIYOR.
            $facilityUser = $facility->facilityUsers()->where('email', 'like', '%@panel.bakimevleri.internal')->first();

            if ($facilityUser) {
                $facilityUser->update([
                    'name' => $data['applicant_name'],
                    'email' => $data['applicant_email'],
                    'phone' => $data['applicant_phone'],
                    'password' => \Illuminate\Support\Facades\Hash::make($temporaryPassword),
                    'must_change_password' => true,
                    'status' => 'active',
                    'email_verified_at' => null,
                ]);
            } else {
                $facilityUser = \App\Models\FacilityUser::create([
                    'facility_id' => $facility->id,
                    'name' => $data['applicant_name'],
                    'email' => $data['applicant_email'],
                    'phone' => $data['applicant_phone'],
                    'password' => \Illuminate\Support\Facades\Hash::make($temporaryPassword),
                    'must_change_password' => true,
                    'status' => 'active',
                    'email_verified_at' => null,
                ]);
            }

            $update = [
                'is_claimed' => true,
                'claimed_at' => now(),
                'free_quote_credits' => (int) $facility->free_quote_credits + $freeCredits,
                'invitation_status' => 'approved',
                'invitation_status_at' => now(),
            ];
            if (facility_featured_campaign_active()) {
                $update['is_featured'] = true;
            }
            // 9 Aralık 2026 (kullanıcı kararı): hediye teklif hakkı yerine 7 günlük ücretsiz deneme (daha önce kullanılmadıysa).
            if (! $facility->trial_started_at && ! $facility->isActiveSubscriber() && ! $facility->is_broker_managed) {
                $update['trial_started_at'] = now();
                $update['trial_ends_at'] = now()->addDays(\App\Support\KurumTalepBildirimi::DENEME_GUN);
            }
            $facility->forceFill($update)->save();

            FacilityImage::where('facility_id', $facility->id)
                ->where('path', 'like', 'facilities/demo/%')
                ->delete();

            if ($freeCredits > 0) \App\Models\BalanceLog::create([
                'facility_id' => $facility->id,
                'type' => 'claim_bonus_credits',
                'amount' => 0,
                'credits_amount' => $freeCredits,
                'balance_after' => $facility->balance,
                'credits_after' => $facility->free_quote_credits,
                'admin_id' => session('admin_id'),
                'note' => 'Yerinde (elle) sahiplendirme bonus hakkı.',
            ]);

            log_admin_event('facility_instant_claimed', $facility, [
                'facility_user_email' => $facilityUser->email,
            ]);
        });

        $facilityUser = \App\Models\FacilityUser::where('email', $data['applicant_email'])->firstOrFail();

        // 25 Agustos 2026: kurumun hangi markaya ait sayilacagini (hosgeldin
        // maili/giris linki icin) bulan mantik artik tek bir yerde -
        // facility_login_brand_slug() (bkz. app/helpers.php ayni tarihli
        // yorum). Burada zaten hicbir basvuru kaydı YOK (yerinde
        // sahiplendirme), o yuzden fonksiyon kategoriye gore tahmine
        // dusecek - bu onceki davranisla ayni.
        $brandSlug = facility_login_brand_slug($facility);
        $loginUrl = facility_brand_login_url($brandSlug);

        // 25 Agustos 2026: kullanicinin bildirdigi gercek hata - kurum
        // gercekten sahiplendiriliyordu ama giris bilgisi ekranda hic
        // GORUNMUYORDU (back()->with() ile tasinan ozel 'instant_claim_
        // credentials' anahtari nedense kayboluyordu) VE eski
        // FacilityWelcomeMail'de zaten sifre alani YOKTU (mail gitse bile
        // sifreyi icermezdi). Kullanicinin acik talebi uzerine: (1) zaten
        // calistigi kanitlanmis FacilityPasswordManuallyResetMail (bkz.
        // Admin\UserController::resetFacilityUserPassword - AYNI sablon,
        // sifreyi gercekten iceriyor) kullanilir, (2) back() yerine ayni
        // sayfaya KESIN/degismez bir redirect() yapilir (back()'in
        // guvendigi HTTP Referer/onceki-URL izlemesi bir sekilde
        // basarisiz olmus olabilir), (3) 'success' mesajina da (admin
        // layout'ta HER zaman calistigi kanitlanmis, genel bir mekanizma)
        // ayni bilgiler yedek olarak eklenir - ozel kutu bir sekilde yine
        // gorunmezse bile bilgi KESINLIKLE ekranda bir yerde olsun.
        try {
            \Illuminate\Support\Facades\Mail::to($facilityUser->email)->sendNow(
                new \App\Mail\FacilityPasswordManuallyResetMail($facilityUser, $temporaryPassword, $loginUrl)
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Yerinde sahiplendirme giris bilgisi maili gonderilemedi: '.$e->getMessage(), ['facility_id' => $facility->id]);
            notify_admin_of_exception($e);
        }

        try {
            \Illuminate\Support\Facades\Mail::to($facilityUser->email)->sendNow(
                new \App\Mail\FacilityWelcomeMail($facility->fresh(), $facilityUser->email, config('brands.brands.'.$brandSlug.'.name', $brandSlug), $loginUrl)
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Yerinde sahiplendirme hos geldin maili gonderilemedi: '.$e->getMessage(), ['facility_id' => $facility->id]);
        }

        try {
            \App\Http\Controllers\Facility\EmailVerificationController::send($facilityUser, config("brands.brands.{$brandSlug}"));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Yerinde sahiplendirme dogrulama maili gonderilemedi: '.$e->getMessage(), ['facility_id' => $facility->id]);
        }

        return redirect()->route('admin.facilities.edit', $facility)
            ->with('instant_claim_credentials', [
                'email' => $facilityUser->email,
                'password' => $temporaryPassword,
                'login_url' => $loginUrl,
                'whatsapp_url' => facility_whatsapp_url_with_message($facility, "Merhaba, \"{$facility->name}\" kurum panelinize giriş bilgileriniz:\n\nGiriş adresi: {$loginUrl}\nE-posta: {$facilityUser->email}\nGeçici şifre: {$temporaryPassword}\n\nİlk girişte yeni bir şifre belirlemeniz istenecektir."),
            ])
            ->with('success', "Kurum sahiplendirildi, giriş bilgileri {$facilityUser->email} adresine gönderildi. E-posta: {$facilityUser->email} · Geçici şifre: {$temporaryPassword}");
    }

    /**
     * 4 Eylul 2026: kullanicinin talebi - "Panelde Gör" (impersonation)
     * sadece is_claimed && facilityUsers dolu olan kurumlarda vardi. Anlaşmalı
     * (broker-managed ama HENUZ sahiplenilmemiş) kurumlarin kendi hesabi hic
     * olmadigi icin bu buton hic gorunmuyordu - admin bu kurumlari sadece
     * "Revize" (duz bir form) ile yonetebiliyordu, gercek kurum panelindeki
     * (teklif/soru-cevap/zam gibi) ozellikler ona kapaliydi. GUVENLIK/IS
     * KURALI: is_claimed BILEREK degistirilmiyor - anlaşmalı ile sahipli,
     * sozlesme/komisyon acisindan FARKLI durumlar (bkz. Anlaşmalı Kurum
     * Sözleşmesi), bu metod sadece PANEL ERISIMI sağlar, sahiplenme durumunu
     * degistirmez.
     */
    public function impersonate(Facility $facility)
    {
        abort_unless($facility->is_claimed || $facility->is_broker_managed, 400, 'Bu kurumun paneli yok (ne sahiplenilmiş ne anlaşmalı).');

        // 27 Aralık 2026 (mantık denetimi): askıya alınmış / silinmiş hesapla panele girilmez; etkin hesap seçilir.
        $facilityUser = $facility->facilityUsers()->where('status', 'active')->orderBy('id')->first();
        abort_if(! $facilityUser && ! $facility->is_broker_managed, 400, 'Bu kurumun etkin bir yetkili hesabı yok (hesaplar askıda ya da silinmiş).');

        if (! $facilityUser) {
            $facilityUser = \App\Models\FacilityUser::create([
                'facility_id' => $facility->id,
                'name' => $facility->name,
                'email' => 'anlasmali-'.$facility->id.'@panel.bakimevleri.internal',
                'password' => \Illuminate\Support\Facades\Hash::make(Str::password(20)),
                'status' => 'active',
                'must_change_password' => false,
                'email_verified_at' => now(),
            ]);

            log_admin_event('facility_panel_account_auto_created', $facility, [
                'facility_user_id' => $facilityUser->id,
                'reason' => 'anlasmali kurum icin ilk kez Panelde Gor kullanildi',
            ]);
        }

        log_admin_event('facility_user_impersonation_start', $facility, ['via' => 'facilities.impersonate', 'facility_user_id' => $facilityUser->id]);

        session([
            'impersonator_admin_id' => session('admin_id'),
            'impersonator_admin_name' => session('admin_name'),
        ]);
        session()->forget(['admin_id', 'admin_name']);
        session()->regenerate();
        session()->regenerateToken();
        session(['facility_user_id' => $facilityUser->id, 'facility_user_name' => $facilityUser->name]);

        return redirect(brand_route('facility.dashboard'));
    }

    /**
     * 22 Eylul 2026: kullanicinin talebi - "abonelik" ozelligi. Sadece
     * sahiplenilmemis VE anlasmali olmayan kurumlar abone yapilabilir -
     * bu iki durumdan biri zaten kurumun panelinde tam kontrol/telefon-
     * WhatsApp erisimi sagliyor, abonelik onlarin yerine gecmez.
     */
    public function subscriptions(Request $request)
    {
        $query = Facility::where('is_subscribed', true)->with(['city', 'category', 'subscriptionPackage']);

        if ($request->filled('plan')) {
            $query->where('subscription_plan', $request->string('plan'));
        }

        if ($request->filled('durum')) {
            match ($request->durum) {
                'aktif' => $query->whereNotNull('subscription_paid_until')->whereDate('subscription_paid_until', '>=', now()->toDateString()),
                'suresi_gecti' => $query->whereNotNull('subscription_paid_until')->whereDate('subscription_paid_until', '<', now()->toDateString()),
                'odeme_bekliyor' => $query->whereNull('subscription_paid_until'),
                default => null,
            };
        }

        // 23 Eylul 2026: kullanicinin talebi - il/ilce/bolum filtresi. Ana
        // kurumlar listesindeki (filteredQuery()) AYNI parametre isimleri ve
        // eslesme mantigi kullanildi ki admin panelinde tutarli davransin.
        if ($request->filled('city')) {
            $query->whereHas('city', fn ($q) => $q->where('slug', $request->city));
        }

        if ($request->filled('district')) {
            $query->where('district', $request->district);
        }

        if ($request->filled('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->category));
        }

        $subscriptions = $query->orderBy('subscription_paid_until')->paginate(20)->withQueryString();

        $cities = City::orderBy('name')->get();
        $categories = FacilityCategory::orderBy('name')->get();
        $districtMap = $cities->mapWithKeys(fn ($city) => [$city->slug => districts_for_city($city->name)]);

        return view('admin.facilities.subscriptions', compact('subscriptions', 'cities', 'categories', 'districtMap'));
    }

    public function subscriptionEnable(Request $request, Facility $facility)
    {
        // 24 Eylul 2026: kullanicinin talebi - sahipli ve anlasmali kurumlar da abone olabilir
        // (odeme gecerliyken 'Yardimsever Kurum' etiketi alirlar).

        $data = $request->validate([
            // 27 Eylul 2026: kullanicinin talebi - CRM'den 3/6/12 aylik
            // paketler (bkz. subscriptionExtend() ayni tarihli yorum,
            // araliklar orada eklenir).
            'plan' => 'required|in:monthly,quarterly,semiannual,yearly',
            // 22 Eylul 2026: kullanicinin talebi - ucret SABIT degil, kurum
            // bazinda degisken - her kurumun kendi ucreti burada girilir.
            'amount' => 'nullable|numeric|min:0',
            'package_id' => 'nullable|integer|exists:subscription_packages,id',
        ]);
        [$plan, $amount, $packageId] = $this->resolveMembershipChoice($data);

        // 23 Eylul 2026: kullanicinin bildirdigi gercek hata - burada
        // subscription_paid_until'e HEMEN "simdi + 1 ay/yil" yaziliyordu,
        // SONRA admin ayrica "Odemeyi Aldim" (subscriptionExtend) da
        // tikleyince o da ustune 1 ay/yil daha ekliyordu - ayni kurum ilk
        // gunde 2 aylik sureye sahip oluyordu. Kullanicinin net talebi:
        // "Abone Yap" SADECE kurumu abone paneline atar (plan+ucret
        // kaydedilir), suresiz/beklemede kalir - telefon/WhatsApp butonlari
        // AKTIF OLMAZ (bkz. Facility::isActiveSubscriber(), paid_until
        // null oldugu surece hep false doner). Ilk suresi SADECE ilk
        // "Odemeyi Aldim" tiklamasinda baslar (subscriptionExtend zaten
        // paid_until bos/gecmisse "simdi"den baslatiyor, degisiklik
        // gerekmedi).
        $facility->update([
            'is_subscribed' => true,
            'subscription_plan' => $plan,
            'subscription_amount' => $amount,
            'subscription_package_id' => $packageId,
            'subscription_started_at' => $facility->subscription_started_at ?? now(), // 27 Aralık 2026: ilk başlangıç korunur
            'subscription_paid_until' => null,
        ]);

        log_admin_event('facility_subscription_enabled', $facility, ['plan' => $plan, 'amount' => $amount, 'package_id' => $packageId]);

        return back()->with('success', "{$facility->name} abone paneline eklendi. Telefon/WhatsApp butonlarının aktif olması için ilk ödeme alındığında Ödeme Aldım butonuna basın.");
    }

    /**
     * 18 Ekim 2026: admin bir İyilik Hareketi üyelik paketi seçtiyse plan
     * (süre) ve tutar paketten gelir; seçmediyse eski serbest plan/tutar
     * davranışı aynen sürer.
     *
     * @return array{0: string, 1: ?float, 2: ?int}
     */
    private function resolveMembershipChoice(array $data): array
    {
        $package = ! empty($data['package_id']) ? \App\Models\SubscriptionPackage::membership()->find($data['package_id']) : null;
        if ($package) {
            return [$package->planKey(), isset($data['amount']) ? (float) $data['amount'] : $package->price, $package->id];
        }

        return [$data['plan'], isset($data['amount']) ? (float) $data['amount'] : null, null];
    }

    /**
     * "Ödeme aldım" - mevcut plana gore 1 ay/1 yil ekler. Odeme suresi
     * henuz dolmadiysa KALAN GUNLER kaybolmaz, mevcut bitis tarihinin
     * ustune eklenir (erken odemede kurum magdur olmaz). Ucret DEGISKEN
     * oldugu icin her odemede yeniden girilebilir - bos birakilirsa
     * mevcut tutar aynen korunur.
     */
    public function subscriptionExtend(Request $request, Facility $facility)
    {
        abort_unless($facility->is_subscribed, 400, 'Bu kurum abone değil.');

        $data = $request->validate([
            'amount' => 'nullable|numeric|min:0',
        ]);

        $base = ($facility->subscription_paid_until && ! $facility->subscription_paid_until->copy()->endOfDay()->isPast())
            ? $facility->subscription_paid_until->copy()
            : now();

        $paidUntil = match ($facility->subscription_plan) {
            'yearly' => $base->addYear(),
            'semiannual' => $base->addMonths(6),
            'quarterly' => $base->addMonths(3),
            default => $base->addMonth(),
        };

        $update = ['subscription_paid_until' => $paidUntil->toDateString()];
        if ($request->filled('amount')) {
            $update['subscription_amount'] = $data['amount'];
        }
        if (! $facility->subscription_started_at) {
            $update['subscription_started_at'] = now();
        }
        $facility->update($update);
        $facility->uyelikDoneminiKaydet(now(), $paidUntil); // 27 Aralık 2026: ödenen dönem saklanır
        // 18 Ekim 2026: üyelik başlayınca panel hesabı olan kurum sahipli olur (program yayındaysa).
        $facility->grantOwnerFeaturesForMembership();

        log_admin_event('facility_subscription_payment', $facility, ['paid_until' => $paidUntil->toDateString(), 'amount' => $facility->subscription_amount]);

        return back()->with('success', "{$facility->name} için ödeme kaydedildi, yeni bitiş tarihi: {$paidUntil->format('d.m.Y')}.");
    }

    public function subscriptionCancel(Facility $facility)
    {
        $facility->uyelikDoneminiKapat(); // 27 Aralık 2026: iptalden sonra gelen talepler eski döneme sayılmaz
        $facility->update(['is_subscribed' => false]);

        log_admin_event('facility_subscription_cancelled', $facility);

        return back()->with('success', "{$facility->name} aboneliği iptal edildi.");
    }

    /**
     * 27 Eylul 2026: kullanicinin talebi - pazarlamacinin CRM'de telefonla
     * ikna ettigi, dekont gonderen bir kurumu admin tek adimda hem abone
     * yapar hem de panele girebilmesi icin hesap acar. Hesap olusturma
     * kismi instantClaim()'DEKI AYNI (kanitlanmis) desen - ama is_claimed/
     * claim-bonus-hak/is_featured burada KESINLIKLE ayarlanmaz, bu bir
     * "sahiplenme" degil, ucretli abonelik. Sadece HENUZ HIC hesabi
     * olmayan (facilityUsers bos) kurumlar icin kullanilir - zaten hesabi
     * olan bir kurum icin mevcut subscriptionEnable() yeterlidir.
     */
    public function subscribeWithPanelAccount(Request $request, Facility $facility)
    {
        abort_if($facility->facilityUsers()->exists(), 400, 'Bu kurumun zaten bir panel hesabı var, normal "Abone Yap" yeterli.');

        $data = $request->validate([
            'plan' => 'required|in:monthly,quarterly,semiannual,yearly',
            'amount' => 'nullable|numeric|min:0',
            'package_id' => 'nullable|integer|exists:subscription_packages,id',
            'applicant_name' => 'required|string|max:120',
            'applicant_email' => 'required|email|max:150',
            'applicant_phone' => 'required|string|max:30',
        ]);

        if ($error = email_taken_by_other_account_type($data['applicant_email'])) {
            return back()->withErrors(['applicant_email' => $error]);
        }

        if (\App\Models\FacilityUser::where('email', $data['applicant_email'])->exists()) {
            return back()->withErrors(['applicant_email' => 'Bu e-posta zaten bir kurum hesabına ait. Başka bir e-posta gerekiyor.']);
        }

        $temporaryPassword = Str::password(14, symbols: false);

        \Illuminate\Support\Facades\DB::transaction(function () use ($facility, $data, $temporaryPassword) {
            $facility = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();
            abort_if($facility->facilityUsers()->exists(), 400, 'Bu kurumun zaten bir panel hesabı var.');

            $facilityUser = \App\Models\FacilityUser::create([
                'facility_id' => $facility->id,
                'name' => $data['applicant_name'],
                'email' => $data['applicant_email'],
                'phone' => $data['applicant_phone'],
                'password' => \Illuminate\Support\Facades\Hash::make($temporaryPassword),
                'must_change_password' => true,
                'status' => 'active',
                'email_verified_at' => null,
            ]);

            [$plan, $amount, $packageId] = $this->resolveMembershipChoice($data);
            $facility->update([
                'is_subscribed' => true,
                'subscription_plan' => $plan,
                'subscription_amount' => $amount,
                'subscription_package_id' => $packageId,
                'subscription_started_at' => $facility->subscription_started_at ?? now(), // 27 Aralık 2026
                'subscription_paid_until' => null,
            ]);

            log_admin_event('facility_subscribed_with_panel_account', $facility, [
                'facility_user_email' => $facilityUser->email, 'plan' => $data['plan'], 'amount' => $data['amount'] ?? null,
            ]);
        });

        $facilityUser = \App\Models\FacilityUser::where('email', $data['applicant_email'])->firstOrFail();
        $brandSlug = facility_login_brand_slug($facility);
        $loginUrl = facility_brand_login_url($brandSlug);

        try {
            \Illuminate\Support\Facades\Mail::to($facilityUser->email)->sendNow(
                new \App\Mail\FacilityPasswordManuallyResetMail($facilityUser, $temporaryPassword, $loginUrl)
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('CRM abonelik giris bilgisi maili gonderilemedi: '.$e->getMessage(), ['facility_id' => $facility->id]);
            notify_admin_of_exception($e);
        }

        try {
            \Illuminate\Support\Facades\Mail::to($facilityUser->email)->sendNow(
                new \App\Mail\FacilityWelcomeMail($facility->fresh(), $facilityUser->email, config('brands.brands.'.$brandSlug.'.name', $brandSlug), $loginUrl)
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('CRM abonelik hos geldin maili gonderilemedi: '.$e->getMessage(), ['facility_id' => $facility->id]);
        }

        try {
            \App\Http\Controllers\Facility\EmailVerificationController::send($facilityUser, config("brands.brands.{$brandSlug}"));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('CRM abonelik dogrulama maili gonderilemedi: '.$e->getMessage(), ['facility_id' => $facility->id]);
        }

        return redirect()->route('admin.facilities.edit', $facility)
            ->with('subscription_account_credentials', [
                'email' => $facilityUser->email,
                'password' => $temporaryPassword,
                'login_url' => $loginUrl,
                'whatsapp_url' => facility_whatsapp_url_with_message($facility, "Merhaba, \"{$facility->name}\" kurum panelinize giriş bilgileriniz:\n\nGiriş adresi: {$loginUrl}\nE-posta: {$facilityUser->email}\nGeçici şifre: {$temporaryPassword}\n\nİlk girişte yeni bir şifre belirlemeniz istenecektir."),
            ]);
    }

    /**
     * 19 Agustos 2026: kullanicinin talebi - 10 gorselden hangisinin ANA
     * (kapak) gorsel oldugu secilebilsin. Bkz. Facility::primaryImage().
     */
    public function setPrimaryImage(FacilityImage $image)
    {
        FacilityImage::where('facility_id', $image->facility_id)->update(['is_primary' => false]);
        $image->update(['is_primary' => true]);
        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($image->facility);

        return back()->with('success', 'Ana görsel güncellendi.');
    }

    public function deleteImage(FacilityImage $image, \App\Services\CrossDomainImageSync $imageSync)
    {
        Storage::disk('public')->delete($image->path);
        $imageSync->syncDelete($image->path);
        $image->delete();
        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile(\App\Models\Facility::find($image->facility_id));

        return back()->with('success', 'Görsel silindi.');
    }

    // 27 Agustos 2026: kullanicinin talebi - video SADECE anlasmali
    // (is_broker_managed) kurumlar icin. Gorsellerin aksine (facility_images,
    // coklu, CrossDomainImageSync ile 3 domain'e kopyalanir) video BILEREK
    // TEK depolama alaninda tutulur, kopyalanmaz - facility_asset() zaten
    // her zaman bakimevleri.com uzerinden sunar (bkz. VideoCompressionService
    // sinif basi yorumu).
    public function deleteVideo(Facility $facility)
    {
        if ($facility->video_path) {
            Storage::disk('public')->delete($facility->video_path);
            sync_video_delete_from_canonical_domain($facility->video_path);
            $facility->update(['video_path' => null, 'video_updated_at' => null]);
        }

        return back()->with('success', 'Video silindi.');
    }

    private function storeUploadedImages(Request $request, Facility $facility): void
    {
        if (! $request->hasFile('images')) {
            return;
        }

        $files = collect($request->file('images', []));
        $start = $facility->images()->count();

        // 11 Ekim 2026: Facility\ProfileController::uploadImage ile AYNI
        // kural - aktif abone kurumlarda admin panelinden eklerken de
        // sinirsiz hak taninir, tutarsizlik olmasin.
        if (! $facility->isActiveSubscriber() && $start + $files->count() > self::MAX_GALLERY_IMAGES) {
            $remaining = max(0, self::MAX_GALLERY_IMAGES - $start);
            throw ValidationException::withMessages(['images' => "Bir kurum için en fazla 10 görsel eklenebilir. Kalan yükleme hakkı: {$remaining}."]);
        }

        // 3 Agustos 2026: bkz. Facility\ProfileController::uploadImage ayni
        // yorum - yazimdan sonra dosyanin gercekten var oldugu dogrulanir.
        //
        // 26 Agustos 2026: kullanicinin bildirdigi gercek hata - "images.*"
        // icin sabit bir mime listesi (jpg/png/webp) validateData() icinde
        // TUM formu (dolayisiyla kurumun kendisini) engelliyordu; ör. AVIF
        // formatinda bir gorsel yuzunden yeni kurum HIC olusturulamiyordu.
        // Artik format/boyut kontrolu burada, DOSYA BAZINDA yapilir - kotu
        // bir gorsel sadece kendisini atlar, ne kurum kaydini ne diger
        // gorselleri engeller; hangi dosyanin neden atlandigi admin'e
        // acikca gosterilir (bkz. edit view 'image_warning' flash).
        $skipped = [];
        $saved = 0;

        foreach ($files as $file) {
            if (! $file->isValid()) {
                $skipped[] = $file->getClientOriginalName().' (yüklenemedi; dosya 2 MB sınırını aşıyor olabilir)';
                continue;
            }

            if ($file->getSize() > 2 * 1024 * 1024) { // 27 Aralık 2026: sunucu sınırı 2 MB
                $skipped[] = $file->getClientOriginalName().' (2 MB sınırını aşıyor)';
                continue;
            }

            try {
                $path = app(ImageCompressionService::class)->store($file, 'facilities');
            } catch (\RuntimeException $e) {
                if ($e->getMessage() === 'unsupported_image_format') {
                    $skipped[] = $file->getClientOriginalName().' (desteklenmeyen veya bozuk görsel dosyası)';
                    continue;
                }
                throw $e;
            }

            if (! $path || ! \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
                \Illuminate\Support\Facades\Log::error('Kurum galeri gorseli (admin) kaydedilemedi.', ['facility_id' => $facility->id]);
                \Sentry\captureException(new \RuntimeException('Gorsel diske yazildiktan sonra dogrulanamadi.'));
                $skipped[] = $file->getClientOriginalName().' (kaydedilemedi)';
                continue;
            }

            FacilityImage::create([
                'facility_id' => $facility->id,
                'path' => $path,
                'sort_order' => $start + $saved,
            ]);
            app(\App\Services\CrossDomainImageSync::class)->syncStore($path);
            $saved++;
        }

        if ($skipped) {
            session()->flash('image_warning', 'Şu görsel(ler) eklenemedi: '.implode(', ', $skipped));
        }
    }

    /**
     * 27 Agustos 2026: kullanicinin talebi - tanitim videosu SADECE
     * anlasmali (is_broker_managed) kurumlar icin. Kurumun onayi olmadan
     * (kurumun kendi kararı olmayan bir maliyet/depolama farki yaratan)
     * bu ozelligin normal kurumlara sizmasi istenmiyor - sunucu tarafinda
     * da zorlanir (form gizlense bile elle gonderme denemesi sessizce yok sayilir).
     */
    private function storeUploadedVideo(Request $request, Facility $facility): void
    {
        if (! $request->hasFile('video')) {
            // 27 Aralık 2026: sunucu sınırını (2 MB) aşan video sessizce kayboluyordu; uyarı gösterilir.
            if ($request->file('video') && ! $request->file('video')->isValid()) {
                session()->flash('image_warning', 'Video yüklenemedi: en fazla 2 MB olabilir. Lütfen videoyu kısaltıp/sıkıştırıp tekrar deneyin.');
            }

            return;
        }

        if (! $facility->is_broker_managed) {
            session()->flash('image_warning', 'Video yalnızca anlaşmalı kurumlarda eklenebilir - önce "Anlaşmalı Kurumlar" ekranından bu kurumu anlaşmalı işaretleyin, sonra videoyu ekleyin.');

            return;
        }

        $file = $request->file('video');

        if ($file->getSize() > 2 * 1024 * 1024) { // 27 Aralık 2026: sunucu sınırı 2 MB
            session()->flash('image_warning', 'Video 2 MB sınırını aşıyor, eklenemedi.');

            return;
        }

        // 27 Agustos 2026: video sikistirma (60sn'lik bir klip icin bile)
        // PHP'nin varsayilan kisa max_execution_time'ini (paylasimli
        // hosting'te genelde 30sn) rahatlikla asabilir - bu istek ozelinde genisletilir.
        // 25 Ekim 2026: süresiz çalışan ortamda (komut satırı/testler) sınır koyma.
        if ((int) ini_get('max_execution_time') !== 0) {
            set_time_limit(180);
        }

        try {
            $path = app(\App\Services\VideoCompressionService::class)->store($file, 'facilities/videos');
        } catch (\RuntimeException $e) {
            $message = match ($e->getMessage()) {
                'ffmpeg_unavailable' => 'Video işleme aracı şu an kullanılamıyor, lütfen daha sonra tekrar deneyin.',
                'video_too_long' => 'Video 60 saniyeden uzun olamaz.',
                default => 'Desteklenmeyen veya bozuk bir video dosyası.',
            };
            // 3 Eylul 2026: kullanicinin bildirdigi gercek hata - bu istisna
            // hicbir yere kaydedilmiyordu, gercek sebebi (VideoCompressionService
            // artik ffmpeg ciktisini da logluyor) hic gorulemiyordu.
            \Illuminate\Support\Facades\Log::error('Kurum videosu (admin) sikistirilamadi: '.$e->getMessage(), ['facility_id' => $facility->id]);
            \Sentry\captureException($e);
            session()->flash('image_warning', $message);

            return;
        }

        if (! $path || ! Storage::disk('public')->exists($path)) {
            \Illuminate\Support\Facades\Log::error('Kurum videosu (admin) kaydedilemedi.', ['facility_id' => $facility->id]);
            \Sentry\captureException(new \RuntimeException('Video diske yazildiktan sonra dogrulanamadi.'));
            session()->flash('image_warning', 'Video yüklenirken bir sorun oluştu, lütfen tekrar deneyin.');

            return;
        }

        // 3 Eylul 2026: kullanicinin bildirdigi gercek hata - bkz.
        // sync_video_to_canonical_domain() helpers.php ayni tarihli yorum.
        sync_video_to_canonical_domain($path);

        $oldPath = $facility->video_path;
        $facility->update(['video_path' => $path, 'video_updated_at' => now()]);

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }
    }

    /**
     * 26 Agustos 2026: kullanicinin talebi - yasli bakim/huzurevi kurumlarinda
     * oda tipine (FacilityRoomType), cocuk bakim/kres-anaokulu kurumlarinda
     * yas grubuna (FacilityAgeGroup) ve program suresine (FacilityProgramType)
     * gore ayri fiyat araligi. Ucu de AYNI desen oldugu icin tek bir metotla
     * calisir - sabit tipler disinda deger kabul edilmez, bos birakilan bir
     * tip (admin daha once girmis, simdi temizlemis olabilir) sessizce silinir.
     */
    private function syncPriceOptions(Request $request, string $inputKey, Facility $facility, string $relationMethod, array $types, string $column): void
    {
        $input = $request->input($inputKey, []);
        $order = 0;

        foreach ($types as $key => $label) {
            $order++;
            $min = $input[$key]['price_min'] ?? null;
            $max = $input[$key]['price_max'] ?? null;
            $min = is_numeric($min) ? (float) $min : null;
            $max = is_numeric($max) ? (float) $max : null;

            if ($min === null && $max === null) {
                $facility->$relationMethod()->where($column, $key)->delete();
                continue;
            }

            if ($min !== null && $max !== null && $min > $max) {
                [$min, $max] = [$max, $min];
            }

            $facility->$relationMethod()->updateOrCreate(
                [$column => $key],
                ['price_min' => $min, 'price_max' => $max, 'sort_order' => $order]
            );
        }
    }

    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:180',
            'city_id' => 'required|exists:cities,id',
            'facility_category_id' => 'required|exists:facility_categories,id',
            'district' => 'nullable|string|max:120',
            'neighborhood' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:500',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'phone' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:5000',
            'capacity' => 'nullable|integer|min:0',
            'price_min' => 'nullable|numeric|min:0',
            // gte:price_min sadece price_min de doluysa uygulanir; aksi halde
            // admin sadece price_max girdiginde (price_min bos) dogrulama
            // tum formu reddedip diger tum alanlardaki degisiklikleri de
            // kaydetmeden geri donduruyordu.
            'price_max' => ['nullable', 'numeric', 'min:0', Rule::when($request->filled('price_min'), ['gte:price_min'])],
            // 4 Eylul 2026: kullanicinin talebi - Google Maps'ten cekilen
            // kurumlarin puani (source=google_maps_veri_cekici) yanlis/eski
            // olabiliyordu, admin elle duzeltebilsin diye eklendi. 0-5 arasi,
            // Google'in kendi olcegiyle ayni.
            'rating' => 'nullable|numeric|between:0,5',
            'cover_image' => 'nullable|string|max:255',
            'services_raw' => 'nullable|string',
            'services' => 'nullable|array',
            'services.*' => 'nullable|string|max:120',
            'ministry_verification' => 'nullable|in:verified,kamu_vakif,review,unverified',
            // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - bkz. bu
            // metodun cagrildigi update() icindeki ayni tarihli yorum.
            'vacancy_male' => 'nullable|in:0,1',
            'vacancy_female' => 'nullable|in:0,1',
            'vacancy_general' => 'nullable|in:0,1',
            // 30 Ekim 2026: kullanıcının talebi - kurumun kendi internet sitesi.
            'website_status' => 'nullable|in:yok,sosyal,rehber,acilmiyor,var',
            'website_url' => 'nullable|string|max:500',
            // 23 Kasım 2026: kullanıcının talebi - çalışma saatleri adminden düzenlenebilsin.
            'opening_hours' => 'nullable|array',
            'opening_hours.*' => 'nullable|string|max:60',
            // 22 Aralık 2026: kullanıcının talebi - kurumun e-postası (talep/mesaj mailleri buraya gider) kayıt kartından yazılabilsin.
            // 22 Aralık 2026: kullanıcının talebi - WhatsApp'ı sabit hatta bağlı kurumlar için (boşsa cep telefonu kullanılır).
            'whatsapp_phone' => ['nullable', 'string', 'max:30', function ($attr, $deger, $fail) {
                if (filled($deger) && ! whatsapp_numarasi_gecerli_mi($deger)) {
                    $fail('WhatsApp numarası geçerli değil (örnek: 0224 123 45 67 ya da 0532 123 45 67).');
                }
            }],
            'email' => 'nullable|email|max:150',
        ], ['email.email' => 'E-posta adresi geçerli değil (örnek: info@kurumadi.com).']);
    }

    /**
     * Facility\ProfileController::updateVacancy() ile AYNI uc-durumlu
     * (Var/Yok/Belirtilmedi) donusum - kurumun kendi paneli veya admin
     * panelinden, hangi yoldan gelirse gelsin ayni sekilde islenir.
     */
    private function vacancyFieldsFromRequest(Request $request): array
    {
        $data = $request->only(['vacancy_male', 'vacancy_female', 'vacancy_general']);
        foreach (['vacancy_male', 'vacancy_female', 'vacancy_general'] as $field) {
            $data[$field] = array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== ''
                ? (bool) $data[$field]
                : null;
        }

        return $data;
    }

    private function parseServices(?string $raw, array $selected = []): array
    {
        return collect(array_merge(explode(',', $raw ?? ''), $selected))
            ->map(fn ($s) => trim($s))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;

        while (Facility::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}