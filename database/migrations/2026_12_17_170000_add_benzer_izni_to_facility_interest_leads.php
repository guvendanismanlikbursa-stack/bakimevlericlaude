<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 17 Aralık 2026: kullanıcının talebi - ailenin "benzer 3 kuruma da iletilsin" seçimi kaydedilir;
// admin listesinde kopyası olmayan talebin sebebi (aile istemedi / uygun kurum yok) görünür.
// null: seçim kutusu olmayan eski talepler ve Soru Sor gibi diğer kaynaklar.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->boolean('benzer_izni')->nullable()->after('benzer_kaynak_id');
        });
    }

    public function down(): void
    {
        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->dropColumn('benzer_izni');
        });
    }
};
