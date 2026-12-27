<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 27 Aralık 2026 (kullanıcının talebi): turu olmayan kurumun sayfasındaki "Bu kurumu 360° gezmek istiyorum" düğmesi.
 * Gerçek sayı tutulur: aynı tarayıcı/IP aynı kurum için bir kez sayılır, botlar ve gizli tuzak alanını dolduranlar sayılmaz.
 * Telefon isteğe bağlıdır; yazılırsa KVKK onayı zorunludur. Kuruma ya da aileye otomatik mesaj gitmez.
 */
class SanalTurTalepController extends Controller
{
    public function store(Request $request)
    {
        $facility = Facility::query()->where('is_published', true)->find((int) $request->input('facility_id'));
        if (! $facility) {
            return $this->yanit($request, 0, 'Kurum bulunamadı.', 422);
        }
        $ua = strtolower((string) $request->userAgent());
        $bot = $ua === '' || preg_match('/bot|crawl|spider|slurp|headless|python|curl|wget|preview|lighthouse/', $ua);
        // Gizli tuzak alanı: gerçek ziyaretçi görmez, doldurulmuşsa otomatik gönderimdir.
        if ($bot || filled($request->input('web_adresi'))) {
            return $this->yanit($request, self::sayi($facility->id), 'Talebiniz alındı.');
        }

        $telefon = preg_replace('/\D+/', '', (string) $request->input('telefon', ''));
        if ($telefon !== '') {
            if (str_starts_with($telefon, '90') && strlen($telefon) === 12) {
                $telefon = substr($telefon, 2);
            }
            if (strlen($telefon) === 10) {
                $telefon = '0'.$telefon;
            }
            if (! preg_match('/^0[2-5]\d{9}$/', $telefon)) {
                return $this->yanit($request, self::sayi($facility->id), 'Telefon numarasını 05xx xxx xx xx biçiminde yazın.', 422);
            }
            if (! $request->boolean('kvkk_onay')) {
                return $this->yanit($request, self::sayi($facility->id), 'Telefonunuzu kaydedebilmemiz için onay kutusunu işaretleyin.', 422);
            }
        }

        $iz = hash('sha256', $request->ip().'|'.$ua.'|'.config('app.key'));
        $simdi = now();
        $eski = DB::table('sanal_tur_talepleri')->where('facility_id', $facility->id)->where('iz', $iz)->first();
        if ($eski) {
            // Aynı kişi daha önce istemiş: sayı artmaz, yalnız sonradan telefon bıraktıysa eklenir.
            if ($telefon !== '' && $eski->telefon !== $telefon) {
                DB::table('sanal_tur_talepleri')->where('id', $eski->id)->update(['telefon' => $telefon, 'kvkk_onay' => true, 'updated_at' => $simdi]);
            }
        } else {
            DB::table('sanal_tur_talepleri')->insert([
                'facility_id' => $facility->id, 'telefon' => $telefon !== '' ? $telefon : null, 'kvkk_onay' => $telefon !== '',
                'iz' => $iz, 'created_at' => $simdi, 'updated_at' => $simdi,
            ]);
        }

        $mesaj = $telefon !== '' ? 'Teşekkürler! Tur eklendiğinde sizi bilgilendireceğiz.' : 'Teşekkürler! Talebiniz kuruma iletilecek.';

        return $this->yanit($request, self::sayi($facility->id), $mesaj);
    }

    /** Bir kurum için toplam gerçek talep sayısı. */
    public static function sayi(int $facilityId): int
    {
        return (int) DB::table('sanal_tur_talepleri')->where('facility_id', $facilityId)->count();
    }

    private function yanit(Request $request, int $sayi, string $mesaj, int $kod = 200)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $kod === 200, 'sayi' => $sayi, 'mesaj' => $mesaj], $kod);
        }

        return back()->with($kod === 200 ? 'tur_talep_ok' : 'tur_talep_hata', $mesaj);
    }
}
