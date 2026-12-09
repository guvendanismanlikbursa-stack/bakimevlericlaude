<?php

namespace App\Mail;

use App\Models\Facility;
use Illuminate\Mail\Mailable;

// 9 Aralık 2026 (kullanıcı kararı - talep kancası 2. mail): o ay HİÇ talep almamış ön kayıtlı kuruma, yalnız GERÇEK verilerle
// (tarayıcı doğrulamalı sayfa ziyareti + "Ara / WhatsApp" düğmesi tıklaması) aylık mail. Eşik: en az 5 ziyaret ya da en az
// 1 tıklama (kullanıcı seçimi). Talep uydurulmaz. Bkz. App\Console\Commands\KurumAylikIlgiMaili.
class KurumAylikZiyaretMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public int $ziyaret,
        public int $tiklama,
        public string $ayAdi,
        public string $siteAdi,
        public string $sahiplenBaglantisi,
        public string $iptalBaglantisi,
        public ?string $takipPikseli = null, // 9 Aralık 2026: açılma takibi için görünmez görsel adresi
    ) {}

    public function build()
    {
        return $this->subject("{$this->ayAdi} ayında kurum sayfanız {$this->ziyaret} kez ziyaret edildi - {$this->facility->name}")
            ->view('emails.kurum-aylik-ziyaret');
    }
}
