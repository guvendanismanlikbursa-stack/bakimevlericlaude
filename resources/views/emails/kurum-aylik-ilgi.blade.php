<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 9 Aralık 2026 (kullanıcı kararı - talep kancası): ön kayıtlı kuruma aylık ilgi maili. Ailenin adı ve telefonu yazılmaz. --}}
  <h2 style="margin-bottom:6px;">{{ $ayAdi }} ayında {{ $talepler->count() }} aile kurumunuzu sordu</h2>
  @include('emails._sube')
  {{-- 9 Aralık 2026: kurum adı ve her talep satırı da takipli bağlantı - tıklanan her bağlantı kesin "açtı / tıkladı" kaydı bırakır. --}}
  <p>Merhaba, <a href="{{ $sahiplenBaglantisi }}" style="color:#1e6f5c;text-decoration:underline;"><strong>{{ $facility->name }}</strong></a> yetkilisine yazıyoruz. {{ $siteAdi }} üzerinde {{ $ayAdi }} ayında kurumunuz için şu bilgi ve fiyat talepleri geldi:</p>
  <ul style="padding-left:18px;">
    @foreach($talepler->take(5) as $t)
      @php $konu = \App\Support\KurumTalepBildirimi::talepMetni($t); @endphp
      <li style="margin-bottom:6px;"><a href="{{ $sahiplenBaglantisi }}" style="color:#1f2937;text-decoration:none;">{{ $t->created_at->locale('tr')->translatedFormat('j F') }} – {{ $konu ? '"'.$konu.'"' : 'bilgi ve fiyat talebi' }} <span style="color:#1e6f5c;text-decoration:underline;font-weight:bold;white-space:nowrap;">Talebi gör →</span></a></li>
    @endforeach
  </ul>
  @if($talepler->count() > 5)<p>…ve {{ $talepler->count() - 5 }} talep daha.</p>@endif
  @if(! empty($rakamlar))
    <p style="margin-bottom:0;">Kurum sayfanızla ilgili diğer rakamlar:</p>
    @include('emails._aylik-rakamlar')
  @endif
  <p>Bu tür talepleri ailenin adı ve telefonuyla doğrudan panelinizde görmek ve ailelere hemen dönmek için kurumunuzu sahiplenip üyeliğinizi başlatabilirsiniz. Sahiplendiğinizde 7 gün ücretsiz deneme başlar.</p>
  <p style="margin:22px 0;">
    <a href="{{ $sahiplenBaglantisi }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Sahiplen / Üye Ol</a>
  </p>
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-aylik-ilgi'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-postaları almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buradan</a> kapatabilirsiniz.</p>
  @if($takipPikseli)<img src="{{ $takipPikseli }}" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;">@endif
</body>
</html>
