<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 9 Aralık 2026 (kullanıcı kararı): talep almamış ön kayıtlı kuruma aylık mail - sitenin sayaçlarından rakamlar.
       Kurum adı ve rakam da takipli bağlantı: tıklanan her bağlantı kesin "açtı / tıkladı" kaydı bırakır. --}}
  @php $yer = trim(($facility->district ? $facility->district.', ' : '').($facility->city->name ?? ''), ', '); @endphp
  <h2 style="margin-bottom:6px;">{{ ($rakamlar['goruntulenme_gecen_ay'] ?? false) ? $ayAdi.' ayında kurum sayfanız '.number_format($rakamlar['goruntulenme'], 0, ',', '.').' kez görüntülendi' : 'Kurum sayfanız sitemizde '.number_format($rakamlar['goruntulenme'] ?? 0, 0, ',', '.').' kez görüntülendi' }}</h2>
  @include('emails._sube')
  <p>Merhaba, <a href="{{ $sahiplenBaglantisi }}" style="color:#1e6f5c;text-decoration:underline;"><strong>{{ $facility->name }}</strong></a>@if($yer) ({{ $yer }})@endif yetkilisine yazıyoruz. {{ $siteAdi }} üzerindeki kurum sayfanızla ilgili rakamlar:</p>
  @include('emails._aylik-rakamlar')
  <p>Kurumunuzu sahiplendiğinizde sayfanıza güncel fotoğraflarınızı, hizmetlerinizi ve fiyat bilgilerinizi kendiniz ekleyebilirsiniz. Aileler kurum seçerken en çok fotoğraflara ve sunulan hizmetlere bakıyor; eksiksiz ve güncel bir sayfa, sizi arayan ailelerin kurumunuzu tanımasını ve sizinle iletişime geçmesini kolaylaştırır.</p>
  <p>Üyeliğinizi başlattığınızda telefon ve WhatsApp düğmeleriniz görünür olur, aile talepleri ailenin adı ve telefonuyla doğrudan panelinize düşer. Sahiplendiğinizde 7 gün ücretsiz deneme başlar.</p>
  <p style="margin:22px 0;">
    <a href="{{ $sahiplenBaglantisi }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Sahiplen / Üye Ol</a>
  </p>
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-aylik-ziyaret'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-postaları almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buradan</a> kapatabilirsiniz.</p>
  @if($takipPikseli)<img src="{{ $takipPikseli }}" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;">@endif
</body>
</html>
