<?php

namespace App\Mail;

use App\Models\Facility;
use Illuminate\Mail\Mailable;

// 15 Aralık 2026 (kullanıcının talebi): yöneticinin kuruma yazdığı serbest mesaj (bkz. Admin\KurumMesajController). Hemen gönderilir.
class KurumMesajMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public string $konu,
        public string $mesaj,
        public string $marka,
    ) {}

    public function build()
    {
        return $this->subject($this->konu)->view('emails.kurum-mesaj');
    }
}
