<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * 29 Aralık 2026 (kullanıcının talebi): kuruma giden maillerdeki "Kurumuma 360° sanal tur çektirmek istiyorum" düğmesi.
 * Bağlantı imzalıdır (kuruma özel, giriş gerekmez). Açılan sayfada tek düğme vardır; kayıt yalnız düğmeye basınca yazılır,
 * böylece mail programlarının bağlantıyı önceden açması sahte talep oluşturmaz. Talep admin "Tur Talepleri" sayfasına düşer.
 */
class SanalTurCekimController extends Controller
{
    /** Maildeki düğmenin adresi: kuruma özel, süresiz imzalı bağlantı. */
    public static function baglanti(Facility $facility, string $kaynak): string
    {
        return URL::signedRoute('sanal-tur.cekim', ['facility' => $facility->id, 'k' => substr(preg_replace('/[^a-z0-9-]/', '', $kaynak), 0, 40)]);
    }

    /** Mailde davet kutusu gösterilsin mi: turu yok, sağlık kurumu/uzman değil, daha önce çekim istememiş. */
    public static function davetGosterilsin(?Facility $facility): bool
    {
        if (! $facility || ! $facility->exists || $facility->isHealthProvider()) {
            return false;
        }
        if ($facility->slug && is_file(public_path('sanal-tur/'.$facility->slug.'/index.html'))) {
            return false;
        }

        return ! DB::table('sanal_tur_cekim_talepleri')->where('facility_id', $facility->id)->exists();
    }

    /**
     * WhatsApp hazır mesajlarının sonuna eklenen tur daveti (talep iletme, Kurum Davetleri ilk temas ve teklif linki).
     * Davet gösterilmeyecek kurumda boş döner. Aile sayısı gerçektir, sıfırsa yazılmaz.
     */
    public static function whatsappEki(Facility $facility, string $kaynak): string
    {
        if (! self::davetGosterilsin($facility)) {
            return '';
        }
        $aile = SanalTurTalepController::sayi($facility->id);

        return "\n\n360° sanal tur: Aileler kurumunuzu ziyarete gelmeden oda oda gezebilsin."
            .($aile > 0 ? " Kurum sayfanızda {$aile} aile \"Bu kurumu 360° gezmek istiyorum\" dedi." : '')
            ."\nKurumunuza tur çektirmek için: ".self::baglanti($facility, $kaynak)
            ."\nÖrnek tur: ".url('/sanal-tur/kalamis-yasli-bakim-dinlenme-evi-4').'/';
    }

    public function goster(Request $request, int $facility)
    {
        $kurum = Facility::query()->findOrFail($facility);

        return view('public.sanal-tur-cekim', [
            'kurum' => $kurum,
            'gonderAdresi' => $request->fullUrl(),
            'alindi' => (bool) session('tur_cekim_ok'),
            'oncedenVar' => DB::table('sanal_tur_cekim_talepleri')->where('facility_id', $kurum->id)->exists(),
        ]);
    }

    public function kaydet(Request $request, int $facility)
    {
        $kurum = Facility::query()->findOrFail($facility);
        $kaynak = substr(preg_replace('/[^a-z0-9-]/', '', (string) $request->query('k', '')), 0, 40) ?: null;
        $simdi = now();
        $eski = DB::table('sanal_tur_cekim_talepleri')->where('facility_id', $kurum->id)->first();

        if ($eski) {
            DB::table('sanal_tur_cekim_talepleri')->where('id', $eski->id)->update(['tiklama' => $eski->tiklama + 1, 'updated_at' => $simdi]);
        } else {
            DB::table('sanal_tur_cekim_talepleri')->insert([
                'facility_id' => $kurum->id, 'kaynak' => $kaynak, 'tiklama' => 1, 'created_at' => $simdi, 'updated_at' => $simdi,
            ]);
            $yer = trim(($kurum->city?->name ?? '').($kurum->district ? ' / '.$kurum->district : ''), ' /');
            \App\Models\Admin::all()->each(function ($admin) use ($kurum, $yer) {
                try {
                    notify_user($admin, 'tur_cekim_talebi', '360° sanal tur çekim talebi · '.$kurum->name,
                        $kurum->name.($yer ? ' ('.$yer.')' : '').' kurumu maildeki düğmeyle 360° sanal tur çektirmek istediğini bildirdi.'
                        .($kurum->phone ? ' Telefon: '.$kurum->phone : ''),
                        ['facility_id' => $kurum->id]);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Tur çekim talebi bildirimi gönderilemedi: '.$e->getMessage(), ['facility_id' => $kurum->id]);
                }
            });
        }

        return redirect()->to($request->fullUrl())->with('tur_cekim_ok', true);
    }
}
