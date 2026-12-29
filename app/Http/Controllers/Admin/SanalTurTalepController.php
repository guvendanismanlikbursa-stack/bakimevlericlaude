<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// 27 Aralık 2026 (kullanıcının talebi): ailelerin en çok 360° sanal tur istediği kurumlar.
// Telefon bırakan aileler tur eklendiğinde elle aranır; buradan otomatik mesaj gitmez.
class SanalTurTalepController extends Controller
{
    public function index(Request $request)
    {
        $gruplar = DB::table('sanal_tur_talepleri')
            ->selectRaw('facility_id, COUNT(*) as toplam, SUM(CASE WHEN telefon IS NOT NULL THEN 1 ELSE 0 END) as telefonlu, MAX(created_at) as son')
            ->groupBy('facility_id')->orderByDesc('toplam')->orderByDesc('son')->limit(300)->get();
        $okullar = Facility::query()->with('city')->whereIn('id', $gruplar->pluck('facility_id'))->get()->keyBy('id');
        $telefonlar = DB::table('sanal_tur_talepleri')->whereIn('facility_id', $gruplar->pluck('facility_id'))->whereNotNull('telefon')
            ->orderByDesc('created_at')->get(['facility_id', 'telefon', 'created_at'])->groupBy('facility_id');

        $ozet = [
            'talep' => (int) DB::table('sanal_tur_talepleri')->count(),
            'okul' => (int) DB::table('sanal_tur_talepleri')->distinct()->count('facility_id'),
            'telefon' => (int) DB::table('sanal_tur_talepleri')->whereNotNull('telefon')->count(),
            'bu_ay' => (int) DB::table('sanal_tur_talepleri')->where('created_at', '>=', now()->startOfMonth())->count(),
        ];

        // 29 Aralık 2026: kurumların maildeki düğmeyle gönderdiği 360° tur çekimi talepleri (en yeni başta).
        $cekimler = DB::table('sanal_tur_cekim_talepleri')->orderByDesc('created_at')->limit(300)->get();
        $cekimKurumlari = Facility::query()->with('city')->whereIn('id', $cekimler->pluck('facility_id'))->get()->keyBy('id');

        return view('admin.tur-talepleri.index', compact('gruplar', 'okullar', 'telefonlar', 'ozet', 'cekimler', 'cekimKurumlari'));
    }
}
