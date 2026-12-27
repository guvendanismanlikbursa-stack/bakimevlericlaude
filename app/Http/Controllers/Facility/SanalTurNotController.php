<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\SanalTurEkController;
use App\Models\FacilityUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// 27 Aralık 2026 (kullanıcının talebi): kurum, sanal turundaki odalar için kısa açıklama yazar.
// Turda "kurum beyanı" etiketiyle gösterilir; boş bırakılan oda için not silinir.
class SanalTurNotController extends Controller
{
    public function store(Request $request)
    {
        $facility = FacilityUser::findOrFail(session('facility_user_id'))->facility;
        abort_unless($facility && is_file(public_path('sanal-tur/'.$facility->slug.'/index.html')), 404);
        $request->validate(['not' => ['array'], 'not.*' => ['nullable', 'string', 'max:300']], ['not.*.max' => 'Her açıklama en fazla 300 karakter olabilir.']);

        $gecerli = array_flip(array_column(SanalTurEkController::noktalar($facility->slug), 'id'));
        $simdi = now();
        foreach ((array) $request->input('not', []) as $nokta => $metin) {
            $nokta = (string) $nokta;
            if (! isset($gecerli[$nokta])) {
                continue;
            }
            $metin = trim(strip_tags((string) $metin));
            if ($metin === '') {
                DB::table('sanal_tur_notlari')->where('facility_id', $facility->id)->where('nokta', $nokta)->delete();
                continue;
            }
            DB::table('sanal_tur_notlari')->upsert(
                [['facility_id' => $facility->id, 'nokta' => $nokta, 'metin' => $metin, 'created_at' => $simdi, 'updated_at' => $simdi]],
                ['facility_id', 'nokta'], ['metin' => $metin, 'updated_at' => $simdi]
            );
        }

        return redirect(route('facility.dashboard').'#tur-notlari')->with('success', 'Tur açıklamalarınız kaydedildi.');
    }
}
