<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 6 Aralık 2026 (ücretsiz deneme planı): ilk temas maili; talebin içeriği ve ailenin bilgisi YOK. --}}
  @php
    $yer = trim(($facility->district ? $facility->district.', ' : '').($facility->city->name ?? ''), ', ');
    $site = config('brands.brands.'.$lead->brand.'.name') ?? 'bakimevleri.com';
  @endphp
  <h2 style="margin-bottom:6px;">Kurumunuzdan bilgi talebi var</h2>
  @include('emails._sube')
  <p>Merhaba,</p>
  <p><strong>{{ $site }}</strong> üzerinden <strong>{{ $yer }}</strong> bölgesinden bir aile, <strong>{{ $lead->created_at->locale('tr')->translatedFormat('j F Y') }}</strong> tarihinde <strong>{{ $facility->name }}</strong> için bilgi ve fiyat talebinde bulundu.</p>
  <p>Talebi görmek ve aileye cevap vermek için kurumunuza özel bağlantıdan <strong>7 günlük ücretsiz denemeyi</strong> başlatabilirsiniz. Ödeme bilgisi istenmez.</p>
  <p style="margin:22px 0;"><a href="{{ $baglanti }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Talebi Gör ve Ücretsiz Başla</a></p>
  <p style="font-size:13px;color:#4b5563;">Deneme süresince size gelen aile taleplerini ailenin adı ve telefonuyla birlikte kurum panelinizden görür, aileye doğrudan ulaşırsınız.</p>
  <p style="font-size:13px;color:#4b5563;">Bu bağlantı yalnız kurumunuza özeldir; lütfen paylaşmayın.</p>
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-posta {{ $site }} tarafından kurumunuza gelen bir aile talebi nedeniyle gönderilmiştir. Bu tür bildirimleri almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buraya tıklayın</a>.</p>
</body>
</html>
