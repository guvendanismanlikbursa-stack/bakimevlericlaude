<?php

namespace App\Mail;

use App\Models\Facility;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;

// 9 Aralık 2026 (kullanıcı kararı - kilitli talep sayacı): üyeliği / denemesi biten kuruma haftada bir
// "bu hafta X aile size ulaşmak istedi" maili (bkz. App\Console\Commands\KurumDenemeGorevleri 4. adım).
class KurumKilitliTalepMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public Collection $talepler,
        public string $sebep,
        public string $panelBaglantisi,
        public string $paketBaglantisi,
        public string $iptalBaglantisi,
    ) {}

    public function build()
    {
        return $this->subject("Bu hafta {$this->talepler->count()} aile size ulaşmak istedi - {$this->facility->adSubeli()}")
            ->view('emails.kurum-kilitli-talep');
    }
}
