<?php

namespace App\Mail;

use App\Models\Facility;
use App\Models\FacilityInterestLead;
use Illuminate\Mail\Mailable;

// 6 Aralık 2026 (ücretsiz deneme planı): kuruma ilk temas maili - "bölgenizden bir aile bilgi istedi, görmek için ücretsiz
// denemeyi başlatın". Ailenin bilgisi ve talebin içeriği mailde YOK (kilit). Yöneticinin "WhatsApp'tan gönder" /
// "İşlem yapıldı" düğmesiyle gider (bkz. App\Support\KurumTalepBildirimi). Hemen gönderilir (sendNow), kuyruk yok.
class KurumTalepDavetMail extends Mailable
{
    public function __construct(
        public Facility $facility,
        public FacilityInterestLead $lead,
        public string $baglanti,
        public string $iptalBaglantisi,
    ) {}

    public function build()
    {
        $yer = $this->facility->district ?: ($this->facility->city->name ?? 'bölgenizden');

        return $this->subject("{$yer} bölgesinden bir aile kurumunuzdan bilgi istedi - {$this->facility->name}")
            ->view('emails.kurum-talep-davet');
    }
}
