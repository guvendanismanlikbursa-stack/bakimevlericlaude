<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// 22 Aralık 2026: Bing Webmaster uyarıları - "IndexNow is in batch mode", sahte lastmod, ?widget=1 dizinde.
class BingIndexNowDuzeltmeTest extends TestCase
{
    use RefreshDatabase;

    private function harita(string $kok, array $adresler): string
    {
        $xml = '<urlset>';
        foreach ($adresler as $loc => $lastmod) {
            $xml .= '<url><loc>'.$kok.$loc.'</loc>'.($lastmod ? '<lastmod>'.$lastmod.'</lastmod>' : '').'</url>';
        }

        return $xml.'</urlset>';
    }

    public function test_indexnow_ayni_degisikligi_iki_kez_gondermez(): void
    {
        $kok = 'https://bakimevleri.com';
        $yakin = now()->subHour()->toAtomString();
        Http::fake([
            $kok.'/sitemap.xml' => Http::sequence()
                ->push($this->harita($kok, ['/' => null, '/kurumlar/a' => $yakin, '/kurumlar/eski' => now()->subDays(3)->toAtomString()]))
                ->push($this->harita($kok, ['/' => null, '/kurumlar/a' => $yakin, '/kurumlar/b' => now()->toAtomString()])),
            'api.indexnow.org/*' => Http::response('', 202),
        ]);

        $this->artisan('seo:indexnow', ['--alan' => 'bakimevleri.com'])->assertSuccessful();
        $this->artisan('seo:indexnow', ['--alan' => 'bakimevleri.com'])->assertSuccessful();

        $gonderimler = collect(Http::recorded())->filter(fn ($k) => str_contains($k[0]->url(), 'api.indexnow.org'))->map(fn ($k) => $k[0]['urlList'])->values();
        $this->assertSame([[$kok.'/kurumlar/a'], [$kok.'/kurumlar/b']], $gonderimler->all());
        $this->assertCount(2, Cache::get('indexnow:gonderilen:bakimevleri.com'));
    }

    public function test_harita_sabit_sayfaya_sahte_tarih_yazmaz(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<loc>[^<]*/sss</loc>\s*<changefreq>#', $xml);
    }

    public function test_pusula_panel_parcasi_dizine_alinmaz_ve_onbellege_girmez(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->get('/bakim-danismani?widget=1')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/bakim-danismani?widget=1')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/bakim-danismani')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_harita_hazirla_her_markanin_kendi_haritasini_onbellege_yazar(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->artisan('seo:harita-hazirla')->assertSuccessful();
        foreach ((array) config('brands.brands') as $marka) {
            $xml = Cache::get('sitemap:'.$marka['slug']);
            $this->assertIsString($xml);
            $this->assertStringContainsString('://'.$marka['domains'][0].'</loc>', $xml);
        }
    }
}
