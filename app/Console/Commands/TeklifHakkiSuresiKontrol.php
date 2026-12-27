<?php

namespace App\Console\Commands;

use App\Models\Facility;
use App\Models\FacilityUser;
use Illuminate\Console\Command;

/**
 * 27 Aralık 2026 (kullanıcı kararı): ücretsiz teklif hakkı biten sahipli kurum 7 gün içinde üye olmazsa
 * ön kayıtlı kuruma döner. Panel hesabı açık kalır, kurum istediği zaman üye olabilir.
 */
class TeklifHakkiSuresiKontrol extends Command
{
    protected $signature = 'kurum:teklif-hakki-suresi';

    protected $description = 'Teklif hakkı bitip 7 günde üye olmayan sahipli kurumları ön kayıtlıya döndürür';

    public function handle(): int
    {
        $donen = 0;
        Facility::query()->whereNotNull('teklif_hakki_bitti_at')->get()->each(function (Facility $f) use (&$donen) {
            // Bu arada üye olmuş, yeniden hak almış, anlaşmalı olmuş ya da zaten ön kayıtlıya dönmüş kurumda süre iptal.
            if ($f->isMember() || $f->is_broker_managed || ! $f->is_claimed || $f->free_quote_credits > 0) {
                $f->forceFill(['teklif_hakki_bitti_at' => null])->save();

                return;
            }
            if ($f->teklifHakkiSonGun()->isFuture()) {
                return;
            }
            notify_admins_owner_activity($f, 'Ön kayıtlıya döndü', '7 günlük üyelik süresi doldu, kurum üye olmadığı için ön kayıtlı kuruma döndü. Panel hesabı açık.');
            $f->forceFill(['is_claimed' => false, 'claimed_at' => null, 'teklif_hakki_bitti_at' => null])->save();
            FacilityUser::where('facility_id', $f->id)->where('status', 'active')->get()->each(function ($u) use ($f) {
                try {
                    notify_user($u, 'teklif_hakki_sure_doldu', 'Kurumunuz ön kayıtlı kuruma döndü',
                        '7 günlük süre içinde üyelik başlamadığı için kurumunuz ön kayıtlı kuruma döndü. Paneliniz açık; üye olduğunuzda ailelerden gelen talepler yeniden size ulaşır.',
                        ['facility_id' => $f->id]);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Ön kayıtlıya dönüş bildirimi gönderilemedi: '.$e->getMessage(), ['facility_id' => $f->id]);
                }
            });
            $donen++;
        });
        $this->info("{$donen} kurum ön kayıtlıya döndü.");

        return self::SUCCESS;
    }
}
