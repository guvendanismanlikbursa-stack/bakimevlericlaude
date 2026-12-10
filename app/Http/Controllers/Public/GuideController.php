<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ContentPage;
use Illuminate\Http\Request;

// "Bakim Rehberi": SEO degeri yuksek rehber makaleleri. content_pages
// tablosunu type=guide ile kullanir, tekil makale gosterimi mevcut
// pages.show route'u uzerinden calisir (ayni slug sistemi).
// 5 Kasım 2026: konu (kategori) filtresi, kapak görselli kartlar, sayfalama; yayın tarihi gelmemiş yazılar gizli.
// 10 Aralık 2026 (kullanıcı isteği - Elitokullar'daki gibi makale bölümü): arama kutusu, sıralama (en yeni / A-Z),
// öne çıkan yazı. Arama sonuçları Google'a kapalı (noindex) ve sayfa önbelleğine yazılmaz (bkz. CacheStaticPage).
class GuideController extends Controller
{
    public function index(Request $request)
    {
        $brand = current_brand();
        $kategoriler = config('rehber.kategoriler.'.$brand['slug'], []);
        $kategori = array_key_exists((string) $request->query('kategori'), $kategoriler) ? (string) $request->query('kategori') : null;
        $ara = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $request->query('q', ''))), 0, 80);
        $sirala = $request->query('sirala') === 'az' ? 'az' : 'yeni';

        $sorgu = ContentPage::guides()->yayinda()->where('brand', $brand['slug']);
        $sayilar = (clone $sorgu)->whereNotNull('category')->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');
        $toplam = (clone $sorgu)->count();

        if ($ara !== '') {
            // Her kelime başlıkta, özette ya da yazının içinde geçmeli; başlıkta geçenler üstte.
            foreach (array_slice(explode(' ', $ara), 0, 6) as $kelime) {
                $k = '%'.addcslashes($kelime, '%_\\').'%';
                $sorgu->where(fn ($w) => $w->where('title', 'like', $k)->orWhere('summary', 'like', $k)->orWhere('body', 'like', $k));
            }
            $sorgu->orderByRaw('case when title like ? then 0 else 1 end', ['%'.addcslashes($ara, '%_\\').'%']);
        }
        $sorgu->when($kategori, fn ($q) => $q->where('category', $kategori));
        $sirala === 'az'
            ? $sorgu->orderBy('title')
            : $sorgu->orderByRaw('cover_path is null')->orderByDesc('published_at')->orderByDesc('id');

        $guides = $sorgu->paginate(12)->withQueryString();

        // Öne çıkan: filtresiz ilk sayfada en yeni kapaklı yazı (listede tekrar görünmez).
        $onecikan = null;
        if (! $kategori && $ara === '' && $sirala === 'yeni' && $guides->currentPage() === 1 && $guides->count() > 0 && $guides->first()->cover_path) {
            $onecikan = $guides->first();
            $guides->setCollection($guides->getCollection()->slice(1)->values());
        }

        return view("themes.{$brand['theme']}.guides", compact('brand', 'guides', 'kategoriler', 'kategori', 'sayilar', 'ara', 'sirala', 'onecikan', 'toplam'));
    }
}
