<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 22 Aralık 2026: sanal turun günlük açılma sayısı (bkz. SanalTurSayacController).
// dis_site: turun kurumun kendi sitesine gömülü hâlinden açılanlar.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanal_tur_sayaclari', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 191);
            $table->date('tarih');
            $table->unsignedInteger('toplam')->default(0);
            $table->unsignedInteger('dis_site')->default(0);
            $table->timestamps();
            $table->unique(['slug', 'tarih']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanal_tur_sayaclari');
    }
};
