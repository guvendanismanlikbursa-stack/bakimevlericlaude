{{-- 16 Aralık 2026 (kullanıcının talebi): kurumun 360° sanal turu varsa kurum sitesinde kendiliğinden görünür.
     Tur bakimevleri.com sunucusundan gelir (kurum sitesi kendi alan adında olsa da); ağır olduğu için ziyaretçi
     "Turu Başlat"a basana kadar yalnız kapak görseli yüklenir. $f = kurum, $vurgu = sitenin vurgu rengi. --}}
@php
  $turYol = public_path('sanal-tur/'.$f->slug.'/index.html');
  $turAdres = 'https://bakimevleri.com/sanal-tur/'.$f->slug.'/';
  $turKapakYol = public_path('sanal-tur/'.$f->slug.'/kapak.jpg');
  $turKapak = is_file($turKapakYol) ? 'https://bakimevleri.com/sanal-tur/'.$f->slug.'/kapak.jpg?v='.filemtime($turKapakYol) : null;
@endphp
@if(is_file($turYol))
<section class="bolum" id="sanal-tur">
  <style>
    .st-kutu{position:relative;display:block;width:100%;aspect-ratio:16/9;border-radius:18px;overflow:hidden;background:#0f172a center/cover no-repeat;box-shadow:0 18px 40px -18px rgba(0,0,0,.45);border:0;padding:0;cursor:pointer;color:#fff;font:inherit;text-align:left}
    @media(max-width:640px){.st-kutu{aspect-ratio:4/3}}
    .st-kutu iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
    .st-golge{position:absolute;inset:0;background:linear-gradient(180deg,rgba(15,23,42,0) 40%,rgba(15,23,42,.75) 100%)}
    .st-rozet{position:absolute;top:14px;left:14px;display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:rgba(15,23,42,.72);font-weight:900;font-size:12px;letter-spacing:.04em}
    .st-alt{position:absolute;left:0;right:0;bottom:0;padding:18px 20px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}
    .st-alt b{font-size:18px;line-height:1.25;text-shadow:0 2px 8px rgba(0,0,0,.5)}
    .st-dugme{display:inline-flex;align-items:center;gap:8px;padding:11px 20px;border-radius:999px;background:#fff;color:#0f172a;font-weight:900;font-size:15px}
    .st-tam{display:inline-block;margin-top:10px;font-size:14px;font-weight:700;color:{{ $vurgu }};text-decoration:underline}
  </style>
  <div class="kap">
    <div style="margin-bottom:18px;">
      <div style="font-size:12px;font-weight:900;letter-spacing:.12em;text-transform:uppercase;color:{{ $vurgu }};">360° Sanal Tur</div>
      <h2 style="margin:6px 0 0;">Kurumumuzu oda oda, oturduğunuz yerden gezin</h2>
    </div>
    <button type="button" class="st-kutu" id="st-kutu" @if($turKapak) style="background-image:url('{{ $turKapak }}')" @endif aria-label="360° sanal turu başlat">
      <span class="st-golge"></span>
      @include('themes._shared.partials.tur-el-ikonu', ['boyut' => 72, 'ust' => '42%'])
      <span class="st-rozet"><span style="width:8px;height:8px;border-radius:50%;background:#ef4444;display:inline-block;"></span>360° SANAL TUR</span>
      <span class="st-alt"><b>Odaları, bahçeyi ve ortak alanları gezin</b><span class="st-dugme">▶ Turu Başlat</span></span>
    </button>
    <a class="st-tam" href="{{ $turAdres }}" target="_blank" rel="noopener">Turu tam ekranda aç ›</a>
  </div>
  <script>
    (function () {
      var k = document.getElementById('st-kutu');
      if (!k) return;
      k.addEventListener('click', function () {
        if (k.querySelector('iframe')) return;
        var f = document.createElement('iframe');
        f.src = @json($turAdres);
        f.title = 'Sanal tur';
        f.allow = 'fullscreen; accelerometer; gyroscope';
        f.setAttribute('allowfullscreen', '');
        k.innerHTML = ''; k.style.cursor = 'default'; k.appendChild(f);
      });
    })();
  </script>
</section>
@endif
