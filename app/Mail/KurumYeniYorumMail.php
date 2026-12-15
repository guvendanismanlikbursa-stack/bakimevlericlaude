<?php

namespace App\Mail;

use App\Models\Facility;
use App\Models\FacilityReview;
use Illuminate\Mail\Mailable;

// 15 Aralık 2026 (kullanıcı kararı): ön kayıtlı kurumun sayfasına bir aile yorumu yayınlanınca (admin onayından sonra)
// kuruma giden bildirim - "cevap vermek için kurumunuzu sahiplenin". Kötü yorumda da gider, dili sakindir.
// Gönderim kuralları: App\Support\KurumYorumBildirimi.
class KurumYeniYorumMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public FacilityReview $review,
        public string $site,
        public string $baglanti,
        public string $iptalBaglantisi,
        public string $piksel,
    ) {}

    public function build()
    {
        return $this->subject("Kurumunuzun sayfasına bir veli değerlendirmesi eklendi - {$this->facility->name}")
            ->view('emails.kurum-yeni-yorum');
    }
}
