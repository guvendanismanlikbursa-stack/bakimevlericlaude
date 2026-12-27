<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\SanalTurEkController;
use App\Models\Facility;
use App\Support\BasitTur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// 27 Aralık 2026 (kullanıcının talebi, Elitokullar'dan taşındı): admin, kurum ziyaretinde Insta360'tan aldığı 360° görselleri bölüm bölüm yükler;
// en az 1 bölüm yüklenince kurum sayfasında "Sanal Turu Başlat" çıkar. Yalnız admin yükler (kurum paneli yükleyemez).
class BasitTurController extends Controller
{
    public function index(Facility $facility)
    {
        $facility->load('category', 'city');
        $profesyonel = BasitTur::profesyonelTurVar($facility);
        $bolumler = BasitTur::bolumler($facility);
        $turVar = is_file(public_path('sanal-tur/'.$facility->slug.'/index.html'));
        $noktalar = $turVar ? SanalTurEkController::noktalar($facility->slug) : [];
        $notlar = DB::table('sanal_tur_notlari')->where('facility_id', $facility->id)->pluck('metin', 'nokta');

        return view('admin.basit-tur.index', [
            'facility' => $facility, 'sablonlar' => BasitTur::sablonlarKurum($facility), 'gruplar' => BasitTur::GRUPLAR,
            'bolumler' => $bolumler, 'profesyonel' => $profesyonel, 'turVar' => $turVar, 'noktalar' => $noktalar, 'notlar' => $notlar,
        ]);
    }

    public function yukle(Request $request, Facility $facility)
    {
        if (BasitTur::profesyonelTurVar($facility)) {
            return $this->hata($request, 'Bu kurumun gezmeli turu var; basit tur eklenemez.');
        }
        $sablonlar = BasitTur::sablonlarKurum($facility);
        $sablon = (string) $request->input('sablon');
        if (preg_match('/\.insp$/i', (string) $request->input('dosya_adi'))) {
            return $this->hata($request, 'Bu dosya Insta360\'ın kendi biçimi (.insp). Insta360 uygulamasında fotoğrafı açıp JPG olarak dışa aktarın.');
        }
        $p = $this->parcaAl($request, $facility, 20 * 1024 * 1024);
        if (isset($p['hata'])) {
            return $this->hata($request, $p['hata']);
        }
        if (isset($p['devam'])) {
            return response()->json(['ok' => true, 'devam' => true]);
        }
        $gelen = $p['yol'];
        $boyut = @getimagesize($gelen);
        if (! $boyut || $boyut[2] !== IMAGETYPE_JPEG) {
            @unlink($gelen);

            return $this->hata($request, 'Yalnız JPG görsel yüklenebilir.');
        }
        [$w, $h] = $boyut;
        if ($h <= 0 || abs($w / $h - 2) > 0.04 || $w < 2000) {
            @unlink($gelen);

            return $this->hata($request, '360° görsel değil gibi görünüyor (genişlik yüksekliğin 2 katı olmalı, en az 2000 piksel). Insta360 uygulamasından 360° fotoğrafı JPG olarak dışa aktarın.');
        }
        if ($sablon === 'ozel') {
            $ad = trim(strip_tags((string) $request->input('ad')));
            $grup = (string) $request->input('grup');
            if ($ad === '' || mb_strlen($ad) > 80 || ! isset(BasitTur::GRUPLAR[$grup])) {
                @unlink($gelen);

                return $this->hata($request, 'Bölüm adını (en fazla 80 harf) ve grubunu seçin.');
            }
        } elseif (isset($sablonlar[$sablon])) {
            [$sablonAd, $grup, $coklu] = $sablonlar[$sablon];
            $var = DB::table('basit_tur_bolumleri')->where('facility_id', $facility->id)->where('sablon', $sablon)->whereNull('deleted_at')->count();
            if (! $coklu && $var > 0) {
                @unlink($gelen);

                return $this->hata($request, '"'.$sablonAd.'" bölümünde zaten bir görsel var. Değiştirmek için önce eskisini silin.');
            }
            $ad = $coklu ? $sablonAd.' '.($var + 1) : $sablonAd;
        } else {
            @unlink($gelen);

            return $this->hata($request, 'Bölüm bulunamadı.');
        }

        $klasor = BasitTur::asilKlasor($facility->id);
        @mkdir($klasor, 0755, true);
        $ad_dosya = Str::random(24).'.jpg';
        rename($gelen, $klasor.'/'.$ad_dosya);
        $sira = (int) DB::table('basit_tur_bolumleri')->where('facility_id', $facility->id)->where('sablon', $sablon)->max('sira') + 1;
        $simdi = now();
        DB::table('basit_tur_bolumleri')->insert(['facility_id' => $facility->id, 'sablon' => $sablon, 'grup' => $grup, 'ad' => $ad, 'sira' => $sira,
            'dosya' => $ad_dosya, 'genislik' => $w, 'yukseklik' => $h, 'created_at' => $simdi, 'updated_at' => $simdi]);
        $durum = BasitTur::olustur($facility);

        return $this->tamam($request, $facility, '"'.$ad.'" eklendi.'.($durum === 'yayinda' ? ' Tur yayında.' : ''));
    }

    public function guncelle(Request $request, Facility $facility, int $bolum)
    {
        $satir = $this->bolum($facility, $bolum);
        $ad = trim(strip_tags((string) $request->input('ad')));
        if ($ad === '' || mb_strlen($ad) > 80) {
            return $this->hata($request, 'Bölüm adı 1-80 harf olmalı.');
        }
        DB::table('basit_tur_bolumleri')->where('id', $satir->id)->update(['ad' => $ad, 'updated_at' => now()]);
        BasitTur::olustur($facility);

        return $this->tamam($request, $facility, 'Bölüm adı kaydedildi.');
    }

    public function sira(Request $request, Facility $facility, int $bolum)
    {
        $satir = $this->bolum($facility, $bolum);
        $kardesler = BasitTur::bolumler($facility)->where('sablon', $satir->sablon)->values();
        $i = $kardesler->search(fn ($b) => $b->id === $satir->id);
        $j = $request->input('yon') === 'yukari' ? $i - 1 : $i + 1;
        if ($i !== false && isset($kardesler[$j])) {
            $liste = $kardesler->pluck('id')->all();
            [$liste[$i], $liste[$j]] = [$liste[$j], $liste[$i]];
            foreach ($liste as $n => $id) {
                DB::table('basit_tur_bolumleri')->where('id', $id)->update(['sira' => $n + 1]);
            }
            BasitTur::olustur($facility);
        }

        return $this->tamam($request, $facility, 'Sıra değişti.');
    }

    public function sil(Request $request, Facility $facility, int $bolum)
    {
        $satir = $this->bolum($facility, $bolum);
        // Yumuşak silme: kayıt ve asıl görsel saklanır, turdan çıkar.
        DB::table('basit_tur_bolumleri')->where('id', $satir->id)->update(['deleted_at' => now()]);
        $durum = BasitTur::olustur($facility);

        return $this->tamam($request, $facility, '"'.$satir->ad.'" turdan çıkarıldı.'.($durum === 'kaldirildi' ? ' Başka bölüm kalmadığı için tur yayından kalktı.' : ''));
    }

    /** Stüdyo'nun "...-siteye-yukle.zip" dosyası parça parça gelir; son parçada gezmeli tur olarak kurulur. */
    public function gezmeli(Request $request, Facility $facility)
    {
        $p = $this->parcaAl($request, $facility, 700 * 1024 * 1024);
        if (isset($p['hata'])) {
            return $this->hata($request, $p['hata']);
        }
        if (isset($p['devam'])) {
            return response()->json(['ok' => true, 'devam' => true]);
        }
        $hata = \App\Support\GezmeliTur::kur($facility, $p['yol']);
        @unlink($p['yol']);

        return $hata ? $this->hata($request, $hata) : $this->tamam($request, $facility, 'Gezmeli tur kuruldu ve yayında.');
    }

    public function gezmeliKaldir(Request $request, Facility $facility)
    {
        \App\Support\GezmeliTur::kaldir($facility);

        return $this->tamam($request, $facility, 'Gezmeli tur yayından alındı (silinmedi, yedeği saklanıyor).');
    }

    /** Turdaki odalar için kurumun açıklaması (turda "kurum beyanı"); basit ve profesyonel turda çalışır. */
    public function notlar(Request $request, Facility $facility)
    {
        $request->validate(['not' => ['array'], 'not.*' => ['nullable', 'string', 'max:300']], ['not.*.max' => 'Her açıklama en fazla 300 karakter olabilir.']);
        $gecerli = array_flip(array_column(SanalTurEkController::noktalar($facility->slug), 'id'));
        $simdi = now();
        foreach ((array) $request->input('not', []) as $nokta => $metin) {
            $nokta = (string) $nokta;
            if (! isset($gecerli[$nokta])) {
                continue;
            }
            $metin = trim(strip_tags((string) $metin));
            if ($metin === '') {
                DB::table('sanal_tur_notlari')->where('facility_id', $facility->id)->where('nokta', $nokta)->delete();
                continue;
            }
            DB::table('sanal_tur_notlari')->upsert([['facility_id' => $facility->id, 'nokta' => $nokta, 'metin' => $metin, 'created_at' => $simdi, 'updated_at' => $simdi]],
                ['facility_id', 'nokta'], ['metin' => $metin, 'updated_at' => $simdi]);
        }

        return redirect(route('admin.basit-tur.index', $facility).'#aciklamalar')->with('success', 'Oda açıklamaları kaydedildi.');
    }

    /**
     * Parçalı yükleme (sunucu sınırı 2 MB, yükseltilmez): tarayıcı dosyayı 1,5 MB'lık parçalarla sırayla gönderir.
     * Son parça gelene kadar ['devam' => true] döner; son parçada birleşmiş dosyanın yolunu verir.
     */
    private function parcaAl(Request $request, Facility $facility, int $enFazla): array
    {
        $kimlik = (string) $request->input('kimlik');
        $sira = (int) $request->input('sira');
        $parca = $request->file('parca');
        if (! preg_match('/^[a-z0-9]{16,32}$/', $kimlik) || ! $parca || ! $parca->isValid() || $parca->getSize() > 1600 * 1024) {
            return ['hata' => 'Parça gelmedi; sayfayı yenileyip tekrar deneyin.'];
        }
        $klasor = storage_path('app/parcali');
        @mkdir($klasor, 0755, true);
        $yol = $klasor.'/'.$facility->id.'-'.$kimlik.'.part';
        $sayac = $yol.'.sira';
        $beklenen = is_file($sayac) ? (int) file_get_contents($sayac) : 0;
        if ($sira !== $beklenen) {
            return ['hata' => 'Parçalar sırasız geldi; tekrar deneyin.'];
        }
        if ($sira === 0) {
            @unlink($yol);
        }
        file_put_contents($yol, file_get_contents($parca->getRealPath()), FILE_APPEND);
        file_put_contents($sayac, (string) ($sira + 1));
        if (filesize($yol) > $enFazla) {
            @unlink($yol);
            @unlink($sayac);

            return ['hata' => 'Dosya çok büyük.'];
        }
        if (! $request->boolean('son')) {
            return ['devam' => true];
        }
        @unlink($sayac);
        // Yarım kalmış eski yüklemeler (1 günden eski) temizlenir.
        foreach (glob($klasor.'/*.part') ?: [] as $eski) {
            if ($eski !== $yol && filemtime($eski) < time() - 86400) {
                @unlink($eski);
                @unlink($eski.'.sira');
            }
        }

        return ['yol' => $yol];
    }

    private function bolum(Facility $facility, int $id): object
    {
        $satir = DB::table('basit_tur_bolumleri')->where('id', $id)->where('facility_id', $facility->id)->whereNull('deleted_at')->first();
        abort_unless($satir, 404);

        return $satir;
    }

    private function hata(Request $request, string $mesaj)
    {
        return $request->expectsJson() ? response()->json(['ok' => false, 'mesaj' => $mesaj], 422) : back()->with('error', $mesaj);
    }

    private function tamam(Request $request, Facility $facility, string $mesaj)
    {
        return $request->expectsJson() ? response()->json(['ok' => true, 'mesaj' => $mesaj])
            : redirect()->route('admin.basit-tur.index', $facility)->with('success', $mesaj);
    }
}
