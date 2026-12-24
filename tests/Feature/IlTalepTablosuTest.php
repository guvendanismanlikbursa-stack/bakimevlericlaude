<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityInterestLead;
use App\Models\OfferRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// 24 Aralık 2026 (kullanıcı isteği): Ücret ve Bilgi Talepleri sayfasında illere göre talep tablosu;
// gerçek talepler ile benzer kurum kopyaları ayrı sütunlarda sayılır.
class IlTalepTablosuTest extends TestCase
{
    use RefreshDatabase;

    public function test_il_tablosu_gercek_ve_benzer_talepleri_ayri_sayar(): void
    {
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $bursa = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $ankara = City::firstOrCreate(['slug' => 'ankara'], ['name' => 'Ankara']);
        $kurum = fn ($slug, $il) => Facility::create(['name' => $slug, 'slug' => $slug, 'city_id' => $il->id, 'facility_category_id' => $kat->id,
            'district' => 'Merkez', 'address' => 'Adres', 'phone' => '02240000000', 'is_published' => true, 'is_claimed' => false, 'services' => ['bakim']]);
        $b1 = $kurum('bursa-bir', $bursa);
        $b2 = $kurum('bursa-iki', $bursa);
        $a1 = $kurum('ankara-bir', $ankara);
        $silinen = $kurum('ankara-silinen', $ankara);

        $asil = FacilityInterestLead::create(['facility_id' => $b1->id, 'brand' => 'bakimevleri', 'full_name' => 'A', 'phone' => '05550000001', 'status' => 'yeni']);
        $kopya = FacilityInterestLead::create(['facility_id' => $b2->id, 'brand' => 'bakimevleri', 'full_name' => 'A', 'phone' => '05550000001', 'status' => 'yeni']);
        $kopya->forceFill(['benzer_kaynak_id' => $asil->id])->save();
        $eski = FacilityInterestLead::create(['facility_id' => $b2->id, 'brand' => 'bakimevleri', 'full_name' => 'B', 'phone' => '05550000002', 'status' => 'yeni']);
        $eski->forceFill(['created_at' => now()->subDays(40), 'sent_to_facility_at' => now()->subDays(39)])->save();
        OfferRequest::create(['facility_id' => $a1->id, 'brand' => 'bakimevleri', 'full_name' => 'C', 'phone' => '05550000003', 'status' => 'new',
            'city_id' => $ankara->id, 'facility_category_id' => $kat->id]);
        FacilityInterestLead::create(['facility_id' => $silinen->id, 'brand' => 'bakimevleri', 'full_name' => 'D', 'phone' => '05550000004', 'status' => 'yeni']);
        $silinen->delete();

        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@ornekadmin.com.tr', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
        $yanit = $this->withSession(['admin_id' => $admin->id])->get('/admin/ucret-bilgi-talepleri')->assertOk();
        $tablo = $yanit->viewData('ilTablosu');

        $satir = $tablo['satirlar']->keyBy('ad');
        $this->assertSame(['gercek' => 2, 'benzer' => 1, 'g30' => 1, 'g7' => 1, 'bekleyen' => 2],
            array_intersect_key($satir['Bursa'], array_flip(['gercek', 'benzer', 'g30', 'g7', 'bekleyen'])));
        // Silinmiş kurumun talebi sayılmaz; teklif talebi gerçek sayılır.
        $this->assertSame(1, $satir['Ankara']['gercek']);
        $this->assertSame(0, $satir['Ankara']['benzer']);
        $this->assertSame('Bursa', $tablo['satirlar']->first()['ad']);
        $this->assertSame(3, $tablo['toplam']['gercek']);

        $yanit->assertSee('İllere göre talepler')->assertSee('Türkiye toplamı')->assertSee('Benzer kurum');
    }
}
