<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 28 Aralık 2026 (kullanıcının talebi): kurum sayfasında Ara / WhatsApp düğmesine giriş yapmış
// bir aile bastığında hangi aile olduğu da kaydedilir; Etkileşim Takibi'nde adıyla görünür.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('facility_engagement_events', 'family_user_id')) {
            Schema::table('facility_engagement_events', function (Blueprint $table) {
                $table->unsignedBigInteger('family_user_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('facility_engagement_events', 'family_user_id')) {
            Schema::table('facility_engagement_events', function (Blueprint $table) {
                $table->dropIndex(['family_user_id']);
                $table->dropColumn('family_user_id');
            });
        }
    }
};
