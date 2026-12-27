<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FamilyUser;
use App\Models\OfferRequest;
use App\Services\OfferRequestNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OfferRequestController extends Controller
{
    private const BULK_LIMIT = 5;

    /**
     * Hem tek kuruma dogrudan talep hem de sehir/kategorideki tum kurumlara
     * yayin talebi buradan gelir. Giris yoksa bilgiler oturumda saklanir.
     */
    public function store(Request $request, OfferRequestNotificationService $notifier)
    {
        // 15 Agustos 2026: honeypot - bkz. partials/honeypot.blade.php.
        // Ayri validate() cagrisi bilerek - $validated dogrudan
        // OfferRequest::create()'e gectigi icin 'website' anahtarinin
        // karismasi istenmiyor.
        $request->validate(['website' => 'max:0']);

        $validated = $request->validate([
            'facility_id' => 'nullable|integer|exists:facilities,id',
            'city_id' => 'nullable|integer|exists:cities,id',
            'facility_category_id' => 'nullable|integer|exists:facility_categories,id',
            'full_name' => 'required|string|max:120',
            'phone' => 'required|string|max:30',
            'email' => 'nullable|email|max:150',
            'patient_name' => 'nullable|string|max:120',
            'care_for' => 'nullable|string|max:60',
            'message' => 'nullable|string|max:2000',
            // 30 Eylul 2026: kullanicinin talebi - talep havuzu icin ilk
            // adim, gercek talep verisi biriktirmeye baslamak.
            'patient_age' => 'nullable|integer|min:0|max:120',
            'needed_from' => 'nullable|date',
            'budget_min' => 'nullable|numeric|min:0|max:999999',
            'budget_max' => 'nullable|numeric|min:0|max:999999|gte:budget_min',
        ]);

        $brand = current_brand();
        $validated['brand'] = $brand['slug'];

        if (! empty($validated['facility_id'])) {
            $facility = Facility::with('category')->published()->forBrand($brand['category_scope'])
                ->acceptsFamilyRequests()
                ->findOrFail($validated['facility_id']);
            $validated['city_id'] = $facility->city_id;
            $validated['facility_category_id'] = $facility->facility_category_id;

            // 27 Aralık 2026 (mantık denetimi, kullanıcı kararı): teklif veremeyen kuruma (denemesi / üyeliği bitmiş
            // sahipli kurum) açılan teklif talebi cevapsız kalıyordu. Talep ilgi talebi olarak yönetici listesine düşer,
            // yönetici kuruma iletir.
            if (! $facility->canSendQuote()) {
                $aileId = ($id = session('family_user_id')) && FamilyUser::whereKey($id)->exists() ? (int) $id : null;
                static::ilgiTalebineCevir($facility, $validated, $aileId);

                return back()->with('success', 'Talebiniz alındı ve kuruma iletilmek üzere ekibimize ulaştı. En kısa sürede sizinle iletişime geçilecek.');
            }
        } else {
            abort_unless(! empty($validated['city_id']) && ! empty($validated['facility_category_id']), 422);

            $category = FacilityCategory::findOrFail($validated['facility_category_id']);
            abort_unless(in_array($category->brand_scope, $brand['category_scope'], true), 404);
        }

        if ($familyId = session('family_user_id')) {
            if ($redirect = $this->blockIfUnverified($familyId)) {
                return $redirect;
            }

            $validated['family_user_id'] = $familyId;
            $offerRequest = OfferRequest::create($validated);
            $notifier->notify($offerRequest);

            // 15 Ekim 2026: kullanicinin talebi - somut taahhut, sadece TEK
            // bir anlasmali kuruma gonderilen talepte (facility bilinirken)
            // eklenir - city/category bazinda TOPLU talepte kurum turu
            // bilinmedigi icin genel mesaj degismez.
            $successMsg = (isset($facility) && $facility->is_broker_managed)
                ? 'Talebiniz kuruma iletildi (ortalama 10-30 dakika içinde dönüş yapılır). Kurum yanıt verdiğinde burada bildirim alacak, teklifi inceleyip mesajlaşmaya başlayabileceksiniz.'
                : 'Talebiniz kuruma iletildi. Kurum yanıt verdiğinde burada bildirim alacak, teklifi inceleyip mesajlaşmaya başlayabileceksiniz.';

            return redirect(brand_route('family.dashboard'))->with('success', $successMsg);
        }

        // 30 Eylul 2026: kullanicinin talebi - "formlari kullanici
        // yollayabilmesi icin giris yapma sartini kaldir". Eskiden hesapsiz
        // kullanici buraya kadar geldiginde talep OLUSTURULMUYOR, oturuma
        // saklanip once hesap acmaya YONLENDIRILIYORDU - bu ekstra adim
        // gercek donusumu dusuruyordu (bkz. bu tarihli sohbette konusulan
        // "Aile Talep Havuzu" dogrulama calismasi). Artik misafir olarak
        // (family_user_id=null, sutun zaten nullable) DOGRUDAN olusturulur;
        // hesap acma tamamen ISTEGE BAGLI bir sonraki adim haline gelir.
        $offerRequest = OfferRequest::create($validated);
        $notifier->notify($offerRequest);

        $successMsg = (isset($facility) && $facility->is_broker_managed)
            ? 'Talebiniz kuruma iletildi — ortalama 10-30 dakika içinde sizinle iletişime geçecekler. Dilerseniz ücretsiz bir aile hesabı oluşturup tüm tekliflerinizi tek yerden takip edebilirsiniz.'
            : 'Talebiniz kuruma iletildi, en kısa sürede sizinle iletişime geçecekler. Dilerseniz ücretsiz bir aile hesabı oluşturup tüm tekliflerinizi tek yerden takip edebilirsiniz.';

        return back()->with('success', $successMsg);
    }

    /**
     * "Toplu Fiyat Al": aile en fazla BULK_LIMIT kurumu tek seferde
     * secip ayni forma tek cevap yazarak hepsine talep gonderir. Her
     * kurum icin AYRI bir offer_requests satiri olusur (aile panelinde
     * bagimsiz gorunurler — bilincli tercih), ama hepsi ayni batch_id'yi
     * tasir (admin panelinde grup olarak gosterilebilsin diye).
     */
    public function storeBulk(Request $request, OfferRequestNotificationService $notifier)
    {
        // 15 Agustos 2026: honeypot - bkz. partials/honeypot.blade.php.
        $request->validate(['website' => 'max:0']);

        $validated = $request->validate([
            'facility_ids' => 'required|array|min:1|max:'.self::BULK_LIMIT,
            'facility_ids.*' => 'integer|distinct|exists:facilities,id',
            'full_name' => 'required|string|max:120',
            'phone' => 'required|string|max:30',
            'email' => 'nullable|email|max:150',
            'patient_name' => 'nullable|string|max:120',
            'care_for' => 'nullable|string|max:60',
            'message' => 'nullable|string|max:2000',
        ]);

        $brand = current_brand();
        $facilities = Facility::published()->forBrand($brand['category_scope'])
            ->acceptsFamilyRequests()
            ->whereIn('id', $validated['facility_ids'])
            ->get();

        abort_if($facilities->isEmpty(), 422, 'Secili kurumlar bulunamadi.');

        $payload = [
            'brand' => $brand['slug'],
            'full_name' => $validated['full_name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'patient_name' => $validated['patient_name'] ?? null,
            'care_for' => $validated['care_for'] ?? null,
            'message' => $validated['message'] ?? null,
            'facility_ids' => $facilities->pluck('id')->all(),
        ];

        if ($familyId = session('family_user_id')) {
            if ($redirect = $this->blockIfUnverified($familyId)) {
                return $redirect;
            }

            $this->createBulkRequests($payload, $familyId, $notifier);

            return redirect(brand_route('family.dashboard'))->with('success', 'Talebiniz '.count($payload['facility_ids']).' kuruma iletildi. Yanıt veren kurumları panelinizden karşılaştırabilir, dilediğinizle mesajlaşmaya başlayabilirsiniz.');
        }

        // 30 Eylul 2026: bkz. store() ayni tarihli yorum - giris sarti
        // kaldirildi, misafir olarak (family_user_id=null) dogrudan olusturulur.
        $created = $this->createBulkRequests($payload, null, $notifier);

        return back()->with('success', 'Talebiniz '.count($created).' kuruma iletildi, en kısa sürede sizinle iletişime geçecekler. Dilerseniz ücretsiz bir aile hesabı oluşturup tüm tekliflerinizi tek yerden takip edebilirsiniz.');
    }

    /**
     * 21 Temmuz 2026: kayit olur olmaz olusturulan ILK talep (bkz.
     * Family\AuthController::afterLogin, session('pending_offer_request'))
     * BILEREK dogrulama beklemiyor - donusumu kirmamak icin. Ama zaten
     * oturum acmis bir aile buradan YENI bir talep daha gonderiyorsa
     * (veya toplu talep), sahte/yaziml hatali e-postayla sinirsiz kurum
     * kredisi tuketilmesini onlemek icin e-posta dogrulanmis olmali -
     * kurum panelindeki (FacilityUserAuth) ayni kuralla tutarli.
     */
    private function blockIfUnverified(int $familyId)
    {
        $family = FamilyUser::find($familyId);

        if ($family && ! $family->hasVerifiedEmail()) {
            return redirect(brand_route('family.verify-email.notice'))
                ->with('info', 'Yeni bir teklif talebi gönderebilmek için önce e-posta adresinizi doğrulamanız gerekiyor.');
        }

        return null;
    }

    /**
     * 27 Aralık 2026 (mantık denetimi): teklif veremeyen kuruma gelen teklif talebini ilgi talebi olarak kaydeder ve
     * yöneticilere bildirir. Aynı telefondan 24 saat içinde aynı kuruma ikinci kayıt açılmaz.
     */
    public static function ilgiTalebineCevir(Facility $facility, array $veri, ?int $familyId): ?\App\Models\FacilityInterestLead
    {
        $govde = normalize_phone_digits((string) ($veri['phone'] ?? ''));
        $tekrar = $govde !== '' && \App\Models\FacilityInterestLead::where('facility_id', $facility->id)
            ->where('created_at', '>=', now()->subDay())->get(['phone'])
            ->contains(fn ($l) => normalize_phone_digits((string) $l->phone) === $govde);
        if ($tekrar) {
            return null;
        }

        $ayrinti = array_filter([
            filled($veri['patient_name'] ?? null) ? 'Bakım alacak kişi: '.$veri['patient_name'] : null,
            filled($veri['care_for'] ?? null) ? 'Kimin için: '.$veri['care_for'] : null,
            filled($veri['patient_age'] ?? null) ? 'Yaş: '.$veri['patient_age'] : null,
            filled($veri['needed_from'] ?? null) ? 'Başlangıç: '.$veri['needed_from'] : null,
            filled($veri['budget_min'] ?? null) || filled($veri['budget_max'] ?? null) ? 'Bütçe: '.($veri['budget_min'] ?? '?').' - '.($veri['budget_max'] ?? '?').' TL' : null,
        ]);
        $mesaj = trim(($veri['message'] ?? '')."\n\n".implode("\n", $ayrinti));

        $lead = \App\Models\FacilityInterestLead::create([
            'facility_id' => $facility->id,
            'family_user_id' => $familyId,
            'brand' => $veri['brand'] ?? current_brand()['slug'],
            'full_name' => $veri['full_name'],
            'phone' => $veri['phone'],
            'email' => $veri['email'] ?? null,
            'message' => $mesaj !== '' ? $mesaj : null,
            'source' => 'teklif',
        ]);

        \Illuminate\Support\defer(fn () => \App\Models\Admin::all()->each(fn ($admin) => notify_user(
            $admin, 'facility_interest_lead', 'Yeni kurum ilgi talebi (teklif formundan)',
            ($familyId ? '⭐ Aile üyesi: ' : '')."\"{$facility->name}\" (teklif hakkı yok: deneme/üyelik bitmiş) için {$lead->full_name} teklif talebi gönderdi; ilgi talebi olarak kaydedildi.",
            ['facility_id' => $facility->id, 'lead_id' => $lead->id]
        )));

        return $lead;
    }

    public static function createBulkRequests(array $payload, ?int $familyId, OfferRequestNotificationService $notifier): array
    {
        $categoryScope = config('brands.brands')[$payload['brand']]['category_scope'] ?? [];
        $batchId = (string) Str::uuid();
        $created = [];

        foreach ($payload['facility_ids'] as $facilityId) {
            // Form doldurma ile hesap olusturma arasinda kurum
            // sahiplenmeden cikmis/yayindan kaldirilmis olabilir; kayit
            // anindan once burada tekrar dogrulaniyor.
            $facility = Facility::published()->acceptsFamilyRequests()->find($facilityId);
            if (! $facility || ! in_array($facility->category?->brand_scope, $categoryScope, true)) {
                continue;
            }
            // 27 Aralık 2026: teklif veremeyen kuruma giden talep ilgi talebi olarak yöneticiye düşer (bkz. store()).
            if (! $facility->canSendQuote()) {
                static::ilgiTalebineCevir($facility, $payload, $familyId);
                $created[] = $facility;

                continue;
            }

            $offerRequest = OfferRequest::create([
                'facility_id' => $facility->id,
                'city_id' => $facility->city_id,
                'facility_category_id' => $facility->facility_category_id,
                'family_user_id' => $familyId,
                'brand' => $payload['brand'],
                'full_name' => $payload['full_name'],
                'phone' => $payload['phone'],
                'email' => $payload['email'] ?? null,
                'patient_name' => $payload['patient_name'] ?? null,
                'care_for' => $payload['care_for'] ?? null,
                'message' => $payload['message'] ?? null,
                'batch_id' => $batchId,
            ]);

            $notifier->notify($offerRequest);
            $created[] = $offerRequest;
        }

        return $created;
    }
}