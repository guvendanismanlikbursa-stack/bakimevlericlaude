<?php

namespace Tests\Feature;

use App\Mail\KurumTalepDavetMail;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityInterestLead;
use App\Support\KurumTalepBildirimi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 14 Aralık 2026 (kullanıcı kararı): kuruma giden WhatsApp ve maillerde talebin tüm bilgileri; panelde gönderilen talep açık (B).
class TalepTamBilgiTest extends TestCase
{
    use RefreshDatabase;

    public function test_kuruma_giden_mail_ve_whatsappta_tum_bilgiler_var_kilit_yalniz_gonderilmeyende(): void
    {
        $il = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $f = Facility::create(['name' => 'Güneş Huzurevi', 'slug' => 'gunes-huzurevi', 'city_id' => $il->id, 'district' => 'Nilüfer', 'facility_category_id' => $kat->id,
            'is_published' => true, 'phone' => '0532 111 22 33', 'email' => 'kurum@ornek.com', 'trial_started_at' => now()->subDays(20), 'trial_ends_at' => now()->subDays(13)]);
        $lead = FacilityInterestLead::create(['facility_id' => $f->id, 'brand' => 'bakimevleri', 'full_name' => 'Ayşe Yılmaz', 'phone' => '0533 444 55 66',
            'email' => 'ayse@ornek.com', 'message' => 'Annem için oda bakıyorum, numaram 0533 444 55 66', 'source' => 'form', 'status' => 'yeni']);

        // WhatsApp metni: ad, telefon, e-posta, gizlenmemiş not
        $wa = KurumTalepBildirimi::whatsappMetni($lead->fresh('facility'), 'https://ornek/baglanti');
        foreach (['Ayşe Yılmaz', '0533 444 55 66', 'ayse@ornek.com', 'Annem için oda bakıyorum, numaram 0533 444 55 66', 'Aileyi hemen arayabilirsiniz'] as $p) {
            $this->assertStringContainsString($p, $wa);
        }
        $this->assertStringNotContainsString('gizlendi', $wa);

        // Davet maili: aynı bilgiler
        $html = (new KurumTalepDavetMail($f, $lead, 'https://ornek/b', 'https://ornek/i'))->render();
        foreach (['Ayşe Yılmaz', '0533 444 55 66', 'ayse@ornek.com', 'Annem için oda bakıyorum', 'Ücretsiz Denemeyi Başlat'] as $p) {
            $this->assertStringContainsString($p, $html);
        }

        // Kilit (B): denemesi bitmiş kurumda gönderilmemiş talep kilitli, gönderilince açık
        $this->assertFalse($f->talepAcikMi($lead));
        $this->assertCount(1, $f->kilitliTalepler());
        Mail::fake();
        KurumTalepBildirimi::kurumaMail($lead->fresh('facility'), 'mail');
        $lead->refresh();
        $this->assertNotNull($lead->kurum_mail_at);
        $this->assertTrue($f->fresh()->talepAcikMi($lead));
        $this->assertCount(0, $f->fresh()->kilitliTalepler());
    }
}
