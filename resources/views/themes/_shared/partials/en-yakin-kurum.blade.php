{{-- 10 Aralık 2026 (kullanıcı onayı): Search Console'da "en yakın kreş" ayda yüzlerce gösterim alıyor ama kreş fiyat/rehber
     sayfalarında konumla arama yoktu. Tıklayınca konum izni istenir, ziyaretçi bu bölümde kendisine en yakın kurumlara gider
     (bkz. NearbyController::locate - bolum parametresi). Parametreler: $bolum (bölüm slug'ı), $etiket ("Kreşleri"). --}}
@php $__yakinId = 'js-en-yakin-'.\Illuminate\Support\Str::random(6); @endphp
<button type="button" id="{{ $__yakinId }}" style="display:inline-flex;align-items:center;gap:8px;padding:12px 18px;border-radius:12px;background:#fff;color:var(--primary);border:2px solid var(--primary);font-size:15px;font-weight:900;cursor:pointer;">📍 Size En Yakın {{ $etiket }} Gösterin</button>
<script>
(function () {
  var dugme = document.getElementById(@json($__yakinId)); if (!dugme) return;
  var ilk = dugme.textContent;
  function geriAl(mesaj) { dugme.textContent = ilk; dugme.disabled = false; if (mesaj) alert(mesaj); }
  dugme.addEventListener('click', function () {
    if (!navigator.geolocation) { geriAl('Tarayıcınız konum paylaşımını desteklemiyor.'); return; }
    dugme.textContent = 'Konumunuz alınıyor…'; dugme.disabled = true;
    navigator.geolocation.getCurrentPosition(function (p) {
      fetch(@json(brand_route('nearby.locate')), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content },
        body: JSON.stringify({ lat: p.coords.latitude, lng: p.coords.longitude, bolum: @json($bolum) })
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (d && d.ok) { window.location.href = d.redirect_url; } else { geriAl('Size yakın bir il bulunamadı.'); }
      }).catch(function () { geriAl('Bir sorun oluştu, lütfen tekrar deneyin.'); });
    }, function () { geriAl('Konum izni verilmedi. En yakın kurumları görmek için tarayıcınızın konum iznini açabilirsiniz.'); }, { timeout: 15000 });
  });
})();
</script>
