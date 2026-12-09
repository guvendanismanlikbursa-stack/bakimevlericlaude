<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 9 Aralık 2026 (kullanıcının talebi): aylık kurum maillerinin (talep / ziyaret özeti) her gönderimi kaydedilir;
// açılma (görünmez görsel) ve "Sahiplen / Üye Ol" tıklaması izlenir, Genel Bakış'ta aylık rapor gösterilir.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kurum_mail_kayitlari', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->string('tur', 20); // aylik_ilgi | aylik_ziyaret
            $table->string('ay', 7);   // verinin ait olduğu ay, ör. 2026-11
            $table->string('email', 190);
            $table->string('token', 40)->unique();
            $table->unsignedInteger('talep_sayisi')->default(0);
            $table->unsignedInteger('ziyaret_sayisi')->default(0);
            $table->timestamp('gonderildi_at')->nullable();
            $table->string('hata', 250)->nullable();
            $table->timestamp('acildi_at')->nullable();
            $table->unsignedInteger('acilma_sayisi')->default(0);
            $table->timestamp('tiklandi_at')->nullable();
            $table->unsignedInteger('tiklama_sayisi')->default(0);
            $table->timestamps();
            $table->index(['ay', 'tur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kurum_mail_kayitlari');
    }
};
