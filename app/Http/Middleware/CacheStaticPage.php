<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

// mode=stale: sayfa HER ZAMAN canli uretilir (filtre/sayac bozulmaz), sadece son iyi kopya saklanir ve 5xx'te gosterilir.
// Sabit/herkese acik sayfalar (rehber, SSS, footer sayfalari...) icin misafir ziyaretcilere
// HTML onbellegi: 1 saat taze + "son bilinen iyi" kopya. Veritabani/sunucu hatasi (5xx) olursa
// son iyi kopya gosterilir. CSRF jetonu her gosterimde ziyaretcinin kendi jetonuyla degistirilir.
class CacheStaticPage
{
    private const FRESH_MINUTES = 60;
    private const TOKEN_PLACEHOLDER = '__CSRF_TOKEN__';

    public function handle(Request $request, Closure $next, string $mode = 'full'): Response
    {
        // 10 Aralık 2026: makale araması gibi serbest metinli istekler önbelleğe yazılmaz (sınırsız anahtar birikmesin).
        if (! $request->isMethod('GET') || $this->hasPersonalState($request) || $request->filled('q')) {
            return $next($request);
        }

        // 18 Ekim 2026: İyilik Hareketi "Yayına Al/Kaldır" ana sayfa bandını,
        // menü ve alt bilgi bağlantısını değiştiriyor; önbellek bir saat eski
        // halini gösteriyordu. Yayın durumu anahtara dahil - değişince 3 sitede
        // de (Setting senkronu sayesinde) eski önbellek kendiliğinden devre dışı kalır.
        // 19 Ekim 2026: gizli kategori listesi de anahtara dahil - admin bir
        // kategoriyi gizleyip açınca önbellekteki eski sayfalar kullanılmaz.
        // 2 Aralık 2026: kart/detay/alt bilgi yeniden düzeni canlıya alındıktan sonra eski HTML'in 60 dk gösterilmemesi için
        // sürüm v2 (eski önbellek kullanılmaz; diğer önbellekler - Google verisi, site haritası - etkilenmez). Şablonda
        // herkese görünen büyük bir değişiklikten sonra sürümü artırmak, tüm sayfa önbelleğini anında yeniler.
        // 10 Aralık 2026: v3 - üst menüye "Makaleler" eklendi; v4 - siteler arası kopya yazılar kaldırıldı (liste sayıları); v5 - çocuk bölümüne 15 yeni yazı + fiyat sayfalarında yaş grupları düzeltmesi.
        // 29 Aralık 2026: v7 - kuruma görünen "Sahiplen" ifadeleri "Üye Ol" oldu (alt bilgi, SSS), eski sayfalar kullanılmasın.
        $key = self::anahtar($request->getHost(), $request->getRequestUri(), $request->ajax());
        $staleOnly = $mode === 'stale';

        $fresh = $staleOnly ? null : Cache::get($key);
        if (is_string($fresh)) {
            return $this->htmlResponse($fresh);
        }

        $response = $next($request);

        // 22 Aralık 2026: önbellekten yalnız HTML döner, başlıklar dönmez; X-Robots-Tag taşıyan yanıt (ör. Pusula
        // paneli parçası ?widget=1) önbelleğe yazılmaz ki "dizine alma" bilgisi kaybolmasın.
        if ($response->getStatusCode() === 200 && $this->isPlainHtml($response) && $this->hasCsrfToken($request)
            && ! $response->headers->has('X-Robots-Tag')) {
            $html = str_replace(csrf_token(), self::TOKEN_PLACEHOLDER, (string) $response->getContent());
            if (! $staleOnly) {
                Cache::put($key, $html, now()->addMinutes(self::FRESH_MINUTES));
            }
            Cache::put($key.':stale', $html, $staleOnly ? now()->addDays(7) : now()->addDays(30));
        } elseif ($response->getStatusCode() >= 500) {
            $stale = Cache::get($key.':stale');
            if (is_string($stale)) {
                return $this->htmlResponse($stale);
            }
        }

        return $response;
    }

    /** Önbellek anahtarı (handle() ile aynı formül). */
    public static function anahtar(string $host, string $uri, bool $ajax = false): string
    {
        // 30 Aralık 2026: v8 - ferdi kaza sigortası kutusu/rozetleri kaldırıldı, çocuk bölümüne Okul Yaşı kartı geldi.
        return 'static-page:v8:'.(membership_live() ? 'm1:' : 'm0:').(doctors_live() ? 'd1:' : '').substr(md5(implode(',', hidden_category_ids())), 0, 6).':'.md5($host.'|'.$uri.'|'.($ajax ? 'ajax' : ''));
    }

    /**
     * 7 Aralık 2026: kullanıcının bildirimi - "Ana Görsel Yap" yapılan görsel ana sayfa kartında görünmüyordu: ana sayfa 60 dk
     * sayfa önbelleğinde + 10 dk bölüm verisi önbelleğinde kalıyordu. Görsel değişince 3 sitenin ana sayfaları (tüm bölüm
     * sekmeleri) ve bölüm verisi hemen yenilenir. Bayat yedek (":stale", yalnız 500 hatasında kullanılır) bırakılır.
     */
    public static function anaSayfalariYenile(): void
    {
        try {
            $bolumSluglari = array_map(fn ($b) => $b['slug'] ?? '', (array) config('brands.service_sections', []));
            foreach ((array) config('brands.brands', []) as $marka) {
                foreach (array_unique(array_merge([''], $bolumSluglari)) as $bolum) {
                    foreach (array_slice((array) ($marka['domains'] ?? []), 0, 2) as $host) {
                        Cache::forget(self::anahtar($host, $bolum === '' ? '/' : '/?bolum='.$bolum));
                    }
                    if ($bolum !== '') {
                        Cache::forget('home:sections:v3:'.md5(implode('|', [$marka['slug'] ?? '', $bolum, '1'])));
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * 9 Aralık 2026 (kullanıcının talebi - "eksikleri tamamla"): kurum bilgisi / görseli / boş yer durumu değişince kurumun
     * kartının göründüğü önbellekli sayfalar hemen yenilenir: ana sayfalar + kurumun il/ilçe/tür rehber sayfaları +
     * "son güncellenen / doğrulanmış / yeni eklenen kurumlar" listeleri (3 sitenin alan adlarında). Kurum detay sayfası
     * zaten önbelleksizdir.
     */
    public static function kurumKartlariniYenile(?\App\Models\Facility $f): void
    {
        self::anaSayfalariYenile();
        if (! $f) {
            return;
        }
        try {
            $f->loadMissing('city', 'category');
            $bolum = $f->category ? (service_section_for_scope($f->category->brand_scope)['slug'] ?? null) : null;
            $yollar = ['/son-guncellenen-kurumlar', '/dogrulanmis-kurumlar', '/yeni-eklenen-kurumlar'];
            if ($bolum && $f->city) {
                $il = $f->city->slug;
                $ilce = $f->district ? \Illuminate\Support\Str::slug($f->district) : null;
                $tur = $f->category->slug;
                $yollar[] = "/rehber/{$bolum}/{$il}";
                $yollar[] = "/rehber/{$bolum}/{$il}/kategori/{$tur}";
                if ($ilce) {
                    $yollar[] = "/rehber/{$bolum}/{$il}/{$ilce}";
                    $yollar[] = "/rehber/{$bolum}/{$il}/kategori/{$tur}/{$ilce}";
                }
            }
            foreach ((array) config('brands.brands', []) as $marka) {
                foreach (array_slice((array) ($marka['domains'] ?? []), 0, 2) as $host) {
                    foreach ($yollar as $yol) {
                        Cache::forget(self::anahtar($host, $yol));
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function hasPersonalState(Request $request): bool
    {
        if ($request->query('debug') !== null || ! $request->hasSession()) {
            return true;
        }
        $s = $request->session();
        foreach (['family_user_id', 'facility_user_id', 'admin_id', 'impersonator_admin_id', 'errors', '_old_input'] as $k) {
            if ($s->has($k)) {
                return true;
            }
        }
        foreach ((array) $s->get('_flash.old', []) as $_) {
            return true;
        }

        return false;
    }

    private function isPlainHtml(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $response->headers->has('Location');
    }

    private function hasCsrfToken(Request $request): bool
    {
        return (string) csrf_token() !== '';
    }

    private function htmlResponse(string $html): Response
    {
        return response(str_replace(self::TOKEN_PLACEHOLDER, csrf_token(), $html), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
