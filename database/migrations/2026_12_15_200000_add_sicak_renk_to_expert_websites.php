<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 15 Aralık 2026: doktor / fizyoterapist sitelerinde Sıcak Yuva tasarımının renk takımı.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('expert_websites', 'sicak_renk')) {
            Schema::table('expert_websites', function (Blueprint $table) {
                $table->string('sicak_renk', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('expert_websites', 'sicak_renk')) {
            Schema::table('expert_websites', function (Blueprint $table) {
                $table->dropColumn('sicak_renk');
            });
        }
    }
};
