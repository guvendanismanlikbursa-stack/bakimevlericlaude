<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Expert;
use App\Models\ExpertWebsite;
use App\Models\FacilityWebsite;
use App\Support\DoktorIcerik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// 15 Aralık 2026 (kullanıcının talebi): Sıcak Yuva tasarımı doktor / fizyoterapist sitelerinde.
class DoktorSitesiSicakYuvaTest extends TestCase
{
    use RefreshDatabase;

    private Expert $uzman;
    private ExpertWebsite $site;
    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $this->uzman = Expert::create(['name' => 'Selin Arı', 'slug' => 'selin-ari', 'title' => 'Uzm. Dr.', 'branch' => 'Kardiyoloji', 'branch_label' => 'Kardiyoloji Uzmanı',
            'city_id' => $sehir->id, 'district' => 'Nilüfer', 'phone' => '0533 444 55 66', 'is_published' => true,
            'reviews' => [['author' => 'Hasta', 'text' => 'Gizli yorum metni']]]);
        $this->site = ExpertWebsite::forExpert($this->uzman);
        $yonetici = Admin::create(['name' => 'Admin', 'email' => 'admin@ornekadmin.com.tr', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin']);
        $this->admin = ['admin_id' => $yonetici->id];
    }

    public function test_onizlemede_renk_secici_yer_tutucu_ve_form_yok(): void
    {
        $adres = '/dr/'.$this->site->slug;
        $this->withSession($this->admin)->get(route('admin.experts.website.preview', ['expert' => $this->uzman, 'tasarim' => 'sicak']))
            ->assertRedirect($adres.'?onizleme=1&tasarim=sicak');

        $this->withSession($this->admin)->get($adres.'?onizleme=1&tasarim=sicak&renk=bordo')->assertOk()
            ->assertSee('Sıcak Yuva tasarım önizlemesi', false)->assertSee('--koyu:#5a1f2b', false)->assertSee('Renk seçin', false)
            ->assertSee('Tanıtım yazınız burada yer alacak', false)->assertSee('Randevu için arayın', false)
            ->assertSee('"@context":"https://schema.org"', false)
            // TTB md. 13: form yok; hasta yorumu yok; otomatik "kabul etmektedir" yazısı Sıcak Yuva'da kullanılmaz.
            ->assertDontSee('<form', false)->assertDontSee('Gizli yorum metni', false)->assertDontSee('kabul etmektedir', false);

        // Ziyaretçi önizleme tasarımını açamaz (yayında değil).
        $this->flushSession();
        $this->get($adres.'?tasarim=sicak')->assertNotFound();
    }

    public function test_admin_sicak_secerse_yayinda_acilir_ve_renk_kaydedilir(): void
    {
        $adres = '/dr/'.$this->site->slug;
        $this->site->forceFill(['status' => 'yayinda', 'published_at' => now(), 'plan' => 'profesyonel'])->save();

        $this->withSession($this->admin)->post(route('admin.expert-websites.design', $this->uzman), ['tasarim' => 'sicak'])->assertRedirect();
        $this->withSession($this->admin)->put(route('admin.experts.website.update', $this->uzman), [
            'status' => 'yayinda', 'slug' => $this->site->slug, 'custom_domain' => '', 'theme' => 'mavi', 'plan' => 'profesyonel',
            'pro_tasarim' => 'sicak', 'sicak_renk' => 'zeytin', 'about_text' => 'Kardiyoloji alanında 15 yıldır hastalarımızı Nilüfer’deki muayenehanemizde kabul ediyoruz.',
            'sections' => ['hakkimda' => '1'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('zeytin', $this->site->fresh()->sicak_renk);

        $this->flushSession();
        $this->get($adres)->assertOk()->assertSee('--koyu:'.FacilityWebsite::SICAK_RENKLER['zeytin']['koyu'], false)
            ->assertSee('15 yıldır hastalarımızı', false)->assertDontSee('Renk seçin', false)->assertDontSee('Tanıtım yazınız burada', false)
            ->assertDontSee('<form', false);
        // Ziyaretçi ?renk= ile rengi değiştiremez.
        $this->get($adres.'?renk=bordo')->assertDontSee('--koyu:#5a1f2b', false);
        // Yazı silinirse yayında yer tutucu görünmez.
        $this->site->fresh()->forceFill(['about_text' => null])->save();
        $this->get($adres)->assertOk()->assertDontSee('Tanıtım yazınız burada', false)->assertDontSee('kabul etmektedir', false);
    }

    public function test_fizyoterapist_fizik_tedavi_icerigi_alir(): void
    {
        $this->assertSame('ftr', DoktorIcerik::tur('Fizyoterapi', null));
        $this->assertSame('ftr', DoktorIcerik::tur('Fizyoterapist', null));
        $this->assertSame('genel', DoktorIcerik::tur('Kardiyoloji', 'Kardiyoloji Uzmanı'));
    }
}
