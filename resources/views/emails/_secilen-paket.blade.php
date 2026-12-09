{{-- 9 Aralık 2026 (kullanıcı kararı): sahiplenme formunda ücretli paket seçildiyse ödeme adımı - seç → mail → dekont → üye.
     Sahiplenme onayı maili ve (deneme hesabı olan kurumda) hoş geldin maili kullanır. Parametreler: $secilenPaket, $banka, $loginUrl --}}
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
