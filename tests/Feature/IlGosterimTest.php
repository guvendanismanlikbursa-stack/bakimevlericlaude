<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Expert;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Services\GoogleVeriServisi;
use App\Support\IlGosterim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

// 22 Aralık 2026: Google'da il il gösterim - sayfa adreslerinin ile bağlanması, günlük kayıt, 24 saat / 7 gün / 1 ay / 6 ay.
class IlGosterimTest extends TestCase
{
    use RefreshDatabase;

    private City $bursa;

    private City $ankara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bursa = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $this->ankara = City::firstOrCreate(['slug' => 'ankara'], ['name' => 'Ankara']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'yasli-bakim-evi'], ['name' => 'Yasli Bakim Evi', 'brand_scope' => 'yasli-bakim']);
        Facility::create(['name' => 'Bursa Huzur Evi', 'slug' => 'bursa-huzur-evi', 'city_id' => $this->bursa->id, 'facility_category_id' => $kat->id, 'is_published' => true]);
        Expert::create(['name' => 'Dr Ankara', 'slug' => 'dr-ankara-x1', 'branch' => 'dis-hekimligi', 'branch_label' => 'Diş Hekimi', 'city_id' => $this->ankara->id]);
    }

    /** Google'a gitmeyen sahte servis: verilen satırları döndürür. */
    private function sahteGoogle(array $gunluk, array $saatlik = []): void
    {
        $this->app->instance(GoogleVeriServisi::class, new class($gunluk, $saatlik) extends GoogleVeriServisi
        {
            public function __construct(private array $gunluk, private array $saatlik) {}

            public function aramaKonsoluSayfalar(string $site, string $bas, string $son, bool $saatlik = false, int $enCokSatir = 200000): array
            {
                return $saatlik ? ($this->saatlik[$site] ?? []) : ($this->gunluk[$site][$bas] ?? []);
            }
        });
    }

    private function satir(string $adres, int $gos, int $tik, ?string $saat = null): array
    {
        return ['keys' => $saat ? [$saat, $adres] : [$adres], 'impressions' => $gos, 'clicks' => $tik];
    }

    public function test_adresler_dogru_ile_baglanir(): void
    {
        $e = app(IlGosterim::class)->eslestir([
            '/kurumlar/bursa-huzur-evi', '/doktor/dr-ankara-x1', '/rehber/yasli-bakim/bursa/nilufer',
            '/fiyat-rehberi/cocuk/ankara/kategori/kres/cankaya', '/uzmanlar/bursa/dis-hekimligi', '/', '/blog/yazi', '/kurumlar/olmayan',
        ]);
        $this->assertSame($this->bursa->id, $e['/kurumlar/bursa-huzur-evi']);
        $this->assertSame($this->ankara->id, $e['/doktor/dr-ankara-x1']);
        $this->assertSame($this->bursa->id, $e['/rehber/yasli-bakim/bursa/nilufer']);
        $this->assertSame($this->ankara->id, $e['/fiyat-rehberi/cocuk/ankara/kategori/kres/cankaya']);
        $this->assertSame($this->bursa->id, $e['/uzmanlar/bursa/dis-hekimligi']);
        $this->assertSame(0, $e['/']);
        $this->assertSame(0, $e['/blog/yazi']);
        $this->assertSame(0, $e['/kurumlar/olmayan']);
    }

    public function test_gunler_kaydedilir_ve_donemler_toplanir(): void
    {
        $dun = now()->subDay()->toDateString();
        $onGunOnce = now()->subDays(10)->toDateString();
        $this->sahteGoogle([
            'bakimevleri.com' => [
                $dun => [$this->satir('https://bakimevleri.com/kurumlar/bursa-huzur-evi?x=1', 100, 5), $this->satir('https://bakimevleri.com/', 40, 2)],
                $onGunOnce => [$this->satir('https://bakimevleri.com/rehber/yasli-bakim/bursa', 50, 1)],
            ],
            'bakimevibul.com' => [$dun => [$this->satir('https://bakimevibul.com/doktor/dr-ankara-x1', 30, 3)]],
        ], [
            'bakimevleri.com' => [
                $this->satir('https://bakimevleri.com/kurumlar/bursa-huzur-evi', 7, 1, now()->subHours(3)->startOfHour()->toIso8601String()),
                $this->satir('https://bakimevleri.com/kurumlar/bursa-huzur-evi', 9, 0, now()->subHours(40)->startOfHour()->toIso8601String()),
            ],
        ]);

        $il = app(IlGosterim::class);
        $sonuc = $il->eksikleriCek(12, 60);
        $this->assertSame([], $sonuc['hata']);
        $this->assertSame(0, $sonuc['kalan']);
        $il->son24Cek();

        $t = $il->tablo('hepsi');
        $bursa = collect($t['satirlar'])->firstWhere('id', $this->bursa->id);
        $this->assertSame(100, $bursa[7]['gos']);
        $this->assertSame(150, $bursa[30]['gos']);
        $this->assertSame(150, $bursa[180]['gos']);
        $this->assertSame(6, $bursa[30]['tik']);
        $this->assertSame(7, $bursa['son24']['gos'], '24 saat penceresi dışındaki saat sayılmaz');
        $this->assertSame(30, collect($t['satirlar'])->firstWhere('id', $this->ankara->id)[7]['gos']);
        $this->assertSame(40, $t['il_disi'][7]['gos']);
        $this->assertSame(170, $t['toplam'][7]['gos']);

        // Site seçimi ve il süzgeci
        $this->assertSame([], collect($il->tablo('bakimevibul.com')['satirlar'])->where('id', $this->bursa->id)->all());
        $this->assertSame([$this->ankara->id], array_column($il->tablo('hepsi', $this->ankara->id)['satirlar'], 'id'));

        // İkinci çalışmada eski günler tekrar çekilmez, son 3 gün yenilenir.
        $this->assertSame(3 * count(GoogleVeriServisi::SITELER), $il->eksikleriCek(12, 60)['cekilen']);
    }

    public function test_bolum_ekranda_gorunur(): void
    {
        Cache::forget(IlGosterim::SON24_ANAHTAR);
        $this->sahteGoogle(['bakimevleri.com' => [now()->subDay()->toDateString() => [$this->satir('https://bakimevleri.com/kurumlar/bursa-huzur-evi', 1234, 56)]]]);
        app(IlGosterim::class)->eksikleriCek(3, 60);
        $html = view('admin.site-stats._il_gosterim', [
            'ilGosterim' => app(IlGosterim::class)->tablo('hepsi'), 'gaGun' => 30, 'gaSite' => 'hepsi', 'gaIl' => null, 'gaBolum' => null,
            'gaIller' => City::orderBy('name')->get(['id', 'name']),
        ])->render();
        $this->assertStringContainsString("Google'da İl İl Gösterim", $html);
        $this->assertStringContainsString('Bursa', $html);
        $this->assertStringContainsString('1.234', $html);
        $this->assertStringContainsString('56 tık', $html);
        $this->assertStringContainsString('Son 6 ay', $html);
        $this->assertStringContainsString('6 aylık veri hâlâ Google', $html);
    }
}
