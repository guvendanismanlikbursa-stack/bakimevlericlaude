<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 20 Eylul 2026: kullanicinin talebi - bkz. migration'daki ayni tarihli
// yorum. Ön kayıtlı kurumlardaki "Bilgi ve Fiyat Talep Et" formunun kaydı.
class FacilityInterestLead extends Model
{
    protected $fillable = [
        'facility_id', 'family_user_id', 'brand', 'full_name', 'phone', 'email', 'message', 'source', 'status', 'sent_to_facility_at',
        'admin_whatsapp_at', 'admin_islem_at', 'kurum_mail_at', 'kurum_mail_hata', 'kurum_goruldu_at',
        'benzer_kaynak_id', 'kurum_ozet_at', 'benzer_izni',
    ];

    protected $casts = [
        'sent_to_facility_at' => 'datetime',
        'admin_whatsapp_at' => 'datetime',
        'admin_islem_at' => 'datetime',
        'kurum_mail_at' => 'datetime',
        'kurum_goruldu_at' => 'datetime',
        'kurum_ozet_at' => 'datetime',
        'benzer_kaynak_id' => 'integer',
        'benzer_izni' => 'boolean',
        'family_user_id' => 'integer',
    ];

    /**
     * 6 Aralık 2026 (talep kilidi): üye olmayan kurum ailenin mesajını görürken içine yazılmış telefon / mail gizlenir
     * (iletişim bilgisi yalnız ücretli üyelikte, kullanıcı kararı).
     */
    public function maskeliMesaj(): string
    {
        $m = (string) $this->message;
        $m = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u', '[e-posta gizli]', $m);

        return preg_replace('/(\+?\d[\d\s().\-]{7,}\d)/u', '[telefon gizli]', $m);
    }

    /** 14 Aralık 2026: kuruma giden bildirimlerdeki not - gizleme yok; yalnız uygunsuz/küfürlü mesaj gönderilmez. */
    public function tamNot(): ?string
    {
        $m = trim((string) $this->message);
        if ($m === '' || \App\Support\KurumTalepBildirimi::uygunsuzMesajMi($m)) {
            return null;
        }

        return mb_strlen($m) > 1500 ? rtrim(mb_substr($m, 0, 1500)).'…' : $m;
    }

    /** Aileye görünmeyen, kuruma gösterilen ad: yalnız ilk ad + soyadın baş harfi. */
    public function kisaAd(): string
    {
        $p = preg_split('/\s+/u', trim((string) $this->full_name)) ?: [];
        if (count($p) < 2) {
            return $p[0] ?? 'Aile';
        }

        return $p[0].' '.mb_substr(end($p), 0, 1).'.';
    }

    /** 6 Aralık 2026: "benzer kurumlara da sor" kopyasıysa asıl talep. */
    public function benzerKaynak()
    {
        return $this->belongsTo(self::class, 'benzer_kaynak_id');
    }

    /** 22 Aralık 2026: talebi gönderen aile hesabı (misafirse boş). */
    public function familyUser()
    {
        return $this->belongsTo(FamilyUser::class);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }
}
