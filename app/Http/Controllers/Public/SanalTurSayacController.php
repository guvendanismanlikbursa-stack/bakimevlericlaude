<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 22 Aralık 2026: sanal tur sayacı. Tur sayfasındaki (public/sanal-tur/{slug}/index.html) küçük betik,
 * aynı tarayıcıda günde bir kez buraya haber verir. Botlar sayılmaz. Kaynak (k) bizim sitelerimiz
 * dışındaysa tur kurumun kendi sitesine gömülü açılmıştır (dis_site).
 */
class SanalTurSayacController extends Controller
{
    private const BIZIM_SITELER = ['bakimevleri.com', 'bakimevibul.com', 'bakimeviara.com'];

    public function __invoke(Request $request)
    {
        $slug = (string) $request->input('t', '');
        if (! preg_match('/^[a-z0-9-]{1,190}$/', $slug) || ! is_file(public_path('sanal-tur/'.$slug.'/index.html'))) {
            return response()->noContent();
        }
        $ua = strtolower((string) $request->userAgent());
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|headless|python|curl|wget|preview|lighthouse/', $ua)) {
            return response()->noContent();
        }

        $kaynak = strtolower((string) parse_url((string) $request->input('k', ''), PHP_URL_HOST));
        $kaynak = preg_replace('/^www\./', '', $kaynak);
        $bizim = $kaynak === '' || $kaynak === strtolower($request->getHost())
            || collect(self::BIZIM_SITELER)->contains(fn ($s) => $kaynak === $s || str_ends_with($kaynak, '.'.$s));
        $dis = $bizim ? 0 : 1;

        $simdi = now();
        DB::table('sanal_tur_sayaclari')->upsert(
            [['slug' => $slug, 'tarih' => $simdi->toDateString(), 'toplam' => 1, 'dis_site' => $dis, 'created_at' => $simdi, 'updated_at' => $simdi]],
            ['slug', 'tarih'],
            ['toplam' => DB::raw('toplam + 1'), 'dis_site' => DB::raw('dis_site + '.$dis), 'updated_at' => $simdi]
        );

        return response()->noContent();
    }

    /** Kurum paneli için: bu ayki ve tüm zamanlardaki açılma sayıları. */
    public static function ozet(string $slug): array
    {
        $buAy = DB::table('sanal_tur_sayaclari')->where('slug', $slug)->where('tarih', '>=', now()->startOfMonth()->toDateString())
            ->selectRaw('COALESCE(SUM(toplam),0) t, COALESCE(SUM(dis_site),0) d')->first();
        $tum = (int) DB::table('sanal_tur_sayaclari')->where('slug', $slug)->sum('toplam');

        return ['bu_ay' => (int) $buAy->t, 'bu_ay_dis' => (int) $buAy->d, 'toplam' => $tum];
    }
}
