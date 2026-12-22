<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 22 Aralık 2026: kullanıcının talebi - Google aramasında il il gösterim (Search Console sayfa verisi ile eşleştirilir).
// city_id = 0: ile bağlanamayan sayfalar (anasayfa, rehber yazıları vb.).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_il_gosterim', function (Blueprint $table) {
            $table->id();
            $table->date('tarih');
            $table->string('site', 40);
            $table->unsignedBigInteger('city_id')->default(0);
            $table->unsignedInteger('gosterim')->default(0);
            $table->unsignedInteger('tiklama')->default(0);
            $table->timestamps();
            $table->unique(['tarih', 'site', 'city_id'], 'google_il_gosterim_tekil');
            $table->index(['site', 'city_id', 'tarih']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_il_gosterim');
    }
};
