<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 6 Aralık 2026 (ücretsiz deneme planı 5. adım): deneme hatırlatma / bitti maili. --}}
  @if($tur === 'uzatildi')
    {{-- 15 Aralık 2026: denemede hiç aile talebi gelmedi, deneme ilk talebe kadar uzatıldı. --}}
    <h2 style="margin-bottom:6px;">Ücretsiz denemenizi uzattık</h2>
    @include('emails._sube')
    <p>Merhaba, <strong>{{ $facility->name }}</strong> için başlattığınız ücretsiz deneme süresinde henüz aile talebi gelmedi.</p>
    <p>Bu yüzden denemenizi <strong>ilk aile talebi, sorusu ya da yorumu gelene kadar</strong> uzattık. İlk talep geldiğinde size haber vereceğiz; o andan itibaren denemeniz 5 gün daha sürecek.</p>
    <p>Bu sürede gelen talepleri ailenin adı ve telefonuyla panelinizde görürsünüz.</p>
  @elseif($tur === 'ilk_talep')
    {{-- 15 Aralık 2026: uzatılmış denemede ilk aile teması geldi, deneme 5 gün sonra biter. --}}
    <h2 style="margin-bottom:6px;">İlk aile talebiniz geldi</h2>
    @include('emails._sube')
    <p>Merhaba, <strong>{{ $facility->name }}</strong> için sitemiz üzerinden ilk aile talebi geldi. Talebi panelinizde ailenin adı ve telefonuyla görebilirsiniz.</p>
    <p>Ücretsiz denemeniz <strong>5 gün içinde, {{ $facility->trial_ends_at->locale('tr')->translatedFormat('j F Y') }}</strong> tarihinde sona erecek. Üye olursanız yeni aile talepleri size gelmeye devam eder.</p>
  @elseif($tur === 'bitti')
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
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-deneme-hatirlatma'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-posta kurum panelinizdeki ücretsiz deneme nedeniyle gönderilmiştir.</p>
</body>
</html>
