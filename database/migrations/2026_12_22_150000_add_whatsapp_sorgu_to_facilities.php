<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 22 Aralık 2026: kullanıcının talebi - sabit hatlı kurumlar aranıp "WhatsApp'ınız var mı" diye sorulacak.
// whatsapp_sorgu: null = sorulmadı, 'var' / 'yok' = soruldu; aynı kurum iki kez aranmasın diye tarihiyle tutulur.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->string('whatsapp_sorgu', 10)->nullable()->after('whatsapp_phone');
            $table->timestamp('whatsapp_sorgu_at')->nullable()->after('whatsapp_sorgu');
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_sorgu', 'whatsapp_sorgu_at']);
        });
    }
};
