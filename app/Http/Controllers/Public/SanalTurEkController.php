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
 */
class SanalTurEkController extends Controller
{
    private const ILETISIM = ['ara', 'whatsapp', 'bilgi'];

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

        $noktalar = json_decode((string) $request->input('n', ''), true);
        if (is_array($noktalar)) {
            $gecerli = array_flip(array_column(self::noktalar($slug), 'id'));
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
