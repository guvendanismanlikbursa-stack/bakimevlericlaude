<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 27 Aralık 2026 (kullanıcı kararı): eski düzende sahiplenip 5 ücretsiz teklif hakkıyla çalışan kurumun hakkı
// bitince 7 günlük üyelik süresi başlar; bu sütun hakkın bittiği anı tutar.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('facilities', 'teklif_hakki_bitti_at')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->timestamp('teklif_hakki_bitti_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('facilities', 'teklif_hakki_bitti_at')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->dropColumn('teklif_hakki_bitti_at');
            });
        }
    }
};
