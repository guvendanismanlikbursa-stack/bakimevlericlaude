<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 15 Aralık 2026 (kullanıcının talebi): kurumun arama sonuçlarında ve listelerde kaç kez gösterildiği (gerçek sayım,
// tarayıcıda betik çalıştıran ve sayfada hareket eden ziyaretçiler; botlar sayılmaz). Bu ay / tüm zamanlar / geçen ay (mail için).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            if (! Schema::hasColumn('facilities', 'list_impressions_month')) {
                $table->unsignedInteger('list_impressions_month')->default(0);
            }
            if (! Schema::hasColumn('facilities', 'list_impressions_total')) {
                $table->unsignedBigInteger('list_impressions_total')->default(0);
            }
            if (! Schema::hasColumn('facilities', 'gecen_ay_liste_gosterim')) {
                $table->unsignedInteger('gecen_ay_liste_gosterim')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            foreach (['list_impressions_month', 'list_impressions_total', 'gecen_ay_liste_gosterim'] as $k) {
                if (Schema::hasColumn('facilities', $k)) {
                    $table->dropColumn($k);
                }
            }
        });
    }
};
