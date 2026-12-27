<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 27 Aralık 2026 (kullanıcının talebi): turu olmayan kurumun sayfasında "Bu kurumu 360° gezmek istiyorum" talebi.
// Telefon isteğe bağlıdır; bırakılırsa tur eklendiğinde aileye haber verilir (otomatik mesaj yok, elle aranır).
// iz: aynı tarayıcı/IP'den aynı kuruma ikinci talep sayılmasın diye IP + tarayıcı özetinin karması (IP açık saklanmaz).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanal_tur_talepleri', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->string('telefon', 20)->nullable();
            $table->boolean('kvkk_onay')->default(false);
            $table->string('iz', 64);
            $table->timestamp('bildirildi_at')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'iz']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanal_tur_talepleri');
    }
};
