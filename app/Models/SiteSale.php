<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 25 Ekim 2026: kurum / doktor sitesi satış kaydı (bkz. Admin\SiteSaleController).
class SiteSale extends Model
{
    public const TURLER = ['kurum' => 'Kurum', 'doktor' => 'Doktor'];

    public const PLANLAR = [
        'standart' => 'Standart Site', 'profesyonel' => 'Profesyonel Site',
        // 22 Aralık 2026: üyelikten ayrı satılan hizmetler (fiyatlar App\Support\AyriHizmet).
        'sanal_tur' => 'Sanal Tur', 'tur_video' => 'Sanal Tur + Tanıtım Videosu', 'tur_yenileme' => 'Sanal Tur Yenileme',
        'video' => 'Tanıtım Videosu', 'tablet' => 'Tablet Uygulaması',
        'site_tur' => 'İnternet Sitesi + Sanal Tur', 'site_tur_video' => 'İnternet Sitesi + Sanal Tur + Tanıtım Videosu',
    ];

    public const SITE_PLANLARI = ['standart', 'profesyonel', 'site_tur', 'site_tur_video'];

    /** Turu olmayan, yalnız internet sitesi paketleri (doktorlara yalnız bunlar satılır). */
    public const TEK_SITE_PLANLARI = ['standart', 'profesyonel'];

    /** Bu paketlerden biri satılmış kurumun turu, son bitiş tarihi geçince kapanır (bkz. SanalTurSureKontrol). */
    public const TUR_PLANLARI = ['sanal_tur', 'tur_video', 'tur_yenileme', 'site_tur', 'site_tur_video'];

    public const ODEME = ['odendi' => 'Ödendi', 'kismi' => 'Kısmen ödendi', 'bekliyor' => 'Ödeme bekleniyor'];

    protected $fillable = ['owner_type', 'owner_id', 'owner_name', 'plan', 'baslangic', 'bitis', 'ucret', 'odeme', 'marketer_id', 'admin_id', 'notlar'];

    protected function casts(): array
    {
        return ['baslangic' => 'date', 'bitis' => 'date', 'ucret' => 'decimal:2'];
    }

    public function marketer()
    {
        return $this->belongsTo(Marketer::class)->withTrashed();
    }

    /** Kurum ya da doktor kaydı (silinmiş olsa da). */
    public function owner()
    {
        return $this->owner_type === 'doktor'
            ? Expert::withTrashed()->find($this->owner_id)
            : Facility::withTrashed()->find($this->owner_id);
    }

    public function aktifMi(): bool
    {
        return ! $this->baslangic->isFuture() && ($this->bitis === null || ! $this->bitis->copy()->endOfDay()->isPast());
    }

    public function sitePlaniMi(): bool
    {
        return in_array($this->plan, self::SITE_PLANLARI, true);
    }

    /** Admin'de düzenleme bağlantısı (kurum/doktor sitesi sayfası). */
    public function siteDuzenleUrl(): string
    {
        return $this->owner_type === 'doktor'
            ? route('admin.experts.website.edit', $this->owner_id)
            : route('admin.facility-websites.edit', $this->owner_id);
    }
}
