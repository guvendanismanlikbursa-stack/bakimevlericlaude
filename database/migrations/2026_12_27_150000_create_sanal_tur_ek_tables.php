<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 27 Aralık 2026 (kullanıcının talebi): tur içi özellikler.
// sanal_tur_nokta_sayaclari: hangi oda kaç kez görüldü, toplam kaç saniye bakıldı (günlük).
// sanal_tur_sayaclari'na ara/whatsapp/bilgi: turun içinden kurumla iletişime geçenler.
// sanal_tur_notlari: kurumun oda oda yazdığı kısa açıklama; turda "kurum beyanı" diye gösterilir.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanal_tur_nokta_sayaclari', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 191);
            $table->date('tarih');
            $table->string('nokta', 40);
            $table->unsignedInteger('gorulme')->default(0);
            $table->unsignedInteger('sure_sn')->default(0);
            $table->timestamps();
            $table->unique(['slug', 'tarih', 'nokta']);
        });
        Schema::table('sanal_tur_sayaclari', function (Blueprint $table) {
            $table->unsignedInteger('ara')->default(0);
            $table->unsignedInteger('whatsapp')->default(0);
            $table->unsignedInteger('bilgi')->default(0);
        });
        Schema::create('sanal_tur_notlari', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id');
            $table->string('nokta', 40);
            $table->string('metin', 300);
            $table->timestamps();
            $table->unique(['facility_id', 'nokta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanal_tur_notlari');
        Schema::table('sanal_tur_sayaclari', function (Blueprint $table) {
            $table->dropColumn(['ara', 'whatsapp', 'bilgi']);
        });
        Schema::dropIfExists('sanal_tur_nokta_sayaclari');
    }
};
