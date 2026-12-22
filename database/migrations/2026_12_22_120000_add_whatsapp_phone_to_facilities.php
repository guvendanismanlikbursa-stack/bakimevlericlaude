<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 22 Aralık 2026: kullanıcının talebi - bazı kurumlar WhatsApp'ı sabit hatta (ör. 0224...) bağlamış.
// Doluysa sitedeki WhatsApp düğmeleri ve kuruma giden WhatsApp bildirimleri bu numarayı kullanır.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->string('whatsapp_phone', 30)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn('whatsapp_phone');
        });
    }
};
