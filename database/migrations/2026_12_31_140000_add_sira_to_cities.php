<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 31 Aralık 2026 (kullanıcının talebi): il listeleri her yerde Türkçe alfabeyle sıralanır (Elitokullar'daki düzeltmenin aynısı).
 * Her ilin Türkçe alfabe sırası "sira" alanında tutulur. Sıra burada hesaplanır; böylece migration yeni koddan önce
 * çalıştırılabilir (yeni kod bu sütunu kullandığı için canlıda önce migration çalışır).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cities', 'sira')) {
            Schema::table('cities', function (Blueprint $table) {
                $table->unsignedSmallInteger('sira')->nullable()->index();
            });
        }

        $collator = class_exists(\Collator::class) ? new \Collator('tr_TR') : null;
        $harfler = 'aâbcçdefgğhıiîjklmnoöprsştuüûvyz';
        $anahtar = function (string $s) use ($harfler) {
            $s = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $s));
            $k = '';
            foreach (mb_str_split($s) as $h) {
                $p = mb_strpos($harfler, $h);
                $k .= $p === false ? $h : chr(65 + $p);
            }

            return $k;
        };
        $iller = DB::table('cities')->get(['id', 'name'])->all();
        usort($iller, fn ($a, $b) => $collator ? $collator->compare($a->name, $b->name) : strcmp($anahtar($a->name), $anahtar($b->name)));
        foreach ($iller as $i => $il) {
            DB::table('cities')->where('id', $il->id)->update(['sira' => $i + 1]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cities', 'sira')) {
            Schema::table('cities', function (Blueprint $table) {
                $table->dropColumn('sira');
            });
        }
    }
};
