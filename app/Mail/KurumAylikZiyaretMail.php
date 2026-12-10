<?php

namespace App\Mail;

use App\Models\Facility;
use Illuminate\Mail\Mailable;

// 9 Aralık 2026 (kullanıcı kararı - talep kancası 2. mail): o ay talep almamış ön kayıtlı kuruma, sitenin sayaçlarından
// rakamlarla (sayfa görüntülenmesi, ilde / bölümde ve sitede yapılan arama) aylık mail. Bkz. App\Console\Commands\KurumAylikIlgiMaili.
class KurumAylikZiyaretMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public array $rakamlar,
        public string $ayAdi,
        public string $siteAdi,
        public string $sahiplenBaglantisi,
        public string $iptalBaglantisi,
        public ?string $takipPikseli = null,
    ) {}

    public function build()
    {
        $n = number_format($this->rakamlar['goruntulenme'] ?? 0, 0, ',', '.');
        $konu = ($this->rakamlar['goruntulenme_gecen_ay'] ?? false)
            ? "{$this->ayAdi} ayında kurum sayfanız {$n} kez görüntülendi"
            : "Kurum sayfanız sitemizde {$n} kez görüntülendi";

        return $this->subject($konu.' - '.$this->facility->adSubeli())->view('emails.kurum-aylik-ziyaret');
    }
}
