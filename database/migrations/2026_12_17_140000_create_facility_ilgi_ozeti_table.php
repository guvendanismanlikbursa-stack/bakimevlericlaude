<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 17 Aralık 2026: kullanıcının bildirdiği yavaşlık - Satış Fırsatları her açılışta
// 1 milyon satırlık ilgi tablosunu baştan topluyordu (5-11 sn). Son 30 günün kurum
// bazlı ilgi toplamları bu küçük tabloda tutulur, 5 dakikada bir yenilenir.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_ilgi_ozeti', function (Blueprint $table) {
            $table->unsignedBigInteger('facility_id')->primary();
            $table->unsignedInteger('ilgi_js')->default(0);
            $table->unsignedInteger('ilgi_rv')->default(0);
            $table->unsignedInteger('ilgi_ara')->default(0);
            $table->unsignedInteger('ilgi_wa')->default(0);
            $table->unsignedInteger('ilgi_yol')->default(0);
            $table->unsignedInteger('ilgi_istek')->default(0);
            $table->unsignedInteger('ilgi_talep')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_ilgi_ozeti');
    }
};
