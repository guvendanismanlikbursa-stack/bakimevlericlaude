<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\OkulYasi;
use Carbon\Carbon;
use Illuminate\Http\Request;

// 30 Aralık 2026: kullanıcının talebi - Elitokullar'daki Okul Yaşı Hesaplama aracının aynısı, çocuk bölümü için.
// Veli doğum tarihini girer, seçilen eğitim yılında kreş / anaokulu / ana sınıfı / ilkokul durumunu görür.
// Bağlantısı YALNIZ çocuk bölümü listesinde gösterilir (bkz. themes/_shared/facilities/_results.blade.php).
class OkulYasiController extends Controller
{
    public function show(Request $request)
    {
        $varsayilan = OkulYasi::varsayilanYil();
        $yillar = [$varsayilan, $varsayilan + 1];
        $yil = in_array((int) $request->query('yil'), $yillar, true) ? (int) $request->query('yil') : $varsayilan;

        $sonuc = null;
        $hata = null;
        if ($request->filled('dogum')) {
            try {
                $dogum = Carbon::createFromFormat('Y-m-d', (string) $request->query('dogum'))->startOfDay();
            } catch (\Throwable) {
                $dogum = null;
            }
            if (! $dogum || $dogum->year < 2000 || $dogum->gt(now()->addYears(2))) {
                $hata = 'Lütfen geçerli bir doğum tarihi girin.';
            } else {
                $ref = OkulYasi::referans($yil);
                $ay = OkulYasi::ay($dogum, $ref);
                [$anahtar, $baslik, $aciklama] = OkulYasi::durum($ay);
                $sonuc = compact('dogum', 'ref', 'ay', 'anahtar', 'baslik', 'aciklama');
            }
        }

        return view('themes._shared.okul-yasi', [
            'yil' => $yil,
            'yillar' => $yillar,
            'sonuc' => $sonuc,
            'hata' => $hata,
            'tablo' => OkulYasi::tablo($yil),
        ]);
    }
}
