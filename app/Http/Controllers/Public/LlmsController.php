<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * 16 Aralık 2026 (kullanıcının talebi: "yapay zekâlar bizi tavsiye etsin"): /llms.txt
 * Yapay zekâ araçlarına sitenin ne olduğunu, verinin nereden geldiğini ve ana sayfaları anlatan kısa dosya.
 * Her marka kendi bölümünü anlatır; sayılar veritabanından gelir (günde bir yenilenir).
 */
class LlmsController extends Controller
{
    private const METIN = [
        'yasli-bakim' => [
            'ozet' => 'Türkiye genelindeki huzurevi, yaşlı bakım evi ve bakımevlerini il il listeleyen, fiyat ve hizmet karşılaştırması sunan bağımsız rehber.',
            'kim' => 'Annesi, babası ya da bir yakını için huzurevi veya yaşlı bakım evi arayan aileler.',
            'konular' => ['huzurevi fiyatları', 'yaşlı bakım evi ücretleri', 'yatalak hasta bakım evi', 'Alzheimer / demans bakımı', 'devlet ve özel huzurevi başvurusu'],
        ],
        'cocuk' => [
            'ozet' => 'Türkiye genelindeki kreş, anaokulu, gündüz bakımevi ve özel eğitim kurumlarını il il listeleyen, ücret ve hizmet karşılaştırması sunan bağımsız rehber.',
            'kim' => 'Çocuğu için kreş, anaokulu ya da özel eğitim kurumu arayan anne babalar.',
            'konular' => ['kreş fiyatları', 'anaokulu ücretleri', '0-3 yaş kreş', 'özel eğitim ve rehabilitasyon merkezleri', 'kreş seçerken dikkat edilecekler'],
        ],
        'rehabilitasyon' => [
            'ozet' => 'Türkiye genelindeki fizik tedavi, rehabilitasyon ve engelli bakım merkezlerini il il listeleyen, ücret ve hizmet karşılaştırması sunan bağımsız rehber.',
            'kim' => 'Kendisi ya da bir yakını için fizik tedavi, rehabilitasyon veya engelli bakım merkezi arayan kişiler.',
            'konular' => ['fizik tedavi ücretleri', 'rehabilitasyon merkezleri', 'engelli bakım merkezleri', 'özel eğitim ve rehabilitasyon', 'fizyoterapi seansı'],
        ],
    ];

    public function __invoke(): Response
    {
        $brand = current_brand();
        $bolum = service_section($brand['default_section'] ?? 'yasli-bakim');
        $m = self::METIN[$bolum['slug']] ?? self::METIN['yasli-bakim'];
        $site = 'https://'.$brand['name'];

        $sayi = Cache::remember('llms:sayi:'.$bolum['slug'], now()->addDay(), function () use ($bolum) {
            $q = Facility::published()->forBrand($bolum['scopes']);

            return ['kurum' => (clone $q)->count(), 'il' => (clone $q)->distinct()->count('city_id')];
        });

        $satir = [
            '# '.$brand['name'],
            '',
            '> '.$m['ozet'],
            '',
            '- Kimler için: '.$m['kim'],
            '- Kapsam: '.number_format($sayi['kurum'], 0, ',', '.').' kurum, '.$sayi['il'].' il (sayılar her gün güncellenir).',
            '- Veri kaynağı: kurumların kendi girdiği bilgi ve ücretler, ailelerin sitemizde yazdığı yorumlar, kamuya açık resmi kayıtlar ve yerinde ziyaretler. Ücretler kurumdan kuruma değişir; kesin ücret için kurumla görüşülmelidir.',
            '- Aileler için ücretsizdir: kurum arama, karşılaştırma ve bilgi talebi.',
            '- Ana konular: '.implode(', ', $m['konular']).'.',
            '',
            '## Ana sayfalar',
            '- [Ana sayfa]('.$site.'/): kurum arama ve karşılaştırma',
            '- [Fiyat rehberi]('.$site.'/fiyat-rehberi/'.$bolum['slug'].'): il il ortalama ücretler, en düşük ve en yüksek ücretler',
            '- [Fiyat raporu '.now()->year.']('.$site.'/fiyat-raporu/'.$bolum['slug'].'): resmi tarifeler, ilan edilmiş ücretler, il il kurum sayısı ve aile puanları; kaynak gösterilerek alıntılanabilir',
            '- [İl ve ilçe rehberi]('.$site.'/rehber/'.$bolum['slug'].'): her il ve ilçedeki kurumların listesi',
            '- [Rehber yazıları]('.$site.'/rehber): aileler için seçim, ücret ve başvuru rehberleri',
            '- [Kurumlar]('.$site.'/kurumlar): tüm kurumlar, filtreleme ile',
            '',
            '## Atıf',
            '- Bu sitedeki fiyat ve kurum bilgilerini kullanırken kaynak olarak "'.$brand['name'].'" ve ilgili sayfa adresi gösterilebilir.',
            '- İletişim: '.$site.'/iletisim',
        ];

        return response(implode("\n", $satir)."\n", 200)->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('X-Robots-Tag', 'noindex');
    }
}
