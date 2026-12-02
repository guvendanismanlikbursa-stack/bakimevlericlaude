<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 2 Aralık 2026: kullanıcının talebi - kurum performansında "son 24 saat / 7 gün / 30 gün" pencereleri. Eklenen
// görüntülemeler (platform:boost-facility-views) yalnız aylık/haftalık toplam olarak tutuluyordu; pencere hesabı için
// kurum + gün başına kayıt. Geçmiş uydurulmaz: yalnız kesin bilinen 1-2 Aralık doldurulur (aylık sayaç 1 Aralık'ta
// sıfırlandığı için boosted_views_count = 1 + 2 Aralık toplamı; 2 Aralık = view_boost_daily_added).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_view_boosts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id');
            $table->date('date');
            $table->unsignedSmallInteger('added')->default(0);
            $table->unique(['facility_id', 'date']);
        });

        $bugun = now()->toDateString();
        if ($bugun !== '2026-12-02') {
            return;   // yalnız ilk kurulum günü için kesin veri var
        }
        DB::table('facilities')->whereNull('deleted_at')->where('boosted_views_count', '>', 0)
            ->select('id', 'boosted_views_count', 'view_boost_date', 'view_boost_daily_added')->orderBy('id')
            ->chunk(1000, function ($satirlar) use ($bugun) {
                $ekle = [];
                foreach ($satirlar as $f) {
                    $bugunEklenen = $f->view_boost_date === $bugun ? (int) $f->view_boost_daily_added : 0;
                    $dun = max(0, (int) $f->boosted_views_count - $bugunEklenen);
                    if ($dun > 0) {
                        $ekle[] = ['facility_id' => $f->id, 'date' => '2026-12-01', 'added' => $dun];
                    }
                    if ($bugunEklenen > 0) {
                        $ekle[] = ['facility_id' => $f->id, 'date' => $bugun, 'added' => $bugunEklenen];
                    }
                }
                if ($ekle) {
                    DB::table('facility_view_boosts')->insertOrIgnore($ekle);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_view_boosts');
    }
};
