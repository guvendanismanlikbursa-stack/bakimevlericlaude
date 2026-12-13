<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\ChatThread;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\FacilityInterestLead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 15 Aralık 2026: canlı sohbetten kurumlara iletme + kuruma serbest mail + görüntülenme etiketi.
class SohbetIletTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::query()->first() ?? Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => bcrypt('Admin12345!'), 'role' => 'superadmin']);
    }

    public function test_sohbet_talebi_secilen_kurumlara_iletilir_ve_tekrar_edilmez(): void
    {
        Mail::fake();
        $il = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $kurumlar = collect(range(1, 6))->map(fn ($i) => Facility::create([
            'name' => 'Deneme Huzurevi '.$i, 'slug' => 'deneme-huzurevi-'.$i, 'city_id' => $il->id, 'district' => $i <= 2 ? 'Nilüfer' : 'Osmangazi',
            'facility_category_id' => $kat->id, 'phone' => '0532 111 22 3'.$i, 'email' => 'k'.$i.'@ornek.com', 'is_published' => true,
        ]));
        $t = ChatThread::create(['guest_token' => str_repeat('a', 32), 'guest_name' => 'Ayşe', 'guest_phone' => '05321234567',
            'looking_for' => 'huzurevi', 'city_name' => $il->name, 'brand' => 'bakimevleri', 'intent' => 'sohbet', 'status' => 'open']);

        $this->withSession(['admin_id' => $this->admin()->id])
            ->get(route('admin.chat.show', ['thread' => $t, 'ilce' => 'Nilüfer']))
            ->assertOk()->assertSee('Bu talebi kurumlara ilet')->assertSee('Deneme Huzurevi 1');

        $this->withSession(['admin_id' => $this->admin()->id])
            ->post(route('admin.chat.ilet', $t), ['facility_ids' => $kurumlar->take(5)->pluck('id')->all(), 'mesaj' => 'Annem için yer arıyorum', 'mail_gonder' => 1])
            ->assertRedirect();
        $this->assertSame(5, FacilityInterestLead::where('source', 'sohbet')->count());

        $this->withSession(['admin_id' => $this->admin()->id])
            ->post(route('admin.chat.ilet', $t), ['facility_ids' => $kurumlar->pluck('id')->all(), 'mesaj' => 'Tekrar'])
            ->assertRedirect();
        $this->assertSame(6, FacilityInterestLead::where('source', 'sohbet')->count());

        $this->withSession(['admin_id' => $this->admin()->id])
            ->get(route('admin.chat.show', $t))->assertOk()->assertSee('İletilen kurumlar (6)');
    }

    public function test_kuruma_serbest_mail_gider(): void
    {
        Mail::fake();
        $il = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $f = Facility::create(['name' => 'Mesaj Kurumu', 'slug' => 'mesaj-kurumu', 'city_id' => $il->id, 'facility_category_id' => $kat->id,
            'phone' => '05321112233', 'email' => 'mesaj@ornek.com', 'is_published' => true, 'views_count' => 40, 'boosted_views_total' => 25]);

        $this->withSession(['admin_id' => $this->admin()->id])
            ->get(route('admin.facilities.edit', $f))->assertOk()->assertSee('Kuruma mesaj gönder');
        $this->withSession(['admin_id' => $this->admin()->id])
            ->post(route('admin.facilities.mesaj.mail', $f), ['konu' => 'Merhaba', 'mesaj' => 'Görüşmemizle ilgili', 'brand' => 'bakimevleri'])
            ->assertRedirect()->assertSessionHas('success');
        Mail::assertSent(\App\Mail\KurumMesajMail::class, fn ($m) => $m->hasTo('mesaj@ornek.com'));
        $this->assertSame(65, $f->fresh()->lifetimeDisplayViewsCount());
    }

    public function test_liste_gosterim_sayaci_artar_botlar_sayilmaz(): void
    {
        $il = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $a = Facility::create(['name' => 'Liste A', 'slug' => 'liste-a', 'city_id' => $il->id, 'facility_category_id' => $kat->id, 'is_published' => true]);
        $b = Facility::create(['name' => 'Liste B', 'slug' => 'liste-b', 'city_id' => $il->id, 'facility_category_id' => $kat->id, 'is_published' => true]);

        $tarayici = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'];
        $this->post(route('liste-gosterim'), ['k' => $a->id.','.$b->id.','.$a->id.',abc'], $tarayici)->assertNoContent();
        $this->post(route('liste-gosterim'), ['k' => (string) $a->id], ['HTTP_USER_AGENT' => 'Googlebot/2.1'])->assertNoContent();
        $this->assertSame(1, (int) $a->fresh()->list_impressions_month);
        $this->assertSame(1, (int) $b->fresh()->list_impressions_total);

        // Eşik: 50'nin altında kurum panelinde gösterilmez, üstünde gösterilir.
        $user = \App\Models\FacilityUser::create(['facility_id' => $a->id, 'name' => 'Yetkili', 'email' => 'y@ornek.com', 'password' => bcrypt('Gizli12345!'), 'status' => 'active', 'email_verified_at' => now(), 'must_change_password' => false, 'role' => 'owner']);
        $this->withSession(['facility_user_id' => $user->id])->get('/site/bakimevleri/kurum-panel/panel')->assertOk()->assertDontSee('arama sonuçlarında ve listelerde gösterildiniz');
        $a->forceFill(['list_impressions_month' => 60])->save();
        $this->withSession(['facility_user_id' => $user->id])->get('/site/bakimevleri/kurum-panel/panel')->assertOk()->assertSee('arama sonuçlarında ve listelerde gösterildiniz');
        $a->forceFill(['list_impressions_month' => 1])->save();

        $this->artisan('platform:reset-monthly-view-counters');
        $this->assertSame(1, (int) $a->fresh()->gecen_ay_liste_gosterim);
        $this->assertSame(0, (int) $a->fresh()->list_impressions_month);
        $this->assertSame(1, (int) $a->fresh()->list_impressions_total);
    }
}
