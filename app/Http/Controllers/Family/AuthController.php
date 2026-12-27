<?php

namespace App\Http\Controllers\Family;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\OfferRequestController;
use App\Mail\FamilyWelcomeMail;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FamilyUser;
use App\Models\OfferRequest;
use App\Services\GeoLookupService;
use App\Services\OfferRequestNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AuthController extends Controller
{
    public function showRegister(Request $request)
    {
        $brand = app('currentBrand');
        $this->donusAdresiniHatirla($request);

        return view("themes.{$brand['theme']}.family.register");
    }

    public function register(Request $request, GeoLookupService $geo)
    {
        $brand = app('currentBrand');

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:family_users,email',
            'phone' => 'required|string|max:30',
            // 18 Kasım 2026: kullanıcının kararı - şehir ve yaş zorunlu.
            'signup_city' => ['required', 'string', \Illuminate\Validation\Rule::in(\App\Models\City::cachedAll()->pluck('name')->all())],
            'age' => 'required|integer|between:18,100',
            'password' => 'required|string|min:8|confirmed',
            'consent' => 'required|accepted',
            'signup_lat' => 'nullable|numeric|between:-90,90',
            'signup_lng' => 'nullable|numeric|between:-180,180',
            // 15 Agustos 2026: honeypot - bkz. partials/honeypot.blade.php
            'website' => 'max:0',
        ], [
            'consent.required' => 'Açık rıza metnini onaylamadan hesap oluşturamazsınız.',
            'consent.accepted' => 'Açık rıza metnini onaylamadan hesap oluşturamazsınız.',
            'signup_city.required' => 'Lütfen şehrinizi seçin.',
            'signup_city.in' => 'Lütfen listeden bir şehir seçin.',
            'age.required' => 'Lütfen yaşınızı yazın.',
            'age.integer' => 'Yaşınızı rakamla yazın.',
            'age.between' => 'Yaş 18 ile 100 arasında olmalıdır.',
        ]);

        if ($error = email_taken_by_other_account_type($data['email'])) {
            return back()->withErrors(['email' => $error])->withInput($request->except('password', 'password_confirmation'));
        }

        // 10 Aralık 2026: kurumlar aile hesabı açmasın - telefon/e-posta bir kurumunkiyle aynıysa kurumun sahiplenme sayfasına.
        if ($kurum = aile_kaydi_kurum_eslesmesi($data['phone'], $data['email'])) {
            return $this->kurumHesabinaYonlendir($kurum, $data);
        }
        if (aile_adi_kurum_gibi_mi($data['name']) && ! $request->boolean('aileyim_onay')) {
            return back()->withErrors(['name' => self::KURUM_ADI_UYARISI])
                ->withInput($request->except('password', 'password_confirmation'))->with('kurum_adi_uyarisi', true);
        }

        // 18 Kasım 2026: şehir artık formda zorunlu seçiliyor; konumdan tahmin yerine ailenin seçtiği şehir kaydedilir.
        $signupCityName = $data['signup_city'];

        $family = FamilyUser::create([
            'registered_brand' => $brand['slug'],
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'age' => (int) $data['age'],
            'password' => Hash::make($data['password']),
            'consent_accepted_at' => now(),
            'consent_ip' => $request->ip(),
            'signup_lat' => $data['signup_lat'] ?? null,
            'signup_lng' => $data['signup_lng'] ?? null,
            'signup_city_name' => $signupCityName,
        ]);

        // 30 Temmuz 2026: bkz. Admin\AuthController::login() ayni yorum -
        // baska bir rolden kalma session anahtarlari burada da temizlenir.
        $request->session()->forget(['admin_id', 'admin_name', 'facility_user_id', 'facility_user_name', 'impersonator_admin_id', 'impersonator_admin_name']);
        session(['family_user_id' => $family->id, 'family_user_name' => $family->name]);

        EmailVerificationController::send($family, $brand);
        notify_admins_new_family($family, 'form');

        try {
            Mail::to($family->email)->sendNow(new FamilyWelcomeMail($family, $brand['name'], brand_route('family.dashboard')));
        } catch (\Throwable $e) {
            Log::warning('Aile hos geldin maili gonderilemedi: ' . $e->getMessage(), ['family_id' => $family->id]);
            notify_admin_of_exception($e);
        }

        return $this->afterLogin($brand);
    }

    public const KURUM_ADI_UYARISI = 'Girdiğiniz ad bir kurum adına benziyor. Kurum yetkilisiyseniz lütfen "Kurum Girişi"ni kullanın; aile üyesiyseniz "Kurum yetkilisi değilim, aile üyesiyim" kutusunu işaretleyip tekrar gönderin.';

    /** 10 Aralık 2026: aile kaydı bir kurumla eşleşince kayıt bilgilerini sahiplenme formuna taşıyıp uyarı sayfasına yönlendirir. */
    protected function kurumHesabinaYonlendir(Facility $kurum, array $bilgi)
    {
        session([
            'kurum_eslesmesi_id' => $kurum->id,
            'kurum_sahiplen_onbilgi' => array_filter(['email' => $bilgi['email'] ?? null, 'phone' => $bilgi['phone'] ?? null]),
        ]);

        return redirect(brand_route('family.kurum-hesabi'));
    }

    public function kurumHesabi()
    {
        $brand = app('currentBrand');
        $kurum = Facility::where('is_published', true)->find(session('kurum_eslesmesi_id'));
        if (! $kurum) {
            return redirect(brand_route('family.register'));
        }

        return view("themes.{$brand['theme']}.family.kurum-hesabi", ['kurum' => $kurum]);
    }

    public function showLogin(Request $request)
    {
        $brand = app('currentBrand');
        $this->donusAdresiniHatirla($request);

        return view("themes.{$brand['theme']}.family.login");
    }

    public function login(Request $request)
    {
        $brand = app('currentBrand');

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $family = FamilyUser::where('email', $credentials['email'])->first();

        // 21 Temmuz 2026: Google ile kayit olan hesaba rastgele bir sifre
        // atanir (kullanici hic bilmez) - normal sifre girisi deneyince
        // hep "hatali" cikip kullanici neden giremedigini anlayamiyordu.
        if ($family && $family->google_id && ! Hash::check($credentials['password'], $family->password)) {
            return back()->withErrors(['email' => 'Bu hesap Google ile oluşturulmuş. Lütfen "Google ile giriş yap" seçeneğini kullanın.'])->onlyInput('email');
        }

        if (! $family || ! Hash::check($credentials['password'], $family->password)) {
            return back()->withErrors(['email' => 'E-posta veya şifre hatalı.'])->onlyInput('email');
        }

        if ($family->status !== 'active') {
            return back()->withErrors(['email' => 'Hesabınız şu anda aktif değil, lütfen yönetici ile iletişime geçin.']);
        }

        $request->session()->regenerate();
        $request->session()->regenerateToken();
        // 30 Temmuz 2026: bkz. Admin\AuthController::login() ayni yorum -
        // baska bir rolden kalma session anahtarlari burada da temizlenir.
        $request->session()->forget(['admin_id', 'admin_name', 'facility_user_id', 'facility_user_name', 'impersonator_admin_id', 'impersonator_admin_name']);
        session(['family_user_id' => $family->id, 'family_user_name' => $family->name]);

        return $this->afterLogin($brand);
    }

    /**
     * 15 Aralık 2026: kurum sayfasındaki "yorum yazmak için hesap açın / giriş yapın" bağlantısı ?donus=/kurumlar/x#yorumlar
     * taşır; giriş/kayıttan sonra aile aynı sayfaya döner (afterLogin, intended_url). Yalnız site içi yol kabul edilir.
     */
    private function donusAdresiniHatirla(Request $request): void
    {
        $donus = (string) $request->query('donus', '');
        if ($donus !== '' && str_starts_with($donus, '/') && ! str_starts_with($donus, '//') && ! str_contains($donus, '\\')
            && strlen($donus) <= 300) {
            session(['intended_url' => $donus]);
        }
    }

    public function logout(Request $request)
    {
        // 15 Agustos 2026: bkz. Facility\AuthController::logout() ayni tarihli
        // yorum - impersonation session anahtarlari temizlenmiyordu, "geri
        // don" butonu sifresiz admin donusune izin vermeye devam ediyordu.
        $request->session()->forget(['family_user_id', 'family_user_name', 'impersonator_admin_id', 'impersonator_admin_name']);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect(brand_route('home'));
    }

    /**
     * Giriş/kayıt sonrası: eğer oturumda yarım kalmış bir "ücret talebi"
     * (tekli veya toplu) varsa onu simdi olusturup aile panele oyle
     * yonlendirir; yoksa direkt panel. Form doldurulmasi ile hesap
     * olusturulmasi arasinda zaman gectigi icin (kullanici mail/kayit
     * ekranini gec tamamlayabilir), kurumun hala yayinda/sahiplenilmis ve
     * kategorisinin markaya uygun oldugu burada TEKRAR dogrulanir; aksi
     * halde talep sessizce olusturulmaz.
     */
    protected function afterLogin(array $brand)
    {
        $notifier = app(OfferRequestNotificationService::class);

        if ($pending = session('pending_offer_request')) {
            session()->forget('pending_offer_request');
            $pending['family_user_id'] = session('family_user_id');

            if ($this->pendingOfferRequestIsStillValid($pending)) {
                // 27 Aralık 2026: kurum bu arada teklif hakkını kaybettiyse talep ilgi talebi olarak yöneticiye düşer.
                $kurum = ! empty($pending['facility_id']) ? Facility::find($pending['facility_id']) : null;
                if ($kurum && ! $kurum->canSendQuote()) {
                    \App\Http\Controllers\Public\OfferRequestController::ilgiTalebineCevir($kurum, $pending, (int) session('family_user_id'));

                    return redirect(brand_route('family.dashboard'))->with('success', 'Hesabınız oluşturuldu ve talebiniz ekibimize ulaştı; kuruma iletilip en kısa sürede sizinle iletişime geçilecek.');
                }
                $offerRequest = OfferRequest::create($pending);
                $notifier->notify($offerRequest);

                return redirect(brand_route('family.dashboard'))->with('success', 'Hesabınız oluşturuldu ve talebiniz iletildi. Uygun kurumlardan teklif gelmeye başlayacak.');
            }

            return redirect(brand_route('family.dashboard'))->with('info', 'Hesabınız oluşturuldu, ancak talep ettiğiniz kurum bu sırada güncellenmiş görünüyor. Lütfen kurumu tekrar arayıp talebinizi yeniden gönderin.');
        }

        if ($pendingBulk = session('pending_bulk_offer_request')) {
            session()->forget('pending_bulk_offer_request');
            $created = OfferRequestController::createBulkRequests($pendingBulk, session('family_user_id'), $notifier);

            return redirect(brand_route('family.dashboard'))->with('success', 'Hesabınız oluşturuldu ve talepleriniz '.count($created).' kuruma iletildi. Teklifler geldikçe panelinizde görünecek.');
        }

        if ($intended = session('intended_url')) {
            session()->forget('intended_url');

            return redirect($intended);
        }

        return redirect(brand_route('family.dashboard'));
    }

    private function pendingOfferRequestIsStillValid(array $pending): bool
    {
        $categoryScope = config('brands.brands')[$pending['brand']]['category_scope'] ?? [];

        if (! empty($pending['facility_id'])) {
            // 1 Eylul 2026: kullanicinin bildirdigi ("her yerde mantik
            // hatasi var, detayli incele") denetimde bulunan gercek hata -
            // OfferRequestController::store()'daki diger TUM noktalar
            // (satir 47, 101, 165) bugun ->acceptsFamilyRequests()'e
            // tasindi, ama giris yapmamis bir ailenin talebini KAYIT
            // SONRASI tekrar dogrulayan bu nokta unutulmustu. Sonuc:
            // anlasmali-ama-sahiplenilmemis bir kuruma giris yapmadan
            // teklif isteyen aile, kayit olunca talebi sessizce iptal
            // ediliyordu ("kurum guncellenmis, tekrar gonderin" mesaji).
            $facility = Facility::published()->acceptsFamilyRequests()->find($pending['facility_id']);

            return $facility && in_array($facility->category?->brand_scope, $categoryScope, true);
        }

        if (empty($pending['facility_category_id'])) {
            return false;
        }

        $category = FacilityCategory::find($pending['facility_category_id']);

        return $category && in_array($category->brand_scope, $categoryScope, true);
    }
}
