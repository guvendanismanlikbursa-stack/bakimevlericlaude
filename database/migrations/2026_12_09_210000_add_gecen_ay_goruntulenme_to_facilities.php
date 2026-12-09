<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 9 Aralık 2026: aylık sayaç sıfırlanmadan önce kurum sayfasında gösterilen "bu ay" görüntülenme sayısı saklanır
// (aylık kurum mailindeki "geçen ay X kez görüntülendi" rakamı - bkz. ResetMonthlyViewCounters, KurumAylikIlgiMaili).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->unsignedInteger('gecen_ay_goruntulenme')->nullable()->after('boosted_views_count');
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn('gecen_ay_goruntulenme');
        });
    }
};
