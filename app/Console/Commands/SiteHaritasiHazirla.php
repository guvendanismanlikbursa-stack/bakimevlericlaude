<?php

namespace App\Console\Commands;

use App\Http\Controllers\Public\SitemapController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * 22 Aralık 2026: 3 markanın site haritasını önceden hazırlar (bkz. SitemapController::onbellegeHazirla).
 * Marka, isteğin alan adından belirlendiği için her marka kendi alan adıyla gelmiş bir istek gibi üretilir.
 */
class SiteHaritasiHazirla extends Command
{
    protected $signature = 'seo:harita-hazirla';

    protected $description = 'Markaların site haritasını önbelleğe hazırlar';

    public function handle(): int
    {
        foreach ((array) config('brands.brands', []) as $marka) {
            $alan = $marka['domains'][0] ?? null;
            if (! $alan) {
                continue;
            }
            app()->instance('request', Request::create('https://'.$alan.'/sitemap.xml'));
            app()->forgetInstance('currentBrand');
            $sayi = app(SitemapController::class)->onbellegeHazirla(current_brand());
            $this->line($alan.': '.$sayi.' adres hazırlandı');
        }

        return self::SUCCESS;
    }
}
