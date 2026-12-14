<?php

namespace App\Mail;

use App\Models\Facility;
use App\Models\FacilityInterestLead;
use Illuminate\Mail\Mailable;

// 6 Aralık 2026 (ücretsiz deneme planı): denemedeki / üye / anlaşmalı kuruma yeni aile talebi bildirimi (panele bağlantı).
// Ailenin iletişim bilgisi mailde YOK; panelde, yalnız ücretli üyelikte görünür. Hemen gönderilir (sendNow).
class KurumYeniTalepMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public FacilityInterestLead $lead,
        public string $panelBaglantisi,
        public string $iptalBaglantisi,
    ) {}

    public function build()
    {
        return $this->subject("Yeni aile talebi: {$this->lead->full_name} - {$this->facility->adSubeli()}")
            ->view('emails.kurum-yeni-talep');
    }
}
