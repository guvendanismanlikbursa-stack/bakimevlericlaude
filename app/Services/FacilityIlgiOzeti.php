<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 17 Aralık 2026: Satış Fırsatları'nın "son 30 gün gerçek ilgi" rakamları.
 * Eskiden her sayfa açılışında ilgi tablosunun tamamı toplanıyordu; artık
 * admin:panel-onbellek görevi 5 dakikada bir facility_ilgi_ozeti tablosunu
 * yeniler, sayfa sadece bu küçük tabloyu okur. Görev bir sebeple çalışmazsa
 * sayfa açılışında kendisi yeniler (rakamlar asla 15 dakikadan eski kalmaz).
 */
class FacilityIlgiOzeti
{
    public const SON_YENILEME = 'admin:ilgi-ozeti:son-yenileme';

    public static function yenile(): void
    {
        $since = now()->subDays(30);

        DB::transaction(function () use ($since) {
            DB::table('facility_ilgi_ozeti')->delete();
            DB::statement("
                INSERT INTO facility_ilgi_ozeti (facility_id, ilgi_js, ilgi_rv, ilgi_ara, ilgi_wa, ilgi_yol, ilgi_istek, ilgi_talep)
                SELECT facility_id, SUM(js), SUM(rv), SUM(ara), SUM(wa), SUM(yol), SUM(istek), SUM(talep) FROM (
                    SELECT facility_id,
                        SUM(type = 'js_view') AS js, SUM(type = 'real_view') AS rv, SUM(type = 'phone_click') AS ara,
                        SUM(type = 'whatsapp_click') AS wa, SUM(type = 'directions_click') AS yol,
                        SUM(type IN ('phone_intent', 'whatsapp_intent')) AS istek, 0 AS talep
                    FROM facility_engagement_events
                    WHERE created_at >= ? AND type IN ('js_view', 'real_view', 'phone_click', 'whatsapp_click', 'directions_click', 'phone_intent', 'whatsapp_intent')
                    GROUP BY facility_id
                    UNION ALL
                    SELECT facility_id, 0, 0, 0, 0, 0, 0, COUNT(*)
                    FROM facility_interest_leads
                    WHERE created_at >= ? AND facility_id IS NOT NULL
                    GROUP BY facility_id
                ) t GROUP BY facility_id
            ", [$since, $since]);
        });

        Cache::forever(self::SON_YENILEME, now()->timestamp);
    }

    /** Görev aksadıysa (15 dakikadan eski) sayfa açılışında yeniler. */
    public static function gerekirseYenile(): void
    {
        $son = (int) Cache::get(self::SON_YENILEME, 0);
        if ($son < now()->subMinutes(15)->timestamp) {
            self::yenile();
        }
    }
}
