<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 15 Kasım 2026: Google Analytics (GA4) ve Search Console verilerini admin paneline çeker.
 * Kullanıcının kararı: panelde ziyaret rakamları bundan sonra Analytics'e göre gösterilir.
 * Kimlik: hizmet hesabı (seo-590@bakimplatform...), Analytics mülkünde Görüntüleyici, Search Console'da tam kullanıcı.
 * Sonuçlar gün sonuna kadar önbellekte tutulur (sunucuya ve Google kotasına yük binmesin).
 */
class GoogleVeriServisi
{
    public const SITELER = ['bakimevleri.com', 'bakimevibul.com', 'bakimeviara.com'];

    public function hazirMi(): bool
    {
        return filled(config('services.google_analytics.property_id')) && is_file($this->kimlikYolu());
    }

    private function kimlikYolu(): string
    {
        return config('services.google_analytics.credentials') ?: storage_path('app/private/google/service_account.json');
    }

    private function http()
    {
        $ca = config('services.google_analytics.ca_bundle');

        // 2 Aralık 2026: 30 Kasım'da Google 30 sn cevap vermedi, "son 24 saat" görevi bir kez düştü (hata maili).
        // Yalnız bağlantı/zaman aşımı hatasında 2 kez daha denenir; Google'ın hata cevapları eskisi gibi döner (throw: false).
        // 18 Aralık 2026 (kullanıcının onayı): Search Console 11 ve 18 Aralık'ta birer kez "500 Internal error" verdi, bir
        // sonraki saatte düzeldi ama "Ciddi" hata kaydı açtı. Google'ın geçici sunucu hatalarında (500/502/503/504) da
        // yeniden denenir; denemelerin hepsi başarısız olursa hata eskisi gibi kaydedilir.
        return Http::timeout(30)->withOptions(['verify' => $ca ?: true])
            ->retry(3, 3000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException
                || ($e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [500, 502, 503, 504], true)), throw: false);
    }

    private function token(string $kapsam): string
    {
        return Cache::remember('google_token_'.md5($kapsam), 3000, function () use ($kapsam) {
            $sa = json_decode((string) file_get_contents($this->kimlikYolu()), true);
            $b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $simdi = time();
            $jwt = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $sa['client_email'], 'scope' => $kapsam, 'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $simdi, 'exp' => $simdi + 3600,
            ]));
            openssl_sign($jwt, $imza, $sa['private_key'], 'sha256');
            $yanit = $this->http()->asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt.'.'.$b64($imza),
            ]);
            if (! $yanit->ok()) {
                throw new \RuntimeException('Google giriş hatası: '.$yanit->status().' '.mb_substr($yanit->body(), 0, 200));
            }

            return $yanit->json('access_token');
        });
    }

    /** GA4 runReport; satırları [boyutlar..., metrikler...] dizisi olarak döner. */
    public function rapor(array $istek): array
    {
        $yanit = $this->http()->withToken($this->token('https://www.googleapis.com/auth/analytics.readonly'))
            ->post('https://analyticsdata.googleapis.com/v1beta/properties/'.config('services.google_analytics.property_id').':runReport', $istek);
        if (! $yanit->ok()) {
            throw new \RuntimeException('Analytics hatası: '.$yanit->status().' '.mb_substr($yanit->body(), 0, 200));
        }
        $satirlar = [];
        foreach ($yanit->json('rows') ?? [] as $r) {
            $satirlar[] = array_merge(
                array_map(fn ($d) => $d['value'], $r['dimensionValues'] ?? []),
                array_map(fn ($m) => (float) $m['value'], $r['metricValues'] ?? [])
            );
        }

        return $satirlar;
    }

    /**
     * 7 Aralık 2026: kullanıcının talebi - sitede o anda kaç kişi var. GA4 gerçek zamanlı raporu (Analytics'teki
     * "Gerçek zamanlı" ekranıyla aynı kaynak): son 30 dakika ve son 5 dakika, site (veri akışı) bazında.
     * Hong Kong/Çin bot trafiği sayılmaz. 45 saniye önbellek (sayfa her dakika yeniler, Google kotası korunur).
     *
     * @return array{saat:string, siteler: array<string, array{dk30:int, dk5:int}>}
     */
    public function anlik(): array
    {
        return Cache::remember('google_anlik', 45, function () {
            $siteler = array_fill_keys(self::SITELER, ['dk30' => 0, 'dk5' => 0]);
            foreach (['dk30' => null, 'dk5' => [['startMinutesAgo' => 4, 'endMinutesAgo' => 0]]] as $alan => $aralik) {
                $istek = ['dimensions' => [['name' => 'streamName']], 'metrics' => [['name' => 'activeUsers']], 'limit' => 20,
                    'dimensionFilter' => ['notExpression' => ['filter' => ['fieldName' => 'country',
                        'inListFilter' => ['values' => \App\Support\AnalitikPanelVerisi::HARIC_ULKELER]]]]];
                if ($aralik) {
                    $istek['minuteRanges'] = $aralik;
                }
                $yanit = $this->http()->withToken($this->token('https://www.googleapis.com/auth/analytics.readonly'))
                    ->post('https://analyticsdata.googleapis.com/v1beta/properties/'.config('services.google_analytics.property_id').':runRealtimeReport', $istek);
                if (! $yanit->ok()) {
                    throw new \RuntimeException('Analytics gerçek zamanlı hatası: '.$yanit->status().' '.mb_substr($yanit->body(), 0, 200));
                }
                foreach ($yanit->json('rows') ?? [] as $r) {
                    $site = \App\Support\AnalitikPanelVerisi::host((string) ($r['dimensionValues'][0]['value'] ?? ''));
                    if ($site && isset($siteler[$site])) {
                        $siteler[$site][$alan] += (int) ($r['metricValues'][0]['value'] ?? 0);
                    }
                }
            }

            return ['saat' => now()->format('H:i:s'), 'siteler' => $siteler];
        });
    }

    /** Search Console arama verisi (site: bakimevleri.com gibi). */
    public function aramaKonsolu(string $site, string $bas, string $son, array $boyutlar = [], int $limit = 25): array
    {
        $yanit = $this->http()->withToken($this->token('https://www.googleapis.com/auth/webmasters.readonly'))
            ->post('https://www.googleapis.com/webmasters/v3/sites/'.urlencode('sc-domain:'.$site).'/searchAnalytics/query', array_filter([
                'startDate' => $bas, 'endDate' => $son, 'dimensions' => $boyutlar, 'rowLimit' => $boyutlar ? $limit : null,
            ]));
        if (! $yanit->ok()) {
            throw new \RuntimeException('Search Console hatası: '.$yanit->status().' '.mb_substr($yanit->body(), 0, 200));
        }

        return $yanit->json('rows') ?? [];
    }

    /**
     * 18 Kasım 2026: Search Console saatlik tıklama/gösterim (Google son 10 günü saatlik verir).
     * Saatler Pasifik saatiyle gelir ("2026-11-17T05:00:00-08:00"); Türkiye saatine (YmdH) çevrilir.
     * 'eksik': Google'ın hâlâ saydığı ilk saat (bu saat ve sonrası artabilir), Türkiye saatiyle YmdH.
     */
    public function aramaKonsoluSaatlik(string $site, string $bas, string $son): array
    {
        $yanit = $this->http()->withToken($this->token('https://www.googleapis.com/auth/webmasters.readonly'))
            ->post('https://www.googleapis.com/webmasters/v3/sites/'.urlencode('sc-domain:'.$site).'/searchAnalytics/query', [
                'startDate' => $bas, 'endDate' => $son, 'dimensions' => ['hour'], 'dataState' => 'hourly_all', 'rowLimit' => 1000,
            ]);
        if (! $yanit->ok()) {
            throw new \RuntimeException('Search Console hatası: '.$yanit->status().' '.mb_substr($yanit->body(), 0, 200));
        }
        $trSaat = fn (string $iso) => \Illuminate\Support\Carbon::parse($iso)->setTimezone(config('app.timezone'))->format('YmdH');
        $saatler = [];
        foreach ($yanit->json('rows') ?? [] as $r) {
            $k = $trSaat($r['keys'][0]);
            $saatler[$k] = ['tik' => (int) $r['clicks'], 'gos' => (int) $r['impressions'], 'sira' => (float) ($r['position'] ?? 0)];
        }
        $eksik = $yanit->json('metadata.firstIncompleteHour');

        return ['saatler' => $saatler, 'eksik' => $eksik ? $trSaat($eksik) : null];
    }

    /**
     * 22 Aralık 2026: il il gösterim için sayfa kırılımlı Search Console verisi. Google tek seferde en çok 25.000 satır
     * verdiği için sayfalanarak (startRow) hepsi çekilir. $saatlik: ['hour', 'page'] ile son günlerin saatlik verisi.
     *
     * @return array<int, array{keys: array<int, string>, clicks: int|float, impressions: int|float}>
     */
    public function aramaKonsoluSayfalar(string $site, string $bas, string $son, bool $saatlik = false, int $enCokSatir = 200000): array
    {
        $tum = [];
        for ($bas_satir = 0; $bas_satir < $enCokSatir; $bas_satir += 25000) {
            $yanit = $this->http()->withToken($this->token('https://www.googleapis.com/auth/webmasters.readonly'))
                ->post('https://www.googleapis.com/webmasters/v3/sites/'.urlencode('sc-domain:'.$site).'/searchAnalytics/query', [
                    'startDate' => $bas, 'endDate' => $son, 'dimensions' => $saatlik ? ['hour', 'page'] : ['page'],
                    'dataState' => $saatlik ? 'hourly_all' : 'all', 'rowLimit' => 25000, 'startRow' => $bas_satir,
                ]);
            if (! $yanit->ok()) {
                throw new \RuntimeException('Search Console hatası: '.$yanit->status().' '.mb_substr($yanit->body(), 0, 200));
            }
            $satirlar = $yanit->json('rows') ?? [];
            array_push($tum, ...$satirlar);
            if (count($satirlar) < 25000) {
                break;
            }
        }

        return $tum;
    }

    /** Aynı gün içinde tekrar Google'a gitmez; ?yenile ile temizlenir. */
    public function onbellekli(string $anahtar, \Closure $fn, bool $yenile = false)
    {
        $anahtar = 'google_veri_'.now()->toDateString().'_'.md5($anahtar);
        if ($yenile) {
            Cache::forget($anahtar);
        }

        return Cache::remember($anahtar, now()->endOfDay(), $fn);
    }

    /** Site filtresi (hostName); 'hepsi' ise filtre yok. */
    public static function siteFiltresi(string $site): ?array
    {
        if (! in_array($site, self::SITELER, true)) {
            return null;
        }

        return ['filter' => ['fieldName' => 'hostName', 'inListFilter' => ['values' => [$site, 'www.'.$site]]]];
    }
}
