<?php

namespace App\Models\Concerns;

/**
 * 30 Ekim 2026 (kurumlar), 1 Kasım 2026 (doktorlar): çalışma saatleri yardımcıları.
 * Modelde 'opening_hours' (gün adı => saat metni) dizisi olmalı.
 */
trait CalismaSaatleri
{
    // Pazartesi'den Pazar'a sıralı.
    public const GUNLER = ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];

    public const GUN_KISA = ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];

    /**
     * 23 Kasım 2026: admin formundan gelen 7 günlük saatleri kayda hazırlar (doktor + kurum ortak).
     * Hepsi boşsa null (sitede saat görünmez). Bazı günler boşsa "Kapalı" yazılır; çünkü
     * openingHoursRows() eksik günlü kaydı hatalı sayıp tabloyu tamamen gizliyor.
     */
    public static function formdanSaatler(?array $girdi): ?array
    {
        $saatler = [];
        foreach (self::GUNLER as $gun) {
            $saatler[$gun] = trim((string) ($girdi[$gun] ?? ''));
        }
        if (count(array_filter($saatler, fn ($v) => $v !== '')) === 0) {
            return null;
        }

        return array_map(fn ($v) => $v === '' ? 'Kapalı' : self::saatYazimi($v), $saatler);
    }

    /**
     * 21 Aralık 2026: elle "07.30-18.00" ya da "7:30" yazılan saatler "07:30-18:00" biçimine çevrilir;
     * tarayıcıdaki açık/kapalı hesabı yalnız iki noktalı yazımı tanıyor, noktalı saat "Şu an kapalı" görünüyordu.
     */
    private static function saatYazimi(string $deger): string
    {
        return preg_replace_callback('/(?<!\d)(\d{1,2})\s*[.:]\s*(\d{2})(?!\d)/u',
            fn ($m) => str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2], $deger) ?? $deger;
    }

    /**
     * Gün => saat metni (sıralı, sadeleştirilmiş). Veri eksikse ya da 7 günün
     * hepsi "Kapalı" ise (çoğunlukla hatalı kayıt) boş dizi döner.
     *
     * @return array<string, string>
     */
    public function openingHoursRows(): array
    {
        $ham = is_array($this->opening_hours) ? $this->opening_hours : [];
        $satirlar = [];
        foreach (self::GUNLER as $gun) {
            $deger = trim((string) ($ham[$gun] ?? ''));
            if ($deger === '') {
                return [];
            }
            $deger = preg_replace('/\s*[-–—]\s*/u', '–', self::saatYazimi($deger));
            $deger = preg_replace('/\s*,\s*/u', ', ', $deger);
            $satirlar[$gun] = mb_strtolower($deger) === '24 saat açık' ? '24 saat açık' : $deger;
        }
        $kapali = count(array_filter($satirlar, fn ($v) => $v === 'Kapalı'));

        return $kapali === 7 ? [] : $satirlar;
    }

    /** Kart için tek satırlık özet: "Pzt–Cum 08:30–17:30 · Cmt–Paz Kapalı". */
    public function openingHoursSummary(int $enFazlaGrup = 3): ?string
    {
        $satirlar = array_values($this->openingHoursRows());
        if (! $satirlar) {
            return null;
        }
        if (count(array_unique($satirlar)) === 1) {
            return $satirlar[0] === '24 saat açık' ? '7 gün 24 saat açık' : 'Her gün '.$satirlar[0];
        }
        $gruplar = [];
        foreach ($satirlar as $i => $deger) {
            $son = count($gruplar) - 1;
            if ($son >= 0 && $gruplar[$son]['deger'] === $deger) {
                $gruplar[$son]['bitis'] = $i;
            } else {
                $gruplar[] = ['bas' => $i, 'bitis' => $i, 'deger' => $deger];
            }
        }
        $parcalar = array_map(fn ($g) => self::GUN_KISA[$g['bas']].($g['bitis'] > $g['bas'] ? '–'.self::GUN_KISA[$g['bitis']] : '').' '.$g['deger'], $gruplar);
        if (count($parcalar) > $enFazlaGrup) {
            return implode(' · ', array_slice($parcalar, 0, $enFazlaGrup)).' …';
        }

        return implode(' · ', $parcalar);
    }
}
