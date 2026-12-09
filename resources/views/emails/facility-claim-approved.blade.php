<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937;">
  <h2>Tebrikler, "{{ $facility->name }}" sahiplenme başvurunuz onaylandı!</h2>
  <p>Kurum panelinize aşağıdaki bilgilerle giriş yapabilirsiniz:</p>
  <table style="margin:16px 0;">
    <tr><td style="padding:4px 12px 4px 0;"><strong>E-posta:</strong></td><td>{{ $email }}</td></tr>
  </table>
  {{-- 25 Agustos 2026: bkz. facility-password-manually-reset.blade.php ayni
       tarihli yorum - sifre cift-tiklamayla tam secilebilsin/kopyalanabilsin
       diye ayri, genis, harf araligi acilmis bir kutuya alindi. --}}
  <p style="margin:4px 0 0;"><strong>Geçici Şifre:</strong></p>
  <p style="margin:6px 0 16px;"><code style="display:inline-block;background:#f3f4f6;border:1px solid #d1d5db;border-radius:8px;padding:10px 16px;font-size:18px;letter-spacing:2px;font-weight:bold;">{{ $temporaryPassword }}</code></p>
  <p>Bu geçici şifre tek seferliktir; ilk girişte sizden yeni bir şifre belirlemeniz istenecektir.</p>
  <p><a href="{{ $loginUrl }}" style="background:#1e6f5c;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;">Kurum Paneline Git</a></p>
  {{-- 9 Aralık 2026 (kullanıcı kararı): formda ücretli paket seçildiyse ödeme adımı burada - seç → onay maili → dekont → üye. --}}
  @if($secilenPaket)
    <div style="margin:20px 0;padding:16px;border:2px solid #1e6f5c;border-radius:10px;background:#f0fdf4;">
      <p style="margin:0 0 6px;font-size:16px;"><strong>Seçtiğiniz paket: {{ $secilenPaket->badge_emoji }} {{ $secilenPaket->badge_label }} ({{ $secilenPaket->name }})</strong></p>
      <p style="margin:0 0 10px;">Ücret: <strong>{{ number_format($secilenPaket->price, 0, ',', '.') }} ₺</strong> / {{ (int) $secilenPaket->months === 12 ? 'yıl' : $secilenPaket->months.' ay' }}</p>
      @if(filled($banka['iban'] ?? null))
        <p style="margin:0 0 4px;">Ödeme (havale/EFT):</p>
        <p style="margin:0 0 4px;">{{ $banka['bank_name'] ?? '' }} — {{ $banka['account_holder'] ?? '' }}</p>
        <p style="margin:0 0 10px;font-family:monospace;font-size:15px;"><strong>{{ $banka['iban'] }}</strong></p>
      @endif
      <p style="margin:0 0 12px;">Ödemeyi yaptıktan sonra panelinize giriş yapıp <strong>Paketler</strong> sayfasında seçtiğiniz paketin altındaki alana dekontu yükleyin; onaylanınca üyeliğiniz başlar.</p>
      <a href="{{ preg_replace('#/giris$#', '/paketler', $loginUrl) }}" style="background:#1e6f5c;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold;">Dekont Yükle</a>
    </div>
  @endif
  {{-- 9 Aralık 2026 (kullanıcı kararı): hediye teklif hakkı yerine 7 günlük ücretsiz deneme. --}}
  @if($facility->isTrialActive())
    <p><strong>7 günlük ücretsiz denemeniz başladı</strong> ({{ $facility->trial_ends_at->locale('tr')->translatedFormat('j F Y') }} tarihine kadar). Bu sürede gelen aile taleplerini ailenin adı ve telefonuyla görür, aileye doğrudan ulaşırsınız. Devam etmek için panelinizdeki <strong>Paketler</strong> sayfasından yıllık üyeliğinizi başlatabilirsiniz.</p>
  @elseif($facility->free_quote_credits > 0)
    <p>Hesabınıza, talep eden ailelere ücret teklifi gönderebilmeniz için <strong>{{ $facility->free_quote_credits }} ücretsiz teklif hakkı</strong> tanımlanmıştır.</p>
  @endif
  <p style="color:#6b7280;font-size:12px;margin-top:24px;">Bu e-posta otomatik olarak gönderilmiştir.</p>
</body>
</html>
