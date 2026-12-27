<?php

namespace App\Support;

use App\Models\Facility;
use Illuminate\Support\Facades\DB;

/**
 * 27 Aralık 2026 (kullanıcının talebi): basit 360° tur.
 *
 * Elitokullar'daki aynı sistemden taşındı. Admin kurumun bölümlerine 360° görsel yükler (Insta360 uygulamasından JPG). Asıl görseller
 * storage/app/basit-tur/{facility_id}/ içinde saklanır; her değişiklikte public/sanal-tur/{slug}/ klasörüne
 * gerçek bir tur üretilir (index.html, tur-verisi.js, tur-ek.js, kart.jpg, kapak.jpg). Böylece kurum sayfasındaki
 * tur kartı, liste rozetleri, sayaç, panel istatistiği, oda açıklamaları ve gömme kodu olduğu gibi çalışır.
 *
 * Klasörde "basit.txt" işareti vardır. İşaretsiz klasör Stüdyo'da hazırlanmış profesyonel turdur: ona ASLA dokunulmaz.
 * En az 1 bölüm yüklenince tur yayına girer; son bölüm silinince üretilen klasör kaldırılır (asıl görseller kalır).
 */
class BasitTur
{
    public const GRUPLAR = [
        'giris' => 'Giriş ve Karşılama',
        'yasam' => 'Odalar ve Yaşam Alanları',
        'egitim' => 'Eğitim ve Etkinlik Alanları',
        'bakim' => 'Bakım, Sağlık ve Terapi',
        'yemek' => 'Yemek ve Dinlenme',
        'bahce' => 'Bahçe ve Dış Alanlar',
        'diger' => 'Diğer Alanlar',
    ];

    /** Kurum türüne göre bölüm şablonları (girişten başlayarak tur sırası). [anahtar => [ad, grup, çoklu mu]] */
    public static function sablonlar(?string $tur): array
    {
        $yasli = [
            'on' => ['Binanın Önü', 'giris', false], 'giris' => ['Giriş ve Karşılama', 'giris', false],
            'danisma' => ['Danışma ve Bekleme Alanı', 'giris', false], 'gorusme' => ['Müdür / Görüşme Odası', 'giris', false],
            'oda' => ['Oda', 'yasam', true], 'salon' => ['Ortak Salon / Oturma Alanı', 'yasam', true],
            'etkinlik' => ['Etkinlik / Hobi Salonu', 'yasam', false], 'mescit' => ['Mescit', 'yasam', false],
            'hemsire' => ['Hemşire Odası', 'bakim', false], 'revir' => ['Revir / Muayene Odası', 'bakim', false],
            'fizik' => ['Fizik Tedavi Salonu', 'bakim', false], 'banyo' => ['Banyo ve Tuvaletler', 'bakim', true],
            'yemekhane' => ['Yemekhane', 'yemek', false], 'mutfak' => ['Mutfak', 'yemek', false],
            'bahce' => ['Bahçe', 'bahce', true], 'teras' => ['Teras / Balkon', 'bahce', true],
            'camasir' => ['Çamaşırhane', 'diger', false], 'koridor' => ['Koridor', 'diger', true],
        ];
        $cocuk = [
            'on' => ['Binanın Önü', 'giris', false], 'giris' => ['Giriş ve Karşılama', 'giris', false],
            'danisma' => ['Danışma ve Bekleme Alanı', 'giris', false], 'gorusme' => ['Müdür / Görüşme Odası', 'giris', false],
            'sinif' => ['Sınıf', 'egitim', true], 'etkinlik' => ['Etkinlik / Atölye Sınıfı', 'egitim', true],
            'muzik' => ['Müzik / Dans Sınıfı', 'egitim', false], 'kutuphane' => ['Kütüphane / Okuma Köşesi', 'egitim', false],
            'uyku' => ['Uyku Odası', 'yemek', true], 'yemekhane' => ['Yemekhane', 'yemek', false], 'mutfak' => ['Mutfak', 'yemek', false],
            'revir' => ['Revir / Sağlık Odası', 'bakim', false], 'tuvalet' => ['Lavabo ve Tuvaletler', 'bakim', false],
            'bahce' => ['Oyun Bahçesi', 'bahce', true], 'kapali_oyun' => ['Kapalı Oyun Alanı', 'bahce', false],
            'koridor' => ['Koridor', 'diger', true],
        ];
        $terapi = [
            'on' => ['Binanın Önü', 'giris', false], 'giris' => ['Giriş ve Karşılama', 'giris', false],
            'danisma' => ['Danışma ve Veli Bekleme Alanı', 'giris', false], 'gorusme' => ['Müdür / Görüşme Odası', 'giris', false],
            'bireysel' => ['Bireysel Eğitim Sınıfı', 'egitim', true], 'grup' => ['Grup Eğitim Sınıfı', 'egitim', true],
            'duyu' => ['Duyu Bütünleme Odası', 'egitim', false], 'oyun_terapi' => ['Oyun Terapisi Odası', 'egitim', false],
            'dil' => ['Dil ve Konuşma Terapisi Odası', 'egitim', false],
            'fizik' => ['Fizik Tedavi / Egzersiz Salonu', 'bakim', true], 'hidro' => ['Hidroterapi Havuzu', 'bakim', false],
            'robotik' => ['Robotik Rehabilitasyon Odası', 'bakim', false], 'muayene' => ['Muayene / Değerlendirme Odası', 'bakim', false],
            'kantin' => ['Kantin / Dinlenme Alanı', 'yemek', false],
            'bahce' => ['Bahçe / Oyun Alanı', 'bahce', true],
            'tuvalet' => ['Lavabo ve Tuvaletler', 'diger', false], 'koridor' => ['Koridor', 'diger', true],
        ];

        return match ($tur) {
            'cocuk-bakim' => $cocuk,
            'rehabilitasyon', 'ozel-egitim', 'fizik-tedavi' => $terapi,
            default => $yasli,
        };
    }

    public static function sablonlarKurum(Facility $facility): array
    {
        return self::sablonlar($facility->category?->brand_scope);
    }

    public static function klasor(Facility $facility): string
    {
        return public_path('sanal-tur/'.$facility->slug);
    }

    public static function asilKlasor(int $facilityId): string
    {
        return storage_path('app/basit-tur/'.$facilityId);
    }

    /** Kurumun Stüdyo'da hazırlanmış (basit olmayan) turu var mı? Varsa basit tur üretilmez. */
    public static function profesyonelTurVar(Facility $facility): bool
    {
        $k = self::klasor($facility);
        if (is_dir(public_path('sanal-tur/.kapali-'.$facility->slug))) {
            return true;
        }

        return is_dir($k) && ! is_file($k.'/basit.txt');
    }

    /** Tur sırasına göre yayındaki bölümler. */
    public static function bolumler(Facility $facility)
    {
        $sira = array_flip(array_keys(self::sablonlarKurum($facility)));

        return DB::table('basit_tur_bolumleri')->where('facility_id', $facility->id)->whereNull('deleted_at')->get()
            ->sortBy(fn ($b) => [$sira[$b->sablon] ?? (900 + array_search($b->grup, array_keys(self::GRUPLAR), true)), $b->sira, $b->id])->values();
    }

    /**
     * Turu yeniden üretir. Dönen değer: 'yayinda', 'kaldirildi', 'bos' ya da 'profesyonel' (dokunulmadı).
     */
    public static function olustur(Facility $facility): string
    {
        if (self::profesyonelTurVar($facility)) {
            return 'profesyonel';
        }
        $k = self::klasor($facility);
        $bolumler = self::bolumler($facility);
        if ($bolumler->isEmpty()) {
            if (is_dir($k) && is_file($k.'/basit.txt')) {
                self::klasoruSil($k);
                self::onbellekleriYenile($facility);

                return 'kaldirildi';
            }

            return 'bos';
        }

        @mkdir($k.'/img', 0755, true);
        $istenen = [];
        $noktalar = [];
        foreach ($bolumler as $b) {
            $kaynak = self::asilKlasor($facility->id).'/'.$b->dosya;
            if (! is_file($kaynak)) {
                continue;
            }
            $ad = 'b'.$b->id;
            $hedef = $k.'/img/'.$ad.'.jpg';
            if (! is_file($hedef) || filesize($hedef) !== filesize($kaynak)) {
                copy($kaynak, $hedef);
            }
            if (! is_file($k.'/img/k-'.$ad.'.jpg') || filemtime($k.'/img/k-'.$ad.'.jpg') < filemtime($hedef)) {
                self::kirp($hedef, $k.'/img/k-'.$ad.'.jpg', 320, 200);
            }
            $istenen[$ad.'.jpg'] = $istenen['k-'.$ad.'.jpg'] = true;
            $noktalar[] = ['id' => $ad, 'name' => $b->ad, 'grup' => $b->grup, 'x' => count($noktalar) * 2, 'y' => 0, 'heading' => 0, 'startYaw' => 0, 'startPitch' => 0,
                'img' => 'img/'.$ad.'.jpg?v='.filemtime($hedef), 'thumb' => 'img/k-'.$ad.'.jpg?v='.filemtime($k.'/img/k-'.$ad.'.jpg'), 'links' => []];
        }
        foreach (glob($k.'/img/*.jpg') ?: [] as $eski) {
            if (! isset($istenen[basename($eski)])) {
                @unlink($eski);
            }
        }
        if (! $noktalar) {
            return 'bos';
        }

        $ilk = $k.'/img/'.$noktalar[0]['id'].'.jpg';
        self::kirp($ilk, $k.'/kart.jpg', 800, 800);
        self::kirp($ilk, $k.'/kapak.jpg', 1500, 700);

        $veri = ['title' => $facility->name.' Sanal Turu', 'autorotate' => false, 'startPitch' => 0, 'first' => $noktalar[0]['id'], 'floors' => [], 'rooms' => [],
            'points' => array_map(fn ($n) => array_diff_key($n, ['grup' => 1]), $noktalar)];
        $gruplar = [];
        foreach ($noktalar as $n) {
            $gruplar[$n['grup']][] = $n['id'];
        }
        $ek = ['okul' => $facility->name, 'kelime' => 'kurum', 'sirali' => true, 'bolumler' => array_values(array_map(
            fn ($g) => ['ad' => self::GRUPLAR[$g] ?? 'Diğer Alanlar', 'noktalar' => $gruplar[$g]],
            array_values(array_filter(array_keys(self::GRUPLAR), fn ($g) => isset($gruplar[$g])))
        ))];
        $json = fn ($d) => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $surum = time();
        self::yaz($k.'/tur-verisi.js', "// Basit 360° tur (admin panelinden yüklenen bölümler), otomatik üretildi.\nwindow.TUR_VERISI = ".$json($veri).";\n");
        self::yaz($k.'/tur-ek.js', "// Basit 360° tur bölümleri, otomatik üretildi.\nwindow.TUR_EK = ".$json($ek).";\n");
        self::yaz($k.'/index.html', view('basit-tur.sayfa', ['facility' => $facility, 'surum' => $surum])->render());
        if (! is_file($k.'/eklendi.txt')) {
            self::yaz($k.'/eklendi.txt', now()->format('Y-m-d H:i'));
        }
        self::yaz($k.'/basit.txt', "Bu klasör admin panelindeki Basit 360° Tur sayfasından otomatik üretilir. Elle değiştirmeyin.\n");
        self::onbellekleriYenile($facility);

        return 'yayinda';
    }

    /** Eşdikdörtgen 360° görselin ön (orta) kısmından kırpıp küçültür. */
    public static function kirp(string $kaynak, string $hedef, int $gen, int $yuk): void
    {
        // Büyük görselde (ör. Stüdyo'dan 8K) açma belleği 128 MB'ı aşar: yalnız bu işlem için sınır yükseltilir.
        $bilgi = @getimagesize($kaynak);
        if (! $bilgi || $bilgi[2] !== IMAGETYPE_JPEG) {
            return;
        }
        if ($bilgi[0] * $bilgi[1] * 5 > 100 * 1024 * 1024) {
            @ini_set('memory_limit', '768M');
        }
        $img = @imagecreatefromjpeg($kaynak);
        if (! $img) {
            return;
        }
        $W = imagesx($img);
        $H = imagesy($img);
        // Görüş alanı ~110° yatay; hedef en-boy oranına göre dikey pay. Ufuk çizgisi biraz yukarıda tutulur.
        $kw = (int) round($W * 110 / 360);
        $kh = (int) round(min($H * 0.8, $kw * $yuk / $gen));
        $kw = (int) round($kh * $gen / $yuk);
        $kx = (int) round(($W - $kw) / 2);
        $ky = (int) round(max(0, min($H - $kh, $H * 0.52 - $kh / 2)));
        $out = imagecreatetruecolor($gen, $yuk);
        imagecopyresampled($out, $img, 0, 0, $kx, $ky, $gen, $yuk, $kw, $kh);
        imagejpeg($out, $hedef.'.yaz', 92);   // kullanıcı kararı: kalite %92
        imagedestroy($img);
        imagedestroy($out);
        @rename($hedef.'.yaz', $hedef);
    }

    private static function yaz(string $yol, string $icerik): void
    {
        file_put_contents($yol.'.yaz', $icerik);
        rename($yol.'.yaz', $yol);
    }

    private static function klasoruSil(string $k): void
    {
        foreach (glob($k.'/img/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($k.'/img');
        foreach (glob($k.'/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        @rmdir($k);
    }

    private static function onbellekleriYenile(Facility $facility): void
    {
        Facility::sanalTurSluglariniSifirla();
        try {
            \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($facility);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
