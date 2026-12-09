<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function edit()
    {
        $whatsappDefaults = config('platform.default_whatsapp');
        $brands = config('brands.brands');

        $settings = [
            'quote_price' => Setting::get('quote_price', config('platform.default_quote_price')),
            'whatsapp_number' => Setting::get('whatsapp_number', $whatsappDefaults['number']),
            'whatsapp_message' => Setting::get('whatsapp_message', $whatsappDefaults['message']),
            'facility_invitation_message' => Setting::get('facility_invitation_message', facility_invitation_message_default()),
        ];

        // Her marka/site kendi banka hesap bilgisini gosterir (bkz. kurum panelindeki
        // Bakiyem sayfasi, hangi siteden erisiliyorsa o sitenin hesabi gosterilir).
        $bankAccounts = [];
        foreach ($brands as $slug => $brand) {
            $bankAccounts[$slug] = [
                'label' => $brand['name'],
                'bank_name' => Setting::get("bank_name_{$slug}", config("platform.default_bank_info.{$slug}.bank_name")),
                'bank_account_holder' => Setting::get("bank_account_holder_{$slug}", config("platform.default_bank_info.{$slug}.account_holder")),
                'bank_iban' => Setting::get("bank_iban_{$slug}", config("platform.default_bank_info.{$slug}.iban")),
            ];
        }

        // 14 Ekim 2026: kullanicinin talebi - admin daha once HICBIR bildirim
        // turunu kapatamiyordu (aile/kurum panelinde var olan AYNI ekran
        // admin icin hic yoktu). Giris yapan adminin KENDI tercihleri.
        $admin = Admin::find(session('admin_id'));
        $notificationGroups = notification_preference_groups('admin');
        $notificationPreferences = $admin?->notification_preferences ?? [];

        return view('admin.settings.edit', compact('settings', 'bankAccounts', 'notificationGroups', 'notificationPreferences'));
    }

    /**
     * 14 Ekim 2026: kullanıcının talebi - Facility\ProfileController::
     * updateNotifications() ile AYNI desen, bilerek ana ayarlar formundan
     * AYRI bir <form>/rota - o formun validasyonuna dokunmadan, giriş
     * yapan adminin KENDİ notification_preferences'ını günceller (diğer
     * adminleri etkilemez).
     */
    public function updateNotifications(Request $request)
    {
        $admin = Admin::findOrFail(session('admin_id'));

        $prefs = [];
        foreach (notification_preference_groups('admin') as $group => $meta) {
            foreach ($meta['types'] as $type) {
                $prefs[$type] = [
                    'email' => $request->boolean("notifications.{$group}.email"),
                    'push' => $request->boolean("notifications.{$group}.push"),
                ];
            }
        }

        $admin->update(['notification_preferences' => $prefs]);

        return back()->with('success', 'Bildirim tercihleriniz güncellendi.');
    }

    public function update(Request $request)
    {
        $brandSlugs = array_keys(config('brands.brands'));

        $rules = [
            'whatsapp_number' => 'required|string|max:20|regex:/^[0-9]+$/',
            'whatsapp_message' => 'required|string|max:300',
            'facility_invitation_message' => 'required|string|max:800', // 9 Aralık 2026: 600 → 800 (Sahiplen / Üye Ol cümlesiyle metin uzadı)
        ];

        foreach ($brandSlugs as $slug) {
            $rules["bank_name_{$slug}"] = 'required|string|max:120';
            $rules["bank_account_holder_{$slug}"] = 'required|string|max:150';
            $rules["bank_iban_{$slug}"] = 'required|string|max:60';
        }

        $data = $request->validate($rules);

        // 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
        // yapilan denetimde bulundu - regex sadece "hepsi rakam mi" kontrolu
        // yapiyordu, ulke kodu/basindaki sifir farkini normalize etmiyordu.
        // Admin yerel formatta ("05321234567") girerse platform geneli
        // WhatsApp butonu/canli sohbet widget'i sessizce calismaz hale
        // geliyordu - artik kaydedilmeden once normalize ediliyor.
        $data['whatsapp_number'] = normalize_whatsapp_number($data['whatsapp_number']);

        foreach ($data as $key => $value) {
            Setting::set($key, $value);
        }

        return back()->with('success', 'Ayarlar güncellendi.');
    }
}
