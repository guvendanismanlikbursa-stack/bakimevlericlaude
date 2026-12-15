<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 15 Aralık 2026: kullanıcının talebi - "Sıcak Yuva" kurum sitesi tasarımının renk seçimi
// (bkz. FacilityWebsite::SICAK_RENKLER). Boşsa Lacivert & Altın kullanılır.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('facility_websites', 'sicak_renk')) {
            Schema::table('facility_websites', function (Blueprint $t) {
                $t->string('sicak_renk', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('facility_websites', 'sicak_renk')) {
            Schema::table('facility_websites', fn (Blueprint $t) => $t->dropColumn('sicak_renk'));
        }
    }
};
