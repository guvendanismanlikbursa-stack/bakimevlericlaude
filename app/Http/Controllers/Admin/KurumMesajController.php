<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\KurumMesajMail;
use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 15 Aralık 2026 (kullanıcının talebi): yönetici herhangi bir kuruma, bir talepten bağımsız olarak kendi yazdığı mesajı
 * mail ile gönderebilir. WhatsApp tarafı sayfada wa.me bağlantısıyla açılır (sunucuya bir şey gitmez).
 */
class KurumMesajController extends Controller
{
    public function mail(Request $request, Facility $facility)
    {
        $data = $request->validate([
            'konu' => 'required|string|max:150',
            'mesaj' => 'required|string|max:5000',
            'brand' => 'nullable|string|max:40',
        ], ['konu.required' => 'Konu yazın.', 'mesaj.required' => 'Mesaj yazın.']);

        if (! filled($facility->email) || ! filter_var($facility->email, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'Kurumun geçerli bir mail adresi yok.');
        }
        if ($facility->talep_bildirim_iptal_at) {
            return back()->with('error', 'Kurum bizden mail almak istemediğini bildirmiş; mail gönderilmedi.');
        }
        $marka = config('brands.brands.'.($data['brand'] ?? '')) ? $data['brand'] : 'bakimevleri';

        try {
            Mail::to($facility->email)->sendNow(new KurumMesajMail($facility, $data['konu'], $data['mesaj'], $marka));
        } catch (\Throwable $e) {
            Log::warning('Kuruma serbest mesaj gönderilemedi', ['facility' => $facility->id, 'hata' => $e->getMessage()]);

            return back()->with('error', 'Mail gönderilemedi: '.mb_substr($e->getMessage(), 0, 150));
        }
        log_admin_event('facility_free_message_mail', $facility, ['konu' => $data['konu'], 'brand' => $marka]);

        return back()->with('success', $facility->email.' adresine mail gönderildi.');
    }
}
