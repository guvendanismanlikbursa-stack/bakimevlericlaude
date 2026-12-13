<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 15 Aralık 2026 (kullanıcının talebi): "eklenen" görüntülenmenin TÜM ZAMANLAR toplamı (aylık sayaç ay başında sıfırlanıyor).
// Başlangıç değeri bu ayın eklenenidir; önceki aylarda eklenenler ayrı tutulmadığı için bilinmiyor.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('facilities', 'boosted_views_total')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->unsignedInteger('boosted_views_total')->default(0)->after('boosted_views_count');
            });
            DB::table('facilities')->update(['boosted_views_total' => DB::raw('boosted_views_count')]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('facilities', 'boosted_views_total')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->dropColumn('boosted_views_total');
            });
        }
    }
};
