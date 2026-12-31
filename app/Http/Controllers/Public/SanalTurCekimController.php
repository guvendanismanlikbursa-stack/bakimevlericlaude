<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 29 Aralık 2026 (kullanıcının talebi): kuruma giden maillerdeki ve WhatsApp mesajlarındaki
 * "Kurumuma 360° sanal tur çektirmek istiyorum" bağlantısı. Bağlantı kuruma özeldir, giriş gerekmez.
 * Açılan sayfada tek düğme vardır; kayıt yalnız düğmeye basınca yazılır, böylece mail programlarının
 * bağlantıyı önceden açması sahte talep oluşturmaz. Talep admin "Tur Talepleri" sayfasına düşer.
 */
class SanalTurCekimController extends Controller
{
    /**
     * Kuruma özel, okunur kısa bağlantı: /tur-cekimi/{kurum-adi}-{4 haneli kod} (teklif linkleri gibi).
     * Aynı gün kullanıcı isteğiyle uzun imzalı adresten vazgeçildi (dolandırıcı linkine benziyordu);
     * o sırada gönderilmiş eski imzalı bağlantılar da açılmaya devam eder.
     */
    public static function baglanti(Facility $facility, string $kaynak = ''): string
    {
        return route('sanal-tur.cekim.kisa', ['yol' => self::kisaYol($facility)]);
    }

    public static function kod(Facility $facility): string
    {
        return sprintf('%04d', crc32('tur-cekim|'.$facility->id.'|'.config('app.key')) % 10000);
    }

    public static function kisaYol(Facility $facility): string
    {
        return $facility->slug.'-'.self::kod($facility);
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
    public static function whatsappEki(Facility $facility, string $kaynak = ''): string
    {
        if (! self::davetGosterilsin($facility)) {
            return '';
        }
        $aile = SanalTurTalepController::sayi($facility->id);

        // 29 Aralık 2026 (kullanıcının talebi): kurum ne yapacağını açıkça anlasın - bağlantıya tıklayıp "Evet"e basacak, biz arayacağız.
        return "\n\n360° sanal tur: Ekibimiz kurumunuza gelip odalarınızı, bahçenizi ve ortak alanlarınızı 360° çeker; aileler kurum sayfanızda kurumunuzu ziyarete gelmeden oda oda gezer."
            .($aile > 0 ? " Kurum sayfanızda şimdiden {$aile} aile \"Bu kurumu 360° gezmek istiyorum\" dedi." : '')
            ."\nSanal tur çektirmek istiyorsanız aşağıdaki bağlantıya tıklayıp \"Evet\" düğmesine basın; sizi arayıp çekim gününü birlikte planlayalım:\n"
            .self::baglanti($facility)
            ."\n\nÖrnek bir turu buradan gezebilirsiniz:\n".url('/sanal-tur/kalamis-yasli-bakim-dinlenme-evi-4').'/';
    }

    public function gosterKisa(Request $request, string $yol)
    {
        return $this->sayfa($this->kisadanBul($yol), $request->url());
    }

    public function kaydetKisa(Request $request, string $yol)
    {
        return $this->kayit($this->kisadanBul($yol), $request->url(), null);
    }

    /** Eski imzalı bağlantı (29 Aralık 2026'da kısa bağlantıya geçilmeden önce gönderilenler). */
    public function goster(Request $request, int $facility)
    {
        return $this->sayfa(Facility::query()->findOrFail($facility), $request->fullUrl());
    }

    public function kaydet(Request $request, int $facility)
    {
        $kaynak = substr(preg_replace('/[^a-z0-9-]/', '', (string) $request->query('k', '')), 0, 40) ?: null;

        return $this->kayit(Facility::query()->findOrFail($facility), $request->fullUrl(), $kaynak);
    }

    private function kisadanBul(string $yol): Facility
    {
        abort_unless(preg_match('/^(.+)-(\d{4})$/', $yol, $m), 404);
        $kurum = Facility::query()->where('slug', $m[1])->firstOrFail();
        abort_unless(hash_equals(self::kod($kurum), $m[2]), 404);

        return $kurum;
    }

    private function sayfa(Facility $kurum, string $adres)
    {
        return view('public.sanal-tur-cekim', [
            'kurum' => $kurum,
            'gonderAdresi' => $adres,
            'alindi' => (bool) session('tur_cekim_ok'),
            'oncedenVar' => DB::table('sanal_tur_cekim_talepleri')->where('facility_id', $kurum->id)->exists(),
        ]);
    }

    private function kayit(Facility $kurum, string $adres, ?string $kaynak)
    {
        self::talepKaydet($kurum, $kaynak);

        return redirect()->to($adres)->with('tur_cekim_ok', true);
    }

    /**
     * Çekim talebini yazar; ilk talepte adminlere bildirim gider, tekrarında yalnız tıklama sayısı artar.
     * 31 Aralık 2026: kurum panelindeki "360° Tur Çekimi Talep Et" düğmesi de bunu kullanır. İlk talepse true döner.
     */
    public static function talepKaydet(Facility $kurum, ?string $kaynak): bool
    {
        $simdi = now();
        $eski = DB::table('sanal_tur_cekim_talepleri')->where('facility_id', $kurum->id)->first();

        if ($eski) {
            DB::table('sanal_tur_cekim_talepleri')->where('id', $eski->id)->update(['tiklama' => $eski->tiklama + 1, 'updated_at' => $simdi]);

            return false;
        }
        DB::table('sanal_tur_cekim_talepleri')->insert([
            'facility_id' => $kurum->id, 'kaynak' => $kaynak, 'tiklama' => 1, 'created_at' => $simdi, 'updated_at' => $simdi,
        ]);
        $yer = trim(($kurum->city?->name ?? '').($kurum->district ? ' / '.$kurum->district : ''), ' /');
        \App\Models\Admin::all()->each(function ($admin) use ($kurum, $yer) {
            try {
                notify_user($admin, 'tur_cekim_talebi', '360° sanal tur çekim talebi · '.$kurum->name,
                    $kurum->name.($yer ? ' ('.$yer.')' : '').' kurumu 360° sanal tur çektirmek istediğini bildirdi.'
                    .($kurum->phone ? ' Telefon: '.$kurum->phone : ''),
                    ['facility_id' => $kurum->id]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Tur çekim talebi bildirimi gönderilemedi: '.$e->getMessage(), ['facility_id' => $kurum->id]);
            }
        });

        return true;
    }
}
