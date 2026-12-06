<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 6 Aralık 2026: kuruma özel tek kullanımlık ücretsiz deneme bağlantısı (bkz. App\Support\KurumTalepBildirimi).
// Bağlantı yalnız kurumun kendi mailine (kurum sitesinden alınan) ya da kayıtlı WhatsApp hattına gider; SMS yok.
class FacilityTrialInvite extends Model
{
    protected $fillable = ['facility_id', 'lead_id', 'token_hash', 'kanal', 'expires_at', 'used_at'];

    protected $casts = [
        'facility_id' => 'integer',
        'lead_id' => 'integer',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function lead()
    {
        return $this->belongsTo(FacilityInterestLead::class, 'lead_id');
    }

    public static function bul(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first();
    }

    public function gecerliMi(): bool
    {
        return ! $this->used_at && $this->expires_at->isFuture();
    }
}
