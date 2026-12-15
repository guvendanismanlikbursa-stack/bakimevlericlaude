<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 15 Aralık 2026 (kullanıcı kararı): denemede hiç aile talebi / sorusu / yorumu gelmeyen kurumun denemesi
// ilk talep gelene kadar uzar (üst sınır yok); ilk talep gelince deneme 5 gün sonra biter (bkz. App\Support\DenemeUzatma).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            if (! Schema::hasColumn('facilities', 'deneme_uzatma_at')) {
                $table->timestamp('deneme_uzatma_at')->nullable();
            }
            if (! Schema::hasColumn('facilities', 'deneme_ilk_talep_at')) {
                $table->timestamp('deneme_ilk_talep_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            foreach (['deneme_uzatma_at', 'deneme_ilk_talep_at'] as $k) {
                if (Schema::hasColumn('facilities', $k)) {
                    $table->dropColumn($k);
                }
            }
        });
    }
};
