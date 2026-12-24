<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 25 Aralık 2026 (kullanıcının talebi): satıştan önceki pazarlama aşaması - görüşmede kuruma hangi
// hizmetin teklif edildiği ve kurumun cevabı (bkz. admin CRM "Teklif takibi").
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facility_marketing_notes', function (Blueprint $table) {
            $table->json('teklif_hizmetleri')->nullable()->after('site_offer_interest');
            $table->string('teklif_cevabi', 20)->nullable()->after('teklif_hizmetleri')->index();
        });
    }

    public function down(): void
    {
        Schema::table('facility_marketing_notes', function (Blueprint $table) {
            $table->dropIndex(['teklif_cevabi']);
            $table->dropColumn(['teklif_hizmetleri', 'teklif_cevabi']);
        });
    }
};
