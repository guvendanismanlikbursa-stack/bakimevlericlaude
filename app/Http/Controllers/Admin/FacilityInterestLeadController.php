<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\SubscriptionPackage;
use App\Support\KurumTalepBildirimi;
use Illuminate\Http\Request;

// 20 Eylul 2026: kullanicinin talebi - on kayitli kurumlardaki "Bilgi ve
// Fiyat Talep Et" formundan gelen kayitlarin listesi. Amac: admin'in
// kurumlari anlasmali olmaya ikna ederken elinde somut talep verisi
// olmasi ("bakin, sitemizden size zaten X aile soru soruyor").
class FacilityInterestLeadController extends Controller
{
    public function index(Request $request)
    {
        // 7 Aralık 2026: kullanıcı menüdeki "Ücret ve Bilgi Talepleri" sayfasını kullanıyor; menüde olmayan bu eski sayfa
        // oraya yönlenir (deneme düğmeleri, etiketler ve özet artık orada).
        return redirect()->route('admin.fee-info-requests.index', ['scope' => 'on_kayitli']);
    }

    /**
     * 6 Aralık 2026 (ücretsiz deneme planı 5. adım): deneme özeti + deneme kurumları (üye yapma düğmesiyle).
     * 7 Aralık 2026: yöneticinin kullandığı "Ücret ve Bilgi Talepleri" sayfası da bunu gösterir (bkz. FeeInfoRequestController).
     */
    public static function denemeOzeti(): array
    {
        $denemeKurumlari = Facility::whereNotNull('trial_started_at')->with('city')->orderByDesc('trial_started_at')->limit(60)->get();
        $ozet = [
            'baglanti' => FacilityInterestLead::where(fn ($q) => $q->whereNotNull('admin_whatsapp_at')->orWhereNotNull('kurum_mail_at'))->distinct()->count('facility_id'),
            'baslayan' => Facility::whereNotNull('trial_started_at')->count(),
            'suren' => Facility::whereNotNull('trial_started_at')->where('trial_ends_at', '>', now())->whereNot(fn ($q) => $q->where('is_subscribed', true)->whereDate('subscription_paid_until', '>=', now()->toDateString()))->count(),
            'biten' => Facility::whereNotNull('trial_started_at')->where('trial_ends_at', '<=', now())->whereNot(fn ($q) => $q->where('is_subscribed', true)->whereDate('subscription_paid_until', '>=', now()->toDateString()))->count(),
            'uye' => Facility::whereNotNull('trial_started_at')->where('is_subscribed', true)->whereDate('subscription_paid_until', '>=', now()->toDateString())->count(),
            'benzer' => FacilityInterestLead::whereNotNull('benzer_kaynak_id')->count(),
        ];
        $paketler = SubscriptionPackage::membership()->active()->orderBy('sort_order')->get();

        return compact('denemeKurumlari', 'ozet', 'paketler');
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
        $lead->forceFill(['admin_whatsapp_at' => now(), 'sent_to_facility_at' => $lead->sent_to_facility_at ?? now(), 'status' => $lead->status === 'yeni' ? 'iletisime_gecildi' : $lead->status])->save();
        log_admin_event('fee_info_request_sent_whatsapp', $lead, ['type' => 'ilgi', 'deneme_baglantisi' => true]);

        return redirect()->away($wa);
    }

    /**
     * 6 Aralık 2026 (kullanıcı talebi): deneme sürecinde ödeme yapan kurum "deneme"den "üye"ye geçer. Mevcut "Abone Yap" +
     * "Ödeme Aldım" ikilisinin tek adımı; ödeme alındığı için süre hemen başlar, deneme kapanır (denemede açılan talepler açık
     * kalır, üyelikle son 7 gün de açılır). Kullanıcı kararı: yalnız güncel üyelik paketleri (Ekonomik / Standart / Premium);
     * eski aylık / 3-6 aylık seçenekleri yok. Süre ve ücret paketten gelir (ücret istenirse elle değiştirilir).
     */
    public function uyeYap(Request $request, Facility $facility)
    {
        $data = $request->validate([
            'package_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('subscription_packages', 'id')->where('kind', 'membership')->where('is_active', true)],
            'amount' => 'nullable|numeric|min:0',
        ], ['package_id.required' => 'Üyelik paketi seçin.']);
        $paket = SubscriptionPackage::membership()->findOrFail($data['package_id']);
        $plan = $paket->planKey();
        $tutar = isset($data['amount']) ? (float) $data['amount'] : $paket->price;
        // 27 Aralık 2026 (mantık denetimi): süren üyeliğin kalan günleri kaybolmaz, ilk başlangıç tarihi korunur.
        $taban = ($facility->subscription_paid_until && ! $facility->subscription_paid_until->copy()->endOfDay()->isPast())
            ? $facility->subscription_paid_until->copy() : now();
        $bitis = match ($plan) {
            'yearly' => $taban->addYear(),
            'semiannual' => $taban->addMonths(6),
            'quarterly' => $taban->addMonths(3),
            default => $taban->addMonth(),
        };

        $facility->update([
            'is_subscribed' => true,
            'subscription_plan' => $plan,
            'subscription_amount' => $tutar,
            'subscription_package_id' => $paket->id,
            'subscription_started_at' => $facility->subscription_started_at ?? now(),
            'subscription_paid_until' => $bitis->toDateString(),
        ]);
        $facility->uyelikDoneminiKaydet(now(), $bitis);
        if ($facility->trial_ends_at && $facility->trial_ends_at->isFuture()) {
            $facility->forceFill(['trial_ends_at' => now()])->save();
        }
        $facility->grantOwnerFeaturesForMembership();
        log_admin_event('facility_trial_to_member', $facility, ['plan' => $plan, 'amount' => $tutar, 'package_id' => $paket->id, 'paid_until' => $bitis->toDateString()]);

        return back()->with('success', "{$facility->name} {$paket->name} ile üye yapıldı (deneme kapandı), üyelik bitişi: {$bitis->format('d.m.Y')}.");
    }

    /** 6 Aralık 2026 (ücretsiz deneme planı): sabit hatlı kurum telefonla arandıktan sonra - kurumun mailine bildirim. */
    public function islemYapildi(FacilityInterestLead $facilityInterestLead)
    {
        $lead = $facilityInterestLead->loadMissing('facility.city');
        abort_unless($lead->facility, 404);
        $gitti = $lead->kurum_mail_at ? true : KurumTalepBildirimi::kurumaMail($lead, 'mail');
        $lead->forceFill(['admin_islem_at' => now(), 'sent_to_facility_at' => $lead->sent_to_facility_at ?? now(), 'status' => $lead->status === 'yeni' ? 'iletisime_gecildi' : $lead->status])->save();
        log_admin_event('fee_info_request_marked_handled', $lead, ['type' => 'ilgi', 'mail' => $gitti]);

        return back()->with($gitti ? 'success' : 'error', $gitti ? 'İşlem kaydedildi, kuruma mail gönderildi.' : 'İşlem kaydedildi; mail gitmedi: '.$lead->kurum_mail_hata);
    }
}
