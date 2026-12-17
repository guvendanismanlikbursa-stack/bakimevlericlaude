<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SiteStatsController;
use App\Services\FacilityIlgiOzeti;
use Illuminate\Console\Command;

/**
 * 17 Aralık 2026: kullanıcının bildirdiği yavaşlık - admin Pano (~15 sn), Satış Fırsatları
 * (5-11 sn) ve Site İstatistikleri (~2,5 sn) her açılışta büyük tabloları baştan topluyordu.
 * Bu görev 5 dakikada bir ağır rakamları önceden hazırlar; paneli açan kimse beklemez,
 * rakamlar en fazla 5 dakika geriden gelir.
 */
class AdminPanelOnbellek extends Command
{
    protected $signature = 'admin:panel-onbellek';

    protected $description = 'Admin panelinin ağır rakamlarını (Pano, Satış Fırsatları, bot kayıtları) önceden hazırlar';

    public function handle(): int
    {
        $adimlar = [
            'Satış Fırsatları ilgi özeti' => fn () => FacilityIlgiOzeti::yenile(),
            'Pano' => fn () => app(DashboardController::class)->onbellegiYenile(),
            'Bot engel listesi' => fn () => SiteStatsController::botEngelSayfasi(null, true),
        ];
        $hata = false;
        foreach ($adimlar as $ad => $adim) {
            $t = microtime(true);
            try {
                $adim();
                $this->line($ad.': '.round((microtime(true) - $t) * 1000).' ms');
            } catch (\Throwable $e) {
                // Bir adım bozulursa diğerleri yine çalışsın; hata kaydı ve izleme için rapor edilir.
                report($e);
                $this->error($ad.': '.$e->getMessage());
                $hata = true;
            }
        }

        return $hata ? self::FAILURE : self::SUCCESS;
    }
}
