<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 9 Aralık 2026 (kullanıcı kararı - kilitli talep sayacı): haftalık kaçırılan talepler maili. Ailenin adı ve telefonu yazılmaz. --}}
  <h2 style="margin-bottom:6px;">Bu hafta {{ $talepler->count() }} aile size ulaşmak istedi</h2>
  @include('emails._sube')
  <p>Merhaba, <strong>{{ $facility->name }}</strong> için son 7 günde gelen aile talepleri {{ $sebep === 'uyelik' ? 'üyeliğiniz sona erdiği' : 'ücretsiz denemeniz bittiği' }} için size iletilemedi:</p>
  <ul style="padding-left:18px;">
    @foreach($talepler->take(5) as $t)
      @php $konu = \App\Support\KurumTalepBildirimi::talepMetni($t); @endphp
      <li style="margin-bottom:6px;">{{ $t->created_at->locale('tr')->translatedFormat('j F') }} – {{ $konu ? '"'.$konu.'"' : 'bilgi ve fiyat talebi' }}</li>
    @endforeach
  </ul>
  @if($talepler->count() > 5)<p>…ve {{ $talepler->count() - 5 }} talep daha.</p>@endif
  <p>Ailelerin adını ve telefonunu görüp onlara ulaşmak için üyeliğinizi {{ $sebep === 'uyelik' ? 'yenileyin' : 'başlatın' }}. Üye olduğunuzda son 7 günde gelen talepler de açılır.</p>
  <p style="margin:22px 0;">
    <a href="{{ $paketBaglantisi }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">{{ $sebep === 'uyelik' ? 'Üyeliği Yenile' : 'Üye Ol' }}</a>
    &nbsp; <a href="{{ $panelBaglantisi }}" style="color:#1e6f5c;font-weight:bold;">Aile taleplerim</a>
  </p>
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-kilitli-talep'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-postaları almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buradan</a> kapatabilirsiniz.</p>
</body>
</html>
