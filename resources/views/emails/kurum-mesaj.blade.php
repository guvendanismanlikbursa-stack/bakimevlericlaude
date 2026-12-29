<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.55; max-width:600px; margin:0 auto;">
  {{-- 15 Aralık 2026: yöneticinin kuruma yazdığı serbest mesaj. --}}
  @php
    $site = config('brands.brands.'.$marka.'.name') ?? 'bakimevleri.com';
    $siteUrl = config('brands.brands.'.$marka.'.url') ?? ('https://'.$site);
  @endphp
  <p style="font-size:13px;color:#6b7280;margin-bottom:14px;">{{ $facility->name }}</p>
  <div style="white-space:pre-line;font-size:15px;">{{ $mesaj }}</div>
  <p style="margin-top:24px;">Saygılarımızla,<br><strong>{{ $site }}</strong></p>
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-mesaj'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-posta <a href="{{ $siteUrl }}" style="color:#6b7280;">{{ $site }}</a> ekibi tarafından kurumunuza gönderilmiştir.</p>
</body>
</html>
