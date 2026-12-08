{{-- 8 Aralık 2026 (kullanıcının bildirdiği gerçek hata - "teker teker bile görsel yüklenmiyor"):
     sunucu tek dosyada 2 MB, tek kayıtta 8 MB kabul ediyor (VDS kuralı: sınır yükseltilmez).
     Telefon fotoğrafları 3-5 MB olduğu için sunucu dosyayı almıyordu. Görsel, gönderilmeden önce
     tarayıcıda en uzun kenarı 1600 piksele indirilip JPEG'e çevrilir (sunucu zaten 1280 piksele
     indirip WebP yapıyor, görünen kalite değişmez). data-gorsel-kucult taşıyan her dosya alanına uygulanır. --}}
<script>
(function () {
  if (window.__gorselKucultKurulu) return; window.__gorselKucultKurulu = true;
  var EN_FAZLA = 1600, SINIR = 1.9 * 1024 * 1024;
  function kucult(dosya) {
    if (!/^image\//.test(dosya.type) || /gif|svg/.test(dosya.type) || !window.createImageBitmap) return Promise.resolve(dosya);
    return createImageBitmap(dosya, { imageOrientation: 'from-image' }).then(function (bmp) {
      var oran = Math.min(1, EN_FAZLA / Math.max(bmp.width, bmp.height));
      if (oran === 1 && dosya.size < 700 * 1024) return dosya;
      var c = document.createElement('canvas');
      c.width = Math.round(bmp.width * oran); c.height = Math.round(bmp.height * oran);
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(bmp, 0, 0, c.width, c.height);
      return new Promise(function (coz) {
        c.toBlob(function (b) {
          if (!b || b.size >= dosya.size) return coz(dosya);
          coz(new File([b], dosya.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
        }, 'image/jpeg', 0.85);
      });
    }).catch(function () { return dosya; });
  }
  document.querySelectorAll('input[type=file][data-gorsel-kucult]').forEach(function (alan) {
    var form = alan.form, bilgi = document.createElement('p'), isleniyor = null;
    bilgi.style.cssText = 'font-size:12px;font-weight:600;margin-top:4px;';
    alan.insertAdjacentElement('afterend', bilgi);
    alan.addEventListener('change', function () {
      var dosyalar = Array.prototype.slice.call(alan.files || []);
      if (!dosyalar.length || typeof DataTransfer === 'undefined') { bilgi.textContent = ''; return; }
      bilgi.style.color = '#2563eb'; bilgi.textContent = 'Görseller yüklemeye hazırlanıyor…';
      isleniyor = Promise.all(dosyalar.map(kucult)).then(function (yeni) {
        var dt = new DataTransfer(); yeni.forEach(function (f) { dt.items.add(f); }); alan.files = dt.files;
        var buyuk = yeni.filter(function (f) { return f.size > SINIR; });
        if (buyuk.length) { bilgi.style.color = '#b91c1c'; bilgi.textContent = 'Şu görsel(ler) küçültülemedi ve 2 MB sınırını aşıyor, eklenmeyecek: ' + buyuk.map(function (f) { return f.name; }).join(', '); }
        else { bilgi.style.color = '#15803d'; bilgi.textContent = 'Görseller hazır (' + yeni.length + '). Kaydet\'e basabilirsiniz.'; }
        isleniyor = null;
      });
    });
    if (form) form.addEventListener('submit', function (e) {
      if (!isleniyor) return;
      e.preventDefault();
      isleniyor.then(function () { form.requestSubmit ? form.requestSubmit() : form.submit(); });
    });
  });
})();
</script>
