<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 9 Aralık 2026: aylık kurum maillerinin gönderim / açılma / tıklama kaydı (bkz. KurumAylikIlgiMaili, KurumMailTakipController).
class KurumMailKaydi extends Model
{
    protected $table = 'kurum_mail_kayitlari';

    protected $fillable = ['facility_id', 'tur', 'ay', 'email', 'token', 'talep_sayisi', 'ziyaret_sayisi', 'gonderildi_at', 'hata',
        'acildi_at', 'acilma_sayisi', 'tiklandi_at', 'tiklama_sayisi'];

    protected $casts = ['gonderildi_at' => 'datetime', 'acildi_at' => 'datetime', 'tiklandi_at' => 'datetime'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }
}
