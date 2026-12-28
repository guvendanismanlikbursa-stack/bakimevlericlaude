<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RedirectsOutOfRangePagination;
use App\Http\Controllers\Controller;
use App\Mail\FacilityClaimApprovedMail;
use App\Models\BalanceLog;
use App\Models\FacilityClaim;
use App\Models\FacilityUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class FacilityClaimController extends Controller
{
    use RedirectsOutOfRangePagination;

    public function index(Request $request)
    {
        // 28 Aralık 2026: kurumu sonradan silinen başvurularda sayfa çökmesin; silinen kurum da adıyla görünür.
        $query = FacilityClaim::with(['facility' => fn ($q) => $q->withTrashed()]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        } else {
            $query->where('status', 'pending');
        }

        $claims = $query->latest()->paginate(15)->withQueryString();

        if ($redirect = $this->redirectIfPageOutOfRange($request, $claims)) {
            return $redirect;
        }

        return view('admin.claims.index', compact('claims'));
    }

    public function show(FacilityClaim $claim)
    {
        $claim->load(['facility' => fn ($q) => $q->withTrashed()]);

        return view('admin.claims.show', compact('claim'));
    }

    /**
     * 13 Agustos 2026: kullanicinin talebi - belge yukleme artik basvuru
     * ANINDA zorunlu degil (surtunmeyi azaltmak icin), ama bu tek basli
     * bir gevseklik degil: admin belgesiz bir basvuruyu ASLA onaylayamaz.
     * Belge sonradan WhatsApp/e-posta ile gelirse admin bu formdan
     * kuruma ekler, sonra normal sekilde onaylar. 24 saat icinde belge
     * hala gelmezse App\Console\Commands\ExpireUndocumentedClaims basvuruyu
     * zaten otomatik siler.
     */
    public function uploadDocument(Request $request, FacilityClaim $claim)
    {
        abort_if($claim->status !== 'pending', 400, 'Bu basvuru artik bekleyen durumda degil.');

        $data = $request->validate([
            'document' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $path = $request->file('document')->store('claims', 'local');
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return back()->withErrors(['document' => 'Belge yüklenirken bir sorun oluştu, lütfen tekrar deneyin.']);
        }

        $oldPath = $claim->document_path;
        $claim->update(['document_path' => $path]);
        if ($oldPath) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($oldPath);
        }

        log_admin_event('facility_claim_document_uploaded', $claim);

        return back()->with('success', 'Belge eklendi, şimdi başvuruyu onaylayabilirsiniz.');
    }

    public function approve(Request $request, FacilityClaim $claim)
    {
        // GUVENLIK: belgesiz hicbir basvuru onaylanamaz - suistimal
        // (baskasinin kurumunu belgesiz sahiplenmeye kalkma) riskine karsi
        // tek sabit kapi budur (bkz. store() ve ExpireUndocumentedClaims).
        abort_if(! $claim->document_path, 400, 'Bu başvuruda henüz evrak yok, önce evrak eklenmeli.');

        // 25 Agustos 2026: bkz. Facility\TeamController::invite() ayni
        // tarihli yorum - sembolsuz sifre, mailde tam secilebilir/kopyalanabilir.
        $temporaryPassword = Str::password(14, symbols: false);
        // 9 Aralık 2026 (kullanıcı kararı): sahiplenmede hediye teklif hakkı verilmez (talepler yalnız üyelere);
        // yerine 7 günlük ücretsiz deneme başlar (aşağıda, kurum daha önce deneme kullanmadıysa).
        $freeCredits = 0;

        $mailPayload = DB::transaction(function () use ($claim, $temporaryPassword, $freeCredits) {
            $claim = FacilityClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
            // 12 Agustos 2026: kullanicinin talebi - admin daha once
            // reddettigi bir basvuruyu gerekirse (ör. basvuran ek belge
            // gonderdiyse) sonradan onaylayabilmeli; sadece zaten ONAYLANMIS
            // bir basvurunun tekrar islenmesini engelliyoruz.
            abort_if($claim->status === 'approved', 400, 'Bu basvuru zaten onaylanmis.');

            $facility = $claim->facility()->lockForUpdate()->firstOrFail();
            abort_if($facility->is_claimed, 400, 'Bu kurum zaten sahiplenilmis.');

            // 6 Aralık 2026 (kullanıcı onayı): ücretsiz denemede kurum panel hesabını zaten açmış olabilir. Başvurudaki
            // e-posta AYNI kurumun hesabıysa yeni hesap açılmaz, o hesap sahiplenme yetkisi kazanır (şifresi değişmez).
            // Başka bir kurumun hesabıysa eskisi gibi hata verilir.
            $mevcutHesap = FacilityUser::where('email', $claim->applicant_email)->first();
            if ($mevcutHesap && (int) $mevcutHesap->facility_id !== (int) $facility->id) {
                return ['error' => 'Bu e-posta zaten bir kurum hesabina ait. Baska bir basvuru/e-posta gerekiyor.'];
            }

            if (! $mevcutHesap && ($error = email_taken_by_other_account_type($claim->applicant_email))) {
                return ['error' => $error];
            }

            $facilityUser = $mevcutHesap ? tap($mevcutHesap)->update(['status' => 'active', 'role' => 'owner']) : FacilityUser::create([
                'facility_id' => $facility->id,
                'name' => $claim->applicant_name,
                'email' => $claim->applicant_email,
                'phone' => $claim->applicant_phone,
                'password' => Hash::make($temporaryPassword),
                'must_change_password' => true,
                'status' => 'active',
                'email_verified_at' => null,
                'signup_lat' => $claim->applicant_lat,
                'signup_lng' => $claim->applicant_lng,
                'signup_city_name' => $claim->applicant_city_name,
                'signup_ip' => $claim->applicant_ip,
            ]);

            // 14 Agustos 2026: kullanicinin talebi - "ay sonuna kadar
            // sahiplenenler ucretsiz olarak one cikan kurumlarda listelenecek"
            // (bkz. facility_featured_campaign_deadline() - TEK kaynak,
            // sahiplenme sayfasi ve WhatsApp daveti de ayni tarihi kullanir).
            $update = [
                'is_claimed' => true,
                'claimed_at' => now(),
                'free_quote_credits' => (int) $facility->free_quote_credits + $freeCredits,
                'invitation_status' => 'approved',
                'invitation_status_at' => now(),
            ];
            if (facility_featured_campaign_active()) {
                $update['is_featured'] = true;
            }
            if (! $facility->trial_started_at && ! $facility->isActiveSubscriber() && ! $facility->is_broker_managed) {
                $update['trial_started_at'] = now();
                $update['trial_ends_at'] = now()->addDays(\App\Support\KurumTalepBildirimi::DENEME_GUN);
            }
            $facility->forceFill($update)->save();

            // 10 Agustos 2026: kurum sahiplenildiginde artik gercek bir
            // sahibi var - veri cekiciden/on-kayittan kalma 'facilities/
            // demo/...' sablon gorselleri (gercek dosyasi hic olmayan,
            // "ÖRNEKTİR" filigranli placeholder'lar) burada yanilticidir,
            // sahiplenme onaylanir onaylanmaz otomatik temizlenir. Sadece
            // path prefix'i kesin eslesirse siler - kurumun kendi yukledigi
            // HICBIR gercek gorsele (facilities/RANDOM.webp) dokunmaz.
            \App\Models\FacilityImage::where('facility_id', $facility->id)
                ->where('path', 'like', 'facilities/demo/%')
                ->delete();

            if ($freeCredits > 0) BalanceLog::create([
                'facility_id' => $facility->id,
                'type' => 'claim_bonus_credits',
                'amount' => 0,
                'credits_amount' => $freeCredits,
                'balance_after' => $facility->balance,
                'credits_after' => $facility->free_quote_credits,
                'admin_id' => session('admin_id'),
                'note' => 'Sahiplenme onayi bonus hakki.',
            ]);

            $claim->update([
                'status' => 'approved',
                'reviewed_by' => session('admin_id'),
                'reviewed_at' => now(),
            ]);

            return [
                'facility' => $facility,
                'email' => $claim->applicant_email,
                'password' => $mevcutHesap ? null : $temporaryPassword,
                'mevcut_hesap' => (bool) $mevcutHesap,
                'login_url' => facility_brand_login_url($claim->brand),
            ];
        });

        if (isset($mailPayload['error'])) {
            return back()->withErrors(['email' => $mailPayload['error']]);
        }

        // Mail::queue kullanildi: QUEUE_CONNECTION=sync iken aninda,
        // ileride database/redis queue'ya gecilince arka planda gonderilir.
        // Boylece admin onay islemi SMTP gecikmesine takilmaz.
        // Mevcut (deneme) hesapta şifre değişmediği için geçici şifreli onay maili gönderilmez; hoş geldin maili gider.
        if (! $mailPayload['mevcut_hesap']) try {
            Mail::to($mailPayload['email'])->sendNow(
                new FacilityClaimApprovedMail($mailPayload['facility'], $mailPayload['email'], $mailPayload['password'], $mailPayload['login_url'],
                    \App\Models\SubscriptionPackage::sahiplenmeSecimindenBul($claim->fresh()->note), platform_banka_bilgisi($claim->brand))
            );
        } catch (\Throwable $e) {
            Log::warning('Sahiplenme onay maili gonderilemedi: ' . $e->getMessage(), ['facility_id' => $mailPayload['facility']->id]);
            notify_admin_of_exception($e);
        }

        try {
            Mail::to($mailPayload['email'])->sendNow(
                new \App\Mail\FacilityWelcomeMail($mailPayload['facility'], $mailPayload['email'], config("brands.brands.{$claim->brand}.name", $claim->brand), $mailPayload['login_url'],
                    $mailPayload['mevcut_hesap'] ? \App\Models\SubscriptionPackage::sahiplenmeSecimindenBul($claim->fresh()->note) : null, platform_banka_bilgisi($claim->brand))
            );
        } catch (\Throwable $e) {
            Log::warning('Kurum hos geldin maili gonderilemedi: ' . $e->getMessage(), ['facility_id' => $mailPayload['facility']->id]);
            notify_admin_of_exception($e);
        }

        $onaylananHesap = \App\Models\FacilityUser::where('email', $mailPayload['email'])->firstOrFail();
        if (! $onaylananHesap->hasVerifiedEmail()) {
            \App\Http\Controllers\Facility\EmailVerificationController::send($onaylananHesap, config("brands.brands.{$claim->brand}"));
        }

        log_admin_event('facility_claim_approved', $claim, ['facility_id' => $mailPayload['facility']->id]);

        $facilityUser = \App\Models\FacilityUser::where('email', $mailPayload['email'])->first();
        notify_user($facilityUser, 'claim_approved', 'Sahiplenme başvurunuz onaylandı', $mailPayload['mevcut_hesap']
            ? 'Kurumunuz sahiplenildi; mevcut panel hesabınızla ve şifrenizle devam edebilirsiniz.'
            : 'Kurum hesabınız aktifleşti, giriş bilgileri e-posta ile gönderildi.');

        if ($mailPayload['mevcut_hesap']) {
            return redirect()->route('admin.claims.index')->with('success', "Başvuru onaylandı. Kurumun bu e-postayla ({$mailPayload['email']}) açılmış panel hesabı zaten vardı; yeni hesap açılmadı, mevcut hesap sahiplenme yetkisi kazandı (şifresi değişmedi).");
        }

        // 30 Temmuz 2026: gecici sifre SADECE mail icine gomuluyordu, admin
        // paneli mail gecikirse/gitmezse (bkz. Gmail SMTP gecikme sorunu)
        // hicbir yerde goremiyordu - basvuru sahibine telefonla vb. manuel
        // iletebilecegi bir yol yoktu. Artik onay ekraninda da gosteriliyor.
        //
        // 13 Agustos 2026: kullanicinin talebi - kurum yetkilisi mailini
        // sik kontrol etmeyebilir ama zaten WhatsApp'tan geldi. Admin tek
        // tikla ayni giris bilgilerini WhatsApp'tan da gonderebilsin diye
        // hazir mesajli bir wa.me linki oturuma tasiniyor (bkz.
        // admin.layout'taki genel basari banner'i).
        session()->flash('claim_whatsapp_link', $this->buildCredentialsWhatsappUrl(
            $claim->applicant_phone, $mailPayload['facility']->name, $mailPayload['email'], $mailPayload['password'], $mailPayload['login_url']
        ));

        return redirect()->route('admin.claims.index')->with('success', "Başvuru onaylandı, giriş bilgileri e-posta ile gönderildi. E-posta ulaşmazsa şu bilgileri kullanıcıya siz iletebilirsiniz — E-posta: {$mailPayload['email']} / Geçici şifre: {$mailPayload['password']}");
    }

    private function buildCredentialsWhatsappUrl(?string $phone, string $facilityName, string $email, string $password, string $loginUrl): ?string
    {
        if (! $phone || classify_phone_type($phone) !== 'mobile') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            // zaten ulke koduyla birlikte
        } elseif (str_starts_with($digits, '0')) {
            $digits = '90'.substr($digits, 1);
        } else {
            $digits = '90'.$digits;
        }

        $message = "Merhaba, \"{$facilityName}\" kurumunun sahiplenme başvurusu onaylandı!\n\n"
            ."Giriş bilgileriniz:\nE-posta: {$email}\nGeçici şifre: {$password}\n\nGiriş yapmak için: {$loginUrl}";

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }

    // 25 Agustos 2026: eski private facilityLoginUrl() kaldirildi, ayni
    // mantik artik genel facility_brand_login_url() helper'inda (bkz.
    // app/helpers.php) - Admin\FacilityController::instantClaim() ve
    // Admin\UserController::resetFacilityUserPassword() de ayni fonksiyonu
    // kullanir, uc ayri kopyanin birbirinden sapma riski ortadan kalkti.

    public function reject(Request $request, FacilityClaim $claim)
    {
        $data = $request->validate(['admin_note' => 'nullable|string|max:1000']);

        DB::transaction(function () use ($claim, $data) {
            $claim = FacilityClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
            abort_if($claim->status !== 'pending', 400, 'Bu basvuru zaten islenmis.');

            $claim->update([
                'status' => 'rejected',
                'admin_note' => $data['admin_note'] ?? null,
                'reviewed_by' => session('admin_id'),
                'reviewed_at' => now(),
            ]);
        });

        log_admin_event('facility_claim_rejected', $claim, ['admin_note' => $data['admin_note'] ?? null]);

        // 28 Temmuz 2026: red edilen basvuru sahibinin henuz bir kullanici
        // hesabi yok (hesap sadece onayda aciliyor), bu yuzden notify_user()
        // kullanilamaz - basvuru reddedildiginde applicant_email'e DOGRUDAN
        // mail atilan tek nokta burasi. Onceden bu uc hicbir bildirim
        // gondermiyordu, basvuru sahibi reddedildigini hicbir zaman ogrenmiyordu.
        try {
            Mail::to($claim->applicant_email)->sendNow(new \App\Mail\FacilityClaimRejectedMail($claim));
        } catch (\Throwable $e) {
            Log::warning('Sahiplenme red maili gonderilemedi: ' . $e->getMessage(), ['claim_id' => $claim->id]);
            notify_admin_of_exception($e);
        }

        return back()->with('success', 'Basvuru reddedildi.');
    }
}