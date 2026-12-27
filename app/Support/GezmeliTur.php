<?php

namespace App\Support;

use App\Models\Facility;

/**
 * 27 Aralık 2026 (kullanıcının talebi): Sanal Tur Stüdyosu'nun çıkardığı "...-siteye-yukle.zip" dosyası admin panelinden
 * yüklenir ve kurumun gezmeli (oklarla yürünen) turu olarak kurulur (Elitokullar'dan taşındı). Dosya tarayıcıda 1,5 MB'lık parçalarla gelir
 * (sunucu yükleme sınırı 2 MB, yükseltilmez).
 *
 * Güvenlik: yalnız tur dosyası türleri açılır (php, htaccess vb. asla); yol dışına çıkan ("..") kayıt reddedilir.
 * Eski tur silinmez: "sanal-tur/.eski-{slug}-{tarih}" adıyla saklanır (noktalı klasörü site görmez).
 * Kurulumda tur sayfasına sayaç, iletişim/bölümler/oda açıklaması eklentisi ve joystick eklenir; kart.jpg/kapak.jpg yoksa üretilir.
 */
class GezmeliTur
{
    private const UZANTILAR = ['html', 'js', 'css', 'jpg', 'jpeg', 'png', 'webp', 'json', 'txt'];

    private const EN_FAZLA_BAYT = 700 * 1024 * 1024;

    /** Zip'i kurar. Başarıda null, hatada kullanıcıya gösterilecek mesaj döner. */
    public static function kur(Facility $facility, string $zipYolu): ?string
    {
        $zip = new \ZipArchive;
        if ($zip->open($zipYolu) !== true) {
            return 'Zip dosyası açılamadı. Stüdyo\'nun Turlarim klasöründeki "...-siteye-yukle.zip" dosyasını seçin.';
        }
        // index.html + tur-verisi.js'in bulunduğu en üst klasör turun köküdür.
        $kok = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $ad = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (preg_match('#^((?:[^/]+/)?)index\.html$#', $ad, $m) && $zip->locateName($m[1].'tur-verisi.js') !== false) {
                if ($kok === null || strlen($m[1]) < strlen($kok)) {
                    $kok = $m[1];
                }
            }
        }
        if ($kok === null) {
            $zip->close();

            return 'Zip içinde tur bulunamadı (index.html ve tur-verisi.js olmalı). Stüdyo\'nun "...-siteye-yukle.zip" dosyasını seçin.';
        }

        $secilen = [];
        $toplam = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $ad = str_replace('\\', '/', (string) $st['name']);
            if (! str_starts_with($ad, $kok) || str_ends_with($ad, '/')) {
                continue;
            }
            $ic = substr($ad, strlen($kok));
            if ($ic === '' || str_contains($ic, '..') || str_starts_with($ic, '/')) {
                $zip->close();

                return 'Zip içinde izin verilmeyen bir dosya yolu var: '.$ic;
            }
            if (preg_match('#(^|/)\.#', $ic)) {
                continue;   // gizli dosyalar (.htaccess vb.) asla açılmaz
            }
            $uz = strtolower(pathinfo($ic, PATHINFO_EXTENSION));
            if (! in_array($uz, self::UZANTILAR, true) || ($uz === 'html' && $ic !== 'index.html') || preg_match('#\.(php\d?|phtml|phar)(\.|$)#i', $ic)) {
                continue;   // OKUBENI.txt dışındaki .bat/.ps1 gibi yardımcı dosyalar sessizce atlanır
            }
            $toplam += (int) $st['size'];
            if ($toplam > self::EN_FAZLA_BAYT || count($secilen) > 20000) {
                $zip->close();

                return 'Tur çok büyük (en fazla 700 MB).';
            }
            $secilen[$ad] = $ic;
        }

        $tur = public_path('sanal-tur');
        @mkdir($tur, 0755, true);
        $gecici = $tur.'/.kurulum-'.$facility->id.'-'.bin2hex(random_bytes(4));
        @mkdir($gecici, 0755, true);
        foreach ($secilen as $ad => $ic) {
            $hedef = $gecici.'/'.$ic;
            @mkdir(dirname($hedef), 0755, true);
            $okuma = $zip->getStream($ad);
            if (! $okuma) {
                continue;
            }
            $yazma = fopen($hedef, 'wb');
            stream_copy_to_stream($okuma, $yazma);
            fclose($yazma);
            fclose($okuma);
        }
        $zip->close();

        $veri = self::veri($gecici.'/tur-verisi.js');
        if (! $veri || empty($veri['points'])) {
            self::sil($gecici);

            return 'tur-verisi.js okunamadı ya da turda hiç nokta yok.';
        }
        self::sayfayiHazirla($gecici, $facility, $veri);

        $klasor = $tur.'/'.$facility->slug;
        if (is_dir($klasor)) {
            rename($klasor, $tur.'/.eski-'.$facility->slug.'-'.now()->format('Ymd-His'));
        }
        rename($gecici, $klasor);
        Facility::sanalTurSluglariniSifirla();
        try {
            \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($facility);
        } catch (\Throwable $e) {
            report($e);
        }

        return null;
    }

    /** Gezmeli turu yayından alır (silmez, .eski- adıyla saklar); basit tur bölümü varsa o yeniden üretilir. */
    public static function kaldir(Facility $facility): void
    {
        $klasor = public_path('sanal-tur/'.$facility->slug);
        if (is_dir($klasor) && ! is_file($klasor.'/basit.txt')) {
            rename($klasor, public_path('sanal-tur/.eski-'.$facility->slug.'-'.now()->format('Ymd-His')));
        }
        Facility::sanalTurSluglariniSifirla();
        BasitTur::olustur($facility);
    }

    public static function veri(string $yol): ?array
    {
        if (! is_file($yol)) {
            return null;
        }
        $m = (string) file_get_contents($yol);
        $a = strpos($m, '{');
        $b = strrpos($m, '}');

        return $a !== false && $b !== false ? json_decode(substr($m, $a, $b - $a + 1), true) : null;
    }

    private static function sayfayiHazirla(string $k, Facility $facility, array $veri): void
    {
        $html = (string) file_get_contents($k.'/index.html');
        if (! str_contains($html, 'window.TUR = TourViewer.create(')) {
            $html = str_replace('TourViewer.create(', 'window.TUR = TourViewer.create(', $html);
        }
        $ek = [];
        if (! str_contains($html, 'joystick.js')) {
            $ek[] = '<script src="/sanal-tur-ortak/lib/joystick.js?v='.time().'"></script>';
        }
        if (! str_contains($html, 'tur-ekleri.js')) {
            $ek[] = '<script src="tur-ek.js?v='.time().'"></script>';
            $ek[] = '<script src="/sanal-tur-ortak/lib/tur-ekleri.js?v='.time().'"></script>';
        }
        if (! str_contains($html, 'bakimevleri.com\';a.target')) {
            $ek[] = "<script>/* Tur başka bir sitenin içinde gösteriliyorsa köşede bakimevleri.com bağlantısı. */\nif(window.self!==window.top){var a=document.createElement('a');a.href='https://bakimevleri.com/';a.target='_blank';a.rel='noopener';a.textContent='bakimevleri.com';a.style.cssText='position:fixed;left:10px;top:60px;z-index:9999;padding:5px 11px;border-radius:999px;background:rgba(15,23,42,.75);color:#fff;font:700 12px system-ui,sans-serif;text-decoration:none';document.body.appendChild(a);}</script>";
        }
        if (! str_contains($html, '/sanal-tur-say')) {
            $ek[] = "<script>/* tur sayacı - aynı tarayıcıda günde 1 kez (bkz. SanalTurSayacController) */(function(){try{if(navigator.webdriver)return;var s=location.pathname.split('/')[2];if(!s)return;var k='tur_sayac_'+s,d=new Date().toISOString().slice(0,10);if(localStorage.getItem(k)===d)return;localStorage.setItem(k,d);var f=new FormData();f.append('t',s);f.append('k',document.referrer||'');navigator.sendBeacon('/sanal-tur-say',f);}catch(e){}})();</script>";
        }
        if ($ek) {
            $html = str_contains($html, '</body>') ? str_replace('</body>', implode("\n", $ek)."\n</body>", $html) : $html."\n".implode("\n", $ek);
        }
        file_put_contents($k.'/index.html', $html);

        if (! is_file($k.'/tur-ek.js')) {
            file_put_contents($k.'/tur-ek.js', "// Gezmeli tur: bölümler katlara göre gruplanır (elle düzenlenebilir).\nwindow.TUR_EK = ".json_encode(['okul' => $facility->name, 'kelime' => 'kurum'], JSON_UNESCAPED_UNICODE).";\n");
        }
        $ilk = null;
        foreach ($veri['points'] as $p) {
            if (($p['id'] ?? null) === ($veri['first'] ?? null) || $ilk === null) {
                $ilk = $p;
            }
        }
        $resim = $ilk && ! empty($ilk['img']) ? $k.'/'.ltrim(preg_replace('/\?.*$/', '', (string) $ilk['img']), '/') : null;
        if ($resim && is_file($resim)) {
            if (! is_file($k.'/kart.jpg')) {
                BasitTur::kirp($resim, $k.'/kart.jpg', 800, 800);
            }
            if (! is_file($k.'/kapak.jpg')) {
                BasitTur::kirp($resim, $k.'/kapak.jpg', 1500, 700);
            }
        }
        if (! is_file($k.'/eklendi.txt')) {
            file_put_contents($k.'/eklendi.txt', now()->format('Y-m-d H:i'));
        }
    }

    private static function sil(string $k): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($k, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($k);
    }
}
