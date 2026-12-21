<?php

namespace Tests\Feature;

use App\Models\Facility;
use Tests\TestCase;

// 21 Aralık 2026: noktayla yazılan saat ("07.30-18.00") sayfada "Şu an kapalı" görünüyordu.
class CalismaSaatiYazimiTest extends TestCase
{
    public function test_noktali_ve_tek_haneli_saatler_duzeltilir(): void
    {
        $kurum = new Facility(['opening_hours' => ['Pazartesi' => '07.30-18.00', 'Salı' => '7:30 – 18:00', 'Çarşamba' => '09:00 - 12:00,13:00 - 18:00',
            'Perşembe' => '24 saat açık', 'Cuma' => '07:30 - 18:00', 'Cumartesi' => '09:00 - 15:00', 'Pazar' => 'Kapalı']]);

        $this->assertSame(['07:30–18:00', '07:30–18:00', '09:00–12:00, 13:00–18:00', '24 saat açık', '07:30–18:00', '09:00–15:00', 'Kapalı'],
            array_values($kurum->openingHoursRows()));
        $this->assertSame('07:30-18:00', Facility::formdanSaatler(['Pazartesi' => '07.30-18.00'])['Pazartesi']);
    }
}
