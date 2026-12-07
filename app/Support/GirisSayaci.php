<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * 19 Kasım 2026: kullanıcının kararı - kendi çerezsiz giriş sayacımız.
 * Ziyaretçi siteye DIŞARIDAN girdiği anda (arama motoru, doğrudan adres, başka site) sayfadaki küçük betik
 * bir kez haber verir. Çerez/yerel kayıt kullanılmaz, kişi tanınmaz; yalnızca saat + site + kaynak sayısı tutulur.
 * Analytics çerez reddi ve 3 sn gecikmeli yükleme yüzünden bu girişlerin bir kısmını göremiyor.
 */
class GirisSayaci
{
    public const ARAMA_MOTORLARI = '/(^|\\.)(google|bing|yandex|duckduckgo|yahoo|ecosia|qwant|brave|search\\.yahoo|msn)\\./i';

    /**
     * 7 Aralık 2026: kullanıcının sorusu ("610 giriş ama 212 Google tıklaması") - sunucu kayıtlarında görüldü: "doğrudan"
     * girişlerin büyük kısmı (24 saatte ~1.500) Facebook/Meta'nın sayfa tarayıcısı. Normal Chrome kimliğiyle geliyor ve
     * JavaScript çalıştırıyor, bu yüzden kimlik filtresine takılmıyordu. Meta ve Bing'in resmi IP blokları da ayıklanır.
     * Siteye erişimleri engellenmez (paylaşım önizlemesi, arama dizini), yalnız ziyaretçi sayılmazlar.
     */
    public const TARAYICI_IP_BLOKLARI = [
        // Meta / Facebook (AS32934)
        '31.13.24.0/21', '31.13.64.0/18', '45.64.40.0/22', '66.220.144.0/20', '69.63.176.0/20', '69.171.224.0/19', '74.119.76.0/22',
        '102.132.96.0/20', '103.4.96.0/22', '129.134.0.0/16', '157.240.0.0/16', '163.70.128.0/17', '173.252.64.0/18', '179.60.192.0/22',
        '185.60.216.0/22', '185.89.216.0/22', '204.15.20.0/22', '2a03:2880::/32',
        // Microsoft / Bing tarayıcısı
        '157.55.0.0/16', '40.77.0.0/16', '207.46.0.0/16', '52.167.144.0/24', '13.66.139.0/24', '13.66.144.0/24', '199.30.24.0/23', '65.55.210.0/24',
        // 7 Aralık 2026 (kullanıcının "veriler doğru mu" denetimi): veri merkezi tarayıcıları - sahte "google.com" kaynağıyla geldiği için
        // "arama motoru" girişi sayılıyordu. Chiron (US-CHIRON, IP değiştirerek 10. sayfa listeleri, iletişim, kurum kaydı) ve AviationAI.
        '5.183.88.0/22', '195.64.115.0/24', '195.64.119.0/24', '195.64.120.0/22', '195.64.124.0/23', '48.44.0.0/14',
    ];

    public const BOT_KIMLIK = '/bot|crawl|spider|slurp|headless|python|curl|wget|scrapy|lighthouse|phantom|selenium|preview|facebookexternalhit|facebookcatalog|meta-externalagent|meta-externalfetcher|compatible;/i';

    /** Ziyaretçi değil (bot / sayfa tarayıcısı) mı. */
    public static function botMu(\Illuminate\Http\Request $request): bool
    {
        return (bool) preg_match(self::BOT_KIMLIK, (string) $request->userAgent())
            || \Symfony\Component\HttpFoundation\IpUtils::checkIp((string) $request->ip(), self::TARAYICI_IP_BLOKLARI);
    }

    public static function kaynak(?string $referansHost): string
    {
        $h = strtolower(trim((string) $referansHost));
        if ($h === '') {
            return 'dogrudan';
        }

        return preg_match(self::ARAMA_MOTORLARI, $h) ? 'arama' : 'diger';
    }

    public static function kaydet(string $site, string $kaynak): void
    {
        DB::table('giris_sayaci')->upsert(
            [['saat' => now()->format('YmdH'), 'site' => $site, 'kaynak' => $kaynak, 'adet' => 1]],
            ['saat', 'site', 'kaynak'],
            ['adet' => DB::raw('adet + 1')]
        );
    }

    /** @return array<string, array{toplam:int, arama:int, dogrudan:int, diger:int}> site => sayılar */
    public static function aralik(string $bas, string $son): array
    {
        $sonuc = [];
        foreach (DB::table('giris_sayaci')->whereBetween('saat', [$bas, $son])->get() as $r) {
            $sonuc[$r->site] ??= ['toplam' => 0, 'arama' => 0, 'dogrudan' => 0, 'diger' => 0];
            $sonuc[$r->site][$r->kaynak] = ($sonuc[$r->site][$r->kaynak] ?? 0) + $r->adet;
            $sonuc[$r->site]['toplam'] += $r->adet;
        }

        return $sonuc;
    }

    public static function ilkSaat(): ?string
    {
        return DB::table('giris_sayaci')->min('saat');
    }
}
