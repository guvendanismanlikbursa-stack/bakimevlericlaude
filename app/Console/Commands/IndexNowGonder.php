<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * 16 Aralık 2026 (SEO, kullanıcı talebi "yapay zekâlar bizi tavsiye etsin"): IndexNow bildirimi.
 * Bing (ve onun dizinini kullanan Copilot/ChatGPT araması), Yandex, Seznam gibi arama motorlarına yeni ya da
 * değişen sayfaları anında bildirir. Google IndexNow kullanmaz; Google için site haritası yeterli.
 *
 * Anahtar dosyası: public/{ANAHTAR}.txt (üç alan adı aynı public klasörünü paylaştığı için tek dosya yeter).
 *
 *   php artisan seo:indexnow            -> son 26 saatte değişen sayfalar (site haritasındaki gerçek lastmod)
 *   php artisan seo:indexnow --hepsi    -> site haritasındaki tüm adresler (ilk kurulumda bir kez)
 */
class IndexNowGonder extends Command
{
    public const ANAHTAR = '4134174c57b0ef2bed33142d409073cb';

    private const ALANLAR = ['bakimevleri.com', 'bakimevibul.com', 'bakimeviara.com'];

    protected $signature = 'seo:indexnow {--hepsi : Site haritasındaki tüm adresleri gönder} {--alan= : Yalnız bu alan adı}';

    protected $description = 'Yeni/değişen sayfaları IndexNow ile arama motorlarına bildirir';

    public function handle(): int
    {
        $alanlar = $this->option('alan') ? [$this->option('alan')] : self::ALANLAR;
        $hata = false;

        foreach ($alanlar as $alan) {
            $yanit = Http::timeout(60)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; IndexNowGonderici/1.0)'])
                ->get('https://'.$alan.'/sitemap.xml');
            if (! $yanit->ok()) {
                $this->error($alan.': site haritası alınamadı ('.$yanit->status().')');
                $hata = true;
                continue;
            }
            $xml = @simplexml_load_string($yanit->body());
            if (! $xml) {
                $this->error($alan.': site haritası okunamadı');
                $hata = true;
                continue;
            }

            $kayitlar = [];
            foreach ($xml->url as $u) {
                $kayitlar[] = ['loc' => (string) $u->loc, 'lastmod' => (string) ($u->lastmod ?? '')];
            }

            if ($this->option('hepsi')) {
                $adresler = array_column($kayitlar, 'loc');
            } else {
                // Haritanın oluşturulma anı birçok sabit sayfaya lastmod olarak yazılıyor; o değer "değişti" sayılmaz.
                $sayim = array_count_values(array_filter(array_column($kayitlar, 'lastmod')));
                arsort($sayim);
                $olusturma = array_key_first($sayim);
                $sinir = now()->subHours(26);
                $adresler = [];
                foreach ($kayitlar as $k) {
                    if ($k['lastmod'] && $k['lastmod'] !== $olusturma && strtotime($k['lastmod']) >= $sinir->getTimestamp()) {
                        $adresler[] = $k['loc'];
                    }
                }
            }

            $adresler = array_values(array_unique($adresler));
            if (! $adresler) {
                $this->line($alan.': gönderilecek adres yok');
                continue;
            }

            foreach (array_chunk($adresler, 10000) as $parca) {
                $sonuc = Http::timeout(60)->post('https://api.indexnow.org/indexnow', [
                    'host' => $alan,
                    'key' => self::ANAHTAR,
                    'keyLocation' => 'https://'.$alan.'/'.self::ANAHTAR.'.txt',
                    'urlList' => $parca,
                ]);
                $this->line($alan.': '.count($parca).' adres gönderildi, yanıt '.$sonuc->status());
                if (! in_array($sonuc->status(), [200, 202], true)) {
                    $this->error(mb_substr($sonuc->body(), 0, 300));
                    $hata = true;
                }
            }
        }

        return $hata ? self::FAILURE : self::SUCCESS;
    }
}
