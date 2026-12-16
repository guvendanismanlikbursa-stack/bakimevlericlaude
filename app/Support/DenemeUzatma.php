<?php

namespace App\Support;

use App\Mail\KurumDenemeHatirlatmaMail;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\FacilityQuestion;
use App\Models\FacilityReview;
use App\Models\OfferRequest;
use App\Models\VisitRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 15 Aralık 2026 (kullanıcı kararı): denemesinde hiç aile talebi, sorusu ya da yorumu gelmeyen kurumun denemesi
 * ilk talep gelene kadar uzar (üst sınır yok). İlk talep / soru / yorum geldiğinde deneme 5 gün sonra biter ve
 * kuruma "5 gün içinde denemeniz sona erecek" maili gider. Uzatma kararı her sabah KurumDenemeGorevleri'nde verilir.
 */
class DenemeUzatma
{
    public const SON_GUN = 5;

    /** Uzatma süresince bitiş tarihi olarak tutulan uzak tarih (deneme "sürüyor" sayılsın diye).
     *  16 Aralık 2026: trial_ends_at TIMESTAMP sütunu 2038-01-19'dan sonrasını kabul etmiyor; 2099 yazılınca her sabahki
     *  görev hata verip durmuştu. Bu yüzden 2037 sonu. */
    public const UZATMA_BITIS = '2037-12-31 23:59:59';

    /** Aile temasları: talep (her kaynaktan), teklif / ziyaret / kontenjan talebi, soru, site yorumu. */
    public const MODELLER = [FacilityInterestLead::class, OfferRequest::class, VisitRequest::class, FacilityQuestion::class, FacilityReview::class];

    public static function talepGeldiMi(Facility $f, \DateTimeInterface $sonra): bool
    {
        foreach (self::MODELLER as $model) {
            if ($model::where('facility_id', $f->id)->where('created_at', '>=', $sonra)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Denemesi bitmek üzere ya da bitmiş, denemede hiç talep almamış kurumun denemesini ilk talebe kadar uzatır. */
    public static function uzat(Facility $f): bool
    {
        if (! $f->trial_started_at || $f->deneme_uzatma_at || $f->isActiveSubscriber() || $f->is_broker_managed
            || static::talepGeldiMi($f, $f->trial_started_at)) {
            return false;
        }
        $f->forceFill(['deneme_uzatma_at' => now(), 'trial_ends_at' => self::UZATMA_BITIS])->save();
        static::mailGonder($f, 'uzatildi');

        return true;
    }

    /** Bir aile teması kaydedildiğinde çağrılır: kurum ilk talebi bekliyorsa denemeyi 5 gün sonra bitecek şekilde ayarlar. */
    public static function talepGeldi(?int $facilityId): void
    {
        $f = $facilityId ? Facility::find($facilityId) : null;
        if (! $f || ! $f->denemeIlkTalebiBekliyor() || $f->isActiveSubscriber()) {
            return;
        }
        $f->forceFill(['deneme_ilk_talep_at' => now(), 'trial_ends_at' => now()->addDays(self::SON_GUN), 'deneme_hatirlatma_at' => null])->save();
        \Illuminate\Support\defer(fn () => static::mailGonder($f->fresh(), 'ilk_talep'));
    }

    public static function mailGonder(Facility $f, string $tur): bool
    {
        $hesap = KurumTalepBildirimi::panelHesabi($f);
        if (! $hesap || $f->talep_bildirim_iptal_at) {
            return false;
        }
        try {
            Mail::to($hesap->email)->sendNow(new KurumDenemeHatirlatmaMail($f, $tur,
                static::adres($f, '/kurum-panel/talepler'), static::adres($f, '/kurum-panel/paketler'), 0));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Kurum deneme uzatma maili gönderilemedi', ['facility' => $f->id, 'tur' => $tur, 'hata' => $e->getMessage()]);

            return false;
        }
    }

    /** Kurumun kayıtlı olduğu sitenin alan adıyla panel adresi. */
    public static function adres(Facility $f, string $yol): string
    {
        $alan = config('brands.brands.'.facility_login_brand_slug($f).'.domains.0');

        return $alan && str_ends_with($alan, '.com') && ! app()->environment('local', 'testing') ? 'https://'.$alan.$yol : url($yol);
    }
}
