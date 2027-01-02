<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 27 Aralık 2026 (kullanıcının talebi): sanal turun içindeki ek özellikler.
 * - bilgi: tur açılınca kurumun adı, sayfası, iletişim düğmeleri (kurum sayfasındaki kuralla aynı) ve kurumun oda notları.
 * - olay: hangi oda kaç kez ve kaç saniye görüldü; turdan aranma / WhatsApp / bilgi isteme sayısı. Botlar sayılmaz.
 * - 28 Aralık 2026: ziyaret özeti (süre, gezilen bölüm, kapatılan bölüm, cihaz, nereden) ve rapor(); kişi bilgisi tutulmaz.
 */
class SanalTurEkController extends Controller
{
    private const ILETISIM = ['ara', 'whatsapp', 'bilgi'];

    public const KAYNAKLAR = ['site', 'arama', 'gomulu', 'dogrudan', 'diger'];

    public function bilgi(string $slug)
    {
        $facility = $this->okul($slug);
        if (! $facility) {
            return response()->json(['ok' => false], 404);
        }
        $notlar = DB::table('sanal_tur_notlari')->where('facility_id', $facility->id)->pluck('metin', 'nokta');

        return response()->json([
            'ok' => true,
            'okul' => $facility->name,
            'sayfa' => brand_route('facilities.show', ['slug' => $facility->slug]),
            'telefon' => facility_public_contact_phone($facility) ?: null,
            'whatsapp' => facility_public_whatsapp_url($facility) ?: null,
            'notlar' => (object) $notlar->all(),
        ])->header('Cache-Control', 'public, max-age=60');
    }

    public function olay(Request $request)
    {
        $slug = (string) $request->input('t', '');
        if (! preg_match('/^[a-z0-9-]{1,190}$/', $slug) || ! is_file(public_path('sanal-tur/'.$slug.'/index.html'))) {
            return response()->noContent();
        }
        $ua = strtolower((string) $request->userAgent());
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|headless|python|curl|wget|preview|lighthouse/', $ua)) {
            return response()->noContent();
        }
        $simdi = now();
        $tarih = $simdi->toDateString();

        $tur = (string) $request->input('i', '');
        if (in_array($tur, self::ILETISIM, true)) {
            DB::table('sanal_tur_sayaclari')->upsert(
                [['slug' => $slug, 'tarih' => $tarih, 'toplam' => 0, 'dis_site' => 0, $tur => 1, 'created_at' => $simdi, 'updated_at' => $simdi]],
                ['slug', 'tarih'],
                [$tur => DB::raw($tur.' + 1'), 'updated_at' => $simdi]
            );
        }

        $gecerli = array_flip(array_column(self::noktalar($slug), 'id'));
        $this->oturumYaz($request, $slug, $tarih, $gecerli, $ua);

        $noktalar = json_decode((string) $request->input('n', ''), true);
        if (is_array($noktalar)) {
            $satirlar = [];
            foreach (array_slice($noktalar, 0, 80, true) as $id => $d) {
                $id = (string) $id;
                if (! isset($gecerli[$id]) || ! is_array($d)) {
                    continue;
                }
                $kez = max(0, min(20, (int) ($d[0] ?? 0)));
                $sn = max(0, min(1800, (int) ($d[1] ?? 0)));
                if ($kez === 0 && $sn === 0) {
                    continue;
                }
                $satirlar[] = ['slug' => $slug, 'tarih' => $tarih, 'nokta' => $id, 'gorulme' => $kez, 'sure_sn' => $sn, 'created_at' => $simdi, 'updated_at' => $simdi];
            }
            foreach ($satirlar as $s) {
                DB::table('sanal_tur_nokta_sayaclari')->upsert([$s], ['slug', 'tarih', 'nokta'], [
                    'gorulme' => DB::raw('gorulme + '.$s['gorulme']), 'sure_sn' => DB::raw('sure_sn + '.$s['sure_sn']), 'updated_at' => $simdi,
                ]);
            }
        }

        return response()->noContent();
    }

    /** Ziyaret özeti: aynı açılıştan gelen her gönderimde süre ve bölüm sayısının en büyüğü, son bölüm güncellenir. */
    private function oturumYaz(Request $request, string $slug, string $tarih, array $gecerli, string $ua): void
    {
        $oturum = (string) $request->input('o', '');
        if (! preg_match('/^[a-z0-9]{12,24}$/', $oturum)) {
            return;
        }
        $sn = max(0, min(7200, (int) $request->input('s', 0)));
        $bolum = max(0, min(500, (int) $request->input('b', 0)));
        $son = (string) $request->input('x', '');
        $son = isset($gecerli[$son]) ? $son : null;
        $simdi = now();
        $var = DB::table('sanal_tur_oturumlari')->where('oturum', $oturum)->first(['id', 'slug', 'sure_sn', 'bolum', 'son_nokta']);
        if ($var) {
            if ($var->slug === $slug) {
                DB::table('sanal_tur_oturumlari')->where('id', $var->id)->update(['sure_sn' => max((int) $var->sure_sn, $sn),
                    'bolum' => max((int) $var->bolum, $bolum), 'son_nokta' => $son ?? $var->son_nokta, 'updated_at' => $simdi]);
            }

            return;
        }
        $kaynak = (string) $request->input('r', '');
        $cihaz = preg_match('/ipad|tablet|android(?!.*mobile)/', $ua) ? 'tablet' : (preg_match('/mobi|iphone|android/', $ua) ? 'mobil' : 'masaustu');
        DB::table('sanal_tur_oturumlari')->insertOrIgnore(['slug' => $slug, 'oturum' => $oturum, 'tarih' => $tarih, 'cihaz' => $cihaz,
            'kaynak' => in_array($kaynak, self::KAYNAKLAR, true) ? $kaynak : 'diger', 'sure_sn' => $sn, 'bolum' => $bolum, 'son_nokta' => $son,
            'created_at' => $simdi, 'updated_at' => $simdi]);
    }

    /**
     * 28 Aralık 2026: kurum paneli ve admin için son $gun günün tur raporu (gerçek sayılar).
     * kisi: turu açan kişi (aynı tarayıcı günde 1 kez); ziyaret: açılış; süre/bölüm/cihaz/kaynak/çıkış ziyaret özetinden.
     */
    public static function rapor(string $slug, int $gun = 30): array
    {
        $gun = max(1, min(365, $gun));
        $bas = now()->subDays($gun - 1)->toDateString();
        $adlar = collect(self::noktalar($slug))->pluck('ad', 'id');
        $say = DB::table('sanal_tur_sayaclari')->where('slug', $slug)->where('tarih', '>=', $bas)
            ->selectRaw('COALESCE(SUM(toplam),0) t, COALESCE(SUM(dis_site),0) d, COALESCE(SUM(ara),0) a, COALESCE(SUM(whatsapp),0) w, COALESCE(SUM(bilgi),0) b')->first();
        $odalar = DB::table('sanal_tur_nokta_sayaclari')->where('slug', $slug)->where('tarih', '>=', $bas)
            ->selectRaw('nokta, SUM(gorulme) g, SUM(sure_sn) s')->groupBy('nokta')->orderByDesc('g')->get()
            ->filter(fn ($r) => isset($adlar[$r->nokta]))
            ->map(fn ($r) => ['ad' => $adlar[$r->nokta], 'gorulme' => (int) $r->g, 'ort_sn' => $r->g > 0 ? (int) round($r->s / $r->g) : 0])->values()->all();
        $ot = fn () => DB::table('sanal_tur_oturumlari')->where('slug', $slug)->where('tarih', '>=', $bas);
        $ziyaret = $ot()->count();
        $sureli = $ot()->where('sure_sn', '>', 0);
        $dagilim = fn (string $alan) => $ot()->selectRaw($alan.' a, COUNT(*) c')->groupBy($alan)->orderByDesc('c')->pluck('c', 'a')->map(fn ($c) => (int) $c)->all();
        $cikis = $ot()->whereNotNull('son_nokta')->selectRaw('son_nokta, COUNT(*) c')->groupBy('son_nokta')->orderByDesc('c')->limit(3)->get()
            ->filter(fn ($r) => isset($adlar[$r->son_nokta]))->map(fn ($r) => ['ad' => $adlar[$r->son_nokta], 'adet' => (int) $r->c])->values()->all();
        $gunler = DB::table('sanal_tur_sayaclari')->where('slug', $slug)->where('tarih', '>=', $bas)->pluck('toplam', 'tarih');
        // 2 Ocak 2027 (kullanıcının talebi: "düzeltmeden önce gelen istatistikleri de eklemelisin"): ziyaret özeti olmayan
        // günlerde (28 Aralık 2026 öncesi) süre ve bölüm, o günün oda sayaçlarından hesaplanır: toplam oda süresi ve gezilen
        // farklı bölüm sayısı, o gün turu açan kişi sayısına bölünür. Uydurma sayı yoktur, yalnız kaydedilmiş süreler kullanılır.
        $ozetliGunler = $ot()->distinct()->pluck('tarih')->all();
        $eski = DB::table('sanal_tur_nokta_sayaclari')->where('slug', $slug)->where('tarih', '>=', $bas)->whereNotIn('tarih', $ozetliGunler ?: [''])
            ->selectRaw('tarih, SUM(sure_sn) s, COUNT(DISTINCT nokta) b')->groupBy('tarih')->get()
            ->map(fn ($r) => ['s' => (int) $r->s, 'b' => (int) $r->b, 'kisi' => max(1, (int) ($gunler[$r->tarih] ?? 1))]);
        $eskiSn = $eski->sum('s');
        $eskiKisi = $eski->where('s', '>', 0)->sum('kisi');
        $sureliSay = (clone $sureli)->count();
        $ortSn = ($sureliSay + $eskiKisi) > 0 ? (int) round(((float) (clone $sureli)->sum('sure_sn') + $eskiSn) / ($sureliSay + $eskiKisi)) : 0;
        $bolumlu = $ot()->where('bolum', '>', 0);
        $bolumSay = (clone $bolumlu)->count() + $eski->sum('kisi');
        $ortBolum = $bolumSay > 0 ? round(((float) (clone $bolumlu)->sum('bolum') + $eski->sum('b')) / $bolumSay, 1) : 0;
        $seri = [];
        for ($i = $gun - 1; $i >= 0; $i--) {
            $t = now()->subDays($i)->toDateString();
            $seri[$t] = (int) ($gunler[$t] ?? 0);
        }

        return [
            'gun' => $gun, 'kisi' => (int) $say->t, 'dis_site' => (int) $say->d, 'ziyaret' => $ziyaret,
            'ort_sn' => $ortSn, 'ort_bolum' => $ortBolum,
            'ara' => (int) $say->a, 'whatsapp' => (int) $say->w, 'bilgi' => (int) $say->b,
            'odalar' => $odalar, 'cikis' => $cikis, 'cihaz' => $dagilim('cihaz'), 'kaynak' => $dagilim('kaynak'), 'seri' => $seri,
        ];
    }

    /** Turun noktaları (id, ad, kat): public/sanal-tur/{slug}/tur-verisi.js içinden okunur. */
    public static function noktalar(string $slug): array
    {
        static $onbellek = [];
        if (isset($onbellek[$slug])) {
            return $onbellek[$slug];
        }
        $yol = public_path('sanal-tur/'.$slug.'/tur-verisi.js');
        $liste = [];
        if (is_file($yol)) {
            $metin = (string) file_get_contents($yol);
            $bas = strpos($metin, '{');
            $son = strrpos($metin, '}');
            $veri = $bas !== false && $son !== false ? json_decode(substr($metin, $bas, $son - $bas + 1), true) : null;
            foreach (($veri['points'] ?? []) as $p) {
                if (isset($p['id'])) {
                    $liste[] = ['id' => (string) $p['id'], 'ad' => (string) ($p['name'] ?? $p['id']), 'kat' => (string) ($p['floor'] ?? '')];
                }
            }
        }

        return $onbellek[$slug] = $liste;
    }

    /** Kurum paneli için bu ayın oda istatistiği ve turdan gelen iletişim sayıları. */
    public static function istatistik(string $slug): array
    {
        $bas = now()->startOfMonth()->toDateString();
        $adlar = collect(self::noktalar($slug))->pluck('ad', 'id');
        $odalar = DB::table('sanal_tur_nokta_sayaclari')->where('slug', $slug)->where('tarih', '>=', $bas)
            ->selectRaw('nokta, SUM(gorulme) g, SUM(sure_sn) s')->groupBy('nokta')->orderByDesc('g')->limit(10)->get()
            ->map(fn ($r) => ['ad' => $adlar[$r->nokta] ?? $r->nokta, 'gorulme' => (int) $r->g, 'ort_sn' => $r->g > 0 ? (int) round($r->s / $r->g) : 0])->all();
        $il = DB::table('sanal_tur_sayaclari')->where('slug', $slug)->where('tarih', '>=', $bas)
            ->selectRaw('COALESCE(SUM(ara),0) a, COALESCE(SUM(whatsapp),0) w, COALESCE(SUM(bilgi),0) b')->first();

        return ['odalar' => $odalar, 'ara' => (int) $il->a, 'whatsapp' => (int) $il->w, 'bilgi' => (int) $il->b];
    }

    private function okul(string $slug): ?Facility
    {
        if (! preg_match('/^[a-z0-9-]{1,190}$/', $slug) || ! is_file(public_path('sanal-tur/'.$slug.'/index.html'))) {
            return null;
        }

        return Facility::query()->where('slug', $slug)->where('is_published', true)->first();
    }
}
