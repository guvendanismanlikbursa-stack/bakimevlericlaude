<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * 30 Aralık 2026: Okul yaşı hesaplama aracı (/okul-yasi-hesaplama, Bakımevleri çocuk bölümü).
 * Kurallar MEB Okul Öncesi Eğitim ve İlköğretim Kurumları Yönetmeliği md. 11 (5) ve (6)'dan alındı:
 * yaş, kaydın yapıldığı yılın 30 Eylül tarihine göre tamamlanmış ay olarak hesaplanır.
 *  - 57-68 ay: anaokulu / ana sınıfı (asıl kayıt yaşı)
 *  - 36-56 ay anaokuluna, 45-56 ay ana sınıfına yer varsa kaydedilebilir
 *  - 66-68 ay: velinin yazılı isteğiyle ilkokul 1. sınıf
 *  - 69 ay ve üstü: ilkokul 1. sınıf; 69-71 ay veli isteğiyle 1 yıl ertelenebilir / okul öncesine yönlendirilir
 */
class OkulYasi
{
    /** Kayıt yılının referans günü (30 Eylül). */
    public static function referans(int $kayitYili): Carbon
    {
        return Carbon::create($kayitYili, 9, 30)->startOfDay();
    }

    /** Bugüne göre varsayılan kayıt yılı: 30 Eylül geçtiyse bir sonraki yıl. */
    public static function varsayilanYil(?Carbon $bugun = null): int
    {
        $bugun ??= Carbon::today();

        return $bugun->gt(self::referans($bugun->year)) ? $bugun->year + 1 : $bugun->year;
    }

    /** Doğum tarihinden referans gününe kadar TAMAMLANMIŞ ay sayısı (doğmamışsa negatif). */
    public static function ay(Carbon $dogum, Carbon $referans): int
    {
        $ay = ($referans->year - $dogum->year) * 12 + ($referans->month - $dogum->month);
        if ($referans->day < $dogum->day) {
            $ay--;
        }

        return $ay;
    }

    /** Ay sayısına göre durum: anahtar, başlık, açıklama. */
    public static function durum(int $ay): array
    {
        return match (true) {
            $ay < 0 => ['yok', 'Doğum tarihi kayıt tarihinden sonra', 'Seçtiğiniz eğitim yılı için çocuğunuz henüz doğmamış görünüyor. Lütfen doğum tarihini ve eğitim yılını kontrol edin.'],
            $ay < 36 => ['kres', 'Kreş yaşında', '36 aydan küçük çocuklar MEB\'e bağlı anaokullarına kaydedilemez. Bu yaştaki çocuklar için kreş ve gündüz bakımevleri tercih edilir.'],
            $ay <= 44 => ['anaokulu-erken', 'Anaokuluna başlayabilir', 'Çocuğunuz anaokuluna kaydedilebilir. 36-56 aylık çocuklar, ilkokula başlayacak yaştaki çocukların kaydından sonra yer varsa anaokuluna alınır; ana sınıfı için en az 45 ay gerekir.'],
            $ay <= 56 => ['anaokulu', 'Anaokulu veya ana sınıfına başlayabilir', 'Çocuğunuz anaokuluna ya da ana sınıfına kaydedilebilir. Bu yaş grubunda kayıt, öncelikli yaş grubunun kaydından sonra yer olmasına bağlıdır.'],
            $ay <= 65 => ['anasinifi', 'Anaokulu / ana sınıfı yaşında', 'Çocuğunuz anaokulu ve ana sınıfı için asıl kayıt yaşında (57-68 ay). Bir sonraki yıl ilkokula başlayacak çocuklara kayıtta öncelik tanınır.'],
            $ay <= 68 => ['secimli', 'Ana sınıfına ya da veli isteğiyle 1. sınıfa', 'Çocuğunuz ana sınıfına kaydedilebilir. Velinin yazılı isteği olursa ilkokul 1. sınıfa da başlayabilir.'],
            $ay <= 71 => ['ilkokul-ertelenebilir', 'İlkokul 1. sınıfa başlar (ertelenebilir)', 'Çocuğunuzun ilkokul 1. sınıfa kaydı yapılır. Velinin yazılı talebiyle kayıt 1 yıl ertelenebilir ya da çocuk okul öncesi eğitime yönlendirilebilir.'],
            $ay <= 83 => ['ilkokul', 'İlkokul 1. sınıfa başlar', 'Çocuğunuz ilkokul 1. sınıf yaşında; bu yaşta kayıt ertelenemez.'],
            default => ['buyuk', 'Okul öncesi ve 1. sınıf yaşını geçmiş', 'Çocuğunuz bu eğitim yılında ilkokul 1. sınıf yaşının üzerinde; yaşına uygun sınıfa kaydedilir.'],
        };
    }

    /** Ayı "5 yaş 3 ay" biçiminde yazar. */
    public static function yazi(int $ay): string
    {
        $yil = intdiv(max($ay, 0), 12);
        $kalan = max($ay, 0) % 12;

        return trim(($yil ? $yil.' yaş ' : '').($kalan ? $kalan.' ay' : ''), ' ') ?: '0 ay';
    }

    /**
     * Seçilen kayıt yılı için doğum tarihi aralıkları tablosu (gün gün taranır, ay kuralıyla birebir uyumlu).
     * Dönen satır: [anahtar, başlık, en eski doğum, en yeni doğum]
     */
    public static function tablo(int $kayitYili): array
    {
        $ref = self::referans($kayitYili);
        $gun = $ref->copy()->subYears(7)->subMonths(1);
        $satirlar = [];
        while ($gun->lte($ref)) {
            $ay = self::ay($gun, $ref);
            if ($ay <= 83) {
                [$anahtar, $baslik] = self::durum($ay);
                $satirlar[$anahtar] ??= [$anahtar, $baslik, $gun->copy(), $gun->copy()];
                $satirlar[$anahtar][3] = $gun->copy();
            }
            $gun->addDay();
        }

        return array_values(array_reverse($satirlar));
    }
}
