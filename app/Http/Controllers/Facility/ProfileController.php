<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ChildFacilityDetail;
use App\Models\City;
use App\Models\ElderlyFacilityDetail;
use App\Models\FacilityImage;
use App\Models\FacilityUser;
use App\Models\RehabFacilityDetail;
use App\Services\ImageCompressionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    private const MAX_GALLERY_IMAGES = 10;

    public function edit()
    {
        $brand = current_brand();
        $user = FacilityUser::with(
            'facility.images',
            'facility.category',
            'facility.elderlyDetail',
            'facility.childDetail',
            'facility.rehabDetail'
        )->findOrFail(session('facility_user_id'));

        $facility = $user->facility;
        $cities = City::orderBy('name')->get();
        $serviceSection = service_section_for_scope($facility->category->brand_scope);
        $sectionDetailFields = $this->sectionDetailFields($serviceSection);
        $sectionDetails = $this->sectionDetailRecord($facility, $serviceSection['slug'] ?? null)?->details ?? [];

        return view("themes.{$brand['theme']}.facility.profile", [
            'user' => $user,
            'facility' => $facility,
            'cities' => $cities,
            'serviceSection' => $serviceSection,
            'profileQuality' => $facility->profileQuality(),
            'sectionDetailFields' => $sectionDetailFields,
            'sectionDetails' => $sectionDetails,
            'notificationGroups' => notification_preference_groups('facility'),
        ]);
    }

    /**
     * 12 Agustos 2026: kullanicinin talebi - bilerek ANA profil formundan
     * (update()) AYRI, kendi <form>'u ve rotasi olan kucuk bir islem -
     * o formun buyuk/karmasik validasyonuna hic dokunmadan, yanlislikla
     * profil verisini bozma riski olmadan bildirim tercihlerini kaydeder.
     */
    public function updateNotifications(Request $request)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));

        $prefs = [];
        foreach (notification_preference_groups('facility') as $group => $meta) {
            foreach ($meta['types'] as $type) {
                $prefs[$type] = [
                    'email' => $request->boolean("notifications.{$group}.email"),
                    'push' => $request->boolean("notifications.{$group}.push"),
                ];
            }
        }

        $user->update(['notification_preferences' => $prefs]);

        return back()->with('success', 'Bildirim tercihleriniz güncellendi.');
    }

    /**
     * 29 Agustos 2026: kullanicinin talebi - aileler kurum detay sayfasinda
     * "bos yer var mi" diye soruyor, kurum yetkilisi bunu kendi panelinden
     * duzenleyebilsin (KAMUYA ACIK - bkz. Facility::usesGenderSplitVacancy(),
     * gizli vacant_beds_male/female'den FARKLI bir alan). bkz.
     * updateNotifications() ayni yorum - bilerek ANA profil formundan
     * (update()) AYRI, sik degisecek bu kucuk alan icin buyuk formun
     * validasyonuna dokunma riski yok.
     */
    public function updateVacancy(Request $request)
    {
        $user = FacilityUser::with('facility.category')->findOrFail(session('facility_user_id'));
        $facility = $user->facility;

        $data = $request->validate([
            'vacancy_male' => 'nullable|in:0,1',
            'vacancy_female' => 'nullable|in:0,1',
            'vacancy_general' => 'nullable|in:0,1',
        ]);

        foreach (['vacancy_male', 'vacancy_female', 'vacancy_general'] as $field) {
            $data[$field] = array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== ''
                ? (bool) $data[$field]
                : null;
        }
        $data['vacancy_updated_at'] = now();

        $facility->update($data);
        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($facility);

        return back()->with('success', 'Boş yer bilgisi güncellendi.');
    }

    /**
     * 19 Agustos 2026: kullanicinin talebi - bkz. Family\ProfileController::
     * destroy() ayni tarihli yorum, ayni desen. DIKKAT: bu SADECE bu kurum
     * yetkilisinin KENDI hesabini (ad/e-posta/telefon) hedefler - kurumun
     * kendisi (Facility) veya varsa DIGER yetkili hesaplari BU TALEPTEN
     * ETKILENMEZ, kisisel veri sadece bu bireye ait.
     */
    public function destroy(Request $request)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));

        $request->validate(['password' => 'required|string']);
        if (! \Illuminate\Support\Facades\Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => 'Şifre hatalı, talep oluşturulmadı.']);
        }

        if (\App\Models\AccountDeletionRequest::where('requestable_type', FacilityUser::class)
            ->where('requestable_id', $user->id)->where('status', 'pending')->exists()) {
            return back()->with('info', 'Silme talebiniz zaten alınmış, inceleniyor.');
        }

        \App\Models\AccountDeletionRequest::create([
            'requestable_type' => FacilityUser::class,
            'requestable_id' => $user->id,
            'requested_at' => now(),
            'status' => 'pending',
        ]);

        \App\Models\Admin::all()->each(fn ($admin) => notify_user(
            $admin,
            'account_deletion_requested',
            'Hesap silme talebi',
            $user->name.' ('.$user->facility?->name.') hesabını silmek istiyor.',
        ));

        return back()->with('success', 'Hesap silme talebiniz alındı. Ekibimiz talebinizi inceleyip kısa süre içinde işleme alacak.');
    }

    public function update(Request $request)
    {
        $user = FacilityUser::with('facility.category')->findOrFail(session('facility_user_id'));
        $facility = $user->facility;

        $data = $request->validate([
            'name' => 'required|string|max:180',
            'city_id' => 'required|exists:cities,id',
            'district' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:500',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'phone' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:5000',
            'capacity' => 'nullable|integer|min:0',
            'price_min' => 'nullable|numeric|min:0',
            'price_max' => 'nullable|numeric|min:0|gte:price_min',
            'services_raw' => 'nullable|string',
            'services' => 'nullable|array',
            'services.*' => 'nullable|string|max:120',
            'section_details' => 'nullable|array',
            'section_details.*' => 'nullable|string|max:1000',
            // 22 Aralık 2026: kullanıcının talebi - kurum kendi e-postasını panelden güncelleyebilsin (sitede gösterilmez).
            // 22 Aralık 2026: kullanıcının talebi - WhatsApp'ı sabit hatta bağlı kurumlar için (boşsa cep telefonu kullanılır).
            'whatsapp_phone' => ['nullable', 'string', 'max:30', function ($attr, $deger, $fail) {
                if (filled($deger) && ! whatsapp_numarasi_gecerli_mi($deger)) {
                    $fail('WhatsApp numarası geçerli değil (örnek: 0224 123 45 67 ya da 0532 123 45 67).');
                }
            }],
            'email' => 'nullable|email|max:150',
        ], ['email.email' => 'E-posta adresi geçerli değil (örnek: info@kurumadi.com).']);
        if (array_key_exists('email', $data)) {
            $data['email'] = filled($data['email']) ? mb_strtolower(trim($data['email'])) : null;
        }
        if (array_key_exists('whatsapp_phone', $data)) {
            $data['whatsapp_phone'] = filled($data['whatsapp_phone']) ? trim($data['whatsapp_phone']) : null;
        }

        $sectionDetailsInput = $data['section_details'] ?? [];
        unset($data['section_details']);

        $data['services'] = collect(array_merge(
            explode(',', $data['services_raw'] ?? ''),
            $request->input('services', [])
        ))->map(fn ($s) => trim($s))->filter()->unique()->values()->all();
        unset($data['services_raw']);

        $facility->update($data);

        $serviceSection = service_section_for_scope($facility->category->brand_scope);
        $allowedKeys = collect($this->sectionDetailFields($serviceSection))->pluck('key')->all();
        $details = collect($sectionDetailsInput)
            ->only($allowedKeys)
            ->map(fn ($value) => is_string($value) ? trim($value) : $value)
            ->filter(fn ($value) => filled($value))
            ->all();

        $detailModel = $this->sectionDetailModel($serviceSection['slug'] ?? null);
        if ($detailModel) {
            $detailModel::updateOrCreate(
                ['facility_id' => $facility->id],
                ['details' => $details]
            );
        }

        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($facility);

        return back()->with('success', 'Kurum bilgileriniz güncellendi.');
    }

    public function uploadImage(Request $request)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));
        $currentCount = FacilityImage::where('facility_id', $user->facility_id)->count();

        // 26 Agustos 2026: kullanicinin bildirdigi gercek hata (admin panelinde
        // AVIF formatinda bir gorsel yuzunden kurum kaydi hic olusturulamiyordu,
        // bkz. FacilityController ayni tarihli yorum) - sabit bir jpg/png/webp
        // listesi yerine sadece dosya/boyut kontrolu yapilir, GERCEK format
        // testi asagida ImageCompressionService'in decode denemesiyle yapilir
        // (GD'nin derlemesinin destekledigi HERHANGI bir formati kabul eder).
        $request->validate([
            'image' => 'nullable|file|max:2048',
            'images' => 'nullable|array|max:10',
            'images.*' => 'file|max:2048',
        ]);

        $files = collect($request->file('images', []));
        if ($request->file('image')) {
            $files->push($request->file('image'));
        }

        if ($files->isEmpty()) {
            throw ValidationException::withMessages(['images' => 'En az bir görsel seçmelisiniz.']);
        }

        // 11 Ekim 2026: kullanicinin talebi - okul.com.tr'deki gibi, AKTIF
        // ABONE kurumlara sinirsiz gorsel yukleme hakki taninir (bkz.
        // Facility::isActiveSubscriber() - odeme suresi canli kontrol edilir,
        // ayri bir "premium" bayragi YOK). Abone olmayanlarda eski 10 gorsel
        // sinirlamasi AYNEN devam eder.
        // 22 Ekim 2026: sınır artık pakete göre (bkz. Facility::galleryImageLimit()).
        $galleryLimit = $user->facility->galleryImageLimit();
        if ($galleryLimit !== null && $currentCount + $files->count() > $galleryLimit) {
            $remaining = max(0, $galleryLimit - $currentCount);
            throw ValidationException::withMessages(['images' => "En fazla {$galleryLimit} görsel eklenebilir. Kalan yükleme hakkı: {$remaining}. Sınırsız görsel yüklemek için Standart veya Premium üyeliğe geçebilirsiniz."]);
        }

        // 3 Agustos 2026: bkz. FacilityClaimController ayni yorum - disk
        // yazma hatasi eskiden ('throw'=>false ile) sessizce yutulup DB'ye
        // gecerli gorunen ama gercekte var olmayan bir dosya yolu
        // yaziliyordu (admin panelinde/kurum kartinda kirik gorsel).
        // Simdi her dosya icin yazimdan sonra ayrica dogrulama yapilir;
        // BIR gorsel bile basarisiz olursa TUM istek geri alinir (hicbir
        // kurumun bazi gorselleri sessizce eksik kalmasin diye), kullaniciya
        // acik bir hata gosterilip tekrar denemesi istenir.
        $uploaded = [];
        try {
            foreach ($files as $i => $file) {
                try {
                    $path = app(ImageCompressionService::class)->store($file, 'facilities');
                } catch (\RuntimeException $e) {
                    if ($e->getMessage() === 'unsupported_image_format') {
                        throw new \InvalidArgumentException("\"{$file->getClientOriginalName()}\" desteklenmeyen veya bozuk bir görsel dosyası.");
                    }
                    throw $e;
                }
                if (! $path || ! \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
                    throw new \RuntimeException('Gorsel diske yazildiktan sonra dogrulanamadi.');
                }
                $uploaded[] = $path;

                FacilityImage::create([
                    'facility_id' => $user->facility_id,
                    'path' => $path,
                    'sort_order' => $currentCount + $i,
                ]);
            }
        } catch (\Throwable $e) {
            foreach ($uploaded as $path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            }
            FacilityImage::where('facility_id', $user->facility_id)->whereIn('path', $uploaded)->delete();

            \Illuminate\Support\Facades\Log::error('Kurum galeri gorseli kaydedilemedi: ' . $e->getMessage(), ['facility_id' => $user->facility_id]);
            \Sentry\captureException($e);

            $message = $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Görsel(ler) yüklenirken bir sorun oluştu, lütfen tekrar deneyin.';

            return back()->withErrors(['images' => $message]);
        }

        // 19 Agustos 2026: kullanicinin talebi - hangi domain'den yuklenirse
        // yuklensin ayni anda diger 2 domain'e de kopyalanir (bkz.
        // CrossDomainImageSync). Butun batch basariyla bittikten SONRA
        // gonderiliyor - ust taraftaki hata durumunda geri alinan (silinen)
        // gorseller hic senkronize edilmemis olur.
        $imageSync = app(\App\Services\CrossDomainImageSync::class);
        foreach ($uploaded as $path) {
            $imageSync->syncStore($path);
        }

        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($user->facility ?? null);

        return back()->with('success', 'Görseller eklendi.');
    }

    /**
     * 19 Agustos 2026: kullanicinin talebi - kurum yetkilisi kendi 10
     * gorselinden hangisinin ANA (kapak) gorsel oldugunu secebilsin. Bkz.
     * Admin\FacilityController::setPrimaryImage() ayni mantik.
     */
    public function setPrimaryImage(Request $request)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));
        $image = $request->route('image');
        if (! $image instanceof FacilityImage) {
            $image = FacilityImage::findOrFail($image);
        }

        abort_unless((int) $image->facility_id === (int) $user->facility_id, 403);

        FacilityImage::where('facility_id', $user->facility_id)->update(['is_primary' => false]);
        $image->update(['is_primary' => true]);
        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile($image->facility);

        return back()->with('success', 'Ana görsel güncellendi.');
    }

    public function deleteImage(Request $request, \App\Services\CrossDomainImageSync $imageSync)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));
        $image = $request->route('image');
        if (! $image instanceof FacilityImage) {
            $image = FacilityImage::findOrFail($image);
        }

        abort_unless((int) $image->facility_id === (int) $user->facility_id, 403);

        Storage::disk('public')->delete($image->path);
        $imageSync->syncDelete($image->path);
        $image->delete();
        \App\Http\Middleware\CacheStaticPage::kurumKartlariniYenile(\App\Models\Facility::find($image->facility_id));

        return back()->with('success', 'Görsel silindi.');
    }

    /**
     * 19 Agustos 2026: kullanicinin talebi - "kurum panellerine yemek
     * listesi bolumu, kurum yetkilisi haftalik yemek listesinin gorselini
     * yuklesin". Galeriden ayri, TEK bir gorsel - her yeni yukleme
     * eskisinin (varsa) yerine gecer (eski dosya + cross-domain kopyalari
     * silinir), boylece kurum yetkilisi her hafta ayni yerden guncelleyebilir.
     *
     * DIKKAT (19 Agustos 2026, kullanicinin uyarisi): sahiplenilmemis
     * kurumlara toplu atanan PAYLASILAN bir ornek gorsel var
     * (facilities/demo/... - bkz. OpsController::menuImageDemoApply()).
     * Bir kurum sahiplenilip yetkilisi KENDI gercek listesini yuklerse,
     * eski deger bu paylasilan dosya olabilir - ASLA silinmemeli, aksi
     * halde ayni gorseli kullanan TUM diger on-kayitli kurumlarin
     * (3 domain'de birden) yemek listesi kirilir. Sadece kurum-basina
     * ozel (facilities/demo/ ile baslamayan) eski dosyalar silinir.
     */
    /**
     * 9 Eylul 2026: kullanicinin talebi - bazi kurumlarin yemek listesi
     * 2 sayfa oluyor, tek gorsel yeterli olmuyordu. PDF de kabul edilir
     * artik - PDF ise sikistirma servisinden GECIRILMEZ (o servis sadece
     * gorsel formatlari icin, PDF verirse hata firlatir), dosya oldugu
     * gibi saklanir. Genel gosterim (public sayfa + bu panel) PDF icin
     * <img> yerine "goruntule" linkine donusur (bkz. show.blade.php,
     * facility/profile.blade.php - .pdf uzantisina gore ayirt edilir).
     */
    public function uploadMenuImage(Request $request, \App\Services\CrossDomainImageSync $imageSync)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));
        $facility = $user->facility;

        $request->validate([
            'menu_image' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:2048',
        ]);

        $file = $request->file('menu_image');
        $path = strtolower($file->getClientOriginalExtension()) === 'pdf'
            ? $file->store('facilities', 'public')
            : app(ImageCompressionService::class)->store($file, 'facilities');

        if (! $path || ! Storage::disk('public')->exists($path)) {
            \Illuminate\Support\Facades\Log::error('Yemek listesi gorseli diske yazildiktan sonra dogrulanamadi.', ['facility_id' => $facility->id]);

            return back()->withErrors(['menu_image' => 'Görsel yüklenirken bir sorun oluştu, lütfen tekrar deneyin.']);
        }

        $oldPath = $facility->menu_image_path;

        $facility->update([
            'menu_image_path' => $path,
            'menu_image_updated_at' => now(),
        ]);

        // 9 Eylul 2026: kullanicinin canli hatasi - asil yukleme/kayit
        // burada ZATEN basariyla tamamlanmis oluyordu, ama syncStore()
        // (diger 2 domain'e kopyalama) icinde beklenmeyen bir hata
        // disariya sizip kullaniciya "hata olustu" sayfasi gosteriyordu -
        // oysa kendi kurumu icin islem tamamen basariliydi. GUVENLIK:
        // bu adim BASARISIZ olsa bile kullanici deneyimini ASLA
        // bozmamali, sadece log'a dusup sessizce devam etmeli.
        try {
            $imageSync->syncStore($path);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Yemek listesi cross-domain sync basarisiz: '.$e->getMessage(), ['facility_id' => $facility->id]);
        }

        if ($oldPath && ! str_starts_with($oldPath, 'facilities/demo/')) {
            Storage::disk('public')->delete($oldPath);
            try {
                $imageSync->syncDelete($oldPath);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Eski yemek listesi cross-domain silme basarisiz: '.$e->getMessage(), ['facility_id' => $facility->id]);
            }
        }

        return back()->with('success', 'Yemek listesi güncellendi.');
    }

    public function deleteMenuImage(Request $request, \App\Services\CrossDomainImageSync $imageSync)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));
        $facility = $user->facility;

        if ($facility->menu_image_path) {
            // bkz. uploadMenuImage() DIKKAT notu - paylasilan ornek dosya
            // asla fiziksel olarak silinmez, sadece bu kurumdan kaldirilir.
            if (! str_starts_with($facility->menu_image_path, 'facilities/demo/')) {
                Storage::disk('public')->delete($facility->menu_image_path);
                $imageSync->syncDelete($facility->menu_image_path);
            }
            $facility->update(['menu_image_path' => null, 'menu_image_updated_at' => null]);
        }

        return back()->with('success', 'Yemek listesi kaldırıldı.');
    }

    // 27 Agustos 2026: kullanicinin talebi - anlasmali (is_broker_managed)
    // kurum sahibi, admin'e ek olarak KENDI panelinden de tanitim videosu
    // yukleyip yonetebilsin. Admin\FacilityController::storeUploadedVideo
    // ile AYNI kurallar (60sn, ffmpeg sikistirma, sunucu tarafi is_broker_managed
    // kontrolu) - iki taraf da ayni kurumu yonetebildigi icin mantik
    // tekrarlaniyor ama controller'lar farkli katmanlarda (admin oturumu
    // vs facility_user oturumu) oldugu icin ortak bir trait/service'e
    // cikarmak bu asamada gereksiz karmasiklik olurdu.
    public function uploadVideo(Request $request)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));
        $facility = $user->facility;

        if (! $facility->canUploadVideo()) {
            // 27 Agustos 2026: kullanicinin talebi - alan anlasmasiz kurumlara
            // da GORUNSUN (komisyonlu calismaya tesvik) ama pasif kalsin,
            // yuklemeye calisinca bu tesvik mesaji cikssin.
            // 22 Ekim 2026: videolu paketin (Standart / Premium) üyeleri de yükleyebilir.
            return back()->withErrors(['video' => 'Video yalnızca anlaşmalı kurumlar ve Standart / Premium üyeler tarafından eklenebilir. Detaylı bilgi için yöneticinizle (admin) iletişime geçin.']);
        }

        $request->validate(['video' => 'required|file'], ['video.required' => 'Video en fazla 2 MB olabilir. Lütfen videoyu kısaltıp/sıkıştırıp tekrar yükleyin.']);

        // 27 Aralık 2026: sunucu web üzerinden en fazla 2 MB kabul eder (sınır yükseltilmez).
        if (! $request->file('video')->isValid() || $request->file('video')->getSize() > 2 * 1024 * 1024) {
            return back()->withErrors(['video' => 'Video en fazla 2 MB olabilir. Lütfen videoyu kısaltıp/sıkıştırıp tekrar yükleyin.']);
        }

        // 25 Ekim 2026: süresiz çalışan ortamda (komut satırı/testler) sınır koyma.
        if ((int) ini_get('max_execution_time') !== 0) {
            set_time_limit(180);
        }

        try {
            $path = app(\App\Services\VideoCompressionService::class)->store($request->file('video'), 'facilities/videos');
        } catch (\RuntimeException $e) {
            $message = match ($e->getMessage()) {
                'ffmpeg_unavailable' => 'Video işleme aracı şu an kullanılamıyor, lütfen daha sonra tekrar deneyin.',
                'video_too_long' => 'Video 60 saniyeden uzun olamaz.',
                default => 'Desteklenmeyen veya bozuk bir video dosyası.',
            };
            // 3 Eylul 2026: kullanicinin bildirdigi gercek hata - bu istisna
            // hicbir yere kaydedilmiyordu, gercek sebebi (VideoCompressionService
            // artik ffmpeg ciktisini da logluyor) hic gorulemiyordu.
            \Illuminate\Support\Facades\Log::error('Kurum videosu (kurum paneli) sikistirilamadi: '.$e->getMessage(), ['facility_id' => $facility->id]);
            \Sentry\captureException($e);

            return back()->withErrors(['video' => $message]);
        }

        if (! $path || ! Storage::disk('public')->exists($path)) {
            \Illuminate\Support\Facades\Log::error('Kurum videosu (kurum paneli) kaydedilemedi.', ['facility_id' => $facility->id]);

            return back()->withErrors(['video' => 'Video yüklenirken bir sorun oluştu, lütfen tekrar deneyin.']);
        }

        // 3 Eylul 2026: kullanicinin bildirdigi gercek hata - bkz.
        // sync_video_to_canonical_domain() helpers.php ayni tarihli yorum.
        sync_video_to_canonical_domain($path);

        $oldPath = $facility->video_path;
        $facility->update(['video_path' => $path, 'video_updated_at' => now()]);

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', 'Tanıtım videosu güncellendi.');
    }

    public function deleteVideo(Request $request)
    {
        $user = FacilityUser::findOrFail(session('facility_user_id'));
        $facility = $user->facility;

        if ($facility->video_path) {
            Storage::disk('public')->delete($facility->video_path);
            sync_video_delete_from_canonical_domain($facility->video_path);
            $facility->update(['video_path' => null, 'video_updated_at' => null]);
        }

        return back()->with('success', 'Tanıtım videosu kaldırıldı.');
    }

    private function sectionDetailFields(?array $serviceSection): array
    {
        return collect($serviceSection['profile_fields'] ?? [])
            ->map(fn ($label) => [
                'key' => Str::slug($label),
                'label' => $label,
            ])
            ->values()
            ->all();
    }

    private function sectionDetailRecord($facility, ?string $sectionSlug)
    {
        return match ($sectionSlug) {
            'yasli-bakim' => $facility->elderlyDetail,
            'cocuk' => $facility->childDetail,
            'rehabilitasyon' => $facility->rehabDetail,
            default => null,
        };
    }

    private function sectionDetailModel(?string $sectionSlug): ?string
    {
        return match ($sectionSlug) {
            'yasli-bakim' => ElderlyFacilityDetail::class,
            'cocuk' => ChildFacilityDetail::class,
            'rehabilitasyon' => RehabFacilityDetail::class,
            default => null,
        };
    }
}
