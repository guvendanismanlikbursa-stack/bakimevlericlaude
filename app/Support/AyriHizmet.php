<?php

namespace App\Support;

/**
 * 22 Aralık 2026 (kullanıcı kararı): üyelikten ayrı satılan hizmetlerin fiyatları (hepsi + KDV).
 *
 * - "Tanıtım videosu", Simya Anaokulu'nda olduğu gibi tur için çekilen 360° karelerden üretilen
 *   yaklaşık 1 dakikalık müzikli videodur; ayrı film çekimi değildir.
 * - Tur ilk yıl yayın ve gömme kodu dahildir. Sonraki yıllar: o yılın güncel TUR fiyatının yarısı
 *   (video yenilenmez, dosya kurumda kalır). Yenilenmeyen tur yayından kalkar (bkz. SanalTurSureKontrol).
 * - Küçük kurum / anaokulu ≈ 20 çekim noktası; büyük kurum / kolej / lise 30+ nokta.
 * Fiyatlar yalnız burada değiştirilir: admin satış formu, kuruma özel teklif sayfası ve süre
 * hatırlatması hep bu sınıfı kullanır.
 */
final class AyriHizmet
{
    public const BOYUTLAR = ['kucuk' => 'Küçük kurum (~20 nokta)', 'buyuk' => 'Büyük kurum (30+ nokta)'];

    public const FIYATLAR = [
        'sanal_tur' => ['kucuk' => 20000, 'buyuk' => 30000],
        'tur_video' => ['kucuk' => 25000, 'buyuk' => 35000],
        'video' => ['kucuk' => 12000, 'buyuk' => 15000],
        'tablet' => ['kucuk' => 3000, 'buyuk' => 3000],
        // 22 Aralık 2026 (kullanıcı kararı): internet sitesi paketleri; alan adı (ör. kurumadi.com) fiyata dahil,
        // sonraki yıllar o yılın güncel paket fiyatının yarısı. "profesyonel" = yalnız internet sitesi.
        'profesyonel' => ['kucuk' => 15000, 'buyuk' => 15000],
        'site_tur' => ['kucuk' => 30000, 'buyuk' => 40000],
        'site_tur_video' => ['kucuk' => 35000, 'buyuk' => 45000],
    ];

    /** Satış formundaki otomatik fiyat (yenileme dahil); bilinmeyen paket için null. */
    public static function fiyat(string $plan, string $boyut = 'kucuk'): ?int
    {
        $boyut = isset(self::BOYUTLAR[$boyut]) ? $boyut : 'kucuk';
        if ($plan === 'tur_yenileme') {
            return self::yenileme($boyut);
        }

        return self::FIYATLAR[$plan][$boyut] ?? null;
    }

    /** Sonraki yıl yayın ücreti: güncel tur fiyatının yarısı. */
    public static function yenileme(string $boyut = 'kucuk'): int
    {
        return (int) round((self::FIYATLAR['sanal_tur'][$boyut] ?? self::FIYATLAR['sanal_tur']['kucuk']) / 2);
    }

    /** Satış formunun fiyat doldurma betiği için tüm tablo. */
    public static function tablo(): array
    {
        $t = [];
        foreach (['sanal_tur', 'tur_video', 'tur_yenileme', 'video', 'tablet', 'profesyonel', 'site_tur', 'site_tur_video'] as $plan) {
            foreach (array_keys(self::BOYUTLAR) as $boyut) {
                $t[$plan][$boyut] = self::fiyat($plan, $boyut);
            }
        }

        return $t;
    }

    public static function tl(int|float $tutar): string
    {
        return number_format($tutar, 0, ',', '.').' TL';
    }
}
