{{-- 10 Aralık 2026: kurum giriş sayfasında "kurumunuzu bulun ve sahiplenin" arama kutusu (yazdıkça kurum önerir, seçilen kurumun sahiplenme sayfasını açar). --}}
<label for="kurum-bul" class="block text-sm font-semibold text-gray-700 mb-1.5">Kurumunuzun adını yazın</label>
<input type="search" id="kurum-bul" autocomplete="off" placeholder="Örn. Selin Huzurevi" class="border border-gray-200 rounded-lg px-3 py-2.5 w-full text-sm bg-white">
<div id="kurum-bul-sonuc" class="mt-2 space-y-1.5" aria-live="polite"></div>
<script>
(function () {
  var giris = document.getElementById('kurum-bul'), liste = document.getElementById('kurum-bul-sonuc'), zaman;
  if (!giris) return;
  function satir(baslik, alt, adres, etiket, renk) {
    var a = document.createElement('a');
    a.href = adres;
    a.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:12px;border:1px solid #e5e7eb;border-radius:10px;background:#fff;padding:10px 12px;text-decoration:none;';
    var sol = document.createElement('span'); sol.style.cssText = 'min-width:0;';
    var b = document.createElement('strong'); b.style.cssText = 'display:block;font-size:14px;color:#1f2937;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;'; b.textContent = baslik;
    var s = document.createElement('span'); s.style.cssText = 'display:block;font-size:12px;color:#6b7280;'; s.textContent = alt;
    sol.appendChild(b); sol.appendChild(s);
    var e = document.createElement('span'); e.style.cssText = 'flex-shrink:0;font-size:12px;font-weight:900;color:' + renk + ';'; e.textContent = etiket;
    a.appendChild(sol); a.appendChild(e);
    return a;
  }
  giris.addEventListener('input', function () {
    clearTimeout(zaman);
    var q = giris.value.trim();
    if (q.length < 3) { liste.innerHTML = ''; return; }
    zaman = setTimeout(function () {
      fetch(@json(brand_route('kurum-bul')) + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (kurumlar) {
          liste.innerHTML = '';
          if (!kurumlar || !kurumlar.length) {
            var p = document.createElement('p'); p.style.cssText = 'font-size:12px;color:#6b7280;';
            p.textContent = 'Bu adla kurum bulunamadı. Farklı yazmayı deneyin ya da aşağıdan sıfırdan kurum kaydı oluşturun.';
            liste.appendChild(p); return;
          }
          kurumlar.forEach(function (k) {
            liste.appendChild(k.sahipli
              ? satir(k.ad, k.yer + ' · hesabı var', @json(brand_route('facility.password.request')), 'Şifremi unuttum →', '#6b7280')
              : satir(k.ad, k.yer, k.sahiplen, 'Sahiplen →', 'var(--primary, #1d4ed8)'));
          });
        })
        .catch(function () {});
    }, 300);
  });
})();
</script>
