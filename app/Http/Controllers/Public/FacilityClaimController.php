<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\FacilityClaim;
use App\Services\GeoLookupService;
use Illuminate\Http\Request;

class FacilityClaimController extends Controller
{
    public function create(Request $request)
    {
        $brand = current_brand();

        // 26 Kasım 2026: Uzmanlar bölümüne taşınan doktor/fizyoterapistlerin eski
        // "sahiplen" adresleri Google'da 404 veriyordu; uzman sayfasına 301 olur.
        $slug = (string) $request->route('slug');
        if (! Facility::where('slug', $slug)->exists() && \Illuminate\Support\Facades\Schema::hasTable('expert_slug_redirects')) {
            $uzmanId = \Illuminate\Support\Facades\DB::table('expert_slug_redirects')->where('old_slug', $slug)->value('expert_id');
            if ($uzmanId && ($uzman = \App\Models\Expert::where('is_published', true)->find($uzmanId))) {
                return redirect(brand_route('experts.show', ['slug' => $uzman->slug]), 301);
            }
        }

        // 7 Aralık 2026: silinmiş kurumun sahiplenme adresi 410 (kalıcı kaldırıldı), bkz. FacilityController::show.
        abort_if(Facility::silinmisAdresMi($slug), 410);

        // 31 Aralık 2026: adı (adresi) değişen ya da mükerrer olup birleştirilen kurumun eski
        // "sahiplen" adresi Google'da 404 veriyordu; kurumun bugünkü üyelik sayfasına 301 olur.
        if (! Facility::where('slug', $slug)->forBrand($brand['category_scope'])->exists()) {
            $yeniSlug = Facility::where('old_slug', $slug)->forBrand($brand['category_scope'])->value('slug');
            if (! $yeniSlug && \Illuminate\Support\Facades\Schema::hasTable('facility_slug_redirects')) {
                $hedefId = \Illuminate\Support\Facades\DB::table('facility_slug_redirects')->where('old_slug', $slug)->value('facility_id');
                $yeniSlug = $hedefId ? Facility::whereKey($hedefId)->forBrand($brand['category_scope'])->value('slug') : null;
            }
            if ($yeniSlug && $yeniSlug !== $slug) {
                return redirect(brand_route('facility-claim.create', ['slug' => $yeniSlug]), 301);
            }
            // Kurum bu sitede yoksa (başka markaya ait ya da kaldırılmış) kurum sayfası doğru yere yönlendirir / 410 verir.
            if (Facility::where('slug', $slug)->exists()) {
                return redirect(brand_route('facilities.show', ['slug' => $slug]), 301);
            }
        }

        $facility = $this->facilityForRequest($request, $brand['category_scope']);

        // 31 Aralık 2026: zaten üye/yetkilisi olan kurumun bu sayfası 404 yerine kurum sayfasına gider.
        if ($facility->is_claimed) {
            return redirect(brand_route('facilities.show', ['slug' => $facility->slug]), 302);
        }

        // 13 Agustos 2026: kullanicinin talebi - sahiplenme sayfasi artik
        // soyut vaatler yerine bu KURUMUN kendi gercek rakamini (kac kez
        // goruntulendi) ve bolgesindeki sosyal kaniti (ayni il+kategoride
        // zaten sahiplenilmis kac kurum var) gosteriyor - "ben sahiplenmezsem
        // geride kalirim" hissi soyut cagridan cok daha ikna edici.
        $nearbyClaimedCount = Facility::where('city_id', $facility->city_id)
            ->where('facility_category_id', $facility->facility_category_id)
            ->where('is_claimed', true)
            ->where('id', '!=', $facility->id)
            ->count();

        $categoryClaimedCount = $nearbyClaimedCount > 0 ? $nearbyClaimedCount : Facility::where('facility_category_id', $facility->facility_category_id)
            ->where('is_claimed', true)
            ->where('id', '!=', $facility->id)
            ->count();

        // 9 Aralık 2026 (kullanıcı kararı): sahiplenme ve üyelik tek sayfa ("Sahiplen / Üye Ol") - paketler burada da anlatılır.
        $uyelikPaketleri = membership_live()
            ? \App\Models\SubscriptionPackage::active()->membership()->orderBy('sort_order')->orderBy('price')->get()
                ->filter(fn ($p) => $p->isAvailableForFacility($facility))->values()
            : collect();

        return view("themes.{$brand['theme']}.facility-claim", compact('facility', 'nearbyClaimedCount', 'categoryClaimedCount', 'uyelikPaketleri'));
    }

    public function store(Request $request, GeoLookupService $geo)
    {
        $brand = current_brand();
        $facility = $this->facilityForRequest($request, $brand['category_scope']);

        abort_if($facility->is_claimed, 404, 'Bu kurumun zaten bir yetkili hesabı var.');

        $data = $request->validate([
            'applicant_name' => 'required|string|max:120',
            'applicant_email' => 'required|email|max:150',
            'applicant_phone' => 'required|string|max:30',
            // 19 Agustos 2026: kullanicinin bildirdigi gercek eksik - aile
            // kaydinda KVKK acik riza onay kutusu vardi, burada yoktu -
            // kisisel veri (ad/e-posta/telefon) onaysiz toplaniyordu.
            'consent' => 'required|accepted',
            // 29 Eylul 2026: bkz. FacilityRegistrationController ayni tarihli
            // yorum - kurumlar Platform'da tanitildiklarindan haberdar
            // olduklarini ACIKCA kabul etmeli, bu kutu ZORUNLU.
            'marketing_consent' => 'required|accepted',
            'note' => 'nullable|string|max:1000',
            'istek' => 'nullable|string|max:60',
            // 2 Eylul 2026: kullanicinin bildirdigi gercek sorun - 13 Agustos
            // 2026'da surtunmeyi azaltmak icin belge ZORUNLU OLMAKTAN
            // CIKARILMISTI, ama bunun sonucunda kurumla hicbir ilgisi
            // olmayan kisiler belgesiz, bos basvuru olusturmaya basladi -
            // 24 saatlik otomatik silme (bkz. ExpireUndocumentedClaims)
            // bunlari temizliyordu ama admin'e her seferinde bos bir
            // bildirim gidiyordu. Belge artik yeniden ZORUNLU.
            'document' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            // 15 Agustos 2026: honeypot - bkz. partials/honeypot.blade.php
            'website' => 'max:0',
        ], [
            'consent.required' => 'Açık rıza metnini onaylamadan başvuru gönderemezsiniz.',
            'consent.accepted' => 'Açık rıza metnini onaylamadan başvuru gönderemezsiniz.',
            'marketing_consent.required' => 'Pazarlama iznini onaylamadan başvuru gönderemezsiniz.',
            'marketing_consent.accepted' => 'Pazarlama iznini onaylamadan başvuru gönderemezsiniz.',
        ]);

        if ($error = email_taken_by_other_account_type($data['applicant_email'])) {
            return back()->withErrors(['applicant_email' => $error])->withInput();
        }

        // 13 Aralık 2026 (kullanıcının bildirimi): düğmeye peş peşe basılınca aynı kurum için ikinci başvuru açılıyordu (Başarım #655/#656).
        if (\App\Models\FacilityClaim::where('facility_id', $facility->id)->where('status', 'pending')
            ->whereRaw('lower(applicant_email) = ?', [mb_strtolower($data['applicant_email'])])->exists()) {
            return back()->with('success', 'Başvurunuz zaten alındı. İnceleme sonrası size e-posta ile dönüş yapacağız.');
        }

        // 21 Temmuz 2026: kimlik/ruhsat belgesi hassas - 'public' yerine
        // 'local' (storage/app/private) diskte, sadece admin.documents.show
        // route'u uzerinden servis edilir (bkz. Admin/DocumentController).
        //
        // 3 Agustos 2026: bir gercek basvuruda dosya yolu DB'ye yazildi ama
        // dosyanin kendisi diske hic yazilmadi - 'throw'=>false sessizce
        // yutuyordu, admin panelinde kirik gorsel olarak ortaya cikti.
        // config/filesystems.php artik throw=>true (gercek hatalarda
        // exception firlatir), burada da yazimdan SONRA dosyanin gercekten
        // var oldugu ayrica dogrulanir - basarisizsa basvuru hic
        // OLUSTURULMAZ, kullaniciya acik bir hata gosterilip tekrar
        // denemesi istenir.
        // 2 Eylul 2026: 'document' artik zorunlu (bkz. yukaridaki validasyon
        // yorumu) - hasFile() her zaman true olur, ama diske yazim yine de
        // basarisiz olabilir (disk dolu, izin hatasi vb.), bu yuzden asagidaki
        // dogrulama korunuyor.
        try {
            $path = $request->file('document')->store('claims', 'local');
            if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
                throw new \RuntimeException('Belge diske yazildiktan sonra dogrulanamadi.');
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Sahiplenme basvurusu belgesi kaydedilemedi: ' . $e->getMessage());
            \Sentry\captureException($e);

            return back()->withErrors(['document' => 'Belge yüklenirken bir sorun oluştu, lütfen tekrar deneyin.'])->withInput();
        }

        // Tarayici konumu izne bagli ve zorunlu degil (Nearby ile ayni
        // model: izin verilmezse basvuru yine de tamamlanir, sadece bu
        // alanlar bos kalir). Doluysa: admin'e sahtecilik kontrolu icin
        // basvuranin kuruma yaklasik uzakligi gosterilir.
        $applicantLat = $data['lat'] ?? null;
        $applicantLng = $data['lng'] ?? null;
        $cityName = null;
        $distanceKm = null;

        if ($applicantLat !== null && $applicantLng !== null) {
            $cityName = $geo->nearestCity($applicantLat, $applicantLng)['city'] ?? null;

            if ($facility->lat !== null && $facility->lng !== null) {
                $distanceKm = round($geo->haversine($applicantLat, $applicantLng, (float) $facility->lat, (float) $facility->lng), 1);
            }
        }

        FacilityClaim::create([
            'facility_id' => $facility->id,
            'brand' => $brand['slug'],
            'applicant_name' => $data['applicant_name'],
            'applicant_email' => $data['applicant_email'],
            'applicant_phone' => $data['applicant_phone'],
            'document_path' => $path,
            // 9 Aralık 2026: başvuranın seçtiği yol (yalnız sahiplen / deneme / paket) yöneticinin göreceği nota yazılır.
            'note' => trim((filled($data['istek'] ?? null) ? '[Seçim: '.$data['istek'].'] ' : '').($data['note'] ?? '')) ?: null,
            'status' => 'pending',
            'applicant_lat' => $applicantLat,
            'applicant_lng' => $applicantLng,
            'applicant_city_name' => $cityName,
            'distance_km' => $distanceKm,
            'applicant_ip' => $request->ip(),
            'consent_accepted_at' => now(),
            'consent_ip' => $request->ip(),
            'marketing_consent_at' => now(),
        ]);

        if (! in_array($facility->invitation_status, ['approved'], true)) {
            $facility->update(['invitation_status' => 'claimed', 'invitation_status_at' => now()]);
        }

        \App\Models\Admin::all()->each(fn ($admin) => notify_user(
            $admin,
            'claim_submitted',
            'Yeni üyelik başvurusu',
            $facility->name.' için yeni bir üyelik başvurusu geldi.',
        ));

        return redirect(brand_route('facilities.show', ['slug' => $facility->slug]))
            ->with('success', 'Başvurunuz alındı! Ekibimiz belgenizi inceleyip onaylayacak, ardından giriş bilgileriniz e-postanıza gönderilecek.');
    }

    private function facilityForRequest(Request $request, array $categoryScope): Facility
    {
        return Facility::where('slug', $request->route('slug'))
            ->forBrand($categoryScope)
            ->firstOrFail();
    }
}