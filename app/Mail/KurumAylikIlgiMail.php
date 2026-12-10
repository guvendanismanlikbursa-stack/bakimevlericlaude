<?php

namespace App\Mail;

use App\Models\Facility;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;

// 9 Aralık 2026 (kullanıcı kararı - üyelik satış planı B "talep kancası"): ön kayıtlı (hesabı olmayan) kuruma ayda bir
// "geçen ay X aile kurumunuzu sordu" maili. Ailenin adı / telefonu yazılmaz. Bkz. App\Console\Commands\KurumAylikIlgiMaili.
class KurumAylikIlgiMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public Collection $talepler,
        public string $ayAdi,
        public string $siteAdi,
        public string $sahiplenBaglantisi,
        public string $iptalBaglantisi,
        public ?string $takipPikseli = null, // 9 Aralık 2026: açılma takibi için görünmez görsel adresi
        public array $rakamlar = [],          // 9 Aralık 2026: görüntülenme / arama rakamları (bkz. emails/_aylik-rakamlar)
    ) {}

    public function build()
    {
        return $this->subject("{$this->ayAdi} ayında {$this->talepler->count()} aile kurumunuzu sordu - {$this->facility->adSubeli()}")
            ->view('emails.kurum-aylik-ilgi');
    }
}
