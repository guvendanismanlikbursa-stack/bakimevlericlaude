<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\EmailVerificationController;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\FacilityTrialInvite;
use App\Models\FacilityUser;
use App\Support\KurumTalepBildirimi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 6 Aralık 2026 (ücretsiz deneme planı): kuruma özel tek kullanımlık bağlantı (mail ya da WhatsApp ile gider).
 * Kurum adını/telefonunu/şifresini yazar → panel hesabı açılır → 7 günlük deneme başlar → talepler sayfasına girer.
 * SMS yok (kullanıcı kararı): bağlantı kurumun kendi mailine gittiyse ve aynı mail yazıldıysa mail doğrulanmış sayılır;
 * aksi halde yazılan maile mevcut doğrulama maili gider.
 */
class KurumDenemeController extends Controller
{
    public function show(Request $request)
    {
        $token = (string) $request->route('token');
        $davet = FacilityTrialInvite::bul($token);
        if (! $davet || ! $davet->gecerliMi() || ! $davet->facility) {
            return view('themes._shared.kurum-deneme', ['gecersiz' => true]);
        }
        $facility = $davet->facility->loadMissing('city', 'category');
        $hesap = KurumTalepBildirimi::panelHesabi($facility);
        $bekleyen = FacilityInterestLead::where('facility_id', $facility->id)->where('created_at', '>=', now()->subDays(7))->count();

        return view('themes._shared.kurum-deneme', [
            'gecersiz' => false, 'token' => $token, 'davet' => $davet, 'facility' => $facility,
            'hesap' => $hesap, 'bekleyen' => max(1, $bekleyen),
        ]);
    }

    public function store(Request $request)
    {
        $token = (string) $request->route('token');
        $davet = FacilityTrialInvite::bul($token);
        abort_unless($davet && $davet->gecerliMi() && $davet->facility, 404);
        $facility = $davet->facility;

        // Kurumun zaten panel hesabı varsa yeni hesap açılmaz; giriş sayfasına yönlendirilir (deneme panelde başlar).
        if (KurumTalepBildirimi::panelHesabi($facility)) {
            return redirect(brand_route('facility.login'))->with('success', 'Kurumunuzun panel hesabı zaten var. Giriş yaptıktan sonra "Aile Talepleri" sayfasından talebi görebilirsiniz.');
        }

        $v = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:30',
            'email' => 'required|email|max:150|unique:facility_users,email',
            'password' => 'required|string|min:8|confirmed',
            'kvkk' => 'accepted',
        ], [
            'email.unique' => 'Bu e-posta ile açılmış bir panel hesabı zaten var. Lütfen giriş yapın ya da başka bir e-posta yazın.',
            'kvkk.accepted' => 'Devam etmek için kullanım koşullarını onaylayın.',
        ]);

        // Sitenin diğer kayıt yerleriyle aynı kural: aile hesabına ait e-posta ile kurum hesabı açılmaz.
        if ($hata = email_taken_by_other_account_type($v['email'])) {
            return back()->withErrors(['email' => $hata])->withInput($request->except('password', 'password_confirmation'));
        }

        // Bağlantı kurumun kendi mailine gittiyse ve aynı mail yazıldıysa, mail sahipliği kanıtlanmış sayılır.
        $mailDogru = $davet->kanal === 'mail' && filled($facility->email)
            && mb_strtolower(trim($facility->email)) === mb_strtolower(trim($v['email']));

        $user = DB::transaction(function () use ($v, $facility, $davet, $mailDogru) {
            $user = FacilityUser::create([
                'facility_id' => $facility->id, 'name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone'],
                'password' => Hash::make($v['password']), 'must_change_password' => false, 'status' => 'active',
                'email_verified_at' => $mailDogru ? now() : null, 'role' => 'owner',
            ]);
            $davet->forceFill(['used_at' => now()])->save();
            KurumTalepBildirimi::denemeyiBaslat($facility);

            return $user;
        });

        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $request->session()->forget(['admin_id', 'admin_name', 'family_user_id', 'family_user_name', 'impersonator_admin_id', 'impersonator_admin_name']);
        session(['facility_user_id' => $user->id, 'facility_user_name' => $user->name]);

        if (! $mailDogru) {
            try {
                EmailVerificationController::send($user, current_brand());
            } catch (\Throwable $e) {
                report($e);
            }

            return redirect(brand_route('facility.verify-email.notice'))->with('success', 'Hesabınız açıldı ve 7 günlük ücretsiz deneme başladı. Talepleri görmek için e-postanıza gelen doğrulama bağlantısına tıklayın.');
        }

        return redirect(brand_route('facility.talepler.index'))->with('success', 'Hesabınız açıldı, 7 günlük ücretsiz denemeniz başladı.');
    }

    /** Maildeki "bildirim istemiyorum" bağlantısı (kuruma özel imzalı). */
    public function bildirimIptal(Request $request)
    {
        $facility = Facility::findOrFail((int) $request->route('facility'));
        $imza = (string) $request->route('imza');
        abort_unless(hash_equals(KurumTalepBildirimi::iptalImzasi($facility->id), $imza), 404);
        if (! $facility->talep_bildirim_iptal_at) {
            $facility->forceFill(['talep_bildirim_iptal_at' => now()])->save();
        }

        return view('themes._shared.kurum-deneme', ['gecersiz' => false, 'iptal' => true, 'facility' => $facility]);
    }
}
