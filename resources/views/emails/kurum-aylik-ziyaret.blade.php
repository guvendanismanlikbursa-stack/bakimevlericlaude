<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 9 Aralık 2026 (kullanıcı kararı): talep almamış ön kayıtlı kuruma aylık ziyaret maili - yalnız gerçek ziyaret / tıklama verisi. --}}
  <h2 style="margin-bottom:6px;">{{ $ayAdi }} ayında kurum sayfanız {{ $ziyaret }} kez ziyaret edildi</h2>
  @php $yer = trim(($facility->district ? $facility->district.', ' : '').($facility->city->name ?? ''), ', '); @endphp
  <p>Merhaba, <strong>{{ $facility->name }}</strong>@if($yer) ({{ $yer }})@endif yetkilisine yazıyoruz. {{ $siteAdi }}'daki kurum sayfanız {{ $ayAdi }} ayında <strong>{{ $ziyaret }} kez</strong> ziyaret edildi.</p>
  @if($tiklama > 0)
    <p>Bu ay {{ $tiklama }} ziyaretçi sizi aramak ya da size yazmak için sayfanızdaki "Ara / WhatsApp" düğmesine bastı. Kurumunuz sahiplenilmediği için telefon numaranız ziyaretçilere gösterilmiyor; bu kişiler size doğrudan ulaşamadı.</p>
  @endif
  <p>Kurumunuzu sahiplendiğinizde sayfanıza güncel fotoğraflarınızı, hizmetlerinizi ve fiyat bilgilerinizi kendiniz ekleyebilirsiniz. Aileler kurum seçerken en çok fotoğraflara ve sunulan hizmetlere bakıyor; eksiksiz ve güncel bir sayfa, sizi arayan ailelerin kurumunuzu tanımasını ve sizinle iletişime geçmesini kolaylaştırır.</p>
  <p>Üyeliğinizi başlattığınızda telefon ve WhatsApp düğmeleriniz görünür olur, aile talepleri ailenin adı ve telefonuyla doğrudan panelinize düşer. Sahiplendiğinizde 7 gün ücretsiz deneme başlar.</p>
  <p style="margin:22px 0;">
    <a href="{{ $sahiplenBaglantisi }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Sahiplen / Üye Ol</a>
  </p>
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-postaları almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buradan</a> kapatabilirsiniz.</p>
  @if($takipPikseli)<img src="{{ $takipPikseli }}" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;">@endif
</body>
</html>
