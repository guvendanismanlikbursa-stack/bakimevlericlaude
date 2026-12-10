<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\ContentPage;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

// 5 Kasım 2026: rehber yazıları - konu sekmeleri, kapak, sayfalama, ileri tarihli yazının gizlenmesi.
class RehberYazilariTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function yazi(string $slug, array $ek = []): ContentPage
    {
        return ContentPage::create(array_merge([
            'brand' => 'bakimevibul', 'type' => 'guide', 'slug' => $slug, 'title' => 'Başlık '.$slug, 'summary' => 'Özet '.$slug,
            'body' => '<p>Metin '.$slug.'</p>', 'category' => 'evde-bakim',
        ], $ek));
    }

    public function test_liste_konu_sekmeleri_kapak_ve_ileri_tarihli_yazi(): void
    {
        $this->yazi('yasli-bakim-a', ['cover_path' => 'images/rehber/bakimevibul/yasli-bakim-a.jpg']);
        $this->yazi('yasli-bakim-b', ['category' => 'huzurevi-ve-bakimevi']);
        $this->yazi('yasli-bakim-c');
        $this->yazi('yasli-bakim-gelecek', ['published_at' => now()->addDays(10)]);
        $this->yazi('yasli-bakim-baska-site', ['brand' => 'bakimeviara', 'category' => 'ozel-egitim']);

        $this->get('/site/bakimevibul/bakim-rehberi')->assertOk()
            ->assertSee('Başlık yasli-bakim-a')->assertSee('Başlık yasli-bakim-b')
            ->assertSee('images/rehber/bakimevibul/yasli-bakim-a.jpg', false)
            ->assertSee('Evde Bakım')->assertDontSee('Başlık yasli-bakim-gelecek')->assertDontSee('Başlık yasli-bakim-baska-site');
        $this->get('/site/bakimevibul/bakim-rehberi?kategori=huzurevi-ve-bakimevi')->assertOk()
            ->assertSee('Başlık yasli-bakim-b')->assertDontSee('Başlık yasli-bakim-a');

        $this->get('/site/bakimevibul/sayfa/yasli-bakim-a')->assertOk()->assertSee('Aynı konudaki diğer yazılar', false)->assertSee('Başlık yasli-bakim-c')->assertDontSee('Başlık yasli-bakim-gelecek');
        $this->get('/site/bakimevibul/sayfa/yasli-bakim-gelecek')->assertNotFound();
    }

    public function test_sayfalama_12_yazi(): void
    {
        foreach (range(1, 14) as $i) {
            $this->yazi('yasli-bakim-s'.$i);
        }
        $this->get('/site/bakimevibul/bakim-rehberi')->assertOk()->assertSee('page=2', false);
        $this->get('/site/bakimevibul/bakim-rehberi?page=2')->assertOk()->assertSee('Sayfa 2', false);
    }

    // 10 Aralık 2026: Makaleler - menü bağlantısı, arama, sıralama, öne çıkan yazı, ana sayfa bölümü.
    public function test_makaleler_arama_siralama_menu_ve_ana_sayfa(): void
    {
        $this->yazi('yasli-bakim-zeytin', ['title' => 'Zeytinyağlı beslenme önerileri', 'cover_path' => 'images/rehber/bakimevibul/z.jpg', 'published_at' => now()->subDays(3)]);
        $this->yazi('yasli-bakim-alzheimer', ['title' => 'Alzheimer hastasıyla iletişim', 'body' => '<p>Sabırlı olun ve sakin konuşun.</p>', 'cover_path' => 'images/rehber/bakimevibul/a.jpg', 'published_at' => now()->subDay()]);
        $this->yazi('yasli-bakim-baska', ['brand' => 'bakimeviara', 'title' => 'Alzheimer başka site', 'category' => 'ozel-egitim']);

        $liste = $this->get('/site/bakimevibul/bakim-rehberi')->assertOk()
            ->assertSee('>Makaleler</a>', false)->assertSee('En yeni yazı')->assertSee('dk okuma')->assertSee('name="q"', false)
            ->assertSee('index,follow', false);
        $this->assertSame(1, substr_count($liste->getContent(), '>Alzheimer hastasıyla iletişim<'));

        // İçerikte geçen kelime de bulunur; başka sitenin yazısı çıkmaz; arama sayfası noindex.
        $this->get('/site/bakimevibul/bakim-rehberi?q=sakin')->assertOk()
            ->assertSee('Alzheimer hastasıyla iletişim')->assertDontSee('Zeytinyağlı')->assertSee('noindex,follow', false)->assertSee('1 yazı bulundu', false);
        $this->get('/site/bakimevibul/bakim-rehberi?q=alzheimer')->assertOk()->assertDontSee('Alzheimer başka site');
        $this->get('/site/bakimevibul/bakim-rehberi?q=yokboylebirsey')->assertOk()->assertSee('ile ilgili yazı bulunamadı', false);

        $az = $this->get('/site/bakimevibul/bakim-rehberi?sirala=az')->assertOk()->assertDontSee('En yeni yazı')->getContent();
        $this->assertLessThan(strpos($az, 'Zeytinyağlı'), strpos($az, 'Alzheimer hastasıyla'));

        $this->get('/site/bakimevibul')->assertOk()->assertSee('Tüm Makaleler →', false)->assertSee('Alzheimer hastasıyla iletişim');
    }

    // 10 Aralık 2026: yanlış sitedeki kopyası / kısa özet sayfası kaldırılan yazı doğru siteye 301.
    public function test_tasinan_kopya_dogru_siteye_gider_ozet_sayfa_listede_yok(): void
    {
        // Aynı adlı yazı 2 sitede: genel kural ilk bulduğunu seçerdi, harita doğru siteyi (bakimevleri) seçer.
        $this->yazi('cocuk-doktoruna-ne-zaman-basvurulmali', ['brand' => 'bakimeviara', 'category' => 'evde-gunluk-yasam']);
        $this->yazi('cocuk-doktoruna-ne-zaman-basvurulmali', ['brand' => 'bakimevleri', 'category' => 'beslenme-ve-gunluk-bakim']);
        $this->get('/site/bakimevibul/sayfa/cocuk-doktoruna-ne-zaman-basvurulmali')
            ->assertStatus(301)->assertRedirect('https://bakimevleri.com/sayfa/cocuk-doktoruna-ne-zaman-basvurulmali');

        // Kısa özet sayfası kaldırıldı: asıl tam yazıya gider; hedefte yazı yoksa yönlenmez (404).
        $this->get('/site/bakimeviara/sayfa/kres-secerken-sorulacak-sorular')->assertNotFound();
        $this->yazi('kres-secerken-sorulacak-sorular', ['brand' => 'bakimevleri', 'category' => 'kres-ve-anaokulu-secimi']);
        $this->get('/site/bakimeviara/sayfa/kres-secerken-sorulacak-sorular')
            ->assertStatus(301)->assertRedirect('https://bakimevleri.com/sayfa/kres-secerken-sorulacak-sorular');
    }

    public function test_yazi_sayfasi_paylasim_gorseli_ve_yol_bilgisi(): void
    {
        $this->yazi('yasli-bakim-k', ['cover_path' => 'images/rehber/bakimevibul/yasli-bakim-k.jpg']);

        $this->get('/site/bakimevibul/sayfa/yasli-bakim-k')->assertOk()
            ->assertSee('property="og:image" content="'.asset('images/rehber/bakimevibul/yasli-bakim-k.jpg').'"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('"name":"Bakım Rehberi"', false)
            ->assertSee('"name":"Evde Bakım"', false);
    }

    public function test_kurum_sayfasinda_ilgili_yazilar_dogru_siteye_baglanir(): void
    {
        $sehir = City::firstOrCreate(['slug' => 'istanbul'], ['name' => 'Istanbul']);
        $tur = FacilityCategory::create(['name' => 'Huzurevi', 'slug' => 'huzurevi', 'brand_scope' => 'yasli-bakim']);
        Facility::create(['name' => 'Deneme Huzurevi', 'slug' => 'deneme-huzurevi', 'city_id' => $sehir->id, 'facility_category_id' => $tur->id,
            'district' => 'Merkez', 'address' => 'Adres', 'phone' => '02120000000', 'description' => 'Aciklama', 'capacity' => 20,
            'services' => ['bakim'], 'is_published' => true, 'is_claimed' => false, 'balance' => 0]);
        $this->yazi('yasli-bakim-secim', ['category' => 'huzurevi-ve-bakimevi', 'cover_path' => 'images/rehber/bakimevibul/yasli-bakim-secim.jpg']);
        $this->yazi('yasli-bakim-kapaksiz', ['category' => 'haklar-ve-destekler']);
        $this->yazi('yasli-bakim-ileri', ['category' => 'aile-ve-bakim-veren', 'cover_path' => 'x.jpg', 'published_at' => now()->addDays(3)]);

        // Aynı sitede iç bağlantı; kapaksız ve ileri tarihli yazı gösterilmez.
        $this->get('/site/bakimevibul/kurumlar/deneme-huzurevi')->assertOk()
            ->assertSee('Karar Verirken Yardımcı Yazılar')->assertSee('Başlık yasli-bakim-secim')
            ->assertSee('/sayfa/yasli-bakim-secim', false)
            ->assertDontSee('Başlık yasli-bakim-kapaksiz')->assertDontSee('Başlık yasli-bakim-ileri');
        // Başka sitede açılan kurum sayfası, yazının bulunduğu siteye bağlanır.
        Cache::flush();
        $this->get('/site/bakimevleri/kurumlar/deneme-huzurevi')->assertOk()
            ->assertSee('https://bakimevibul.com/sayfa/yasli-bakim-secim', false);
    }
}
