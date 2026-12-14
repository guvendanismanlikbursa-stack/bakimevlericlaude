<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 6 Aralık 2026 (ücretsiz deneme planı 5. adım): deneme hatırlatma / bitti maili. --}}
  @if($tur === 'bitti')
    <h2 style="margin-bottom:6px;">Ücretsiz denemeniz bitti</h2>
    @include('emails._sube')
    <p>Merhaba, <strong>{{ $facility->name }}</strong> için 7 günlük ücretsiz deneme süreniz sona erdi.</p>
    @if($acikTalep > 0)
      <p>Deneme süresince <strong>{{ $acikTalep }} aile talebi</strong> gördünüz. Bu talepler panelinizde açık kalmaya devam eder.</p>
    @endif
    <p>Bundan sonra gelen yeni aile talepleri üyeliğe kadar kilitli görünür. Üye olduğunuzda son 7 günde gelen talepler de açılır.</p>
  @else
    <h2 style="margin-bottom:6px;">Denemenizin bitmesine 2 gün kaldı</h2>
    @include('emails._sube')
    <p>Merhaba, <strong>{{ $facility->name }}</strong> için ücretsiz denemeniz <strong>{{ $facility->trial_ends_at->locale('tr')->translatedFormat('j F Y') }}</strong> tarihinde bitiyor.</p>
    @if($acikTalep > 0)
      <p>Şu ana kadar <strong>{{ $acikTalep }} aile talebi</strong> paneliniz üzerinden size ulaştı.</p>
    @endif
    <p>Üye olursanız yeni aile talepleri ailenin adı ve telefonuyla size hemen gelmeye devam eder.</p>
  @endif
  <p style="margin:22px 0;">
    <a href="{{ $paketBaglantisi }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Üyelik Paketlerini Gör</a>
    &nbsp; <a href="{{ $panelBaglantisi }}" style="color:#1e6f5c;font-weight:bold;">Aile taleplerim</a>
  </p>
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-posta kurum panelinizdeki ücretsiz deneme nedeniyle gönderilmiştir.</p>
</body>
</html>
