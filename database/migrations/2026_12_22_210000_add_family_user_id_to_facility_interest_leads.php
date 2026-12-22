<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 22 Aralık 2026 (kullanıcı kararı): giriş yapmış ailenin gönderdiği ilgi talebi aile hesabına bağlanır,
// böylece talep ailenin panelinde "Bilgi ve Fiyat Taleplerim" bölümünde görünür. Misafir talepleri boş kalır.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->unsignedBigInteger('family_user_id')->nullable()->after('facility_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->dropIndex(['family_user_id']);
            $table->dropColumn('family_user_id');
        });
    }
};
