<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\KurumMailKaydi;
use Illuminate\Http\Request;

/**
 * 9 Aralık 2026 (kullanıcının talebi): aylık kurum maillerinin açılma ve tıklama takibi.
 * acildi: maildeki görünmez 1x1 görsel - kurum maili açıp görselleri yüklediğinde kaydedilir (bazı e-posta
 * uygulamaları görselleri engeller ya da önceden yükler; rapor buna göre "yaklaşık" okunmalı).
 * tikla: "Sahiplen / Üye Ol" düğmesi önce buraya gelir, kaydedilir, sonra kurumun sahiplenme sayfasına yönlenir.
 */
class KurumMailTakipController extends Controller
{
    // Rota hem alan adında hem yerel /site/{brand} önekinde çalışır; ilk parametre marka olabileceği için token adıyla okunur.
    public function acildi(Request $request)
    {
        $k = KurumMailKaydi::where('token', (string) $request->route('token'))->first();
        if ($k) {
            $k->acildi_at ??= now();
            $k->acilma_sayisi++;
            $k->save();
        }

        return response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200, [
            'Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public function tikla(Request $request)
    {
        $k = KurumMailKaydi::with('facility')->where('token', (string) $request->route('token'))->first();
        if (! $k || ! $k->facility) {
            return redirect('/');
        }
        // 14 Aralık 2026 (kullanıcının talebi): Microsoft 365 gibi kurumsal e-posta güvenlik tarayıcıları bağlantıyı
        // kendiliğinden açıp "tıkladı" saydırıyordu (Bilfen / Doğa kampüsleri). Tıklama artık burada değil, sahiplenme
        // sayfasında GERÇEK bir hareket (kaydırma, dokunma, tıklama, tuş) olunca gercek() ile kaydedilir.
        return redirect(brand_route('facility-claim.create', ['slug' => $k->facility->slug, 'mk' => $k->token]));
    }

    /** Sahiplenme sayfasında ziyaretçinin ilk gerçek hareketinde çağrılır (bkz. facility-claim.blade.php). */
    public function gercek(Request $request)
    {
        $k = KurumMailKaydi::where('token', (string) $request->route('token'))->first();
        if ($k && ! preg_match('/(bot|crawl|spider|preview|scanner|headless)/i', (string) $request->userAgent())) {
            $k->tiklandi_at ??= now();
            $k->tiklama_sayisi++;
            $k->acildi_at ??= now(); // tıklayan maili açmıştır (görseller engelli olsa bile)
            $k->save();
        }

        return response()->noContent();
    }
}
