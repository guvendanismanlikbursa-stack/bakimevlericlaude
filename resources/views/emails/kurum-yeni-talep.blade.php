<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 6 Aralık 2026: denemedeki / üye kuruma yeni talep bildirimi. 14 Aralık 2026: talebin tüm bilgileri eklendi (kullanıcı kararı). --}}
  @php
    $site = config('brands.brands.'.$lead->brand.'.name') ?? 'bakimevleri.com';
  @endphp
  <h2 style="margin-bottom:6px;">Yeni aile talebi</h2>
  @include('emails._sube')
  <p><strong>{{ $facility->name }}</strong> için yeni bir bilgi ve fiyat talebi geldi:</p>
  @include('emails._talep_bilgileri', ['lead' => $lead])
  <p style="margin:22px 0;"><a href="{{ $panelBaglantisi }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Talebi Panelde Gör</a></p>
  @if($facility->isTrialActive() && ! $facility->denemeIlkTalebiBekliyor())
    <p style="font-size:13px;color:#4b5563;">Ücretsiz denemeniz {{ $facility->trial_ends_at->locale('tr')->translatedFormat('j F') }} tarihinde bitiyor. Üye olursanız yeni aile talepleri size gelmeye devam eder.</p>
  @endif
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-yeni-talep'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-posta {{ $site }} tarafından gönderilmiştir. Bu tür bildirimleri almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buraya tıklayın</a>.</p>
</body>
</html>
