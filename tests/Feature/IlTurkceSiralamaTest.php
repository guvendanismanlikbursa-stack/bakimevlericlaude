<?php

namespace Tests\Feature;

use App\Models\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 31 Aralık 2026 (kullanıcının talebi): il listeleri Türkçe alfabe sırasıyla gelir
 * (Kırıkkale/Kırşehir Kilis'ten önce, Şanlıurfa/Şırnak Sivas'tan sonra, İstanbul Isparta'dan sonra).
 */
class IlTurkceSiralamaTest extends TestCase
{
    use RefreshDatabase;

    public function test_iller_turkce_alfabe_sirasiyla_gelir(): void
    {
        foreach (['Zonguldak', 'Şırnak', 'İstanbul', 'Kilis', 'Çanakkale', 'Sivas', 'Kırıkkale', 'Isparta', 'Şanlıurfa', 'Bursa', 'Iğdır', 'Kırşehir', 'Ordu', 'Ödemiş'] as $ad) {
            City::firstOrCreate(['slug' => Str::slug($ad)], ['name' => $ad]);
        }
        $beklenen = ['Bursa', 'Çanakkale', 'Iğdır', 'Isparta', 'İstanbul', 'Kırıkkale', 'Kırşehir', 'Kilis', 'Ordu', 'Ödemiş', 'Sivas', 'Şanlıurfa', 'Şırnak', 'Zonguldak'];

        $sadece = fn ($liste) => collect($liste)->filter(fn ($ad) => in_array($ad, $beklenen, true))->values()->all();
        $this->assertSame($beklenen, $sadece(City::alfabetik()->pluck('name')));
        $this->assertSame($beklenen, $sadece(City::cachedAll()->pluck('name')));
        $this->assertSame(City::count(), City::whereNotNull('sira')->distinct()->count('sira'));
        $this->assertSame($beklenen, collect(array_reverse($beklenen))->trSirala()->values()->all());

        // İl adı değişince sıra kendiliğinden yenilenir.
        City::where('name', 'Ödemiş')->first()->update(['name' => 'Aaa Deneme']);
        $this->assertSame('Aaa Deneme', City::alfabetik()->first()->name);
    }
}
