<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FacilityClaim;
use App\Models\KurumMailKaydi;
use Illuminate\Http\Request;

/**
 * 14 Aralık 2026 (kullanıcının talebi): aylık kurum mailleri ayrıntı sayfası. Ana sayfadaki kartın kutuları
 * (gönderilen / açan / tıklayan / başvuran / gönderilemeyen) buraya filtreli gelir; liste 25'li sayfalanır.
 */
class KurumMailController extends Controller
{
    public const FILTRELER = [
        'gonderilen' => 'Gönderilen',
        'acan' => 'Açan (yaklaşık)',
        'tiklayan' => '"Sahiplen / Üye Ol"a tıklayan',
        'basvuran' => 'Sonra sahiplenme başvurusu yapan',
        'hata' => 'Gönderilemeyen',
    ];

    public function index(Request $request)
    {
        $aylar = KurumMailKaydi::aylik()->select('ay')->distinct()->orderByDesc('ay')->pluck('ay');
        $ay = $aylar->contains($request->query('ay')) ? $request->query('ay') : $aylar->first();
        $filtre = array_key_exists($request->query('filtre'), self::FILTRELER) ? $request->query('filtre') : 'gonderilen';
        $q = trim((string) $request->query('q'));

        $basvuranIdleri = $ay ? self::basvuranKurumlar($ay) : [];
        $sorgu = fn () => KurumMailKaydi::aylik()->where('ay', $ay);
        $uygula = function ($s, string $f) use ($basvuranIdleri) {
            return match ($f) {
                'acan' => $s->whereNotNull('gonderildi_at')->whereNotNull('acildi_at'),
                'tiklayan' => $s->whereNotNull('gonderildi_at')->whereNotNull('tiklandi_at'),
                'basvuran' => $s->whereNotNull('gonderildi_at')->whereIn('facility_id', $basvuranIdleri ?: [0]),
                'hata' => $s->whereNotNull('hata'),
                default => $s->whereNotNull('gonderildi_at'),
            };
        };
        $sayilar = [];
        foreach (array_keys(self::FILTRELER) as $f) {
            $sayilar[$f] = $f === 'basvuran' ? count($basvuranIdleri) : $uygula($sorgu(), $f)->count();
        }

        $liste = $uygula($sorgu(), $filtre)
            ->when($q !== '', fn ($s) => $s->whereHas('facility', fn ($w) => $w->where('name', 'like', '%'.$q.'%')))
            ->with(['facility:id,name,slug,is_claimed,claimed_at,city_id,district,phone', 'facility.city:id,name'])
            ->orderByRaw($filtre === 'tiklayan' ? 'tiklandi_at desc' : ($filtre === 'acan' ? 'acildi_at desc' : 'id asc'))
            ->paginate(25)->withQueryString();

        $basvurular = FacilityClaim::whereIn('facility_id', $liste->pluck('facility_id'))->orderByDesc('id')->get(['id', 'facility_id', 'status', 'created_at'])->groupBy('facility_id');

        return view('admin.kurum-mailleri.index', compact('aylar', 'ay', 'filtre', 'q', 'sayilar', 'liste', 'basvurular', 'basvuranIdleri'));
    }

    /** Ayın mailinden SONRA sahiplenme başvurusu yapan ya da sahiplenen kurumların kimlikleri (ana sayfa kartıyla aynı kural). */
    public static function basvuranKurumlar(string $ay): array
    {
        $gonderilen = KurumMailKaydi::aylik()->where('ay', $ay)->whereNotNull('gonderildi_at')
            ->with('facility:id,is_claimed,claimed_at')->get(['id', 'facility_id', 'gonderildi_at']);
        if ($gonderilen->isEmpty()) {
            return [];
        }
        $basvuru = FacilityClaim::whereIn('facility_id', $gonderilen->pluck('facility_id'))
            ->where('created_at', '>=', $gonderilen->min('gonderildi_at'))->pluck('facility_id')->flip();

        return $gonderilen->filter(fn ($k) => isset($basvuru[$k->facility_id])
            || ($k->facility?->is_claimed && $k->facility->claimed_at && $k->facility->claimed_at->gte($k->gonderildi_at)))
            ->pluck('facility_id')->unique()->values()->all();
    }
}
