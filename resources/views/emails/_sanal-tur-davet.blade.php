{{-- 29 Aralık 2026 (kullanıcının talebi): kuruma giden maillerde 360° sanal tur çekimine davet kutusu.
     Turu olan, sağlık kurumu/uzman olan (reklam yasağı) ya da çekim talebini zaten göndermiş kuruma gösterilmez.
     Aile sayısı gerçektir (kurum sayfasındaki "Bu kurumu 360° gezmek istiyorum" talepleri); sıfırsa satır çıkmaz. --}}
@php
  $__turKurum = $facility ?? null;
  $__turGoster = \App\Http\Controllers\Public\SanalTurCekimController::davetGosterilsin($__turKurum);
@endphp
@if($__turGoster)
  @php
    $__turAile = \App\Http\Controllers\Public\SanalTurTalepController::sayi($__turKurum->id);
    $__turLink = \App\Http\Controllers\Public\SanalTurCekimController::baglanti($__turKurum, $turKaynak ?? 'mail');
  @endphp
  <div style="margin:24px 0;padding:18px 20px;border-radius:12px;background:#0f3d3a;color:#ffffff;">
    <div style="font-size:12px;font-weight:bold;letter-spacing:.05em;color:#a7f3d0;">360° SANAL TUR</div>
    <div style="font-size:18px;font-weight:bold;line-height:1.3;margin-top:6px;">Aileler kurumunuzu ziyarete gelmeden gezebilsin</div>
    @if($__turAile > 0)
      <div style="font-size:15px;font-weight:bold;color:#fde68a;margin-top:8px;">Kurum sayfanızda {{ $__turAile }} aile "Bu kurumu 360° gezmek istiyorum" dedi.</div>
    @endif
    <div style="font-size:14px;margin-top:8px;color:#e2e8f0;">Odalarınız, bahçeniz ve ortak alanlarınız kurum sayfanızda oda oda gezilir. Aileler kurumunuzu tanıyarak arar, ziyarete gelmeden önce karar vermeleri kolaylaşır. Çekimi ekibimiz kurumunuza gelerek yapar, yaklaşık 1–2 saat sürer.</div>
    <div style="margin-top:14px;">
      <a href="{{ $__turLink }}" style="display:inline-block;background:#fbbf24;color:#111827;padding:11px 18px;border-radius:8px;text-decoration:none;font-weight:bold;">Kurumuma 360° sanal tur çektirmek istiyorum</a>
    </div>
    <div style="font-size:13px;margin-top:10px;"><a href="{{ url('/sanal-tur/kalamis-yasli-bakim-dinlenme-evi-4').'/' }}" style="color:#a7f3d0;">Örnek turu gezin →</a></div>
  </div>
@endif
