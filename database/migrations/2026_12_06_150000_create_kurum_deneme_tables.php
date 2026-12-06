<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 6 Aralık 2026: kullanıcının planı - kurumlara 7 günlük ücretsiz deneme + gerçek talep kilidi.
// - facilities: deneme başlangıç/bitiş (deneme ilk gerçek taleple başlar), "talep bildirimi istemiyorum" tarihi.
// - facility_interest_leads: yöneticinin elle iletimi (WhatsApp / "İşlem yapıldı"), kuruma giden mail, kurumun ilk görmesi.
// - facility_trial_invites: kuruma özel tek kullanımlık deneme bağlantıları (mail ya da WhatsApp ile gider; SMS yok -
//   bağlantının kurumun kendi mailine/kayıtlı hattına gitmesi sahiplik kanıtı sayılır, kullanıcı kararı).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('talep_bildirim_iptal_at')->nullable();
        });

        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->timestamp('admin_whatsapp_at')->nullable();
            $table->timestamp('admin_islem_at')->nullable();
            $table->timestamp('kurum_mail_at')->nullable();
            $table->string('kurum_mail_hata', 255)->nullable();
            $table->timestamp('kurum_goruldu_at')->nullable();
        });

        Schema::create('facility_trial_invites', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('kanal', 20);   // mail | whatsapp
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_trial_invites');
        Schema::table('facility_interest_leads', function (Blueprint $table) {
            $table->dropColumn(['admin_whatsapp_at', 'admin_islem_at', 'kurum_mail_at', 'kurum_mail_hata', 'kurum_goruldu_at']);
        });
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn(['trial_started_at', 'trial_ends_at', 'talep_bildirim_iptal_at']);
        });
    }
};
