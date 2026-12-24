<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\Setting;
use App\Models\SubscriptionPackage;

// 18 Ekim 2026: kullanıcının talebi - "İyilik Hareketi" üyelik programı.
// İki sayfa:
//  - /iyilik-hareketi: herkese açık bilgilendirme (fiyat YOK).
//  - /kurum-teklifi/{token}: kuruma özel, tahmin edilemeyen linkli teklif
//    sayfası (fiyatlar + kurumun GERÇEK istatistikleri; artırılmış
//    görüntülenme sayıları bilerek kullanılmaz). Google'a her zaman kapalı.
// Program yayına alınana kadar (membership_live()) ikisi de yalnızca admin
// oturumunda açılır (önizleme), diğer herkese 404.
class MembershipController extends Controller
{
    public function show(\Illuminate\Http\Request $request)
    {
        // 18 Ekim 2026: kullanıcının bildirdiği gerçek sorun - önizleme
        // yalnızca admin oturumu olan AYNI tarayıcıda açılıyordu; admin'e
        // telefondaki uygulamadan girildiğinde link başka tarayıcıda 404
        // veriyordu. Admin panelinden üretilen süreli imzalı link
        // (?expires=&signature=) her tarayıcıda önizleme açar.
        abort_unless(membership_viewable() || $request->hasValidSignature(), 404);

        $brand = current_brand();
        $packages = SubscriptionPackage::active()->membership()->orderBy('sort_order')->orderBy('price')->get();

        return view('themes._shared.membership', [
            'brand' => $brand,
            'packages' => $packages,
            'impact' => $this->impact(),
            'isPreview' => ! membership_live(),
            // 22 Ekim 2026: "Doktorlarımız, size aile getirir" bölümündeki gerçek doktor sayısı.
            'doctorCount' => \App\Models\Expert::where('is_published', true)->count(),
            'memberCount' => Facility::where('is_subscribed', true)->whereNotNull('subscription_package_id')
                ->whereDate('subscription_paid_until', '>=', now()->toDateString())->count(),
        ]);
    }

    /**
     * 22 Aralık 2026: teklif sayfasındaki örnek site düğmesi. Kurumun Sıcak Yuva deneme sitesi kaydı
     * sayfa her açıldığında değil, yalnız bu düğmeye tıklanınca oluşturulur. Gizli teklif anahtarı yeterlidir.
     */
    public function ornekSite(\Illuminate\Http\Request $request)
    {
        $token = (string) $request->route('token');
        abort_if(strlen($token) < 32, 404);
        $facility = Facility::where('offer_token', $token)->firstOrFail();

        return redirect()->away(\App\Models\FacilityWebsite::forFacility($facility)->demoUrl('sicak'));
    }

    public function offer(\Illuminate\Http\Request $request)
    {
        // Rota hem düz hem /site/{brand} önekli kayıtlı - parametre konumla
        // değil adıyla okunur (bkz. Facility\SubscriptionController::store()).
        $token = (string) $request->route('token');
        $signedPreview = $request->hasValidSignature();
        abort_unless(membership_viewable() || $signedPreview, 404);
        abort_if(strlen($token) < 32, 404);

        $facility = Facility::with(['city', 'category', 'subscriptionPackage'])->where('offer_token', $token)->firstOrFail();

        return $this->teklifGoster($facility, $signedPreview);
    }

    /** 25 Aralık 2026: /teklif/{slug}-{kod} - kurum adı + 4 haneli kod; kod tutmazsa 404. */
    public function offerKisa(\Illuminate\Http\Request $request)
    {
        abort_unless(membership_viewable(), 404);
        $yol = (string) $request->route('yol');
        abort_unless(preg_match('/^(.+)-(\d{4})$/', $yol, $m), 404);

        $facility = Facility::with(['city', 'category', 'subscriptionPackage'])->where('slug', $m[1])->whereNotNull('offer_token')->firstOrFail();
        abort_unless(hash_equals($facility->offerKodu(), $m[2]), 404);

        return $this->teklifGoster($facility, false);
    }

    private function teklifGoster(Facility $facility, bool $signedPreview)
    {
        // Admin önizlemesi "açıldı" sayılmaz - admin ekranındaki "linki açtı mı"
        // bilgisi yalnızca kurumun gerçek açılışlarını gösterir.
        if (! session('admin_id') && ! $signedPreview) {
            $facility->forceFill([
                'offer_link_opened_at' => now(),
                'offer_link_open_count' => (int) $facility->offer_link_open_count + 1,
            ])->saveQuietly();
        }

        // 6 Kasım 2026: rakamlar Facility::gercekIlgi()'den; tarayıcı doğrulamalı ziyaret sayımı
        // 14 günlük veri biriktirdikten sonra ana rakam olur, o zamana kadar sunucu ölçümü kullanılır.
        $ilgi = $facility->gercekIlgi(30);
        $stats = [
            // 22 Aralık 2026 (kullanıcının talebi): kuruma en yüksek görüntüleme gösterilir - doğrulanmış ziyaret,
            // sunucu ölçümü ve kurum sayfasındaki "bu ay" sayısının (eklenen görüntülemeler dahil) büyüğü.
            'real_views' => max($ilgi['ziyaret'], $ilgi['sunucu'], $facility->monthlyDisplayViewsCount()),
            'contact_clicks' => $ilgi['arama'] + $ilgi['whatsapp'] + $ilgi['yol'],
            'price_requests' => $ilgi['talep'],
        ];

        $packages = SubscriptionPackage::active()->membership()->orderBy('sort_order')->orderBy('price')->get()
            ->filter(fn ($p) => $p->isAvailableForFacility($facility))->values();

        return view('themes._shared.membership-offer', [
            'brand' => current_brand(),
            'facility' => $facility,
            'packages' => $packages,
            'stats' => $stats,
            'impact' => $this->impact(),
            'isBursa' => ($facility->city->slug ?? null) === 'bursa',
            'hasPanelAccount' => $facility->facilityUsers()->exists(),
            'isPreview' => ! membership_live(),
        ]);
    }

    /**
     * Şeffaflık sayacı - admin panelinden girilir; boşsa sayfada gösterilmez.
     */
    private function impact(): ?array
    {
        $patients = Setting::get('membership_impact_patients');
        $office = Setting::get('membership_office_image');

        return [
            'patients' => $patients !== null && $patients !== '' ? (int) $patients : null,
            'period' => Setting::get('membership_impact_period') ?: 'Bu ay',
            'office_image_url' => $office ? facility_asset($office) : null,
        ];
    }
}
