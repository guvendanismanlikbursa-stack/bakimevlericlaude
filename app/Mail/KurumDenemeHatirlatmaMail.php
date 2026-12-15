<?php

namespace App\Mail;

use App\Models\Facility;
use Illuminate\Mail\Mailable;

// 6 Aralık 2026 (ücretsiz deneme planı 5. adım): denemenin bitmesine 2 gün kala ("kaldi") ve deneme bitince ("bitti")
// kuruma birer kez giden mail (bkz. App\Console\Commands\KurumDenemeGorevleri).
class KurumDenemeHatirlatmaMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public string $tur,
        public string $panelBaglantisi,
        public string $paketBaglantisi,
        public int $acikTalep,
    ) {}

    public function build()
    {
        // 15 Aralık 2026: "uzatildi" = denemede talep gelmedi, ilk talebe kadar uzatıldı; "ilk_talep" = ilk talep geldi, 5 gün kaldı.
        $konu = match ($this->tur) {
            'bitti' => "Ücretsiz denemeniz bitti - {$this->facility->adSubeli()}",
            'uzatildi' => "Ücretsiz denemeniz ilk aile talebine kadar uzatıldı - {$this->facility->adSubeli()}",
            'ilk_talep' => "İlk aile talebiniz geldi: denemeniz 5 gün içinde sona erecek - {$this->facility->adSubeli()}",
            default => "Ücretsiz denemenizin bitmesine 2 gün kaldı - {$this->facility->adSubeli()}",
        };

        return $this->subject($konu)->view('emails.kurum-deneme-hatirlatma');
    }
}
