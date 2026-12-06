<?php

namespace App\Support;

use App\Mail\KurumTalepDavetMail;
use App\Mail\KurumYeniTalepMail;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\FacilityTrialInvite;
use App\Models\FacilityUser;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * 6 Aralık 2026: kullanıcının planı - ücretsiz deneme + gerçek talep kilidi.
 *
 * İlk temas YÖNETİCİNİN elinden geçer (kullanıcı kararı): "İlgi ve Ücret Talepleri" listesinde
 *  - cep hatlı kurum: "WhatsApp'tan gönder" → WhatsApp'ta hazır mesaj + AYNI ANDA kurumun mailine bildirim,
 *  - sabit hatlı kurum: telefonla aradıktan sonra "İşlem yapıldı" → kurumun mailine bildirim.
 * Kurum denemeye başlamış ya da üye ise sonraki talepler kendiliğinden kurumun mailine gider (yeniTalepBildir).
 * Kurum başına günde en fazla 5 bildirim maili; "bildirim istemiyorum" diyen kuruma mail gitmez.
 * Talebin içeriği yalnız deneme/üyelikte, ailenin telefonu yalnız ücretli üyelikte görünür (Facility::talepAcikMi).
 */
class KurumTalepBildirimi
{
    public const GUNLUK_MAIL_SINIRI = 5;

    public const DENEME_GUN = 7;

    /** Kurumun panel hesabı (aktif) var mı. */
    public static function panelHesabi(Facility $f): ?FacilityUser
    {
        return FacilityUser::where('facility_id', $f->id)->where('status', 'active')->orderBy('id')->first();
    }

    /** Talebin geldiği sitenin alan adıyla tam adres (yerelde /site/{marka} öneki brand_route ile gelir). */
    public static function adres(FacilityInterestLead $lead, string $yol): string
    {
        $alan = config('brands.brands.'.$lead->brand.'.domains')[0] ?? null;

        return $alan && ! app()->environment('local', 'testing') ? 'https://'.$alan.$yol : url($yol);
    }

    public static function davetOlustur(FacilityInterestLead $lead, string $kanal): string
    {
        $token = Str::random(40);
        FacilityTrialInvite::create([
            'facility_id' => $lead->facility_id, 'lead_id' => $lead->id, 'token_hash' => hash('sha256', $token),
            'kanal' => $kanal, 'expires_at' => now()->addDays(14),
        ]);

        return static::adres($lead, '/kurum-deneme/'.$token);
    }

    /** Kurum hesabı varsa panele, yoksa deneme bağlantısına giden adres. */
    public static function kurumBaglantisi(FacilityInterestLead $lead, string $kanal): string
    {
        return static::panelHesabi($lead->facility) ? static::adres($lead, '/kurum-panel/talepler') : static::davetOlustur($lead, $kanal);
    }

    public static function whatsappMetni(FacilityInterestLead $lead, string $baglanti): string
    {
        $f = $lead->facility;
        $yer = trim(($f->district ? $f->district.', ' : '').($f->city->name ?? ''), ', ');

        return "Merhaba, {$f->name} yetkilisine yazıyoruz. Sitemizde ({$lead->brand}.com) {$yer} bölgesinden bir aile kurumunuzdan "
            ."bilgi ve fiyat talebinde bulundu. Talebi görmek ve aileye cevap vermek için: {$baglanti}";
    }

    public static function whatsappAdresi(Facility $f, string $metin): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $f->phone);
        if (strlen($d) < 10) {
            return null;
        }
        $d = '90'.substr($d, -10);

        return 'https://wa.me/'.$d.'?text='.rawurlencode($metin);
    }

    public static function bugunGidenMail(Facility $f): int
    {
        return FacilityInterestLead::where('facility_id', $f->id)->where('kurum_mail_at', '>=', now()->startOfDay())->count();
    }

    /** Kuruma "talep geldi" maili (deneme davetli ya da panel bağlantılı). Gönderilemezse sebebi talebe yazılır. */
    public static function kurumaMail(FacilityInterestLead $lead, string $kanal): bool
    {
        $f = $lead->facility;
        $neden = match (true) {
            ! filled($f->email) || ! filter_var($f->email, FILTER_VALIDATE_EMAIL) => 'kurumun maili yok',
            (bool) $f->talep_bildirim_iptal_at => 'kurum bildirim istemiyor',
            static::bugunGidenMail($f) >= static::GUNLUK_MAIL_SINIRI => 'günlük 5 mail sınırı doldu',
            default => null,
        };
        if ($neden) {
            $lead->forceFill(['kurum_mail_hata' => $neden])->save();

            return false;
        }
        $hesap = static::panelHesabi($f);
        $alici = $hesap?->email ?: $f->email;
        $iptal = static::adres($lead, '/kurum-bildirim-iptal/'.$f->id.'/'.static::iptalImzasi($f->id));
        try {
            $acik = $hesap && ($f->isTrialActive() || $f->isActiveSubscriber() || $f->is_broker_managed);
            $mail = $acik
                ? new KurumYeniTalepMail($f, $lead, static::adres($lead, '/kurum-panel/talepler'), $iptal)
                : new KurumTalepDavetMail($f, $lead, static::kurumBaglantisi($lead, $kanal), $iptal);
            Mail::to($alici)->sendNow($mail);
            $lead->forceFill(['kurum_mail_at' => now(), 'kurum_mail_hata' => null])->save();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Kurum talep maili gönderilemedi', ['lead' => $lead->id, 'hata' => $e->getMessage()]);
            $lead->forceFill(['kurum_mail_hata' => mb_substr('gönderilemedi: '.$e->getMessage(), 0, 250)])->save();

            return false;
        }
    }

    /**
     * Aile formu gönderince: kurum denemede / üye / anlaşmalı ve panel hesabı varsa talep KENDİLİĞİNDEN kuruma bildirilir
     * (yöneticinin elle iletmesi yalnız ilk temas için). Diğer kurumlar için hiçbir şey yapılmaz (yönetici listesinde bekler).
     */
    public static function yeniTalepBildir(FacilityInterestLead $lead): void
    {
        $f = $lead->facility;
        if ($f && static::panelHesabi($f) && ($f->isTrialActive() || $f->isActiveSubscriber() || $f->is_broker_managed)) {
            static::kurumaMail($lead, 'mail');
        }
    }

    /** "Bildirim istemiyorum" bağlantısının kuruma özel imzası (alan adından bağımsız, uygulama anahtarıyla). */
    public static function iptalImzasi(int $facilityId): string
    {
        return substr(hash_hmac('sha256', 'talep-bildirim-iptal:'.$facilityId, (string) config('app.key')), 0, 32);
    }

    /** Deneme ilk gerçek taleple başlar; üye ya da anlaşmalı kuruma deneme açılmaz. */
    public static function denemeyiBaslat(Facility $f): void
    {
        if ($f->trial_started_at || $f->isActiveSubscriber() || $f->is_broker_managed) {
            return;
        }
        $f->forceFill(['trial_started_at' => now(), 'trial_ends_at' => now()->addDays(static::DENEME_GUN)])->save();
    }
}
