<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 27 Aralık 2026 (kullanıcının talebi, Elitokullar'dan taşındı): basit 360° tur. Admin, kurumun bölümlerine (giriş, odalar, bahçe...)
// tek tek 360° görsel yükler; tur bölüm bölüm gezilir (oklarla yürüme yok). Silme yumuşaktır (deleted_at).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('basit_tur_bolumleri', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->string('sablon', 40);
            $table->string('grup', 20);
            $table->string('ad', 80);
            $table->unsignedInteger('sira')->default(0);
            $table->string('dosya', 191);
            $table->unsignedSmallInteger('genislik')->default(0);
            $table->unsignedSmallInteger('yukseklik')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('basit_tur_bolumleri');
    }
};
