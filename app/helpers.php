<?php

if (! function_exists('email_taken_by_other_account_type')) {
    /**
     * 16 Temmuz 2026: aile ve kurum hesaplari ayri tablolarda oldugu icin
     * eskiden e-posta benzersizligi sadece KENDI tablosu icinde kontrol
     * ediliyordu - ayni e-posta ile hem aile hem kurum hesabi (veya
     * sahiplenme) acilabiliyordu. Hesap olusturulan/sahiplenme onaylanan
     * HER noktada bu kontrol kullanilmali. $excludeFamilyId/$excludeFacilityId
     * ayni hesabin kendi kaydini guncellerken yanlislikla kendine
     * carpmamasi icin (su an kullanilmiyor ama ileride gerekebilir).
     */
    function email_taken_by_other_account_type(string $email): ?string
    {
        if (\App\Models\FamilyUser::where('email', $email)->exists()) {
            return 'Bu e-posta zaten bir aile hesabına ait. Aynı e-posta ile kurum hesabı açılamaz.';
        }

        if (\App\Models\FacilityUser::where('email', $email)->exists()) {
            return 'Bu e-posta zaten bir kurum hesabına ait. Aynı e-posta ile aile hesabı oluşturulamaz.';
        }

        return null;
    }
}

if (! function_exists('brand_route')) {
    /**
     * Aktif istek /site/{brand}/... prefix'inden geldiyse "brand.X" ismini,
     * gerçek domainden geldiyse "X" ismini kullanarak URL üretir.
     * $params içinde Eloquent model geçilmesini de destekler.
     */
    function brand_route(string $name, mixed $params = []): string
    {
        if (is_object($params) || (! is_array($params))) {
            $params = [$params];
        }

        $routeBrand = request()->route('brand');
        $usesPrefix = $routeBrand !== null;

        if ($usesPrefix) {
            $mergedParams = array_merge(['brand' => $routeBrand], $params);
            return route("brand.{$name}", $mergedParams);
        }

        return route($name, $params);
    }
}

if (! function_exists('current_brand')) {
    function current_brand(): array
    {
        $brands = config('brands.brands', []);
        $request = request();
        $routeBrand = $request->route('brand');

        if ($routeBrand && isset($brands[$routeBrand])) {
            app()->instance('currentBrand', $brands[$routeBrand]);
            return $brands[$routeBrand];
        }

        $host = $request->getHttpHost();
        foreach ($brands as $brand) {
            if (in_array($host, $brand['domains'] ?? [], true)) {
                app()->instance('currentBrand', $brand);
                return $brand;
            }
        }

        if (app()->bound('currentBrand')) {
            return app('currentBrand');
        }

        return config('brands.brands.' . config('brands.default'));
    }
}

if (! function_exists('service_sections')) {
    function service_sections(): array
    {
        return config('brands.service_sections', []);
    }
}

if (! function_exists('service_section')) {
    function service_section(?string $slug = null): array
    {
        $sections = service_sections();

        if ($slug && isset($sections[$slug])) {
            return $sections[$slug];
        }

        return null;
    }
}

if (! function_exists('active_service_section')) {
    function active_service_section(?string $slug = null, ?array $brand = null): array
    {
        $brand = current_brand();
        $sections = service_sections();
        $selected = $slug ?: request()->query('bolum') ?: ($brand['default_section'] ?? array_key_first($sections));

        return $sections[$selected] ?? $sections[$brand['default_section'] ?? array_key_first($sections)];
    }
}

if (! function_exists('service_section_for_scope')) {
    function service_section_for_scope(string $scope): array
    {
        foreach (service_sections() as $section) {
            if (in_array($scope, $section['scopes'], true)) {
                return $section;
            }
        }

        return null;
    }
}
if (! function_exists('turkey_provinces')) {
    function turkey_provinces(): array
    {
        return config('turkiye.provinces', []);
    }
}

if (! function_exists('classify_facility_ownership_type')) {
    /**
     * Kurum isminden ozel/kamu/belediye/vakif ayrimini cikarir. E-posta/telefon
     * gibi kaynaklardan bu bilgi gelmiyor (veri cekici bunlari toplamiyor);
     * Turkce resmi kurum adlandirma kaliplari isim uzerinden cok daha
     * guvenilir bir gosterge. Sira onemli: belediye/vakif/kamu once kontrol
     * edilir, hicbiri eslesmezse varsayilan "ozel" dondurulur.
     */
    function classify_facility_ownership_type(string $name): string
    {
        $n = \Illuminate\Support\Str::of($name)->lower()->ascii()->toString();

        if (str_contains($n, 'belediye')) {
            return 'belediye';
        }

        if (str_contains($n, 'vakfi') || str_contains($n, 'vakif')) {
            return 'vakif';
        }

        // "Ozel" ibaresi acikca ozel isletme oldugunu belirtir; asagidaki dernek
        // ve kamu anahtar kelimeleri bazen ozel isletme isimlerinde de gecebildigi
        // icin (orn. "Ozel Dernegim Ozel Egitim Merkezi", "Ozel ... Ogrenci Yurdu"),
        // "ozel" varsa dernek/kamu kontrolu atlanir. Belediye/vakif icin bu koruma
        // YOK, cunku o kelimeler mulkiyeti (sahiplik) belirtir, "ozel" markalamasi
        // olsa bile ust kurulus belediye/vakif ise gercekten oyledir.
        if (str_contains($n, 'ozel')) {
            return 'ozel';
        }

        if (str_contains($n, 'dernegi') || str_contains($n, 'dernek ') || str_contains($n, 'dernek-')) {
            return 'vakif';
        }

        $kamuKeywords = [
            'kaymakamlig', 'valilig', 'bakanlig', 'devlet hastanesi',
            'shcek', 'sosyal hizmet', 'il ozel idare', 'muduurlug',
            'mudurlug', 'kyk', 'kredi yurtlar kurumu', 'universite',
            'universitesi', 'il milli egitim', 'ilce milli egitim',
            'egitim ve arastirma hastanesi', 's.b.u.', 'sbu ',
            'ogretmenevi', 'halk egitim', 'toplum sagligi', 'aile sagligi',
            'sydv', 'emniyet', 'jandarma', 'ogrenci yurdu', 'yetistirme yurdu',
            'defterdarlig', 'garnizon', 'saglik ocagi', 'sgk', 'adliye',
            'cezaevi', 'ceza infaz', 'karakol', 'diyanet', 'buyuksehir',
            'baskanlig', 'kizilay', 'ilkokul', 'ortaokul', ' lisesi', ' lise ',
            'meb ', 'muftulug', 'kaymakamlik', 'mustafa kemal', 'esmek',
            'geri gonderme merkezi', 'yibo', 'ybo ',
        ];
        foreach ($kamuKeywords as $kw) {
            if (str_contains($n, $kw)) {
                return 'kamu';
            }
        }

        return 'ozel';
    }
}

if (! function_exists('districts_for_city')) {
    function districts_for_city(string $cityName): array
    {
        if (! $cityName) {
            return [];
        }

        return turkey_provinces()[$cityName] ?? [];
    }
}
if (! function_exists('site_section_content')) {
    function site_section_content(string $brandSlug, ?string $sectionSlug): array
    {
        if (! $sectionSlug) {
            return [];
        }

        return config("site_content.brands.{$brandSlug}.sections.{$sectionSlug}", []);
    }
}

if (! function_exists('site_content_page')) {
    function site_content_page(string $brandSlug, string $slug): array
    {
        return config("site_content.brands.{$brandSlug}.pages.{$slug}", []);
    }
}


if (! function_exists('canonical_url')) {
    /**
     * 24 Agustos 2026: kullanicinin bildirdigi gercek hata - eskiden burada
     * url()->current() dogrudan kullanilirdi, yani hangi host'tan gelinmisse
     * (www'li/www'siz) canonical etiketi de AYNI host'u yansitiyordu - www
     * ile www'siz surumler birbirini "dogru" gosteriyordu, Google'da yuzlerce
     * "kopya, farkli standart sayfa secildi" sorunu olusmustu. Artik
     * canonical HER ZAMAN markanin birincil domaini (config/brands.php
     * domains[0], www'siz) uzerinden uretilir - .htaccess'teki www->www'siz
     * yonlendirmesiyle birlikte cift katmanli koruma saglar.
     */
    function canonical_url(array $keep = ['bolum', 'city', 'district', 'category', 'service', 'price_tier', 'budget', 'page']): string
    {
        $query = array_intersect_key(request()->query(), array_flip($keep));
        ksort($query);
        // 2 Aralık 2026 (URL denetimi): ana sayfada "?bolum=<sitenin kendi bölümü>" parametresiz ana sayfanın birebir
        // aynısı - Google "kopya" diyordu. Tek filtre bu ise asıl adres parametresiz ana sayfa. (/kurumlar'a uygulanmaz:
        // parametresiz /kurumlar "bölüm seçin" ekranı, farklı bir sayfa.)
        if (trim(request()->path(), '/') === '' && array_keys($query) === ['bolum']
            && $query['bolum'] === (current_brand()['default_section'] ?? null)) {
            $query = [];
        }

        $host = current_brand()['domains'][0] ?? request()->getHost();
        $path = '/'.ltrim(request()->path(), '/');
        $base = 'https://'.$host.($path === '/' ? '' : $path);

        return $query ? $base.'?'.http_build_query($query) : $base;
    }
}

if (! function_exists('kurum_turu_cogul')) {
    /** 9 Kasım 2026: başlıklarda kullanılan kurum türünün çoğulu ("Kreş" → "Kreşleri"). */
    function kurum_turu_cogul(string $tur): string
    {
        return [
            'Kreş' => 'Kreşleri', 'Bakımevi' => 'Bakımevleri', 'Rehabilitasyon Merkezi' => 'Rehabilitasyon Merkezleri',
            'Çocuk Bakım Merkezi' => 'Çocuk Bakım Merkezleri', 'Kreş ve Anaokulu' => 'Kreş ve Anaokulları',
            'Nörolojik Rehabilitasyon Merkezi' => 'Nörolojik Rehabilitasyon Merkezleri', 'Özel Eğitim ve Gelişim Merkezi' => 'Özel Eğitim ve Gelişim Merkezleri',
            'Fizik Tedavi ve Rehabilitasyon' => 'Fizik Tedavi ve Rehabilitasyon Merkezleri', 'Bireysel Fizyoterapist' => 'Bireysel Fizyoterapistler',
            'Yaşlı Bakım Evi' => 'Yaşlı Bakım Evleri', 'Huzurevi' => 'Huzurevleri',
            // 28 Aralık 2026: fiyat sayfası ilçe başlıkları ("{İlçe} Gündüz Bakımevleri ve Fiyatları").
            'Gündüz Bakımevi' => 'Gündüz Bakımevleri', 'Anaokulu' => 'Anaokulları', 'Yaşlı Bakım' => 'Yaşlı Bakım Merkezleri',
        ][$tur] ?? $tur.' Kurumları';
    }
}

if (! function_exists('fiyat_kategori_kopyasi')) {
    /**
     * 15 Aralık 2026: bu kategorinin fiyat sayfası, bölümün (il/ülke) fiyat sayfasının kopyası mı?
     * Ana kategori (23 Kasım kuralı) + bölümün fiyat_kopya_kategoriler listesi (bkz. config/brands.php).
     */
    function fiyat_kategori_kopyasi(?array $section, ?string $categorySlug): bool
    {
        if (! $section || ! $categorySlug) {
            return false;
        }

        return $categorySlug === ($section['ana_kategori'] ?? null)
            || in_array($categorySlug, $section['fiyat_kopya_kategoriler'] ?? [], true);
    }
}

if (! function_exists('rehber_kategori_kopyasi')) {
    /** 15 Aralık 2026: ana kategorinin il/ilçe rehber sayfası bölüm rehber sayfasının kopyası mı (kreş: seo_scopes; rehabilitasyon: rehber_ana_kopya)? */
    function rehber_kategori_kopyasi(?array $section, ?string $categorySlug): bool
    {
        return $section && $categorySlug && $categorySlug === ($section['ana_kategori'] ?? null)
            && (isset($section['seo_scopes']) || ! empty($section['rehber_ana_kopya']));
    }
}

if (! function_exists('bolum_sahibi_host')) {
    /** 9 Kasım 2026: bölümün sahibi sitenin alan adı (bkz. bolum_sahibi_url); bulunamazsa bu site. */
    function bolum_sahibi_host(?string $sectionSlug): string
    {
        foreach (config('brands.brands', []) as $marka) {
            if ($sectionSlug && ($marka['default_section'] ?? null) === $sectionSlug && ! empty($marka['domains'][0])) {
                return $marka['domains'][0];
            }
        }

        return current_brand()['domains'][0] ?? request()->getHost();
    }
}

if (! function_exists('bolum_sahibi_url')) {
    /**
     * 9 Kasım 2026 (kullanıcı onayı, Search Console verisi): her bölümün TEK sahibi site var
     * (varsayılan bölümü o olan marka: çocuk → bakimevleri, yaşlı bakım → bakimevibul,
     * rehabilitasyon → bakimeviara). 12 Ekim'deki "3 site de her bölümde çıksın" kararı,
     * aynı arama için 3 siteden onlarca sayfanın birbiriyle yarışmasına yol açıyordu
     * (ör. "ankara kreş fiyatları": 3 site, 98 sayfa, ortalama sıra 68). Sahip olmayan sitede
     * sayfa ziyaretçiye açık kalır; Google'a asıl adres olarak sahip sitedeki aynı yol bildirilir.
     * Bu site sahipse null döner (kendi asıl adresi geçerli).
     */
    function bolum_sahibi_url(?string $sectionSlug): ?string
    {
        if (! $sectionSlug || (current_brand()['default_section'] ?? null) === $sectionSlug) {
            return null;
        }
        foreach (config('brands.brands', []) as $marka) {
            if (($marka['default_section'] ?? null) !== $sectionSlug || empty($marka['domains'][0])) {
                continue;
            }
            // Yerel/test ortamındaki /site/{marka}/ öneki asıl adrese taşınmaz.
            $yol = '/'.ltrim(preg_replace('#^site/[^/]+/?#', '', request()->path()), '/');
            parse_str((string) request()->server('QUERY_STRING'), $sorgu);
            $sorgu = array_intersect_key($sorgu, array_flip(['page']));

            return 'https://'.$marka['domains'][0].($yol === '/' ? '' : $yol).($sorgu ? '?'.http_build_query($sorgu) : '');
        }

        return null;
    }
}

if (! function_exists('piyasa_ucreti')) {
    /**
     * 18 Kasım 2026: özel anaokulu/kreş aylık ücret özeti (bkz. config/piyasa_ucretleri.php). İlçe verisi yoksa
     * il geneli döner ('kapsam' => 'il'); il verisi de yoksa null. Yalnız çocuk bölümü (kreş/anaokulu) için.
     *
     * @return array{n:int, ort:int, alt:int, ust:int, kapsam:string, yer:string}|null
     */
    function piyasa_ucreti(?string $citySlug, ?string $districtName = null, ?string $cityName = null): ?array
    {
        $il = $citySlug ? config('piyasa_ucretleri.iller.'.$citySlug) : null;
        if (! $il) {
            return null;
        }
        if ($districtName && isset($il['ilceler'][$districtName])) {
            return $il['ilceler'][$districtName] + ['kapsam' => 'ilce', 'yer' => $districtName];
        }

        return $il + ['kapsam' => 'il', 'yer' => $cityName ?? $citySlug];
    }
}

if (! function_exists('seo_og_image')) {
    function seo_og_image(?array $section = null): string
    {
        $section = $section ?: active_service_section();

        return url($section['hero_image'] ?? '/images/hero-yasli-bakim.webp');
    }
}

if (! function_exists('facility_asset')) {
    /**
     * 19 Agustos 2026: kullanicinin bildirdigi gercek hata - kurum gorseli
     * hangi domain (bakimevleri.com/bakimevibul.com/bakimeviara.com)
     * uzerinden yuklendiyse SADECE o domain'in sunucu diskinde fiziksel
     * olarak var - 3 domain ayni veritabanini paylasiyor ama dosya deposu
     * PAYLASILMIYOR. Bir domain uzerinden yuklenen gorsel diger 2 domain'de
     * kirik link (404) olarak goruluyordu (canlida dogrulandi: ayni dosya
     * bakimevleri.com'da 200, digerlerinde 404). Kalici cozum: TUM kurum
     * gorselleri, hangi site acilirsa acilsin, HEP tek/ortak bir domain'den
     * (bakimevleri.com) servis edilir - artik hicbir dosyayi domainler
     * arasinda senkronize etmeye gerek yok. Yerel/test ortaminda
     * (APP_URL localhost) bu sabit host'a zorlamak anlamsiz/bozucu olur,
     * o yuzden sadece production'da devrede.
     */
    function facility_asset(string $path): string
    {
        if (app()->environment('local', 'testing')) {
            return asset('storage/'.$path);
        }

        return 'https://bakimevleri.com/storage/'.$path;
    }
}

if (! function_exists('sync_video_to_canonical_domain')) {
    /**
     * 3 Eylul 2026: kullanicinin bildirdigi gercek hata - "anlaşmalı kuruma
     * video eklenmiyor eklendi diyor ama kurum profilinde görünmüyor".
     * facility_asset() TUM gorseller/videolar icin URL'i her zaman
     * bakimevleri.com uzerinden uretir (bkz. o fonksiyonun yorumu), ama bu
     * SADECE dosya GERCEKTEN o domain'in kendi diskinde varsa calisir.
     * Gorseller CrossDomainImageSync ile 3 domain'e de kopyalanir; video ise
     * (kullanicinin acik talebi - depolama maliyeti) BILEREK TEK kopya
     * olarak tutulur - ama o TEK kopyanin HER ZAMAN bakimevleri.com'da
     * olmasi gerekir, hangi domain'den yuklenirse yuklensin. Admin veya
     * kurum yetkilisi bakimevibul.com/bakimeviara.com uzerinden video
     * yukleyince dosya sadece o domain'in ayri diskine yaziliyordu -
     * bakimevleri.com'da hic olmuyordu, video kirik/gorunmez oluyordu. Bu
     * fonksiyon, yukleme baska bir domain'den geldiyse dosyayi (mevcut
     * FacilityImageSyncController ucu uzerinden, ayni Bearer token deseniyle)
     * bakimevleri.com'a da yazar - zaten oradaysa hicbir sey yapmaz.
     */
    function sync_video_to_canonical_domain(string $path): void
    {
        $canonicalHost = 'bakimevleri.com';

        if (app()->environment('local', 'testing') || request()->getHost() === $canonicalHost) {
            return;
        }

        $bytes = \Illuminate\Support\Facades\Storage::disk('public')->get($path);
        if ($bytes === null) {
            return;
        }

        try {
            \Illuminate\Support\Facades\Http::withToken((string) config('platform.ops_secret'))
                ->timeout(60)
                ->attach('file', $bytes, basename($path))
                ->post("https://{$canonicalHost}/_internal/kurum-gorseli-sync", ['path' => $path])
                ->throw();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Kurum videosu {$canonicalHost} adresine senkronize edilemedi: ".$e->getMessage(), ['path' => $path]);
            notify_admin_of_exception($e);
        }
    }
}

if (! function_exists('sync_video_delete_from_canonical_domain')) {
    /**
     * 3 Eylul 2026: sync_video_to_canonical_domain() ile simetrik silme -
     * video baska bir domain'den silinirse bakimevleri.com'daki (varsa
     * senkronize edilmis) kopyanin da silinmesi gerekir, aksi halde eski
     * video orada kalir ve facility_asset() hala eski dosyayi sunar.
     */
    function sync_video_delete_from_canonical_domain(string $path): void
    {
        $canonicalHost = 'bakimevleri.com';

        if (app()->environment('local', 'testing') || request()->getHost() === $canonicalHost) {
            return;
        }

        try {
            \Illuminate\Support\Facades\Http::withToken((string) config('platform.ops_secret'))
                ->timeout(15)
                ->post("https://{$canonicalHost}/_internal/kurum-gorseli-sil", ['path' => $path])
                ->throw();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Kurum videosu silme {$canonicalHost} adresine senkronize edilemedi: ".$e->getMessage(), ['path' => $path]);
            notify_admin_of_exception($e);
        }
    }
}

if (! function_exists('facility_thumb_path')) {
    /**
     * 20 Ekim 2026: kurum görselinin kart boyutundaki küçük kopyasının
     * depodaki yolu (facilities/... -> facilities/k360/...webp). Küçük
     * kopya aynı "facilities" klasöründe durur, böylece görseller hangi
     * siteden yüklenirse yüklensin aynı yerden servis edilir.
     */
    function facility_thumb_path(string $path, int $width = 360): ?string
    {
        if (! str_starts_with($path, 'facilities/') || str_starts_with($path, 'facilities/k'.$width.'/')
            || str_contains($path, '..') || ! preg_match('/\.(webp|jpe?g|png)$/i', $path)) {
            return null;
        }

        return 'facilities/k'.$width.'/'.preg_replace('/\.(webp|jpe?g|png)$/i', '.webp', substr($path, strlen('facilities/')));
    }
}

if (! function_exists('facility_thumb')) {
    /**
     * Küçük kopya hazırsa doğrudan onun adresi, değilse ilk istekte küçük
     * kopyayı üretip ona yönlendiren adres döner (bkz. FacilityThumbController).
     */
    function facility_thumb(string $path, int $width = 360): string
    {
        $thumb = facility_thumb_path($path, $width);
        if (! $thumb) {
            return facility_asset($path);
        }
        if (is_file(storage_path('app/public/'.$thumb))) {
            return facility_asset($thumb);
        }
        $rel = '/kucuk-resim/'.$width.'/'.$path;

        return app()->environment('local', 'testing') ? url($rel) : 'https://bakimevleri.com'.$rel;
    }
}

if (! function_exists('facility_card_image')) {
    function facility_card_image($facility, ?array $section = null): string
    {
        $image = $facility?->primaryImage();

        if ($image?->path) {
            // 20 Ekim 2026: PageSpeed raporu - kartta ~315x420 gösterilen
            // görsel 960x939 olarak iniyordu (her kartta ~100-160 KB fazla).
            // Artık kart boyutuna uygun küçük kopya kullanılır.
            return facility_thumb($image->path);
        }

        $section = service_section_for_scope($facility->category->brand_scope);
        $slug = $section['slug'] ?? 'yasli-bakim';
        $path = [
            'yasli-bakim' => 'demo-cards/yasli-bakim.png',
            'cocuk' => 'demo-cards/cocuk.png',
            'rehabilitasyon' => 'demo-cards/rehabilitasyon.png',
        ][$slug] ?? 'demo-cards/yasli-bakim.png';

        if (file_exists(storage_path('app/public/'.$path))) {
            return facility_asset($path);
        }

        return $section['hero_image'] ?? '';
    }
}

if (! function_exists('log_admin_event')) {
    /**
     * canliyaal projesinden tasindi: admin panelindeki onemli aksiyonlari
     * denetim gunlugune (admin_events) yazar. $entity bir Eloquent model,
     * bir dizi veya null olabilir.
     */
    function log_admin_event(string $eventType, mixed $entity = null, array $detail = [], ?string $actionSite = null): void
    {
        $entityType = null;
        $entityId = null;

        if (is_object($entity) && method_exists($entity, 'getKey')) {
            $entityType = class_basename($entity);
            $entityId = $entity->getKey();
        }

        \App\Models\AdminEvent::create([
            'action_site' => $actionSite ?? (request()->route('brand') ?? 'shared'),
            'admin_id' => session('admin_id'),
            'event_type' => $eventType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'detail_json' => $detail ?: null,
        ]);
    }
}

if (! function_exists('notify_user')) {
    /**
     * canliyaal projesinden tasindi: aile/kurum/admin panellerine gosterilecek
     * uygulama-ici bildirim olusturur. $notifiable bir FacilityUser, FamilyUser
     * veya Admin modeli olmalidir. Ayrica $notifiable->email doluysa (mail
     * ayarlari coktugunda kayit/onay gibi kritik akislarin cokmemesi icin
     * kurulan try/catch+Log::warning deseniyle) ayni bildirimin bir e-posta
     * kopyasi da gonderilir.
     */
    function notify_user($notifiable, string $type, string $title, ?string $body = null, array $data = []): void
    {
        if (! $notifiable) {
            return;
        }

        \App\Models\PlatformNotification::create([
            'notifiable_type' => get_class($notifiable),
            'notifiable_id' => $notifiable->getKey(),
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data ?: null,
        ]);

        $actionUrl = notification_action_url($notifiable, $type, $data);

        // 31 Temmuz 2026: 'claim_approved'/'registration_approved' icin
        // FacilityClaimController/FacilityRegistrationController zaten kendi
        // ozel, GERCEK giris bilgilerini (e-posta+gecici sifre) iceren daha
        // detayli bir mail gonderiyor (bkz. facility-claim-approved.blade.php,
        // facility-registration-approved.blade.php). Bu genel bildirim maili
        // de AYRICA gidince kullanici "Kurum kaydınız onaylandı" diye IKINCI
        // bir mail aliyor - butonu sadece BOS bir giris sayfasina goturuyor
        // (icinde sifre yok), kullanici hangi maildeki sifreyi kullanacagini
        // bilemeyip kafasi karisiyordu. Bu iki tur icin sadece e-posta kanali
        // bastirilir - uygulama-ici bildirim ve push bildirimi (asagida)
        // gibi hala calisir, sadece kafa karistiran ikinci/eksik mail gitmez.
        $suppressEmailForTypes = ['claim_approved', 'registration_approved'];

        // 4 Kasım 2026: kullanıcının talebi - her sabahki otomatik kontrolün (platform:check-user-flows /
        // check-admin-flows) deneme kayıtları (adında "QATEST" geçen ya da @example.com hesaplı) panele
        // yazılır (kontrol bunu doğrular) ama e-posta/anlık bildirim GÖNDERİLMEZ. Kontrol başarısız
        // olursa record_platform_error() ayrıca Hatalar kaydı + e-posta üretir.
        if (stripos($title.' '.$body, 'QATEST') !== false || str_ends_with(strtolower((string) ($notifiable->email ?? '')), '@example.com')) {
            return;
        }

        if (! in_array($type, $suppressEmailForTypes, true) && ! empty($notifiable->email) && notification_channel_enabled($notifiable, $type, 'email')) {
            try {
                \Illuminate\Support\Facades\Mail::to($notifiable->email)->sendNow(
                    new \App\Mail\NotificationMail($title, $body, $actionUrl)
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Bildirim maili gonderilemedi: ' . $e->getMessage(), [
                    'notifiable_type' => get_class($notifiable),
                    'notifiable_id' => $notifiable->getKey(),
                    'type' => $type,
                ]);
                notify_admin_of_exception($e);
            }
        }

        if (notification_channel_enabled($notifiable, $type, 'push')) {
            try {
                app(\App\Services\WebPushService::class)->sendToNotifiable($notifiable, $title, $body, $actionUrl);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Push bildirimi gonderilemedi: ' . $e->getMessage(), [
                    'notifiable_type' => get_class($notifiable),
                    'notifiable_id' => $notifiable->getKey(),
                    'type' => $type,
                ]);
            }
        }
    }
}

if (! function_exists('notify_facility_or_broker_admins')) {
    /**
     * 27 Agustos 2026: kullanicinin "anlaşmalı kurumlardan aile randevu
     * istediğinde admine geliyor değil mi" sorusuyla bulundu - bu ortak
     * yonlendirme onceden SADECE OfferRequestNotificationService (teklif/
     * mesaj/rapor akislari) icindeydi, VisitRequestController (ziyaret/
     * randevu talebi + kontenjan sor) bundan HABERSIZDI, anlasmali bir
     * kuruma gelen randevu talebi hala kurumun KENDI hesabina gidiyordu.
     * Ortak bir helper'a tasindi ki her iki akis da (ve ilerideki benzer
     * akislar) AYNI kurali uygulasin: kurum anlasmali (is_broker_managed)
     * DEGILSE kendi yetkililerine, ANLASMALI ise kendisi yerine TUM
     * admin'lere gider - anlasmali kurumun kendi hesabina HICBIR bildirim
     * gitmemeli (kullanicinin acik talebi).
     */
    function notify_facility_or_broker_admins(
        \App\Models\Facility $facility,
        string $facilityType, string $facilityTitle, string $facilityBody,
        string $brokerType, string $brokerTitle, string $brokerBody,
        array $extraData = []
    ): void {
        if ($facility->is_broker_managed) {
            \App\Models\Admin::all()->each(fn ($admin) => notify_user(
                $admin, $brokerType, $brokerTitle, $brokerBody,
                array_filter(array_merge(['facility_id' => $facility->id], $extraData))
            ));

            return;
        }

        // 27 Aralık 2026 (mantık denetimi): askıya alınmış / silinmiş kurum hesaplarına bildirim ve mail gitmez.
        \App\Models\FacilityUser::where('facility_id', $facility->id)->where('status', 'active')->get()->each(
            fn ($user) => notify_user($user, $facilityType, $facilityTitle, $facilityBody, array_filter($extraData))
        );

        // 18 Ekim 2026: kullanıcının talebi - sahipli kurumdaki hareketlerden admin de haberdar olsun.
        notify_admins_owner_activity($facility, $facilityTitle, $facilityBody, $extraData);
    }
}

if (! function_exists('notification_channel_enabled')) {
    /**
     * 12 Agustos 2026: kullanicinin talebi - "hangi olaylar icin e-posta/push
     * gelsin secemiyorum, hepsi ya acik ya kapali". family_users/facility_users.
     * notification_preferences (JSON) bos/eksikse VARSAYILAN HER ZAMAN ACIK
     * (opt-out) - boylece tercihini hic degistirmemis mevcut kullanicilar
     * icin davranis sessizce degismez, sadece acikca kapatilirsa susar.
     */
    function notification_channel_enabled($notifiable, string $type, string $channel): bool
    {
        $prefs = $notifiable->notification_preferences ?? [];

        return (bool) ($prefs[$type][$channel] ?? true);
    }
}

if (! function_exists('notification_preference_groups')) {
    /**
     * Bildirim tercihi ekraninda (aile/kurum profil sayfalari) TEK TEK
     * dahili "type" anahtarlarini degil, kullanicinin anlayacagi birkac
     * anlamli grubu gosterir - her grup kaydederken ayni ayari altindaki
     * TUM dahili turlere uygular (bkz. Family/Facility ProfileController).
     *
     * @return array<string, array{label: string, types: array<int, string>}>
     */
    function notification_preference_groups(string $for): array
    {
        if ($for === 'family') {
            return [
                'quotes' => ['label' => 'Yeni teklif geldiğinde', 'types' => ['quote_received']],
                'messages' => ['label' => 'Kurum mesaj gönderdiğinde', 'types' => ['new_message']],
                'updates' => ['label' => 'Talebim/sorum güncellendiğinde', 'types' => ['quote_accepted', 'quote_declined', 'question_answered']],
                'review_invite' => ['label' => 'Yorum yazma daveti', 'types' => ['review_invite']],
                // 1 Eylul 2026: kullanicinin talebi uzerine yapilan denetimde
                // bulunan gercek eksik - kayitli arama eslesme bildirimi
                // (bkz. NotifyFamilySavedSearches) gonderiliyordu ama bu
                // ekranda hic secenegi yoktu, aile bunu asla kapatamiyordu.
                'saved_search_match' => ['label' => 'Kayıtlı aramama uyan yeni kurum eklendiğinde', 'types' => ['saved_search_match']],
            ];
        }

        // 14 Ekim 2026: kullanicinin talebi - "admin tarafindaki mantik
        // catismalarinin hepsini duzelt". Admin'e gercekte giden TUM
        // bildirim turlerini (bkz. notify_user() cagrilarinin tarandigi
        // denetim) burada gruplayarak admin'e de aile/kurum paneliyle AYNI
        // acma/kapama ekranini veriyoruz - daha once admin hicbir turu
        // kapatamiyordu.
        if ($for === 'admin') {
            return [
                'leads' => ['label' => 'Yeni başvuru/talep geldiğinde (sahiplenme, kayıt, ziyaret, iletişim, iş, ilgi, Pusula)', 'types' => [
                    'claim_submitted', 'registration_submitted', 'visit_service_request_submitted',
                    'contact_message_submitted', 'job_application_submitted', 'facility_interest_lead',
                    'care_advisor_lead', 'review_submitted',
                    'tur_cekim_talebi', // 29 Aralık 2026: kurumun maildeki düğmeyle 360° tur çekimi istemesi
                ]],
                // 18 Ekim 2026: kullanıcının talebi - yeni aile üyeliği bildirimi.
                'families' => ['label' => 'Yeni aile üye olduğunda', 'types' => ['family_registered']],
                'bot_alarm' => ['label' => 'Olağan dışı bot trafiği / şüpheli bot saldırısı', 'types' => ['bot_alarm']],
                // 18 Ekim 2026: kullanıcının talebi - sahipli kurum hareketleri.
                'owner_activity' => ['label' => 'Sahipli kurumlardaki her harekette (anlık: talep, mesaj, teklif, ziyaret, soru)', 'types' => ['owner_activity']],
                'owner_digest' => ['label' => 'Sahipli kurumlar günlük özeti (her sabah)', 'types' => ['owner_daily_digest']],
                'messages' => ['label' => 'Canlı sohbet mesajı geldiğinde', 'types' => ['chat_message']],
                'wallet' => ['label' => 'Bakiye yükleme talebi geldiğinde', 'types' => ['topup_requested']],
                'broker' => ['label' => 'Anlaşmalı kurum (aracılık) hareketlerinde', 'types' => [
                    'broker_offer_request', 'broker_new_message', 'broker_quote_accepted', 'broker_quote_declined',
                    'broker_visit_request', 'broker_new_question', 'broker_question_reminder', 'marketer_facility_forwarded',
                ]],
            ];
        }

        return [
            // 27 Aralık 2026 (mantık denetimi): ziyaret / kontenjan talebi bildirimi de bu ayara bağlandı (kapatılamıyordu).
            'leads' => ['label' => 'Yeni talep, ziyaret / kontenjan talebi veya soru geldiğinde', 'types' => ['offer_request', 'new_question', 'visit_request']],
            'messages' => ['label' => 'Aile mesaj gönderdiğinde', 'types' => ['new_message']],
            'wallet' => ['label' => 'Bakiye işlemlerimde', 'types' => ['topup_approved', 'topup_rejected']],
            'reminders' => ['label' => 'Hatırlatmalarda', 'types' => ['question_reminder', 'subscription_expiring', 'subscription_expired']],
            // 14 Ekim 2026: kullanicinin talebi - kurum tarafindaki Firsat
            // Havuzu'na (Pusula eslesmesi) artik bildirim gidiyor, kurum da
            // bunu kapatabilmeli.
            'care_advisor_lead' => ['label' => 'Fırsat Havuzu\'na yeni (bölgenizdeki) Pusula talebi düştüğünde', 'types' => ['care_advisor_lead_facility']],
        ];
    }
}

if (! function_exists('notification_action_url')) {
    /**
     * Bildirim e-postasindaki "ilgili sayfaya git" butonunun hedefini
     * $type'a gore uretir. QUEUE_CONNECTION=sync oldugu icin bu her zaman
     * orijinal HTTP request'in icinde, dogru marka baglaminda calisir
     * (bkz. brand_route() helper) - ileride gercek arka plan kuyruguna
     * gecilirse bu varsayim gecersiz olur, o zaman URL notify_user()
     * cagrisi sirasinda (kuyruga girmeden once) sabit string olarak
     * hesaplanip tasinmali.
     */
    function notification_action_url($notifiable, string $type, array $data): ?string
    {
        try {
            $isFamilyUser = $notifiable instanceof \App\Models\FamilyUser;

            return match ($type) {
                // 16 Temmuz 2026: 'new_question' burada 'offer_request' ile ayni
                // koldaydi ama hicbir zaman offer_request_id tasimiyor (bkz.
                // FacilityQuestionController) - link hep null'a duserdu, sorulan
                // soruya gitmek yerine hicbir yere gitmiyordu. Ayrica facility
                // henuz teklif vermemisken 'offer_request' (yeni firsat)
                // bildirimini tiklayip dogrudan mesaj thread'ine gitmesi - rakip
                // kurum mesaj sizintisi fix'inden sonra - artik 403 veriyordu;
                // teklif verebilecegi panele yonlendirilmesi dogrusu.
                'new_question' => brand_route('facility.questions.index'),
                // 27 Aralık 2026 (mantık denetimi): ziyaret / kontenjan talebi mailindeki "panele git" düğmesi boş kalıyordu;
                // kurum panelindeki "Ziyaret ve Kontenjan Talepleri" bölümüne gider.
                'visit_request' => brand_route('facility.dashboard').'#ziyaretler',
                'offer_request' => brand_route('facility.dashboard'),
                // 'quote_received': yayin talebinde teklif kabul edilene kadar
                // mesajlasma kapali oldugundan (ayni fix), aile burada da
                // dogrudan thread'e degil, teklifi gorup kabul edebilecegi
                // panele yonlendirilir.
                'quote_received' => brand_route('family.dashboard'),
                // 21 Temmuz 2026: teklif kabul edilince mesajlasma o kurum icin
                // acildigindan (accepted_quote_id sahipligi), kazanan kurum
                // dogrudan thread'e yonlendirilebilir; kaybeden kurumun ise
                // artik erisimi olmadigindan panele yonlendirilir.
                'quote_accepted' => isset($data['offer_request_id'])
                    ? brand_route('facility.thread', $data['offer_request_id']) : brand_route('facility.dashboard'),
                'quote_declined' => brand_route('facility.dashboard'),
                'question_answered' => isset($data['facility_slug'])
                    ? brand_route('facilities.show', $data['facility_slug']) : null,
                'question_reminder' => brand_route('facility.questions.index'),
                'subscription_expiring', 'subscription_expired' => brand_route('facility.dashboard'),
                'teklif_hakki_bitti', 'teklif_hakki_sure_doldu' => brand_route('facility.packages.index'), // 27 Aralık 2026
                'review_invite' => isset($data['facility_slug']) ? brand_route('facilities.show', $data['facility_slug']) : null,
                'saved_search_match' => isset($data['facility_slug']) ? brand_route('facilities.show', $data['facility_slug']) : brand_route('family.dashboard'),
                'new_message' => isset($data['offer_request_id'])
                    ? brand_route($isFamilyUser ? 'family.thread' : 'facility.thread', $data['offer_request_id']) : null,
                'claim_approved', 'registration_approved' => brand_route('facility.login'),
                'topup_approved', 'topup_rejected' => brand_route('facility.packages.index'), // 9 Aralık 2026: Bakiyem kaldırıldı
                'claim_submitted' => route('admin.claims.index'),
                'job_application_submitted' => route('admin.job-applications.index'),
                'review_submitted' => route('admin.reviews.index', ['status' => 'pending']),
                'family_registered' => route('admin.users.families'),
                'tur_cekim_talebi' => route('admin.tur-talepleri.index').'#cekim-talepleri', // 29 Aralık 2026
                // 1 Kasım 2026: bot uyarısı - şüpheli ağlar ve engelleme düğmeleri.
                'bot_alarm' => route('admin.site-stats.index').'#supheli-aglar',
                'owner_activity' => isset($data['offer_request_id'])
                    ? route('admin.offer-requests.messages', $data['offer_request_id'])
                    : (isset($data['facility_id']) ? route('admin.facilities.edit', $data['facility_id']) : null),
                'owner_daily_digest' => route('admin.offer-requests.index'),
                'visit_service_request_submitted' => isset($data['visit_service_request_id'])
                    ? route('admin.visit-service.show', $data['visit_service_request_id']) : route('admin.visit-service.index'),
                'visit_service_report_logged' => isset($data['visit_service_request_id']) && $isFamilyUser
                    ? brand_route('family.visit-service.index') : null,
                // 26 Agustos 2026: kullanicinin talebi - anlasmali (aracilik)
                // kurumlara gelen talepler icin admin'e giden bildirim,
                // tiklaninca "Kullanicilar -> ara -> Kullanici olarak gör"
                // zahmetli akisi yerine DOGRUDAN o kurumun paneline atlar
                // (bkz. Admin\BrokerController::quickJump()).
                'broker_offer_request', 'broker_new_message', 'broker_quote_accepted', 'broker_quote_declined', 'broker_visit_request', 'broker_new_question', 'broker_question_reminder' => isset($data['facility_id'])
                    ? route('admin.broker.facilities.quick-jump', array_filter(['facility' => $data['facility_id'], 'offer_request' => $data['offer_request_id'] ?? null]))
                    : route('admin.broker.facilities'),
                'registration_submitted' => route('admin.registrations.index'),
                'contact_message_submitted' => route('admin.contact-messages.index'),
                'topup_requested' => route('admin.topups.index'),
                'chat_message' => isset($data['chat_thread_id']) ? route('admin.chat.show', $data['chat_thread_id']) : route('admin.chat.index'),
                'marketer_facility_forwarded' => isset($data['facility_id']) ? route('admin.facilities.edit', $data['facility_id']) : route('admin.marketers.conversations'),
                'facility_interest_lead' => route('admin.fee-info-requests.index', ['scope' => 'on_kayitli']),
                // 14 Ekim 2026: kullanicinin talebi - "Pusula Anketleri icin
                // bildirim eksikti, tamamla". Admin'e giden bildirim admin
                // panelindeki listeye, kuruma giden bildirim ise Firsat
                // Havuzu'na goturur.
                'care_advisor_lead' => route('admin.care-advisor-leads.index'),
                'care_advisor_lead_facility' => brand_route('facility.care-advisor-leads.index'),
                default => null,
            };
        } catch (\Throwable $e) {
            return null;
        }
    }
}

if (! function_exists('facility_brand_framing')) {
    /**
     * 3 site ayni kurum envanterini paylastigi icin (bkz. config/brand_voice.php
     * basindaki not), ayni kurum sayfasinin 3 domainde birebir ayni icerik
     * olarak gorunmemesi icin markaya ozgu bir cerceve cumlesi ve meta ek
     * metni uretir. $facility, $brand (current_brand() dizisi) alir.
     */
    function facility_brand_framing($facility, array $brand): array
    {
        $voice = config("brand_voice.{$brand['slug']}", config('brand_voice.bakimevibul'));

        $location = trim(($facility->district ? $facility->district.', ' : '').($facility->city->name ?? ''));
        $category = $facility->category->name ?? 'kurum';

        $replace = [':category' => $category, ':location' => $location ?: 'bölgenizde'];

        $intro = strtr($voice['facility_intro'], $replace);
        if (($brand['slug'] ?? '') === 'bakimevleri' && ! $facility->is_claimed && ! $facility->is_broker_managed) {
            $intro = strtr(':category kararınızı bakimevleri.com’un bilgi merkezi kriterleriyle değerlendirin; fiyat ve kontenjan için kuruma doğrudan soru sorabilirsiniz.', $replace);
        }

        return [
            'intro' => $intro,
            'meta_suffix' => strtr($voice['meta_suffix'], $replace),
        ];
    }
}

if (! function_exists('guide_page_content')) {
    /**
     * Rehber (/rehber) ve fiyat rehberi (/fiyat-rehberi) sayfalari icin markaya
     * ozgu, coğrafya+kategoriye gore FARKLILASAN giris metni uretir.
     *
     * Neden gerekli: bu sayfa ailesi 81 il x ~30 ortalama ilce x kategori
     * kombinasyonuna kadar olceklenebiliyor (bkz. SitemapController) ama
     * eskiden intro metni sadece marka+bolum bazinda (config/site_content.php)
     * sabitti - yani binlerce farkli il/ilce/kategori sayfasi BIREBIR AYNI
     * paragrafi gosteriyordu (Google duplicate/thin-content riski). Bu
     * fonksiyon iki katmanli bir cozum uygular:
     *   1) Marka basina 4 alternatif cumle sablonu (config/brand_voice.php
     *      'guide_intro_templates') arasindan, sayfanin kendi kimligine
     *      (il+ilce+kategori+marka) gore DETERMINISTIK (crc32 hash) secim -
     *      ayni URL her zaman ayni metni uretir (indexleme tutarliligi),
     *      farkli URL'ler farkli sablona dusme egilimindedir.
     *   2) Sablona GERCEK, o sayfaya ozgu bir sayi (kurum sayisi) enjekte
     *      edilir - facility_brand_framing() ile ayni "ayni ham veri +
     *      markaya ozgu cerceve" deseninin coğrafya sayfalarina tasinmis hali.
     */
    function guide_page_content(array $brand, string $cityName, ?string $districtName, string $categoryLabel, int $facilityCount): array
    {
        $voice = config("brand_voice.{$brand['slug']}", config('brand_voice.bakimevibul'));
        $templates = $voice['guide_intro_templates'] ?? [];

        if (empty($templates)) {
            return ['intro' => ''];
        }

        $location = trim(($districtName ? $districtName.', ' : '').$cityName);
        $index = crc32($cityName.'|'.$districtName.'|'.$categoryLabel.'|'.$brand['slug']) % count($templates);

        $replace = [
            ':location' => $location ?: 'bölgenizde',
            ':category' => $categoryLabel,
            ':count' => max($facilityCount, 0),
        ];

        return ['intro' => strtr($templates[$index], $replace)];
    }
}

if (! function_exists('classify_phone_type')) {
    /**
     * Turk telefon numaralarinda cep hatlari "5" ile baslar (0532, 90532,
     * +90 532... hepsi normalize edildiginde "5..." olur); sabit hatlar il
     * kodlarindan biriyle baslar (0212, 0224, 0312, 0242 vb. - "2","3","4"
     * ile baslar). WhatsApp daveti sadece cep hatlarina anlamli oldugu icin
     * bu ayrim davet kuyruklarini otomatik bolmek icin kullanilir.
     */
    function classify_phone_type(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return 'none';
        }

        // 22 Aralık 2026: kullanıcının talebi - 444'lü çağrı merkezi hatları (444 7 686) de sabit hat sayılır;
        // "Sabit hatlılar" listesinde aranıp cep/WhatsApp numarası sorulur. WhatsApp'ta kullanılamazlar
        // (bkz. cagri_merkezi_hatti_mi / kayit_whatsapp_numarasi).
        if (cagri_merkezi_hatti_mi($phone)) {
            return 'landline';
        }

        // Basta ulke/sifir on eklerini at: 90XXXXXXXXXX -> XXXXXXXXXX, 0XXXXXXXXXX -> XXXXXXXXXX
        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) !== 10) {
            return 'none';
        }

        return $digits[0] === '5' ? 'mobile' : 'landline';
    }
}

if (! function_exists('normalize_phone_digits')) {
    // 27 Eylul 2026: kullanicinin talebi - telefonla giris (pazarlamaci,
    // kurum paneli) icin bosluk/tire/0/90 on eki farkli yazilmis AYNI
    // numarayi eslestirir. classify_phone_type()'daki AYNI on-ek temizleme
    // mantigi, ama tur siniflandirmasi (mobile/landline) YAPMAZ - sadece
    // karsilastirilabilir 10 haneli govdeyi dondurur (eslesmezse orijinal
    // rakamlari dondurur ki bos telefonlar hep birbirine "esit" gorunmesin).
    function normalize_phone_digits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }
}

if (! function_exists('facility_invitation_statuses')) {
    function facility_invitation_statuses(): array
    {
        return [
            'not_started' => 'Henüz işlem yapılmadı',
            'opened' => 'WhatsApp açıldı',
            'sent' => 'Davet gönderildi',
            'claimed' => 'Kurum sahiplenme başlattı',
            'approved' => 'Kurum sahiplenildi',
            'do_not_contact' => 'Kurum istemiyor',
            'unreachable' => 'Ulaşılamadı',
            'wrong_number' => 'Numara yanlış',
            'landline_only' => 'Sadece sabit hat var',
            'contact_missing' => 'Telefon yok',
            'excluded' => 'Kamu/belediye veya davet dışı',
        ];
    }
}

if (! function_exists('facility_invitation_message')) {
    // 30 Temmuz 2026: admin panelinden (Platform Ayarlari) elle
    // degistirilebilir - bkz. SettingController, admin.settings.edit.
    // {kurum_adi} yer tutucusu gonderim aninda gercek kurum adiyla
    // degistirilir. Ayar hic girilmemisse eski sabit metin varsayilan olarak kullanilir.
    function facility_invitation_message(\App\Models\Facility $facility): string
    {
        $template = \App\Models\Setting::get('facility_invitation_message', facility_invitation_message_default());

        // 13 Agustos 2026: kullanicinin talebi - davet mesaji artik kurumun
        // KENDI gercek goruntulenme sayisini iceriyor ki soyut bir cagri
        // yerine somut bir kayip hissi ("bu kadar kisi seni gordu ama
        // teklif alamadin") versin.
        // 29 Aralık 2026 (kullanıcının talebi): sonuna kuruma özel 360° sanal tur çekim daveti eklenir
        // (ayardaki metinden bağımsız; turu olan / sağlık kurumu / talebi gönderen kurumda eklenmez).
        $metin = str_replace(
            ['{kurum_adi}', '{goruntulenme}'],
            [$facility->name, number_format($facility->views_count, 0, ',', '.')],
            $template
        );
        // 29 Aralık 2026: satır başı/sonu boşlukları temizlenir - WhatsApp yazma kutusu bunları silip bağlantı rengini kaydırıyordu.
        $metin = trim(preg_replace('/^[ \t]+|[ \t]+$/mu', '', $metin));
        $tur = \App\Http\Controllers\Public\SanalTurCekimController::whatsappEki($facility, 'davet-whatsapp');
        if ($tur === '') {
            return $metin;
        }
        // "Bu mesajı almak istemiyorsanız..." cümlesi en sonda kalsın; tur daveti onun önüne girer.
        $kes = mb_strrpos($metin, 'Bu mesajı almak istemiyorsanız');
        if ($kes !== false) {
            return rtrim(mb_substr($metin, 0, $kes)).$tur."\n\n".mb_substr($metin, $kes);
        }

        return $metin.$tur;
    }
}

if (! function_exists('facility_featured_campaign_deadline')) {
    /**
     * 14 Agustos 2026: kullanicinin talebi - "yil sonuna kadar ucretsiz"
     * belirsiz/uzak bir vaatti, gercek bir son tarih ("ay sonuna kadar
     * sahiplenirseniz") aciliyet hissi yaratir. Sahiplenme sayfasi,
     * WhatsApp daveti ve admin onay mantigi (bkz. Admin\FacilityClaimController::approve)
     * HEPSI bu TEK fonksiyonu kullanir - kampanya uzatilmak/yenilenmek
     * istendiginde SADECE burasi degistirilir.
     */
    function facility_featured_campaign_deadline(): \Illuminate\Support\Carbon
    {
        return \Illuminate\Support\Carbon::create(2026, 9, 1, 0, 0, 0);
    }
}

if (! function_exists('facility_featured_campaign_active')) {
    function facility_featured_campaign_active(): bool
    {
        return now()->lt(facility_featured_campaign_deadline());
    }
}

if (! function_exists('facility_invitation_message_default')) {
    function facility_invitation_message_default(): string
    {
        // 9 Aralık 2026: süresi dolmuş "... tarihine kadar sahiplenirseniz Öne Çıkan" kampanya cümlesi kaldırıldı; tek akış Sahiplen / Üye Ol.

        // 29 Aralık 2026 (kullanıcının onayladığı metin): sahiplenme yok, yalnız "Üye Ol"; üyelikte ne yapılabildiği madde madde.
        return "Merhaba, {kurum_adi} için bakimevleri.com'da ücretsiz bir kurum sayfası oluşturuldu. Sayfanız şu ana kadar {goruntulenme} kez görüntülendi.\n"
            ."\n"
            ."Üye olduğunuzda:\n"
            ."• Kurumunuzun fotoğraflarını, hizmetlerini ve bilgilerini kendiniz güncelleyebilirsiniz.\n"
            ."• Sayfanızdan gelen aile taleplerini panelinizde görüp ailelere hemen dönebilirsiniz.\n"
            ."• Telefon ve WhatsApp düğmeleriniz sayfanızda görünür.\n"
            ."\n"
            ."İlk 7 gün ücretsizdir. Üye olmak için bakimevleri.com'daki kurum sayfanızda \"Üye Ol\" düğmesine basmanız yeterli.\n"
            ."\n"
            ."Bu mesajı almak istemiyorsanız \"istemiyorum\" yazmanız yeterlidir.";
    }
}

if (! function_exists('normalize_whatsapp_number')) {
    /**
     * 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
     * yapilan denetimde bulundu - platform geneli WhatsApp butonu/canli
     * sohbet widget'i numarayi HIC normalize etmeden dogrudan wa.me/ icine
     * basiyordu. Admin ayarlardan yerel formatta ("05321234567") girerse
     * wa.me linki WhatsApp'ta "gecersiz numara" verir, koseki WhatsApp
     * butonu ve canli sohbet widget'i sessizce (hicbir hata/log uretmeden)
     * tamamen calismaz hale gelir. facility_whatsapp_url()'deki AYNI
     * on-ek temizleme mantigi burada genel bir helper'a cikarildi.
     */
    function normalize_whatsapp_number(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?: '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            return $digits;
        }
        if (str_starts_with($digits, '0')) {
            return '90'.substr($digits, 1);
        }

        return '90'.$digits;
    }
}

if (! function_exists('cagri_merkezi_hatti_mi')) {
    /** 22 Aralık 2026: 444 ile başlayan 7 haneli çağrı merkezi hattı mı (başında 0 / 90 olabilir)? WhatsApp'ta kullanılamaz. */
    function cagri_merkezi_hatti_mi(?string $phone): bool
    {
        return (bool) preg_match('/^(90|0)?444\d{4}$/', preg_replace('/\D+/', '', (string) $phone));
    }
}

if (! function_exists('whatsapp_numarasi_gecerli_mi')) {
    /** 22 Aralık 2026: WhatsApp numarası olarak kaydedilebilir mi (geçerli sabit/cep hat; 444 hattı olamaz). */
    function whatsapp_numarasi_gecerli_mi(?string $phone): bool
    {
        return classify_phone_type($phone) !== 'none' && ! cagri_merkezi_hatti_mi($phone);
    }
}

if (! function_exists('kayit_whatsapp_numarasi')) {
    /**
     * 22 Aralık 2026: kullanıcının talebi - bazı kurumlar WhatsApp'ı sabit hatta (ör. 0224...)
     * bağlamış. Kayıtta "WhatsApp numarası" (whatsapp_phone) doluysa, sabit hat da olsa o kullanılır;
     * boşsa eskisi gibi yalnız cep telefonu (05...) WhatsApp sayılır. Dönen değer wa.me için
     * 90XXXXXXXXXX biçimindedir; WhatsApp yoksa boş metin döner. Kurum, uzman ve organizasyon
     * kayıtlarında çalışır (whatsapp_phone sütunu olmayan kayıtta yalnız telefon kontrol edilir).
     */
    function kayit_whatsapp_numarasi($kayit): string
    {
        if (! $kayit) {
            return '';
        }
        $ozel = $kayit->getAttribute('whatsapp_phone');
        if (filled($ozel) && whatsapp_numarasi_gecerli_mi($ozel)) {
            return normalize_whatsapp_number($ozel);
        }
        $telefon = $kayit->getAttribute('phone');

        return classify_phone_type($telefon) === 'mobile' ? normalize_whatsapp_number($telefon) : '';
    }
}

if (! function_exists('facility_whatsapp_url')) {
    function facility_whatsapp_url(\App\Models\Facility $facility): ?string
    {
        $digits = kayit_whatsapp_numarasi($facility);
        if ($digits === '') {
            return null;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode(facility_invitation_message($facility));
    }
}

if (! function_exists('facility_public_contact_phone')) {
    /**
     * 31 Agustos 2026: kullanicinin bildirdigi gercek hata - anlasmali
     * (is_broker_managed) bir kurumun genel sayfasindaki "Kurumu Ara" /
     * "WhatsApp'tan Yaz" butonlari HALA kurumun KENDI numarasina
     * gidiyordu. Oysa notify_facility_or_broker_admins()'te (bkz. o
     * fonksiyonun yorumu, 27 Agustos 2026) zaten kurulu kural aynen
     * gecerli: anlasmali kurumlarda TUM aile temaslari kurumun kendisine
     * degil Guven Bakim Hizmetleri'ne gitmeli. Numaranin tek kaynagi,
     * platform genelinde zaten yuzen WhatsApp widget'i icin admin
     * ayarlarindan yonetilen Setting('whatsapp_number') - ikinci bir
     * numara alani acmaya gerek yok.
     */
    function facility_public_contact_phone(\App\Models\Facility $facility): ?string
    {
        if (! $facility->is_broker_managed) {
            return $facility->phone;
        }

        $digits = \App\Models\Setting::get('whatsapp_number', config('platform.default_whatsapp.number'));

        return $digits ? '+'.$digits : null;
    }
}

if (! function_exists('facility_public_whatsapp_url')) {
    /**
     * 31 Agustos 2026: kullanicinin bildirdigi gercek hata - bu buton
     * AILEYE gosterildigi halde facility_whatsapp_url() kullaniliyordu,
     * o ise ADMIN'in kuruma "profilinizi sahiplenin" davet mesaji
     * gondermesi icin yazilmis (bkz. Admin\FacilityInvitationController).
     * Sonuc: bir aile butona tiklayinca -kuruma hitap eden- sahiplenme
     * davet metni aciliyordu, hem de (anlasmali kurumlarda) yanlis
     * numaraya. Aileye ait normal bir bilgi-talebi metniyle ayrildi, ve
     * anlasmali kurumlarda facility_public_contact_phone() ile ayni
     * kurala (Guven Bakim numarasi) uyuyor.
     */
    function facility_public_whatsapp_url(\App\Models\Facility $facility): ?string
    {
        $message = 'Merhaba, '.$facility->name.' hakkında bilgi almak istiyorum.';

        if ($facility->is_broker_managed) {
            $digits = \App\Models\Setting::get('whatsapp_number', config('platform.default_whatsapp.number'));

            return $digits ? 'https://wa.me/'.$digits.'?text='.rawurlencode($message) : null;
        }

        $digits = kayit_whatsapp_numarasi($facility);
        if ($digits === '') {
            return null;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}

if (! function_exists('facility_login_brand_slug')) {
    /**
     * 25 Agustos 2026: kullanicinin bildirdigi gercek hata - sifre
     * sifirlama maili (Admin\UserController::resetFacilityUserPassword)
     * HER ZAMAN sabit route('facility.login') (varsayilan/ilk marka)
     * linkine gidiyordu, kurumun GERCEKTE hangi siteden basvurdugunun
     * hicbir onemi yoktu. "Kurum yetkilisi hangi siteden basvuru yaparsa
     * o siteye yonlendirmeli" talebi uzerine: markayi bulmak icin en
     * guvenilir kaynak sirayla denenir - (1) sahiplenme basvurusundaki
     * gercek 'brand' alani (hangi siteden basvuruldu, bkz.
     * facility_claims.brand), (2) sifirdan kayit basvurusundaki ayni alan
     * (facility_registrations.brand, basvuru sahibinin e-postasi
     * uzerinden eslestirilir), (3) hicbiri yoksa (ör. yerinde
     * sahiplendirme - basvuru kaydı hiç yok) kurumun kategorisine uygun
     * markaya geri dusulur. Instant-claim'deki (eski private
     * instantClaimLoginUrl) ve FacilityClaimController'daki (eski private
     * facilityLoginUrl) BIRBIRINDEN BAGIMSIZ iki kopya buraya toplanarak
     * sapma riski ortadan kaldirildi.
     */
    function facility_login_brand_slug(\App\Models\Facility $facility): string
    {
        $brand = \App\Models\FacilityClaim::where('facility_id', $facility->id)
            ->where('status', 'approved')
            ->latest('reviewed_at')
            ->value('brand');

        if (! $brand) {
            $applicantEmail = $facility->facilityUsers()->value('email');
            if ($applicantEmail) {
                $brand = \App\Models\FacilityRegistration::where('applicant_email', $applicantEmail)
                    ->where('status', 'approved')
                    ->latest('reviewed_at')
                    ->value('brand');
            }
        }

        if ($brand && array_key_exists($brand, config('brands.brands'))) {
            return $brand;
        }

        $facility->loadMissing('category');
        $categoryScope = $facility->category?->brand_scope;
        foreach (config('brands.brands') as $slug => $b) {
            if (($b['default_section'] ?? null) === $categoryScope) {
                return $slug;
            }
        }

        return array_key_first(config('brands.brands'));
    }
}

if (! function_exists('facility_brand_login_url')) {
    /**
     * bkz. facility_login_brand_slug() ayni tarihli yorum - dogru marka
     * slug'i belirlendikten sonra o markanin GERCEK alan adine giden linki
     * uretir (yerel/test ortaminda /site/{brand} test rotasina geri duser,
     * cunku *.com alan adlari o ortamlarda cozulmez).
     */
    function facility_brand_login_url(string $brandSlug): string
    {
        $domain = config("brands.brands.{$brandSlug}.domains.0");

        if (app()->environment(['local', 'testing']) || ! $domain || ! str_ends_with($domain, '.com')) {
            return route('brand.facility.login', ['brand' => $brandSlug]);
        }

        return 'https://'.$domain.'/kurum-panel/giris';
    }
}

if (! function_exists('facility_whatsapp_url_with_message')) {
    /**
     * 25 Agustos 2026: kullanicinin talebi - "Yerinde Sahiplendirme"
     * sonrasi olusan giris bilgilerini (sabit davet mesaji DEGIL, o an
     * uretilen gecici sifreyi iceren OZEL bir mesaji) kurumun KAYITLI
     * telefonunun WhatsApp'ina elle gonderebilmek icin. facility_whatsapp_url()
     * ile ayni telefon-gecerliligi kontrolunu yapar, sadece mesaj metni
     * disaridan verilir.
     */
    function facility_whatsapp_url_with_message(\App\Models\Facility $facility, string $message): ?string
    {
        $digits = kayit_whatsapp_numarasi($facility);
        if ($digits === '') {
            return null;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}

if (! function_exists('sanitize_admin_html')) {
    /**
     * ContentPage::body gibi admin tarafindan yazilan ama sitede TUM
     * ziyaretcilere {!! !!} (escape'siz) gosterilen HTML alanlari icin.
     * 21 Temmuz 2026 guvenlik denetiminde bulundu: admin hesabi ele
     * gecirilirse (veya yanlislikla yapistirilan bir script) bu alana
     * <script>/onclick vb. yazilip TUM sitenin ziyaretcilerine calistirilan
     * stored XSS'e donusebiliyordu. Bu icerik turu sadece baslik/paragraf/
     * liste/kalin-italik metin icerdigi icin (bkz. page.blade.php .page-
     * content CSS'i) - hicbir zaman link/gorsel/stil gerekmiyor - once
     * izin verilen etiket disindakiler tamamen kaldirilir (strip_tags),
     * SONRA kalan etiketlerdeki TUM ozellikler (onclick gibi olay
     * yakalayicilar dahil) silinir. HTML Purifier gibi bir kutuphane
     * kurulu degil (composer.lock/vendor degisikligi FTP-only bu hostingte
     * agir bir deploy adimi olurdu) - bu dar/sabit etiket kumesi icin
     * kutuphanesiz de guvenli, cunku hicbir izinli etikte ozellige ihtiyac yok.
     */
    function sanitize_admin_html(string $html): string
    {
        $allowedTags = '<h2><h3><h4><p><ul><ol><li><strong><em><b><i><br>';
        $stripped = strip_tags($html, $allowedTags);

        return preg_replace('/<([a-z0-9]+)[^>]*>/i', '<$1>', $stripped);
    }
}

if (! function_exists('notify_admin_of_exception')) {
    /**
     * Production'da beklenmeyen hatalari config('platform.admin_alert_email')'e mail
     * atarak bildirir (bkz. bootstrap/app.php withExceptions). Beklenen/gurultulu
     * istisnalar (404, validation, throttle, CSRF vb.) haric tutulur. Ayni hata
     * (sinif+dosya+satir) 1 saat icinde tekrar ederse spam olmasin diye cache ile
     * susturulur - kritik hata bize ancak saatte bir mail olarak ulasir.
     */
    function notify_admin_of_exception(\Throwable $e): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $ignored = [
            \Illuminate\Validation\ValidationException::class,
            \Illuminate\Auth\AuthenticationException::class,
            \Illuminate\Auth\Access\AuthorizationException::class,
            \Illuminate\Database\Eloquent\ModelNotFoundException::class,
            \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
            \Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class,
            \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException::class,
            \Illuminate\Session\TokenMismatchException::class,
        ];
        foreach ($ignored as $class) {
            if ($e instanceof $class) {
                return;
            }
        }

        $cacheKey = 'admin-alert:'.md5(get_class($e).'|'.$e->getFile().'|'.$e->getLine());
        if (\Illuminate\Support\Facades\Cache::has($cacheKey)) {
            return;
        }
        \Illuminate\Support\Facades\Cache::put($cacheKey, true, now()->addHour());

        $host = request()?->getHost() ?? 'CLI';
        $url = request()?->fullUrl() ?? 'CLI/console';

        $body = sprintf(
            "Hata: %s\nMesaj: %s\nDosya: %s:%d\nURL: %s\nZaman: %s\n\nStack trace (ilk 20 satir):\n%s",
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $url,
            now()->toDateTimeString(),
            implode("\n", array_slice(explode("\n", $e->getTraceAsString()), 0, 20))
        );

        try {
            \Illuminate\Support\Facades\Mail::raw($body, function ($message) use ($host) {
                $message->to(config('platform.admin_alert_email'))
                    ->subject('['.config('app.name').'] Kritik hata: '.$host);
            });
        } catch (\Throwable $mailError) {
            // Mail gonderimi de basarisiz olursa (ör. mail sunucusu coktuyse) sessizce
            // yut - hata zaten Laravel'in varsayilan log kanalina yazilmis olacak.
        }

        // 11 Agustos 2026: kullanicinin acik talebi - "herhangi bir hatada
        // admin paneline dussun ve admine bildirim gelsin". Yukaridaki mail
        // (admin_alert_email) genelde bana/gelistiriciye gidiyordu, admin
        // panelinde HICBIR kalici iz birakmiyordu. Ayni throttle penceresini
        // (yukaridaki cache kontrolu) kullanarak simdi ayrica platform_errors
        // tablosuna da kaydediyor ve GERCEK admin hesap(lar)ina (Admin
        // tablosu, admin panelini kullanan kisi) mail atiyor.
        record_platform_error(
            'exception',
            get_class($e).' — '.$host,
            $body,
            ['exception_class' => get_class($e), 'file' => $e->getFile(), 'line' => $e->getLine(), 'url' => $url]
        );
    }
}

if (! function_exists('record_platform_error')) {
    /**
     * Genel amacli hata kayit mekanizmasi: hem notify_admin_of_exception()
     * (tum beklenmeyen uygulama hatalari) hem de ozel kontrol komutlari
     * (ör. gallery:check-health) tarafindan kullanilir. platform_errors
     * tablosuna KALICI bir kayit birakir (admin panelinde "Hatalar"
     * ekraninda gorunur) ve her Admin hesabina (gercek admin panelini
     * kullanan kisi) mail atar.
     */
    function record_platform_error(string $source, string $title, string $message, array $context = []): void
    {
        // 23 Eylul 2026: cok sayida kirik gorsel gibi buyuk bulgularda mesaj metni
        // DB sutun sinirini asip INSERT'i patlatabiliyordu (bkz. CheckGalleryHealth) -
        // bu durumda artik kayit basarisiz olsa BILE admin mail'i yine de gonderilir,
        // sessizce kaybolmaz ya da ham bir SQL hatasi olarak sizmaz.
        // 24 Eylul 2026: hosting kaynakli kisa MySQL kopmalarinda (Connection refused vb.) her
        // hata icin ayri mail yagmuru yerine 30 dakikada TEK ozet mail gonderilir.
        // 14 Ekim 2026: kullanicinin bildirdigi gercek olay - bu kilit TEK BASINA
        // yetersizdi, iki ayri sebepten mail yagmuru devam ediyordu:
        // 1) 3 marka (bakimevleri/bakimevibul/bakimeviara) AYNI veritabanini
        //    paylasiyor ama HER BIRI kendi ayri dosya sisteminde calisiyor,
        //    varsayilan 'file' cache de domain-basina IZOLE - yani Cache::add()
        //    ile alinan kilit SADECE o anki markayi susturuyordu, ayni dakikada
        //    diger 2 marka da ayni koptan vurulunca onlar icin ayrica mail gidiyordu.
        // 2) Laravel'in zamanlayicisi (bkz. vendor/laravel/framework/.../
        //    ScheduleRunCommand.php:207), komut DB hatasiyla basarisiz olunca
        //    KENDI ayri genel "Scheduled command [...] failed with exit code [1]"
        //    hatasini dogurup Handler::report() ile IKINCI KEZ bildiriyordu - bu
        //    mesajda "Connection refused" gecmedigi icin asagidaki regex'e hic
        //    girmiyor, dedup'tan tamamen muaf kaliyordu.
        // Cozum: kilit artik Cache yerine TUM markalarin ORTAK ustunde bulundugu
        // hosting hesabi dizinine (home/<hesap>) yazilan paylasilan bir dosya -
        // boylece 3 marka da AYNI kilidi gorur. Ayrica jenerik "zamanlanmis
        // gorev basarisiz" sarmalayicisi, kilit aktifse (yani az once GERCEK bir
        // kopma zaten bildirildiyse) kendi mailini de gondermez.
        $isDbOutage = (bool) preg_match('/SQLSTATE\[HY000\] \[2002\]|Connection refused|server has gone away|Too many connections/i', $message.' '.$title);
        $isScheduledCommandWrapper = (bool) preg_match('/^Scheduled command \[.*\] failed with exit code \[\d+\]\.$/u', trim($message));

        $lockPath = dirname(base_path()).'/.db_outage_mail_lock';
        $lockActive = is_file($lockPath) && (time() - filemtime($lockPath)) < 1800;

        if ($isDbOutage) {
            if ($lockActive) {
                return;
            }
            @touch($lockPath);
            $title = 'Veritabani gecici olarak erisilemedi (hosting kaynakli)';
            $message = 'Kisa sureli MySQL baglanti kopmasi tespit edildi. Bu 30 dakika icindeki benzer hatalar icin ayrica mail gonderilmeyecek. Ornek hata: '.mb_substr($message, 0, 300);
        } elseif ($isScheduledCommandWrapper && $lockActive) {
            // Az once ayni kopma icin zaten ozet mail gitti, bu sadece onun
            // dogurdugu ikincil/genel zamanlayici hatasi - ayrica bildirmiyoruz.
            return;
        }

        try {
            \App\Models\PlatformError::create([
                'source' => $source,
                'title' => $title,
                'message' => $message,
                'context' => $context,
            ]);
        } catch (\Throwable $dbError) {
            \Illuminate\Support\Facades\Log::warning('platform_errors kaydi olusturulamadi: '.$dbError->getMessage(), ['source' => $source]);
        }

        \App\Models\Admin::all()->each(function (\App\Models\Admin $admin) use ($title, $message, $source) {
            try {
                \Illuminate\Support\Facades\Mail::to($admin->email)->send(
                    new \App\Mail\PlatformErrorAlertMail($title, $message, $source)
                );
            } catch (\Throwable $mailError) {
                \Illuminate\Support\Facades\Log::warning('Hata bildirim maili gonderilemedi: '.$mailError->getMessage(), ['admin_id' => $admin->id]);
            }
        });
    }
}

if (! function_exists('detect_chat_section')) {
    /**
     * Canli destek sohbetinde misafirin yazdigi metne bakarak hangi bolume
     * (yasli-bakim/cocuk/rehabilitasyon) ilgi duydugunu tahmin eder - sadece
     * bir ONERI karti icin kullanilir, asla otomatik yonlendirme yapmaz
     * (bkz. config/chat_routing.php). Eslesme yoksa null doner.
     *
     * @return array{slug: string, label: string}|null
     */
    function detect_chat_section(?string $text): ?array
    {
        if (! $text) {
            return null;
        }

        $normalized = mb_strtolower($text, 'UTF-8');

        foreach (config('chat_routing', []) as $slug => $section) {
            foreach ($section['keywords'] as $keyword) {
                if (str_contains($normalized, mb_strtolower($keyword, 'UTF-8'))) {
                    return ['slug' => $slug, 'label' => $section['label']];
                }
            }
        }

        return null;
    }
}

if (! function_exists('is_bot_user_agent')) {
    /**
     * 6 Eylul 2026: kullanicinin talebi - "gercek tiklama" icin ayri bir
     * bolum. Mevcut views_count/facility_engagement_events('view') BILEREK
     * botlar dahil TUM istekleri sayiyor (bkz. FacilityController::show()
     * ayni tarihli/17 Agustos yorumlari, kullanicinin kendi eski talebi).
     * Bu fonksiyon SADECE bu YENI "gercek tiklama" olcumu icin kullanilir,
     * eski sayaclara DOKUNMAZ. Bilinen arama motoru/SEO/onizleme botlarinin
     * User-Agent imzalarina (kucuk/buyuk harf duyarsiz) bakar - mukemmel
     * degil ama standart, yaygin kullanilan bir yontemdir.
     */
    function is_bot_user_agent(?string $userAgent): bool
    {
        if (! $userAgent) {
            return true;
        }

        $patterns = [
            'bot', 'crawl', 'spider', 'slurp', 'facebookexternalhit', 'telegrambot',
            'twitterbot', 'linkedinbot', 'pinterest', 'discordbot', 'applebot',
            'ahrefs', 'semrush', 'mj12bot', 'dotbot', 'petalbot', 'seznambot',
            'sogou', 'exabot', 'ia_archiver', 'curl', 'wget', 'python-requests',
            'go-http-client', 'okhttp', 'headlesschrome', 'phantomjs', 'selenium',
            'lighthouse', 'pagespeed', 'uptimerobot', 'pingdom', 'gtmetrix',
        ];

        $ua = mb_strtolower($userAgent);
        foreach ($patterns as $pattern) {
            if (str_contains($ua, $pattern)) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('message_contains_contact_info')) {
    /**
     * 2 Eylul 2026: kullanicinin talebi - "aileler beni devre disi
     * birakmasin" sorusuna gercek, ucretsiz bir cozum: Airbnb/Upwork gibi
     * platformlarin kullandigi ayni yontem - bir teklif kabul edilene kadar
     * mesajlasmada telefon/e-posta/WhatsApp paylasimini engellemek. Boylece
     * aile ile kurum, platform henuz hicbir eslesmeyi onaylamadan dogrudan
     * iletisime gecip platformu tamamen atlayamaz. Mukemmel degil (yazi ile
     * yazilmis "sifir beş beş..." gibi numaralari yakalamaz, fiziksel
     * ziyarette karti eline alan biri her halukarda numarayi gorur) ama
     * en kolay ve en erken bypass noktasini (ilk mesajda numara/whatsapp
     * paylasimi) kapatir.
     */
    function message_contains_contact_info(string $body): bool
    {
        // Turkce telefon numaralari (05XX XXX XX XX, sabit hat, +90 vb.)
        // ayirici karakterlerle (bosluk, tire, nokta, parantez) yazilabilir.
        // Mesajdaki BUTUN rakamlari tek bir dizide birlestirip uzunluguna
        // bakmak yanlis olurdu - "ilk ay 1500 TL, ikinci ay 2026'da baslar"
        // gibi birbiriyle ilgisiz iki kucuk sayi metin arasinda bile
        // birlesip yanlislikla 7+ haneli gorunebilir. Bunun yerine ONCE
        // aralarinda sadece rakam/ayirici olan (harf/baska metinle
        // BOLUNMEMIS) kumeler bulunur, sonra HER kumenin kendi rakamlarina
        // (ulke kodu +90/90 varsa atilarak) bakilir - 10-11 hane ve 0 veya
        // 5 ile basliyorsa (TR telefon formati) telefon sayilir. Bu, bir
        // tarihi (ör. "15.09.2026", 8 hane) yanlislikla engellemez.
        if (preg_match_all('/\d[\d\s().-]{7,}\d/', $body, $clusters)) {
            foreach ($clusters[0] as $cluster) {
                $digits = preg_replace('/\D/', '', $cluster);
                if (str_starts_with($digits, '90') && strlen($digits) === 12) {
                    $digits = substr($digits, 2);
                }
                if (in_array(strlen($digits), [10, 11], true) && (str_starts_with($digits, '0') || str_starts_with($digits, '5'))) {
                    return true;
                }
            }
        }

        if (preg_match('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $body)) {
            return true;
        }

        $keywords = ['whatsapp', 'wa.me', 'instagram.com', 'telegram', 't.me/'];
        $normalized = mb_strtolower($body, 'UTF-8');
        foreach ($keywords as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('fix_locative_suffix')) {
    // 30 Eylul 2026: App\Http\Controllers\Public\OpsController::fixLocative()
    // (private metot) buraya tasindi - App\Services\ReviewBasedDescriptionGenerator
    // da AYNI duzeltmeye ihtiyac duyuyor, iki kopyanin birbirinden sapma
    // riski olmasin diye tek, paylasilan bir global fonksiyon.
    // Uretilen aciklamalardaki "Bursa'de faaliyet" gibi hatali bulunma eklerini duzeltir (Bursa'da, Gursu'da, Kayseri'de).
    function fix_locative_suffix(string $text): string
    {
        return preg_replace_callback("/([\p{L}]+)'de(?= faaliyet| bulunan)/u", function ($m) {
            $w = $m[1];
            $lower = mb_strtolower(strtr($w, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');
            $vowel = 'e';
            for ($i = mb_strlen($lower) - 1; $i >= 0; $i--) {
                $ch = mb_substr($lower, $i, 1);
                if (mb_strpos('aıoueiöü', $ch) !== false) {
                    $vowel = mb_strpos('aıou', $ch) !== false ? 'a' : 'e';
                    break;
                }
            }
            $hard = mb_strpos('fstkçşhp', mb_substr($lower, -1)) !== false ? 't' : 'd';

            return $w."'".$hard.$vowel;
        }, $text);
    }
}

if (! function_exists('is_primary_site')) {
    /**
     * 17 Ekim 2026: 3 site aynı kodla 3 ayrı klasörde çalışıyor; ortak dosya
     * klasörleri (kurum görselleri, belgeler) ana sitede (public_html) duruyor,
     * diğer ikisinde oraya symlink var. Ağır, tek seferlik işler (dosya
     * yedeği gibi) yalnızca ana sitede çalışmalı. Yerel geliştirme ve test
     * ortamı da ana site sayılır.
     */
    function is_primary_site(): bool
    {
        return ! in_array(basename(base_path()), ['public_html_bakimevibul', 'bakimeviara.com'], true);
    }
}

if (! function_exists('membership_live')) {
    /**
     * 18 Ekim 2026: kullanıcının talebi - İyilik Hareketi üyelik programı,
     * admin "Yayına al" diyene kadar ailelere ve kurumlara görünmez; bu
     * süre boyunca ücretsiz teklif, yeni rozetler ve panel paketleri de
     * devreye girmez. Tek açma/kapama noktası budur.
     */
    function membership_live(): bool
    {
        return (string) \App\Models\Setting::get('membership_live', '0') === '1';
    }
}

if (! function_exists('doctor_reviews_visible')) {
    /**
     * 28 Ekim 2026: kullanıcının talebi - sağlıkta reklam yasağı nedeniyle doktorların Google
     * yıldız puanı ve hasta yorumları sitede GÖSTERİLMEZ; yerine "Google'daki yorumları gör"
     * bağlantısı çıkar. Veriler silinmez; Admin > Doktorlar sayfasındaki düğmeyle tek tıkla
     * yeniden açılabilir. Varsayılan: gizli.
     */
    function doctor_reviews_visible(): bool
    {
        return (string) \App\Models\Setting::get('doctor_reviews_visible', '0') === '1';
    }
}

if (! function_exists('doctors_live')) {
    /**
     * 25 Ekim 2026: kullanıcının talebi - "Özel Doktorlar" bölümü yayında mı?
     * Açıkken anasayfada 4. bölüm kartı çıkar ve /uzmanlar herkese açılır
     * (Google'a da). Admin > Doktorlar sayfasından tek tıkla geri alınabilir.
     */
    function doctors_live(): bool
    {
        return (string) \App\Models\Setting::get('doctors_live', '0') === '1';
    }
}

if (! function_exists('membership_viewable')) {
    /**
     * Program sayfaları: yayındaysa herkes, değilse yalnızca admin (önizleme).
     */
    function membership_viewable(): bool
    {
        return membership_live() || (bool) session('admin_id');
    }
}

if (! function_exists('facility_offer_url')) {
    /**
     * 18 Ekim 2026: kuruma özel İyilik Hareketi teklif sayfasının tam adresi,
     * kurumun kendi markasının alan adıyla (bkz. facility_brand_login_url()).
     */
    function facility_offer_url(\App\Models\Facility $facility): string
    {
        // 25 Aralık 2026: kısa, okunur link (kurum adı + 4 haneli kod) - bkz. Facility::offerKisaYol().
        $yol = $facility->offerKisaYol();
        $brandSlug = facility_login_brand_slug($facility);
        $domain = config("brands.brands.{$brandSlug}.domains.0");

        if (app()->environment(['local', 'testing']) || ! $domain || ! str_ends_with($domain, '.com')) {
            return route('brand.membership.offer.short', ['brand' => $brandSlug, 'yol' => $yol]);
        }

        return 'https://'.$domain.'/teklif/'.$yol;
    }
}

if (! function_exists('membership_signed_preview_url')) {
    /**
     * 18 Ekim 2026: İyilik Hareketi sayfaları için 7 gün geçerli, giriş
     * gerektirmeyen imzalı önizleme linki (admin'in bulunduğu sitenin adresiyle).
     */
    function membership_signed_preview_url(string $routeName, array $params = []): string
    {
        if (app()->environment(['local', 'testing'])) {
            return \Illuminate\Support\Facades\URL::temporarySignedRoute('brand.'.$routeName, now()->addDays(7), $params + ['brand' => current_brand()['slug']]);
        }

        return \Illuminate\Support\Facades\URL::temporarySignedRoute($routeName, now()->addDays(7), $params);
    }
}

if (! function_exists('notify_admins_new_family')) {
    /**
     * 18 Ekim 2026: kullanıcının talebi - "bir aile üye olunca da admine
     * bildirim gelsin". Her sabahki otomatik kontrolün (CheckUserFlows)
     * açtığı deneme hesapları (qatest.daily.*@example.com) bildirilmez,
     * yoksa her gün 3 sahte "yeni aile" bildirimi giderdi.
     */
    function notify_admins_new_family(\App\Models\FamilyUser $family, string $via = 'form'): void
    {
        if (str_starts_with((string) $family->email, 'qatest.')) {
            return;
        }

        $brandName = config('brands.brands.'.$family->registered_brand.'.name', $family->registered_brand);
        $body = "{$family->name} ({$family->phone}) {$brandName} üzerinden ".($via === 'google' ? 'Google ile ' : '').'üye oldu.'
            .($family->signup_city_name ? " Konum: {$family->signup_city_name}." : '');

        // 10 Aralık 2026: yeni aile bir kuruma benziyorsa (aynı telefon/e-posta ya da kurum adı) admin ayrıca uyarılır;
        // bu uyarı bildirim ayarlarından bağımsız olarak her zaman e-postayla da gider.
        $kurum = aile_kaydi_kurum_eslesmesi($family->phone, $family->email);
        $kurumGibi = $kurum || aile_adi_kurum_gibi_mi($family->name);
        $baslik = $kurumGibi ? '⚠ Kurum aile olarak kayıt olmuş olabilir: '.$family->name : 'Yeni aile üyesi: '.$family->name;
        if ($kurumGibi) {
            $body .= $kurum
                ? " Bu telefon/e-posta sitedeki \"{$kurum->name}\" kurumuna kayıtlı. Kurum yetkilisiyse aile hesabı silinip kurum sahiplendirilmeli."
                : ' Ad bir kurum adına benziyor; kişi kayıt sırasında "aileyim" diye onayladı. Kontrol edin.';
        }

        \App\Models\Admin::all()->each(function ($admin) use ($family, $body, $baslik, $kurumGibi) {
            try {
                notify_user($admin, 'family_registered', $baslik, $body, ['family_user_id' => $family->id]);
                if ($kurumGibi && ! empty($admin->email) && ! notification_channel_enabled($admin, 'family_registered', 'email')) {
                    \Illuminate\Support\Facades\Mail::to($admin->email)->sendNow(
                        new \App\Mail\NotificationMail($baslik, $body, notification_action_url($admin, 'family_registered', ['family_user_id' => $family->id]))
                    );
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Yeni aile bildirimi gonderilemedi: '.$e->getMessage(), ['family_id' => $family->id]);
            }
        });
    }
}

if (! function_exists('aile_kaydi_kurum_eslesmesi')) {
    /**
     * 10 Aralık 2026: Elitokullar'da bir okul okul girişi yerine veli olarak kayıt oldu; burada da "Lokanta" adlı
     * aile hesabı Selin Huzurevi'nin telefonuyla açılmıştı. Aile kaydında girilen telefon ya da e-posta yayındaki
     * bir kurumunkiyle aynıysa o kurumu döndürür; kayıt aile hesabı açmak yerine kurumun sahiplenme sayfasına yönlenir.
     */
    function aile_kaydi_kurum_eslesmesi(?string $telefon, ?string $eposta): ?\App\Models\Facility
    {
        $eposta = mb_strtolower(trim((string) $eposta));
        if ($eposta !== '') {
            $kurum = \App\Models\Facility::where('is_published', true)->whereRaw('lower(email) = ?', [$eposta])->first();
            if ($kurum) {
                return $kurum;
            }
        }

        $tel = normalize_phone_digits($telefon);
        if (strlen($tel) !== 10) {
            return null;
        }
        // Telefonlar farklı biçimlerde yazılı ("0554 027 49 29", "(0224) 215 35 35"): son 7 hane gevşek aranır, sonra tam karşılaştırılır.
        $desen = '%'.implode('%', str_split(substr($tel, -7))).'%';

        return \App\Models\Facility::where('is_published', true)->where('phone', 'like', $desen)
            ->get(['id', 'name', 'slug', 'phone', 'is_claimed', 'city_id'])
            ->first(fn ($kurum) => normalize_phone_digits($kurum->phone) === $tel);
    }
}

if (! function_exists('aile_adi_kurum_gibi_mi')) {
    /** 10 Aralık 2026: aile kaydındaki ad bir kurum adına benziyorsa true (yalnızca uyarı içindir, kaydı engellemez). */
    function aile_adi_kurum_gibi_mi(?string $ad): bool
    {
        $ad = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], (string) $ad), 'UTF-8');

        return (bool) preg_match('/(?<!\p{L})(huzurev\p{L}*|bak[ıi]mev\p{L}*|yaşl[ıi] bak[ıi]m\p{L}*|yasli bakim\p{L}*|kre[sş](i|leri)?|anaokul\p{L}*|gündüz bakım\p{L}*|gunduz bakim\p{L}*|rehabilitasyon\p{L}*|özel eğitim|ozel egitim|fizik tedavi|fizyoterapi\p{L}*|klinik\p{L}*|merkez(i|leri)?|akademi(si)?|kolej(i)?|okul(u|lar|ları)?|evde bakım|hasta bakım\p{L}*|ltd|şti|sti)(?!\p{L})/u', $ad);
    }
}

if (! function_exists('notify_admins_owner_activity')) {
    /**
     * 18 Ekim 2026: kullanıcının talebi - sahipli (anlaşmalı olmayan) kurumdaki
     * her hareket (ücret talebi, mesaj, teklif, ziyaret, soru/cevap) eskiden
     * yalnızca kuruma gidiyordu, admin hiç haberdar olmuyordu. Artık adminlere
     * de "owner_activity" bildirimi gider (admin bildirim ayarlarından
     * kapatılabilir). Her sabahki otomatik kontrolün QATEST kurumları hariç.
     */
    function notify_admins_owner_activity(\App\Models\Facility $facility, string $title, string $body, array $data = []): void
    {
        if (! $facility->is_claimed || $facility->is_broker_managed || stripos((string) $facility->name, 'QATEST') === 0) {
            return;
        }

        $data = array_filter(['facility_id' => $facility->id] + $data);
        \App\Models\Admin::all()->each(function ($admin) use ($facility, $title, $body, $data) {
            try {
                notify_user($admin, 'owner_activity', "Sahipli kurum · {$facility->name}: {$title}", $body, $data);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Sahipli kurum hareket bildirimi gonderilemedi: '.$e->getMessage(), ['facility_id' => $facility->id]);
            }
        });
    }
}

if (! function_exists('membership_launch_notice')) {
    /**
     * 18 Ekim 2026: kullanıcının talebi - fiyatların düşük görünüp platformu
     * değersiz göstermemesi için lansman yazısı. Admin Paketler ekranından
     * değiştirilebilir; boş bırakılırsa hiçbir yerde gösterilmez.
     */
    function membership_launch_notice(): ?string
    {
        $text = \App\Models\Setting::get('membership_launch_notice', 'İlk yılımıza özel lansman fiyatları uygulanmaktadır.');

        return filled($text) && $text !== '__gizli__' ? $text : null;
    }
}

if (! function_exists('hidden_category_ids')) {
    /**
     * 19 Ekim 2026: kullanıcının talebi - admin bir kurum kategorisini
     * (ör. Bireysel Fizyoterapist) sitede tamamen gizleyip tekrar açabilsin.
     * Liste Setting'te tutulur: değişince 3 sitenin önbelleği zaten senkron
     * temizlenir (bkz. Setting::set). Kayıtlar silinmez, admin'de görünür.
     *
     * @return array<int, int>
     */
    function hidden_category_ids(): array
    {
        $raw = \App\Models\Setting::get('hidden_category_ids', '[]');
        $ids = json_decode((string) $raw, true);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }
}

if (! function_exists('platform_banka_bilgisi')) {
    /** 9 Aralık 2026: sitenin (marka) üyelik ödemesi banka hesabı - Paketler sayfası ve onay maili ortak kullanır. */
    function platform_banka_bilgisi(string $slug): array
    {
        return [
            'bank_name' => \App\Models\Setting::get("bank_name_{$slug}", config("platform.default_bank_info.{$slug}.bank_name")),
            'account_holder' => \App\Models\Setting::get("bank_account_holder_{$slug}", config("platform.default_bank_info.{$slug}.account_holder")),
            'iban' => \App\Models\Setting::get("bank_iban_{$slug}", config("platform.default_bank_info.{$slug}.iban")),
        ];
    }
}

if (! function_exists('tr_karsilastir')) {
    /**
     * 31 Aralık 2026 (kullanıcının talebi): Türkçe alfabe karşılaştırması (A B C Ç D ... I İ ... Ö ... Ş ... Ü ... Z).
     * Düz sıralama Türkçe harfleri yanlış yere koyuyordu (Şanlıurfa S'lerin arasına, Kilis Kırıkkale'nin önüne düşüyordu).
     */
    function tr_karsilastir($a, $b): int
    {
        static $collator = null;
        if ($collator === null) {
            $collator = class_exists(\Collator::class) ? new \Collator('tr_TR') : false;
        }
        if ($collator) {
            return $collator->compare((string) $a, (string) $b);
        }
        $harfler = 'aâbcçdefgğhıiîjklmnoöprsştuüûvyz';
        $anahtar = function (string $s) use ($harfler) {
            $s = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $s));
            $k = '';
            foreach (mb_str_split($s) as $h) {
                $p = mb_strpos($harfler, $h);
                $k .= $p === false ? $h : chr(65 + $p);
            }

            return $k;
        };

        return strcmp($anahtar((string) $a), $anahtar((string) $b));
    }
}
