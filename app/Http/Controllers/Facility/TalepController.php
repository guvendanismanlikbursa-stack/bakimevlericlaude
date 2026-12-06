<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityInterestLead;
use App\Models\FacilityUser;
use App\Support\KurumTalepBildirimi;

/**
 * 6 Aralık 2026 (ücretsiz deneme planı): kurum panelinde "Aile Talepleri".
 * Deneme süresinde (ve denemeden önceki 7 günde) gelen talepler ailenin adı ve telefonuyla TAMAMEN açık
 * (kullanıcı kararı: kurumu üyeliğe teşvik); deneme bittikten sonra gelenler üyeliğe kadar kilitli.
 */
class TalepController extends Controller
{
    public function index()
    {
        $user = FacilityUser::with('facility.city')->findOrFail(session('facility_user_id'));
        $facility = $user->facility;

        // Panel hesabı önceden olan kurum, talepler sayfasına ilk girdiğinde deneme başlar (üye/anlaşmalı hariç).
        if (! $facility->trial_started_at && FacilityInterestLead::where('facility_id', $facility->id)->exists()) {
            KurumTalepBildirimi::denemeyiBaslat($facility);
            $facility->refresh();
        }

        $talepler = FacilityInterestLead::where('facility_id', $facility->id)->latest()->limit(100)->get();
        FacilityInterestLead::whereIn('id', $talepler->filter(fn ($l) => $facility->talepAcikMi($l))->pluck('id'))
            ->whereNull('kurum_goruldu_at')->update(['kurum_goruldu_at' => now()]);

        return view('themes._shared.facility.talepler', [
            'facility' => $facility,
            'talepler' => $talepler,
        ]);
    }
}
