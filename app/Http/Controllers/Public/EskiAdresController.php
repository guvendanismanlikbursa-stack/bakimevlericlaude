<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

// 31 Aralık 2026: Search Console "Bulunamadı (404)" uyarısı - eski sitenin kategori/il
// adresleri (/kresler, /huzurevleri/artvin, /fiyatlar/kresler/aydin gibi) ve küçük simge
// (favicon.ico) 404 veriyordu. Eski adresler bugünkü rehber / fiyat rehberi sayfasına 301 olur.
class EskiAdresController extends Controller
{
    // Eski kategori adresi => bugünkü bölüm (rehber/fiyat-rehberi bölüm adı, liste süzgeci).
    public const KATEGORILER = [
        'kresler' => ['cocuk', 'cocuk'],
        'gunduz-bakimevleri' => ['cocuk', 'cocuk'],
        'ozel-egitim-ve-rehabilitasyon-merkezleri' => ['cocuk', 'cocuk'],
        'alzheimer-bakim-merkezleri' => ['yasli-bakim', 'yasli'],
        'yasli-bakim-merkezleri' => ['yasli-bakim', 'yasli'],
        'huzurevleri' => ['yasli-bakim', 'yasli'],
        'ergoterapi' => ['rehabilitasyon', 'rehabilitasyon'],
        'fizik-tedavi-merkezleri' => ['rehabilitasyon', 'rehabilitasyon'],
    ];

    // Parametreler $request->route() ile okunur: aynı rotalar /site/{brand}/ önekiyle de kayıtlı (konuma göre geçirilmez).
    public function kategori(Request $request)
    {
        $eski = (string) $request->route('eski');
        $il = $request->route('il');
        [$bolum, $suzgec] = self::KATEGORILER[$eski];

        return redirect($il ? '/rehber/'.$bolum.'/'.$il : '/kurumlar?bolum='.$suzgec, 301);
    }

    public function fiyat(Request $request)
    {
        $eski = $request->route('eski');
        $il = $request->route('il');
        if (! $eski || ! isset(self::KATEGORILER[$eski])) {
            return redirect('/fiyat-rehberi', 301);
        }
        $bolum = self::KATEGORILER[$eski][0];

        return redirect('/fiyat-rehberi/'.$bolum.($il ? '/'.$il : ''), 301);
    }

    public function kurum(Request $request)
    {
        return redirect('/kurumlar/'.$request->route('slug'), 301);
    }

    // 31 Aralık 2026: yalnız POST kabul eden kurum form adresleri (soru-sor, yorum...) doğrudan açılınca
    // 405 veriyordu (Search Console "Başka bir 4xx"); kurum sayfasına 301 olur, formlar değişmez.
    public const KURUM_ISLEMLERI = 'yorum|ziyaret-talebi|kontenjan-sor|favori-say|iletisim-tiklama|olay|soru-sor';

    public function kurumFormu(Request $request)
    {
        return redirect('/kurumlar/'.$request->route('slug'), 301);
    }

    public function anasayfa()
    {
        return redirect('/', 301);
    }

    public function simge()
    {
        $dosya = public_path('images/logo-'.(current_brand()['slug'] ?? 'bakimevleri').'-32.png');
        if (! is_file($dosya)) {
            $dosya = public_path('images/logo-bakimevleri-32.png');
        }

        return response()->file($dosya, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=604800']);
    }
}
