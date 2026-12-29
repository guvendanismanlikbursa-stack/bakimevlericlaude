<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 29 Aralık 2026 (kullanıcının talebi): kuruma giden maillerdeki "Kurumuma 360° sanal tur çektirmek istiyorum"
// düğmesiyle gelen çekim talepleri. Her kurum bir kez kaydedilir; tekrar basarsa yalnız son tarih güncellenir.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanal_tur_cekim_talepleri', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->unique();
            $table->string('kaynak', 40)->nullable();
            $table->unsignedInteger('tiklama')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanal_tur_cekim_talepleri');
    }
};
