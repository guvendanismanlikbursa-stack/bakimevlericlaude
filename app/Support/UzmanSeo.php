<?php

namespace App\Support;

use App\Models\Expert;

/**
 * 16 Aralık 2026 (kullanıcının talebi: "ilk sayfada üstlerde görünmek"): doktor sayfası başlık ve açıklaması.
 * Eskiden ad büyük harfle ve şehir iki kez yazılıyordu ("DİŞ HEKİMİ NAZLI KOLCAN – Nevşehir Diş Hekimi | Nevşehir");
 * 6-10. sırada olmasına rağmen tıklanma %0,1-1 idi. Artık ad düzgün yazılır, tekrar yok, aranan bilgi (adres/telefon/saat) başlıkta.
 * Tanıtım/üstünlük ifadesi yok (hekim reklam yasağı) - yalnız tarafsız rehber bilgisi.
 */
class UzmanSeo
{
    /** Tamamı büyük ya da tamamı küçük yazılmış adı Türkçe kurala göre baş harfleri büyük yazar. */
    public static function duzgunYazim(string $ad): string
    {
        $ad = trim(preg_replace('/\s+/u', ' ', $ad));
        $tumKucuk = preg_match('/\p{Ll}{3}/u', $ad) && ! preg_match('/\p{Lu}/u', $ad);
        $tumBuyuk = preg_match('/\p{Lu}{3}/u', $ad) && $ad === mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $ad), 'UTF-8');
        if (! $tumKucuk && ! $tumBuyuk) {
            return $ad;
        }
        $kucuk = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $ad), 'UTF-8');
        $ad = preg_replace_callback('/(?<!\p{L})\p{L}/u', fn ($m) => $m[0] === 'i' ? 'İ' : ($m[0] === 'ı' ? 'I' : mb_strtoupper($m[0], 'UTF-8')), $kucuk);
        $ad = preg_replace_callback('/(?<=\s)(Ve|İle)(?=\s)/u', fn ($m) => ['Ve' => 've', 'İle' => 'ile'][$m[1]], $ad);

        return preg_replace_callback('/\b(Dr|Dt|Uzm|Op|Prof|Doç|Fzt)\b\.?/u', fn ($m) => $m[1].'.', $ad);
    }

    private static function sade(string $s): string
    {
        return mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $s), 'UTF-8');
    }

    public static function ad(Expert $e): string
    {
        return self::duzgunYazim(trim($e->title.' '.$e->name));
    }

    public static function baslik(Expert $e, $city): string
    {
        $ad = self::ad($e);
        $brans = self::duzgunYazim((string) ($e->branch_label ?: $e->branch ?: ''));
        if ($brans !== '' && str_contains(self::sade($ad), self::sade($brans))) {
            $brans = '';
        }
        $il = $city->name ?? '';
        $ilce = (string) $e->district;
        $yerler = array_values(array_unique(array_filter([
            $ilce && $il && ! str_contains(self::sade($ad), self::sade($ilce)) ? $ilce.', '.$il : null,
            $il && ! str_contains(self::sade($ad), self::sade($il)) ? $il : null,
            $ilce && ! str_contains(self::sade($ad), self::sade($ilce)) ? $ilce : null,
        ])));
        $adaylar = [];
        foreach ($yerler ?: [''] as $yer) {
            $orta = trim($brans.($brans && $yer ? ', ' : '').$yer);
            foreach ([': Adres, Telefon ve Saatler', ': Adres ve Telefon', ': Telefon', ''] as $ek) {
                $adaylar[] = $ad.($orta !== '' ? ' – '.$orta : '').$ek;
            }
        }
        foreach ($yerler ?: [''] as $yer) {
            foreach ([': Adres ve Telefon', ''] as $ek) {
                $adaylar[] = $ad.($yer !== '' ? ' – '.$yer : '').$ek;
            }
        }
        foreach ($adaylar as $a) {
            if (mb_strlen($a) <= 60) {
                return $a;
            }
        }
        // Ad çok uzunsa ("X - Y | Özel Sağlık Meslek Hizmet Birimi") ilk bölümü ile yeniden denenir; sayfadaki ad değişmez.
        $kisa = trim(preg_split('/\s+[|\-–]\s+/u', $ad)[0] ?? '');
        if ($kisa !== '' && $kisa !== $ad && mb_strlen($kisa) >= 8) {
            foreach ($yerler ?: [''] as $yer) {
                foreach ([': Adres ve Telefon', ''] as $ek) {
                    $a = $kisa.($yer !== '' ? ' – '.$yer : '').$ek;
                    if (mb_strlen($a) <= 60) {
                        return $a;
                    }
                }
            }
        }

        return $ad;
    }

    public static function aciklama(Expert $e, $city): string
    {
        $ad = self::ad($e);
        $yer = trim(($e->district ? $e->district.', ' : '').($city->name ?? ''), ', ');
        $brans = $e->branch_label ?: $e->branch;
        $saat = method_exists($e, 'openingHoursSummary') ? $e->openingHoursSummary(3) : null;
        $saat = $saat ? preg_replace('/\s*…$/u', '', $saat) : null;
        // Google ~155 karakterden sonrasını keser: önce aranan bilgi (yer, adres/telefon), saatler sonda; sığmayan parça eklenmez.
        $bransK = $brans ? ' '.mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $brans), 'UTF-8') : '';
        $metin = $ad.($yer ? ' – '.$yer : '').$bransK.'.';
        if (mb_strlen($metin) > 110) {
            $kisa = trim(preg_split('/\s+[|\-–]\s+/u', $ad)[0] ?? $ad);
            $metin = $kisa.($yer ? ' – '.$yer : '').$bransK.'.';
        }
        foreach (array_filter(['Adres, telefon ve yol tarifi.', $saat ? 'Çalışma saatleri: '.$saat.'.' : null]) as $parca) {
            if (mb_strlen($metin.' '.$parca) <= 158) {
                $metin .= ' '.$parca;
            }
        }

        return $metin;
    }
}
