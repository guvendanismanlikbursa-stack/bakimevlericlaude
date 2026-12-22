<?php

namespace App\Support;

use App\Services\GoogleVeriServisi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 22 Aralık 2026: kullanıcının talebi - "Bursa'da sitemiz 24 saatte, 7 günde, ayda, 6 ayda şu kadar gösterilmiş".
 *
 * Google, arayan kişinin ilini vermez; Search Console yalnızca sayfa sayfa gösterim verir. Bu yüzden her sayfa kendi
 * iline bağlanır: kurum / kurum sitesi sayfası → kurumun ili, doktor / doktor sitesi sayfası → doktorun ili, il ve ilçe
 * liste sayfaları → adresteki il. İle bağlanamayan sayfalar (anasayfa, yazılar) city_id = 0 "il dışı" satırına yazılır.
 *
 * Günlük veri google_il_gosterim tablosunda tutulur (7 gün / 1 ay / 6 ay buradan toplanır, Google'a her seferinde
 * gidilmez); son 24 saat saatlik veriden hesaplanıp önbellekte tutulur.
 */
class IlGosterim
{
    public const GERIYE_GUN = 183;

    public const DONEMLER = [7 => 'Son 7 gün', 30 => 'Son 1 ay', 180 => 'Son 6 ay'];

    public const SON24_ANAHTAR = 'google_il_gosterim_son24';

    /** Adreste il slug'ının geldiği liste sayfaları: önek => il slug'ının aranacağı en geç bölüm sırası. */
    private const IL_ONEKLERI = ['uzmanlar' => 1, 'rehber' => 2, 'fiyat-rehberi' => 2, 'tani-rehberi' => 2, 'fiyat-raporu' => 2];

    private ?array $ilSluglari = null;

    public function __construct(private GoogleVeriServisi $g) {}

    /** @return array<string, int> il slug => il id */
    private function iller(): array
    {
        return $this->ilSluglari ??= DB::table('cities')->whereNotNull('slug')->pluck('id', 'slug')->map(fn ($v) => (int) $v)->all();
    }

    /** Adresin yol kısmı (alan adı, sorgu ve sondaki / atılır). */
    public static function yol(string $adres): string
    {
        $yol = (string) (parse_url($adres, PHP_URL_PATH) ?? '');

        return rtrim(rawurldecode($yol), '/') ?: '/';
    }

    /**
     * Yolları ile bağlar (toplu sorgu ile).
     *
     * @param  array<int, string>  $yollar
     * @return array<string, int> yol => il id (0 = il dışı)
     */
    public function eslestir(array $yollar): array
    {
        $iller = $this->iller();
        $sonuc = [];
        $kurum = $kurumSitesi = $doktor = $doktorSitesi = [];
        foreach (array_unique($yollar) as $yol) {
            $p = array_values(array_filter(explode('/', $yol), 'strlen'));
            $sonuc[$yol] = 0;
            if (! $p) {
                continue;
            }
            $ilk = $p[0];
            if ($ilk === 'kurumlar' && isset($p[1])) {
                $kurum[$p[1]][] = $yol;
            } elseif ($ilk === 'siteler' && isset($p[1])) {
                $kurumSitesi[$p[1]][] = $yol;
            } elseif ($ilk === 'doktor' && isset($p[1])) {
                $doktor[$p[1]][] = $yol;
            } elseif ($ilk === 'dr' && isset($p[1])) {
                $doktorSitesi[$p[1]][] = $yol;
            } elseif (isset(self::IL_ONEKLERI[$ilk])) {
                foreach (array_slice($p, 1, self::IL_ONEKLERI[$ilk]) as $parca) {
                    if (isset($iller[$parca])) {
                        $sonuc[$yol] = $iller[$parca];
                        break;
                    }
                }
            } elseif (isset($iller[$ilk])) {
                $sonuc[$yol] = $iller[$ilk];
            }
        }

        $yaz = function (array $slugYol, \Closure $sorgu) use (&$sonuc) {
            foreach (array_chunk(array_keys($slugYol), 500) as $parca) {
                foreach ($sorgu(array_map('strval', $parca)) as $slug => $ilId) {
                    foreach ($slugYol[$slug] ?? [] as $yol) {
                        $sonuc[$yol] = (int) $ilId;
                    }
                }
            }
        };
        // Silinmiş (çöp kutusundaki) kurumlar da sayılır: Google o sayfayı bir süre daha gösterir.
        $yaz($kurum, function (array $sluglar) {
            $bulunan = DB::table('facilities')->whereIn('slug', $sluglar)->whereNotNull('city_id')->pluck('city_id', 'slug')->all();
            $eksik = array_diff($sluglar, array_keys($bulunan));
            if ($eksik) {   // birleştirilen mükerrer kurumların eski adresleri (bkz. facility_slug_redirects)
                $bulunan += DB::table('facility_slug_redirects as r')->join('facilities as f', 'f.id', '=', 'r.facility_id')
                    ->whereIn('r.old_slug', $eksik)->whereNotNull('f.city_id')->pluck('f.city_id', 'r.old_slug')->all();
            }

            return $bulunan;
        });
        $yaz($kurumSitesi, fn (array $sluglar) => DB::table('facility_websites as w')->join('facilities as f', 'f.id', '=', 'w.facility_id')
            ->whereIn('w.slug', $sluglar)->whereNotNull('f.city_id')->pluck('f.city_id', 'w.slug')->all());
        $yaz($doktor, fn (array $sluglar) => DB::table('experts')->whereIn('slug', $sluglar)->whereNotNull('city_id')->pluck('city_id', 'slug')->all());
        $yaz($doktorSitesi, fn (array $sluglar) => DB::table('expert_websites as w')->join('experts as e', 'e.id', '=', 'w.expert_id')
            ->whereIn('w.slug', $sluglar)->whereNotNull('e.city_id')->pluck('e.city_id', 'w.slug')->all());

        return $sonuc;
    }

    /**
     * Search Console satırlarını ile göre toplar.
     *
     * @return array<int, array{gos: int, tik: int}>
     */
    public function ileTopla(array $satirlar, int $sayfaSirasi = 0): array
    {
        $yollar = [];
        foreach ($satirlar as $i => $r) {
            $yollar[$i] = self::yol((string) ($r['keys'][$sayfaSirasi] ?? ''));
        }
        $iller = $this->eslestir(array_values($yollar));
        $toplam = [0 => ['gos' => 0, 'tik' => 0]];
        foreach ($satirlar as $i => $r) {
            $il = $iller[$yollar[$i]] ?? 0;
            $toplam[$il]['gos'] = ($toplam[$il]['gos'] ?? 0) + (int) ($r['impressions'] ?? 0);
            $toplam[$il]['tik'] = ($toplam[$il]['tik'] ?? 0) + (int) ($r['clicks'] ?? 0);
        }

        return $toplam;
    }

    /** Bir sitenin bir gününü Google'dan çekip tabloya yazar (o günün eski kayıtlarının yerine). */
    public function gunuCek(string $site, string $tarih): int
    {
        $iller = $this->ileTopla($this->g->aramaKonsoluSayfalar($site, $tarih, $tarih));
        $simdi = now();
        $kayitlar = [];
        foreach ($iller as $ilId => $v) {
            $kayitlar[] = ['tarih' => $tarih, 'site' => $site, 'city_id' => $ilId, 'gosterim' => $v['gos'], 'tiklama' => $v['tik'],
                'created_at' => $simdi, 'updated_at' => $simdi];
        }
        DB::transaction(function () use ($site, $tarih, $kayitlar) {
            DB::table('google_il_gosterim')->where('site', $site)->where('tarih', $tarih)->delete();
            foreach (array_chunk($kayitlar, 200) as $parca) {
                DB::table('google_il_gosterim')->insert($parca);
            }
        });

        return count($kayitlar);
    }

    /**
     * Eksik günleri doldurur: son 3 gün her seferinde yeniden çekilir (Google son günleri sonradan tamamlar),
     * daha eski günler yalnız tabloda yoksa. $sure saniye dolunca durur, kalan günler bir sonraki çalışmada çekilir.
     *
     * @return array{cekilen: int, kalan: int, hata: array<string, string>}
     */
    public function eksikleriCek(int $geriye = self::GERIYE_GUN, int $sure = 240, ?\Closure $bildir = null): array
    {
        $bitis = microtime(true) + $sure;
        $dun = now()->subDay()->startOfDay();
        $var = DB::table('google_il_gosterim')->where('tarih', '>=', $dun->copy()->subDays($geriye)->toDateString())
            ->select('site', 'tarih')->distinct()->get()
            ->map(fn ($r) => $r->site.'|'.Carbon::parse($r->tarih)->toDateString())->flip()->all();
        $isler = [];
        for ($i = 0; $i < $geriye; $i++) {
            $tarih = $dun->copy()->subDays($i)->toDateString();
            foreach (GoogleVeriServisi::SITELER as $site) {
                if ($i < 3 || ! isset($var[$site.'|'.$tarih])) {
                    $isler[] = [$site, $tarih];
                }
            }
        }
        $cekilen = 0;
        $hata = [];
        foreach ($isler as $n => [$site, $tarih]) {
            if (microtime(true) > $bitis) {
                return ['cekilen' => $cekilen, 'kalan' => count($isler) - $n, 'hata' => $hata];
            }
            if (isset($hata[$site])) {
                continue;   // yetkisi düşen site diğerlerini durdurmasın
            }
            try {
                $this->gunuCek($site, $tarih);
                $cekilen++;
                $bildir && $bildir($site, $tarih);
            } catch (\Throwable $e) {
                $hata[$site] = $e->getMessage();
            }
        }

        return ['cekilen' => $cekilen, 'kalan' => 0, 'hata' => $hata];
    }

    /**
     * Son 24 saat: Google'ın yayınladığı son saate kadar olan 24 saat (Türkiye saati), site site ve il il.
     *
     * @return array{bas: ?string, son: ?string, siteler: array<string, array<int, array{gos: int, tik: int}>>, hata: array<string, string>}
     */
    public function son24Cek(): array
    {
        $trSaat = fn (string $iso) => Carbon::parse($iso)->setTimezone(config('app.timezone'))->format('YmdH');
        $ham = [];
        $hata = [];
        $sonSaat = null;
        foreach (GoogleVeriServisi::SITELER as $site) {
            try {
                $ham[$site] = $this->g->aramaKonsoluSayfalar($site, now()->subDays(3)->toDateString(), now()->toDateString(), true);
            } catch (\Throwable $e) {
                $hata[$site] = $e->getMessage();

                continue;
            }
            foreach ($ham[$site] as $i => $r) {
                $ham[$site][$i]['saat'] = $trSaat((string) $r['keys'][0]);
                if ($sonSaat === null || $ham[$site][$i]['saat'] > $sonSaat) {
                    $sonSaat = $ham[$site][$i]['saat'];
                }
            }
        }
        $bas = $sonSaat ? Carbon::createFromFormat('YmdH', $sonSaat, config('app.timezone'))->subHours(23)->format('YmdH') : null;
        $siteler = [];
        foreach ($ham as $site => $satirlar) {
            $siteler[$site] = $this->ileTopla(array_values(array_filter($satirlar, fn ($r) => $r['saat'] >= $bas && $r['saat'] <= $sonSaat)), 1);
        }
        $veri = ['bas' => $bas, 'son' => $sonSaat, 'siteler' => $siteler, 'hata' => $hata, 'tarih' => now()->toDateTimeString()];
        if ($siteler) {
            Cache::forever(self::SON24_ANAHTAR, $veri);
        }

        return $veri;
    }

    /**
     * İstatistik sayfasındaki tablo.
     *
     * @return array{satirlar: array, il_disi: array, toplam: array, son: ?string, gun_sayisi: int, son24: ?array}
     */
    public function tablo(string $site, ?int $ilId = null): array
    {
        $siteler = $site === 'hepsi' ? GoogleVeriServisi::SITELER : [$site];
        $sonTarih = DB::table('google_il_gosterim')->whereIn('site', $siteler)->max('tarih');
        $bos = fn () => ['son24' => null, 7 => ['gos' => 0, 'tik' => 0], 30 => ['gos' => 0, 'tik' => 0], 180 => ['gos' => 0, 'tik' => 0]];
        $iller = [];
        $gunSayisi = 0;
        if ($sonTarih) {
            $son = Carbon::parse($sonTarih);
            $secim = [];
            $baglar = [];
            foreach (array_keys(self::DONEMLER) as $gun) {
                $secim[] = "sum(case when tarih >= ? then gosterim else 0 end) as gos_$gun, sum(case when tarih >= ? then tiklama else 0 end) as tik_$gun";
                array_push($baglar, $son->copy()->subDays($gun - 1)->toDateString(), $son->copy()->subDays($gun - 1)->toDateString());
            }
            $sorgu = DB::table('google_il_gosterim')->whereIn('site', $siteler)
                ->where('tarih', '>=', $son->copy()->subDays(179)->toDateString())->where('tarih', '<=', $son->toDateString());
            $gunSayisi = (clone $sorgu)->distinct()->count('tarih');
            foreach ($sorgu->selectRaw('city_id, '.implode(', ', $secim), $baglar)->groupBy('city_id')->get() as $r) {
                $iller[(int) $r->city_id] = $bos();
                foreach (array_keys(self::DONEMLER) as $gun) {
                    $iller[(int) $r->city_id][$gun] = ['gos' => (int) $r->{"gos_$gun"}, 'tik' => (int) $r->{"tik_$gun"}];
                }
            }
        }

        $son24 = Cache::get(self::SON24_ANAHTAR);
        if ($son24) {
            foreach ($siteler as $s) {
                foreach ($son24['siteler'][$s] ?? [] as $il => $v) {
                    $iller[$il] ??= $bos();
                    $iller[$il]['son24'] ??= ['gos' => 0, 'tik' => 0];
                    $iller[$il]['son24']['gos'] += $v['gos'];
                    $iller[$il]['son24']['tik'] += $v['tik'];
                }
            }
        }

        $adlar = DB::table('cities')->whereIn('id', array_keys($iller))->pluck('name', 'id')->all();
        $toplam = $bos();
        $satirlar = [];
        foreach ($iller as $il => $v) {
            foreach (['son24', 7, 30, 180] as $d) {
                if ($v[$d] !== null) {
                    $toplam[$d] ??= ['gos' => 0, 'tik' => 0];
                    $toplam[$d]['gos'] += $v[$d]['gos'];
                    $toplam[$d]['tik'] += $v[$d]['tik'];
                }
            }
            if ($il !== 0 && isset($adlar[$il]) && (! $ilId || $ilId === $il)) {
                $satirlar[] = ['id' => $il, 'ad' => $adlar[$il]] + $v;
            }
        }
        usort($satirlar, fn ($a, $b) => [$b[180]['gos'], $b[30]['gos'], $b['son24']['gos'] ?? 0] <=> [$a[180]['gos'], $a[30]['gos'], $a['son24']['gos'] ?? 0]);

        return [
            'satirlar' => $satirlar,
            'il_disi' => ['ad' => 'İl dışı sayfalar'] + ($iller[0] ?? $bos()),
            'toplam' => ['ad' => 'Toplam'] + $toplam,
            'son' => $sonTarih ? Carbon::parse($sonTarih)->toDateString() : null,
            'gun_sayisi' => $gunSayisi,
            'son24' => $son24 ? ['bas' => $son24['bas'], 'son' => $son24['son']] : null,
        ];
    }
}
