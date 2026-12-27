{{-- 27 Aralık 2026 (mantık denetimi): sunucu web üzerinden en fazla 2 MB dosya, formda toplam 8 MB kabul ediyor (sınır
     yükseltilmez). Fotoğraflar gönderilmeden önce tarayıcıda küçültülür; küçültülemeyen dosyada (video, PDF, belge)
     seçildiği anda Türkçe uyarı gösterilir. Kendi yükleme düzeni olan alanlar data-sinir-yok ile hariç tutulur.
     Küçültme ve gönderim sırasında ekranın altında yükleme durumu gösterilir, gönder düğmesi kilitlenir.
     Bakımevleri: galeri alanları (data-gorsel-kucult) partials/gorsel-kucult ile küçültülür, burada yalnız gösterge açılır. --}}
<script>
(function () {
  if (window.dosyaSiniri) return;
  var TEK = 1.9 * 1024 * 1024, TOPLAM = 7.2 * 1024 * 1024;
  function mb(n) { return (n / 1048576).toFixed(1).replace('.', ',') + ' MB'; }
  function boyut(n) { return n < 1048576 ? Math.max(1, Math.round(n / 1024)) + ' KB' : mb(n); }
  function resimMi(f) { return /^image\/(jpeg|png|webp)$/i.test(f.type || ''); }
  function blobYap(c, q) { return new Promise(function (r) { c.toBlob(r, 'image/jpeg', q); }); }
  function resimAc(f) {
    return new Promise(function (ok, hata) {
      var u = URL.createObjectURL(f), i = new Image();
      i.onload = function () { URL.revokeObjectURL(u); ok(i); };
      i.onerror = function () { URL.revokeObjectURL(u); hata(); };
      i.src = u;
    });
  }
  async function kucult(f, hedef) {
    var img = await resimAc(f), uzun = Math.max(img.naturalWidth, img.naturalHeight), olcek = Math.min(1, 2400 / uzun);
    for (var tur = 0; tur < 8; tur++) {
      var c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(img.naturalWidth * olcek)); c.height = Math.max(1, Math.round(img.naturalHeight * olcek));
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
      var kaliteler = [0.92, 0.85, 0.78];
      for (var k = 0; k < kaliteler.length; k++) {
        var b = await blobYap(c, kaliteler[k]);
        if (b && b.size <= hedef) return new File([b], f.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
      }
      olcek *= 0.8;
    }
    return null;
  }
  // Tek dosyayı hazırlar: küçük dosya olduğu gibi, büyük fotoğraf küçültülmüş, küçültülemeyen büyük dosya için null (uyarı gösterilir).
  async function hazirla(f, hedef) {
    hedef = hedef || TEK;
    if (f.size <= hedef) return f;
    if (resimMi(f)) {
      try { var k = await kucult(f, hedef); if (k) return k; } catch (e) {}
    }
    alert('"' + f.name + '" dosyası ' + mb(f.size) + ' ve sistemimiz en fazla 2 MB kabul ediyor.\n'
      + (/^video\//.test(f.type) ? 'Lütfen videoyu kısaltıp/sıkıştırıp 2 MB altına indirerek tekrar seçin.'
        : (/pdf/i.test(f.type) ? 'PDF yerine belgenin fotoğrafını ya da ekran görüntüsünü seçebilirsiniz; fotoğraflar otomatik küçültülür.'
          : 'Lütfen daha küçük bir dosya seçin.')));
    return null;
  }
  window.dosyaSiniri = { hazirla: hazirla, TEK: TEK };

  var bekleyen = new WeakMap();
  document.addEventListener('change', function (e) {
    var g = e.target;
    // Bakımevleri: galeri alanları (data-gorsel-kucult) 8 Aralık 2026'dan beri kendi küçültme betiğiyle hazırlanır.
    if (!g || g.tagName !== 'INPUT' || g.type !== 'file' || g.hasAttribute('data-sinir-yok') || g.hasAttribute('data-kendi-sinir') || g.hasAttribute('data-gorsel-kucult') || !g.files || !g.files.length) return;
    var dosyalar = Array.prototype.slice.call(g.files), hedef = Math.min(TEK, TOPLAM / dosyalar.length);
    if (!dosyalar.some(function (f) { return f.size > hedef; })) return;
    durum('Fotoğraflar hazırlanıyor, lütfen bekleyin…');
    var is = (async function () {
      var sonuc = [];
      for (var i = 0; i < dosyalar.length; i++) { var h = await hazirla(dosyalar[i], hedef); if (h) sonuc.push(h); }
      try { var dt = new DataTransfer(); sonuc.forEach(function (f) { dt.items.add(f); }); g.files = dt.files; } catch (err) { if (sonuc.length !== dosyalar.length) g.value = ''; }
    })();
    is.finally(function () { if (!gonderiliyor) durumKapat(); });
    if (g.form) { bekleyen.set(g.form, is); is.finally(function () { if (bekleyen.get(g.form) === is) bekleyen.delete(g.form); }); }
  }, true);
  document.addEventListener('submit', function (e) {
    var f = e.target, is = bekleyen.get(f);
    if (is) {
      e.preventDefault(); e.stopImmediatePropagation();
      is.finally(function () { if (f.requestSubmit) f.requestSubmit(); else f.submit(); });
      return;
    }
    var toplam = 0;
    f.querySelectorAll && f.querySelectorAll('input[type=file]:not([data-gorsel-kucult])').forEach(function (g) { Array.prototype.forEach.call(g.files || [], function (d) { toplam += d.size; }); });
    if (toplam > 7.8 * 1024 * 1024) {
      e.preventDefault(); e.stopImmediatePropagation();
      alert('Seçtiğiniz dosyaların toplamı ' + mb(toplam) + '. Tek seferde en fazla 8 MB gönderilebiliyor; lütfen dosyaları birkaç seferde yükleyin.');
      return;
    }
    // Dosya gönderilirken ekranda yükleme durumu görünür; aksi halde kullanıcı sayfanın donduğunu sanıyordu.
    setTimeout(function () { if (!e.defaultPrevented) yuklemeyiGoster(f); }, 0); // onayda "İptal" denirse açılmaz
  }, true);

  function yuklemeyiGoster(f) {
    if (!f || !f.querySelectorAll || f.querySelector('[data-sinir-yok],[data-kendi-sinir]')) return;
    var toplam = 0, video = false;
    f.querySelectorAll('input[type=file]').forEach(function (g) {
      Array.prototype.forEach.call(g.files || [], function (d) { toplam += d.size; if (/^video\//.test(d.type)) video = true; });
    });
    if (!toplam) return;
    gonderiliyor = true;
    durum((video ? 'Video yükleniyor' : 'Yükleniyor') + ' (' + boyut(toplam) + ')… Lütfen sayfayı kapatmayın.',
      video ? 'Yüklendikten sonra video sıkıştırılır, bu bir dakikayı bulabilir.' : 'İşlem bitince sayfa kendiliğinden yenilenir.');
    f.querySelectorAll('button[type=submit],button:not([type]),input[type=submit]').forEach(function (b) { b.disabled = true; b.style.opacity = '.6'; });
  }
  // Bazı formlar (ör. konum soran başvuru formu) gönderimi kendi kodlarıyla form.submit() üzerinden yapar;
  // bu yolda "submit" olayı oluşmadığı için gösterge burada da açılır.
  var asilSubmit = HTMLFormElement.prototype.submit;
  HTMLFormElement.prototype.submit = function () { try { yuklemeyiGoster(this); } catch (err) {} return asilSubmit.apply(this, arguments); };

  // Yükleme durumu kutusu (ekranın altında, sayfanın renklerinden bağımsız sade görünüm).
  var kutu = null, gonderiliyor = false;
  function durum(baslik, alt) {
    if (!document.body) return;
    if (!kutu) {
      kutu = document.createElement('div');
      kutu.setAttribute('role', 'status'); kutu.setAttribute('aria-live', 'polite');
      kutu.style.cssText = 'position:fixed;left:50%;bottom:20px;transform:translateX(-50%);z-index:2147483000;background:#111827;color:#fff;'
        + 'border-radius:14px;padding:14px 18px;box-shadow:0 10px 30px rgba(0,0,0,.35);width:min(92vw,420px);font:600 14px/1.4 system-ui,sans-serif';
      kutu.innerHTML = '<div style="display:flex;gap:10px;align-items:center"><span data-d="donen" style="flex:none;width:18px;height:18px;border:3px solid rgba(255,255,255,.3);'
        + 'border-top-color:#fff;border-radius:50%;animation:dsDon 0.8s linear infinite"></span><span data-d="baslik"></span></div>'
        + '<div data-d="alt" style="font-weight:400;font-size:12px;opacity:.8;margin-top:4px"></div>'
        + '<div style="margin-top:10px;height:5px;border-radius:9px;background:rgba(255,255,255,.2);overflow:hidden"><div style="height:100%;width:35%;border-radius:9px;background:#fff;animation:dsKay 1.2s ease-in-out infinite"></div></div>'
        + '<style>@keyframes dsDon{to{transform:rotate(360deg)}}@keyframes dsKay{0%{margin-left:-35%}100%{margin-left:100%}}</style>';
      document.body.appendChild(kutu);
    }
    kutu.querySelector('[data-d=baslik]').textContent = baslik;
    kutu.querySelector('[data-d=alt]').textContent = alt || '';
    kutu.style.display = 'block';
  }
  function durumKapat() { if (kutu) kutu.style.display = 'none'; }
  // Geri tuşuyla sayfaya dönülürse eski gösterge ve kilitli düğmeler kalmasın.
  window.addEventListener('pageshow', function (ev) {
    if (!ev.persisted) return;
    gonderiliyor = false; durumKapat();
    document.querySelectorAll('button[disabled],input[type=submit][disabled]').forEach(function (b) { if (b.style.opacity === '0.6') { b.disabled = false; b.style.opacity = ''; } });
  });
})();
</script>
