<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// 22 Aralık 2026: kullanıcının talebi - 444'lü çağrı merkezi hatları artık sabit hat sayılıyor
// (bkz. helpers.php classify_phone_type). Kayıtlı kurumların telefon türü ve "telefonu olmayan"
// sayılan davet durumu buna göre düzeltilir; böylece "Sabit hatlılar" listesinde aranabilirler.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('facilities')->where('phone', 'like', '%4%4%4%')->select(['id', 'phone', 'phone_type', 'invitation_status'])->orderBy('id')
            ->chunk(500, function ($kayitlar) {
                foreach ($kayitlar as $k) {
                    if (! cagri_merkezi_hatti_mi($k->phone) || $k->phone_type === 'landline') {
                        continue;
                    }
                    $degisim = ['phone_type' => 'landline'];
                    if ($k->invitation_status === 'contact_missing') {
                        $degisim['invitation_status'] = 'landline_only';
                    }
                    DB::table('facilities')->where('id', $k->id)->update($degisim);
                }
            });
    }

    public function down(): void
    {
        // Geri dönüşü yok (telefon türü yeniden hesaplanabilir bir alan).
    }
};
