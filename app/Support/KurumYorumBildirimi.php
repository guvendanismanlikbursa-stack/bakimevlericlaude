<?php

namespace App\Support;

use App\Mail\KurumYeniYorumMail;
use App\Models\FacilityReview;
use App\Models\FacilityUser;
use App\Models\KurumMailKaydi;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * 15 Aralık 2026 (kullanıcı kararı): admin bir aile yorumunu onaylayınca, kurum ön kayıtlıysa kuruma mail gider.
 *  - Yalnız ön kayıtlı kurum: sahipli, anlaşmalı, panel hesabı olan (deneme dahil) ve ücretli üye kuruma gitmez.
 *  - "Bildirim istemiyorum" diyen kuruma ve geçerli e-postası olmayana gitmez.
 *  - Kurum başına 7 günde en fazla 1 yorum maili.
 *  - Kayıt kurum_mail_kayitlari'na tur=aile_yorumu ile düşer (açılma/tıklama takibi aynı); aylık sayımlar bunu saymaz.
 */
class KurumYorumBildirimi
{
    public const TUR = 'aile_yorumu';

    public const ARALIK_GUN = 7;

    /** Gönderildiyse true; gerekmiyorsa ya da gönderilemezse false. */
    public static function gonder(FacilityReview $review): bool
    {
        $f = $review->facility;
        if (! $f || ! $f->is_published || $f->is_claimed || $f->is_broker_managed || $f->talep_bildirim_iptal_at
            || $f->isActiveSubscriber() || ! filter_var((string) $f->email, FILTER_VALIDATE_EMAIL)
            || FacilityUser::where('facility_id', $f->id)->where('status', 'active')->exists()) {
            return false;
        }
        if (KurumMailKaydi::where('facility_id', $f->id)->where('tur', self::TUR)
            ->where('created_at', '>=', now()->subDays(self::ARALIK_GUN))->exists()) {
            return false;
        }

        $marka = config('brands.brands.'.$review->brand) ? $review->brand : 'bakimevleri';
        $host = config("brands.brands.{$marka}.domains.0", 'bakimevleri.com');
        $site = config("brands.brands.{$marka}.name", 'bakimevleri.com');
        $adres = fn (string $yol) => app()->environment('local', 'testing') ? url($yol) : 'https://'.$host.$yol;

        $kayit = KurumMailKaydi::create(['facility_id' => $f->id, 'tur' => self::TUR, 'ay' => now()->format('Y-m'),
            'email' => $f->email, 'token' => Str::random(32)]);
        try {
            Mail::to($f->email)->sendNow(new KurumYeniYorumMail($f, $review, $site,
                $adres('/kurum-mail/t/'.$kayit->token),
                $adres('/kurum-bildirim-iptal/'.$f->id.'/'.KurumTalepBildirimi::iptalImzasi($f->id)),
                $adres('/kurum-mail/a/'.$kayit->token)));
            $kayit->update(['gonderildi_at' => now()]);

            return true;
        } catch (\Throwable $e) {
            $kayit->update(['hata' => mb_substr($e->getMessage(), 0, 250)]);
            Log::warning('Kurum yorum maili gönderilemedi', ['facility' => $f->id, 'review' => $review->id, 'hata' => $e->getMessage()]);

            return false;
        }
    }
}
