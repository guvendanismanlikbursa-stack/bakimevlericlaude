<?php

namespace App\Mail;

use App\Models\Facility;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;

// 6 Aralık 2026 (ücretsiz deneme planı 5. adım): günlük 5 mail sınırına takılan talepler ertesi sabah tek özet mailiyle gider.
// Ailenin iletişim bilgisi mailde YOK, yalnız panelde.
class KurumTalepOzetMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public Collection $talepler,
        public string $panelBaglantisi,
        public string $iptalBaglantisi,
    ) {}

    public function build()
    {
        return $this->subject("Dün {$this->talepler->count()} aile talebi daha geldi - {$this->facility->adSubeli()}")
            ->view('emails.kurum-talep-ozet');
    }
}
