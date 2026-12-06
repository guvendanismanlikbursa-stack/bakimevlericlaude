<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 6 Aralık 2026 (ücretsiz deneme planı 4-5. adım, kullanıcı kararı):
// - facility_interest_leads.benzer_kaynak_id: aile "bölgemdeki benzer kurumlara da sor" dediyse, talebin en yakın 3 benzer
//   kuruma kopyası açılır; kopya asıl talebe bu alanla bağlanır (toplam 4 kurum).
// - facility_interest_leads.kurum_ozet_at: günlük 5 mail sınırına takılan talep ertesi sabah özet mailiyle gider.
// - facilities.deneme_hatirlatma_at / deneme_bitti_mail_at: "denemenizin bitmesine 2 gün kaldı" ve "denemeniz bitti" mailleri bir kez gider.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->unsignedBigInteger('benzer_kaynak_id')->nullable()->index();
            $table->timestamp('kurum_ozet_at')->nullable();
        });

        Schema::table('facilities', function (Blueprint $table) {
            $table->timestamp('deneme_hatirlatma_at')->nullable();
            $table->timestamp('deneme_bitti_mail_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->dropIndex(['benzer_kaynak_id']);
            $table->dropColumn(['benzer_kaynak_id', 'kurum_ozet_at']);
        });
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn(['deneme_hatirlatma_at', 'deneme_bitti_mail_at']);
        });
    }
};
