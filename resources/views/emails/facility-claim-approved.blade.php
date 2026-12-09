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
  @include('emails._secilen-paket')
  {{-- 9 Aralık 2026 (kullanıcı kararı): hediye teklif hakkı yerine 7 günlük ücretsiz deneme. --}}
  @if($facility->isTrialActive())
    <p><strong>7 günlük ücretsiz denemeniz başladı</strong> ({{ $facility->trial_ends_at->locale('tr')->translatedFormat('j F Y') }} tarihine kadar). Bu sürede gelen aile taleplerini ailenin adı ve telefonuyla görür, aileye doğrudan ulaşırsınız. Devam etmek için panelinizdeki <strong>Paketler</strong> sayfasından yıllık üyeliğinizi başlatabilirsiniz.</p>
  @elseif($facility->free_quote_credits > 0)
    <p>Hesabınıza, talep eden ailelere ücret teklifi gönderebilmeniz için <strong>{{ $facility->free_quote_credits }} ücretsiz teklif hakkı</strong> tanımlanmıştır.</p>
  @endif
  <p style="color:#6b7280;font-size:12px;margin-top:24px;">Bu e-posta otomatik olarak gönderilmiştir.</p>
</body>
</html>
