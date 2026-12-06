<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RedirectsOutOfRangePagination;
use App\Http\Controllers\Controller;
use App\Models\FacilityInterestLead;
use App\Support\KurumTalepBildirimi;
use Illuminate\Http\Request;

// 20 Eylul 2026: kullanicinin talebi - on kayitli kurumlardaki "Bilgi ve
// Fiyat Talep Et" formundan gelen kayitlarin listesi. Amac: admin'in
// kurumlari anlasmali olmaya ikna ederken elinde somut talep verisi
// olmasi ("bakin, sitemizden size zaten X aile soru soruyor").
class FacilityInterestLeadController extends Controller
{
    use RedirectsOutOfRangePagination;

    public function index(Request $request)
    {
        $query = FacilityInterestLead::with('facility.city');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $leads = $query->latest()->paginate(30)->withQueryString();

        if ($redirect = $this->redirectIfPageOutOfRange($request, $leads)) {
            return $redirect;
        }

        return view('admin.facility-interest-leads.index', compact('leads'));
    }

    public function update(Request $request, FacilityInterestLead $facilityInterestLead)
    {
        $request->validate(['status' => 'required|in:yeni,iletisime_gecildi,anlasmali_oldu,ilgilenmiyor']);
        $facilityInterestLead->update(['status' => $request->status]);

        return back()->with('success', 'Durum güncellendi.');
    }

    /**
     * 6 Aralık 2026 (ücretsiz deneme planı): cep hatlı kuruma "WhatsApp'tan gönder" - kuruma özel bağlantılı hazır
     * mesajla WhatsApp açılır, AYNI ANDA kurumun mailine de bildirim gider (maili varsa).
     */
    public function whatsapp(FacilityInterestLead $facilityInterestLead)
    {
        $lead = $facilityInterestLead->loadMissing('facility.city');
        abort_unless($lead->facility, 404);
        $baglanti = KurumTalepBildirimi::kurumBaglantisi($lead, 'whatsapp');
        $wa = KurumTalepBildirimi::whatsappAdresi($lead->facility, KurumTalepBildirimi::whatsappMetni($lead, $baglanti));
        if (! $wa) {
            return back()->with('error', 'Kurumun geçerli bir cep telefonu yok.');
        }
        if (! $lead->kurum_mail_at) {
            KurumTalepBildirimi::kurumaMail($lead, 'mail');
        }
        $lead->forceFill(['admin_whatsapp_at' => now(), 'status' => $lead->status === 'yeni' ? 'iletisime_gecildi' : $lead->status])->save();

        return redirect()->away($wa);
    }

    /** 6 Aralık 2026 (ücretsiz deneme planı): sabit hatlı kurum telefonla arandıktan sonra - kurumun mailine bildirim. */
    public function islemYapildi(FacilityInterestLead $facilityInterestLead)
    {
        $lead = $facilityInterestLead->loadMissing('facility.city');
        abort_unless($lead->facility, 404);
        $gitti = $lead->kurum_mail_at ? true : KurumTalepBildirimi::kurumaMail($lead, 'mail');
        $lead->forceFill(['admin_islem_at' => now(), 'status' => $lead->status === 'yeni' ? 'iletisime_gecildi' : $lead->status])->save();

        return back()->with($gitti ? 'success' : 'error', $gitti ? 'İşlem kaydedildi, kuruma mail gönderildi.' : 'İşlem kaydedildi; mail gitmedi: '.$lead->kurum_mail_hata);
    }
}
