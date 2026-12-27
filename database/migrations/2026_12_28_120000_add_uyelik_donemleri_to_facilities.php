<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 27 Aralık 2026 (mantık denetimi): kurumun ücretli üyelik dönemleri saklanır; üyelik bitince o dönemde gelen aile
// talepleri kilitlenmez. Mevcut üyelik bilgisi (başlangıç → bitiş) ilk dönem olarak yazılır.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('facilities', 'uyelik_donemleri')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->text('uyelik_donemleri')->nullable();
            });
        }

        DB::table('facilities')->whereNotNull('subscription_started_at')->whereNotNull('subscription_paid_until')
            ->whereNull('uyelik_donemleri')->orderBy('id')
            ->each(function ($f) {
                DB::table('facilities')->where('id', $f->id)->update([
                    'uyelik_donemleri' => json_encode([[(string) $f->subscription_started_at, substr((string) $f->subscription_paid_until, 0, 10)]]),
                ]);
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('facilities', 'uyelik_donemleri')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->dropColumn('uyelik_donemleri');
            });
        }
    }
};
