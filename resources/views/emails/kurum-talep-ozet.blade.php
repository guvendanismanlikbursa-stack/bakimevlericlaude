<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 6 Aralık 2026 (ücretsiz deneme planı 5. adım): günlük sınıra takılan taleplerin ertesi sabah özeti. 14 Aralık 2026: her talebin tüm bilgileri (kullanıcı kararı). --}}
  <h2 style="margin-bottom:6px;">Dün {{ $talepler->count() }} aile talebi daha geldi</h2>
  @include('emails._sube')
  <p>Merhaba, <strong>{{ $facility->name }}</strong> için dün gelen ve henüz size bildirilmeyen talepler:</p>
  @foreach($talepler as $t)
    @include('emails._talep_bilgileri', ['lead' => $t])
  @endforeach
  <p style="margin:22px 0;"><a href="{{ $panelBaglantisi }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Talepleri Panelde Gör</a></p>
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-talep-ozet'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu tür bildirimleri almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buraya tıklayın</a>.</p>
</body>
</html>
