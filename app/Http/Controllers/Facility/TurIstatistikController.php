<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\SanalTurCekimController;
use App\Http\Controllers\Public\SanalTurEkController;
use App\Http\Controllers\Public\SanalTurTalepController;
use App\Models\FacilityUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 31 Aralık 2026 (kullanıcının talebi): kurum panelinde "360° Tur İstatistikleri" sayfası.
 * Turu olan kurum admin ekranındaki raporun aynısını yalnız kendi turu için görür.
 * Turu olmayan kurum örnek görünümü, açıklamayı ve "360° Tur Çekimi Talep Et" düğmesini görür (tura özendirme).
 */
class TurIstatistikController extends Controller
{
    private const GUNLER = [7, 30, 90];

    public function index(Request $request)
    {
        $facility = FacilityUser::with('facility.city')->findOrFail(session('facility_user_id'))->facility;
        abort_unless($facility && ! $facility->isHealthProvider(), 404);
        $turVar = $facility->slug && is_file(public_path('sanal-tur/'.$facility->slug.'/index.html'));
        $gun = (int) $request->query('gun', 30);
        $gun = in_array($gun, self::GUNLER, true) ? $gun : 30;

        return view('themes._shared.facility.tur-istatistik', [
            'facility' => $facility,
            'turVar' => $turVar,
            'gun' => $gun,
            'gunler' => self::GUNLER,
            'r' => $turVar ? SanalTurEkController::rapor($facility->slug, $gun) : null,
            'aileIstegi' => $turVar ? 0 : SanalTurTalepController::sayi($facility->id),
            'talepVar' => ! $turVar && DB::table('sanal_tur_cekim_talepleri')->where('facility_id', $facility->id)->exists(),
        ]);
    }

    public function talep()
    {
        $facility = FacilityUser::with('facility.city')->findOrFail(session('facility_user_id'))->facility;
        abort_unless($facility && ! $facility->isHealthProvider(), 404);
        SanalTurCekimController::talepKaydet($facility, 'panel-tur-istatistik');

        return redirect(brand_route('facility.tur-istatistik'))->with('success', 'Talebiniz alındı. Ekibimiz sizi arayıp çekim gününü birlikte planlayacak.');
    }
}
