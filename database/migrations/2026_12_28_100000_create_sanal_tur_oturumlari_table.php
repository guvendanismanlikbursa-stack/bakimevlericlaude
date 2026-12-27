<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 28 Aralık 2026 (kullanıcının talebi, Elitokullar'dan taşındı): tur istatistiği. Her tur açılışı bir satır: toplam süre, gezilen bölüm sayısı,
// turun kapatıldığı bölüm, cihaz ve nereden gelindiği. Kişiyi tanıtan hiçbir bilgi (ad, IP, çerez) tutulmaz;
// "oturum" yalnız o sayfa açılışında tarayıcının ürettiği rastgele numaradır.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanal_tur_oturumlari', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 191);
            $table->string('oturum', 24)->unique();
            $table->date('tarih');
            $table->string('cihaz', 10);
            $table->string('kaynak', 10);
            $table->unsignedInteger('sure_sn')->default(0);
            $table->unsignedSmallInteger('bolum')->default(0);
            $table->string('son_nokta', 40)->nullable();
            $table->timestamps();
            $table->index(['slug', 'tarih']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanal_tur_oturumlari');
    }
};
