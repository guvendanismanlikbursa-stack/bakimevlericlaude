<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>360° Sanal Tur Çekimi · {{ $kurum->name }}</title>
</head>
{{-- 29 Aralık 2026 (kullanıcının talebi): kuruma giden maildeki tur çekimi düğmesinin açtığı sayfa. Kayıt yalnız düğmeye basınca yazılır. --}}
<body style="margin:0;font-family:Arial,Helvetica,sans-serif;background:#f1f5f9;color:#0f172a;line-height:1.55;">
  <main style="max-width:560px;margin:0 auto;padding:28px 18px;">
    <div style="background:#fff;border-radius:18px;padding:26px 22px;box-shadow:0 10px 28px rgba(15,23,42,.08);">
      <div style="display:inline-block;padding:5px 12px;border-radius:999px;background:#e6f4f1;color:#0d6e6a;font-weight:900;font-size:12px;letter-spacing:.04em;">360° SANAL TUR</div>
      <h1 style="font-size:22px;line-height:1.3;margin:12px 0 6px;">{{ $kurum->name }}</h1>
      @if($alindi || $oncedenVar)
        <div style="margin-top:14px;padding:14px 16px;border-radius:12px;background:#dcfce7;color:#166534;font-weight:800;">✓ Talebiniz alındı. Ekibimiz sizi en kısa sürede arayarak çekim gününü birlikte planlayacak.</div>
        <p style="font-size:14px;color:#475569;margin-top:14px;">Çekim yaklaşık 1–2 saat sürer. Tur hazır olduğunda kurum sayfanızda "Sanal Turu Başlat" düğmesi görünür; aileler odalarınızı, bahçenizi ve ortak alanlarınızı ziyarete gelmeden gezebilir.</p>
      @else
        <p style="font-size:15px;margin:6px 0 0;">Aileler kurumunuzu ziyarete gelmeden, oda oda 360° gezebilsin. Tur kurum sayfanızda yayınlanır ve kendi internet sitenize de eklenebilir.</p>
        <ul style="font-size:14px;color:#334155;padding-left:18px;margin:14px 0;">
          <li>Çekimi ekibimiz kurumunuza gelerek yapar, yaklaşık 1–2 saat sürer.</li>
          <li>Odalar, bahçe ve ortak alanlar tek turda gezilir.</li>
          <li>Turun kaç kez açıldığını ve en çok hangi odalara bakıldığını panelinizde görürsünüz.</li>
        </ul>
        <p style="font-size:14px;margin:0 0 18px;"><a href="{{ url('/sanal-tur/kalamis-yasli-bakim-dinlenme-evi-4').'/' }}" target="_blank" rel="noopener" style="color:#0d6e6a;font-weight:800;">Örnek turu gezin →</a></p>
        <form method="POST" action="{{ $gonderAdresi }}">
          @csrf
          <button type="submit" style="width:100%;padding:14px 18px;border:0;border-radius:12px;background:#0d6e6a;color:#fff;font-weight:900;font-size:16px;cursor:pointer;">Evet, kurumuma 360° sanal tur çektirmek istiyorum</button>
        </form>
        <p style="font-size:13px;color:#64748b;margin-top:10px;">Düğmeye bastığınızda ekibimiz sizi kurumunuzun kayıtlı telefonundan arar.</p>
      @endif
    </div>
    <p style="text-align:center;font-size:12px;color:#94a3b8;margin-top:16px;"><a href="{{ url('/') }}" style="color:#94a3b8;">{{ parse_url(url('/'), PHP_URL_HOST) }}</a></p>
  </main>
</body>
</html>
