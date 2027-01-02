/* 27.12.2026 (kullanıcının talebi): tur içi ek özellikler. Her turda aynı dosya kullanılır.
   1) Açılış ekranı: okulun adı, bölümler, nokta sayısı, tahmini süre.
   2) Bölümler menüsü: alan türüne göre (sınıflar, oyun alanları, yemekhane...) tek dokunuşla gitme.
   3) İletişim düğmesi: ara / WhatsApp / bilgi iste (okul sayfasındaki kuralla aynı numaralar).
   4) Okulun oda açıklaması: okulun panelden yazdığı kısa not, "okul beyanı" etiketiyle.
   5) Oda sayacı: hangi oda kaç kez, kaç saniye görüldü; turdan iletişime geçme. Botlar ve otomasyon sayılmaz.
   Bölüm listesi turun kendi tur-ek.js dosyasından (window.TUR_EK.bolumler) gelir; yoksa katlara göre gruplanır.
   İnternet yoksa (tablet uygulaması) okul/kurum bilgisi gelmez; açılış ekranı ve bölümler yine çalışır. */
(function () {
  'use strict';
  var T = window.TUR, V = window.TUR_VERISI, EK = window.TUR_EK || {};
  if (!T || !T.viewer || !V) return;
  var kok = document.getElementById('tur');
  if (EK.sirali) kok.classList.add('te-sirali');
  var byId = {}; V.points.forEach(function (p) { byId[p.id] = p; });
  var parca = location.pathname.split('/');
  var slug = parca[1] === 'sanal-tur' && /^[a-z0-9-]+$/.test(parca[2] || '') ? parca[2] : '';
  var bot = !!navigator.webdriver || /bot|crawl|spider|headless|lighthouse/i.test(navigator.userAgent);
  var bilgi = null;
  // Kelimeler: Elitokullar'da "okul", Bakımevleri sitelerinde "kurum" (tur-ek.js içinde kelime: 'kurum' ile de verilebilir).
  var KR = (EK.kelime || (/bakimev/i.test(location.hostname) ? 'kurum' : 'okul')) === 'kurum'
    ? { u: 'Kurumu', la: 'Kurumla', a: 'kuruma', un: 'Kurumun', y: 'kurum' }
    : { u: 'Okulu', la: 'Okulla', a: 'okula', un: 'Okulun', y: 'okul' };
  // Telefonu okunur yaz: +905551234567 -> 0555 123 45 67
  function telYaz(t) {
    var d = String(t || '').replace(/\D+/g, '');
    if (d.length === 12 && d.indexOf('90') === 0) d = '0' + d.slice(2);
    if (d.length === 10) d = '0' + d;
    return d.length === 11 ? d.slice(0, 4) + ' ' + d.slice(4, 7) + ' ' + d.slice(7, 9) + ' ' + d.slice(9) : String(t || '');
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  var css = document.createElement('style');
  css.textContent = [
    '.te-sol,.te-pan,.te-not,.te-kutu{box-sizing:border-box}',
    '.te-sol{position:absolute;left:12px;top:62px;z-index:7;display:flex;flex-direction:column;align-items:flex-start;gap:6px}',
    '.te-sol .te-b{border:0;background:rgba(15,20,30,.62);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);font:700 13px/1.1 system-ui,sans-serif;padding:7px 12px;border-radius:10px}',
    '.te-sol .te-b.on{background:#2563eb}.te-sol .te-b.te-ana{background:#16a34a}',
    '.te-b{cursor:pointer;border:1px solid rgba(255,255,255,.55);background:rgba(15,20,30,.82);color:#fff;font:700 14px system-ui,sans-serif;padding:10px 14px;border-radius:999px;white-space:nowrap}',
    '.te-b:hover{background:#2563eb}.te-b.te-ana{background:#16a34a;border-color:#16a34a}',
    '.te-pan{position:absolute;left:12px;top:100px;z-index:30;width:min(270px,calc(100% - 84px));max-height:45%;overflow:auto;background:#fff;color:#0f172a;border-radius:14px;padding:10px 12px;box-shadow:0 12px 32px rgba(0,0,0,.45);font:14px system-ui,sans-serif}',
    '.te-pan.te-pil{width:min(320px,calc(100% - 84px));max-height:none}',
    '.te-grp{display:flex;width:100%;align-items:center;justify-content:space-between;gap:8px;cursor:pointer;border:0;border-top:1px solid #e2e8f0;background:none;color:#0f172a;padding:7px 2px;font:800 13px system-ui,sans-serif;text-align:left}',
    '.te-grp.ilk{border-top:0}.te-grp span{color:#64748b;font-weight:700;font-size:12px;white-space:nowrap}',
    '.te-lst{padding:0 0 6px}.te-lst[hidden]{display:none}',
    '.te-o{display:block;width:100%;cursor:pointer;border:0;background:#f1f5f9;color:#0f172a;border-radius:8px;margin-top:3px;padding:6px 9px;font:600 13px system-ui,sans-serif;text-align:left}',
    '.te-o.on{background:#2563eb;color:#fff}',
    '.te-pan h3{margin:0 0 6px;font-size:15px;font-weight:900;display:flex;justify-content:space-between;align-items:center}',
    '.te-pan h4{margin:10px 0 6px;font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:#64748b}',
    '.te-x{cursor:pointer;border:0;background:#f1f5f9;border-radius:999px;width:30px;height:30px;font-size:16px;color:#0f172a}',
    '.te-chips{display:flex;flex-wrap:wrap;gap:6px}',
    '.te-c{cursor:pointer;border:1px solid #cbd5e1;background:#f8fafc;color:#0f172a;border-radius:999px;padding:7px 11px;font:600 13px system-ui,sans-serif}',
    '.te-c.on{background:#2563eb;border-color:#2563eb;color:#fff}',
    '.te-il{display:flex;align-items:center;gap:10px;margin-top:8px;padding:12px 14px;border-radius:12px;text-decoration:none;font-weight:800;color:#fff}',
    '.te-not{position:absolute;left:12px;bottom:66px;z-index:6;width:min(360px,calc(100% - 170px));background:rgba(255,255,255,.96);color:#0f172a;border-radius:14px;padding:10px 12px 10px 14px;box-shadow:0 8px 24px rgba(0,0,0,.35);font:14px/1.4 system-ui,sans-serif;border-left:4px solid #f59e0b}',
    '.te-not small{display:block;font-size:11px;font-weight:800;color:#92400e;text-transform:uppercase;letter-spacing:.04em;margin-bottom:2px}',
    '.te-not .te-x{float:right;width:24px;height:24px;font-size:13px;margin-left:6px}',
    '.te-acilis{position:absolute;inset:0;z-index:50;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(10,15,25,.72);backdrop-filter:blur(3px)}',
    '.te-kutu{width:min(460px,100%);max-height:100%;overflow:auto;background:#fff;color:#0f172a;border-radius:20px;padding:22px;font:15px/1.45 system-ui,sans-serif;box-shadow:0 20px 50px rgba(0,0,0,.5)}',
    '.te-kutu .te-r{display:inline-block;padding:4px 10px;border-radius:999px;background:#fee2e2;color:#b91c1c;font-weight:900;font-size:12px;letter-spacing:.04em}',
    '.te-kutu h2{margin:10px 0 4px;font-size:21px;line-height:1.25}',
    '.te-oz{display:flex;gap:8px;flex-wrap:wrap;margin:10px 0}.te-oz span{background:#f1f5f9;border-radius:10px;padding:6px 10px;font-weight:800;font-size:13px}',
    '.te-bas{display:block;width:100%;margin-top:14px;cursor:pointer;border:0;border-radius:14px;padding:13px;background:#2563eb;color:#fff;font:900 16px system-ui,sans-serif}',
    '.te-not{bottom:16px}.tv-root:not(.tv-nostrip) .te-not{bottom:106px}',
    '.te-notlu .tv-yon{bottom:270px}.tv-root:not(.tv-nostrip).te-notlu .tv-yon{bottom:330px}',
    '.te-sira{position:absolute;right:12px;bottom:16px;z-index:7;display:flex;align-items:center;gap:8px}.tv-root:not(.tv-nostrip) .te-sira{bottom:106px}',
    '.te-sira .te-no{background:rgba(15,20,30,.82);color:#fff;font:800 13px system-ui,sans-serif;padding:8px 10px;border-radius:999px}.te-b:disabled{opacity:.4;cursor:default}',
    "@media (max-width:640px){.te-sira{bottom:62px}.tv-root:not(.tv-nostrip) .te-sira{bottom:152px}.te-sirali .te-not{bottom:112px}.tv-root:not(.tv-nostrip).te-sirali .te-not{bottom:202px}}",
    '@media (max-width:640px){.te-not{width:calc(100% - 150px)}}'
  ].join('');
  document.head.appendChild(css);

  // ---- bölümler ----
  var bolumler = (EK.bolumler || []).map(function (b) { return { ad: b.ad, noktalar: (b.noktalar || []).filter(function (id) { return byId[id]; }) }; })
    .filter(function (b) { return b.noktalar.length; });
  if (!bolumler.length) {
    (V.floors && V.floors.length ? V.floors : [{ id: null, name: 'Tüm Alanlar' }]).forEach(function (f) {
      var n = V.points.filter(function (p) { return !f.id || p.floor === f.id; }).map(function (p) { return p.id; });
      if (n.length) bolumler.push({ ad: f.name, noktalar: n });
    });
  }
  var dk = Math.max(2, Math.round(V.points.length * 12 / 60));

  // ---- sol üst düğmeler (28.12.2026: kullanıcının talebi) ----
  // Bölümler ve İletişim, kat düğmelerinin (Alt Kat, 1. Kat...) üstünde aynı görünümde durur;
  // altta yerdeki okların üstüne binmesin diye alttan kaldırıldı. Kat düğmeleri bunların altına kayar.
  var bar = document.createElement('div'); bar.className = 'te-sol';
  bar.innerHTML = '<button type="button" class="te-b" data-te="bolum">☰ Bölümler</button><button type="button" class="te-b te-ana" data-te="iletisim" hidden>📞 ' + KR.la + ' İletişim</button>';
  kok.appendChild(bar);
  var katlar = kok.querySelector('.tv-floors'), baslik = kok.querySelector('.tv-top');
  // Başlık (oda adı) dar ekranda iki satıra inerse düğmeler de aşağı kayar; kat düğmeleri hep bunların altında.
  function yerlesim() {
    var ust = baslik ? Math.max(62, baslik.offsetTop + baslik.offsetHeight + 8) : 62;
    if (bar.style.top !== ust + 'px') bar.style.top = ust + 'px';
    var alt = (ust + bar.offsetHeight + 6) + 'px';
    if (katlar && katlar.style.top !== alt) katlar.style.top = alt;
    if (pan && pan.style.top !== alt) pan.style.top = alt;
  }
  window.addEventListener('resize', yerlesim);
  // Görüntüleyici kat düğmelerini oda değişince kendi yerine çeker; hemen bizim düzene geri alınır.
  if (window.MutationObserver && katlar) new MutationObserver(yerlesim).observe(katlar, { attributes: true, attributeFilter: ['style'] });
  if (window.ResizeObserver && baslik) new ResizeObserver(yerlesim).observe(baslik);
  var pan = null;
  function panelKapat() {
    if (pan) { pan.remove(); pan = null; }
    bar.querySelectorAll('.te-b').forEach(function (b) { b.classList.remove('on'); });
  }
  function panelAc(html, tip) {
    panelKapat(); notKapat();
    pan = document.createElement('div'); pan.className = 'te-pan' + (tip === 'il' ? ' te-pil' : ''); pan.innerHTML = html; kok.appendChild(pan);
    pan.setAttribute('data-tip', tip);
    pan.querySelector('.te-x').addEventListener('click', panelKapat);
    yerlesim();
    return pan;
  }
  // Liste dışına dokununca kapanır.
  document.addEventListener('pointerdown', function (e) {
    if (pan && !pan.contains(e.target) && !bar.contains(e.target)) panelKapat();
  }, true);
  // Dar liste: yalnızca bölüm adları; dokununca o bölümün odaları açılır. Bulunulan bölüm açık gelir.
  function bolumHtml() {
    var su = T.viewer.getScene();
    return bolumler.map(function (b, i) {
      var burada = b.noktalar.indexOf(su) >= 0;
      return '<button type="button" class="te-grp' + (i ? '' : ' ilk') + '" data-grp="' + i + '">' + esc(b.ad) + ' <span>' + b.noktalar.length + ' oda ' + (burada ? '▾' : '▸') + '</span></button>' +
        '<div class="te-lst" data-lst="' + i + '"' + (burada ? '' : ' hidden') + '>' + b.noktalar.map(function (id) {
          return '<button type="button" class="te-o' + (id === su ? ' on' : '') + '" data-git="' + esc(id) + '">' + esc(byId[id].name) + '</button>';
        }).join('') + '</div>';
    }).join('');
  }
  function gitBagla(el, sonra) {
    el.querySelectorAll('[data-git]').forEach(function (b) {
      b.addEventListener('click', function () { T.goTo(b.getAttribute('data-git')); if (sonra) sonra(); });
    });
  }
  var bolBtn = bar.querySelector('[data-te="bolum"]');
  bolBtn.addEventListener('click', function () {
    if (pan && pan.getAttribute('data-tip') === 'bolum') return panelKapat();
    var p = panelAc('<h3>Bölümler <button type="button" class="te-x" aria-label="Kapat">✕</button></h3>' + bolumHtml(), 'bolum');
    bolBtn.classList.add('on');
    p.querySelectorAll('[data-grp]').forEach(function (g) {
      g.addEventListener('click', function () {
        var l = p.querySelector('[data-lst="' + g.getAttribute('data-grp') + '"]'), ac = l.hidden;
        p.querySelectorAll('.te-lst').forEach(function (x) { x.hidden = true; });
        p.querySelectorAll('.te-grp span').forEach(function (x) { x.textContent = x.textContent.replace('▾', '▸'); });
        l.hidden = !ac;
        if (ac) { var sp = g.querySelector('span'); sp.textContent = sp.textContent.replace('▸', '▾'); }
      });
    });
    gitBagla(p, panelKapat);
  });

  // ---- iletişim ----
  function olay(veri) {
    if (bot || !slug || !navigator.sendBeacon) return;
    try { var f = new FormData(); f.append('t', slug); for (var k in veri) f.append(k, veri[k]); navigator.sendBeacon('/sanal-tur-olay', f); } catch (e) {}
  }
  var ilBtn = bar.querySelector('[data-te="iletisim"]');
  ilBtn.addEventListener('click', function () {
    if (!bilgi) return;
    if (pan && pan.getAttribute('data-tip') === 'il') return panelKapat();
    var h = '<h3>' + esc(bilgi.okul) + ' <button type="button" class="te-x" aria-label="Kapat">✕</button></h3><div style="color:#475569;font-size:13px">Turu gezerken sorunuz olursa ' + KR.a + ' doğrudan ulaşın.</div>';
    if (bilgi.telefon) h += '<a class="te-il" data-il="ara" href="tel:' + esc(String(bilgi.telefon).replace(/\s+/g, '')) + '" style="background:#2563eb">📞 ' + KR.u + ' Ara <span style="font-weight:600;margin-left:auto">' + esc(telYaz(bilgi.telefon)) + '</span></a>';
    if (bilgi.whatsapp) h += '<a class="te-il" data-il="whatsapp" href="' + esc(bilgi.whatsapp) + '" target="_blank" rel="noopener" style="background:#16a34a">💬 WhatsApp\'tan Yaz</a>';
    h += '<a class="te-il" data-il="bilgi" href="' + esc(bilgi.sayfa) + '#iletisim" target="_blank" rel="noopener" style="background:#0f172a">✉️ Bilgi İste</a>';
    var p = panelAc(h, 'il');
    p.querySelectorAll('[data-il]').forEach(function (a) { a.addEventListener('click', function () { olay({ i: a.getAttribute('data-il') }); }); });
  });

  // ---- okulun oda açıklaması ----
  var notEl = null, kapatilan = {};
  function notKapat() { if (notEl) { notEl.remove(); notEl = null; } kok.classList.remove('te-notlu'); }
  function notGoster(id) {
    notKapat();
    var m = bilgi && bilgi.notlar && bilgi.notlar[id];
    if (!m || kapatilan[id] || pan) return;
    notEl = document.createElement('div'); notEl.className = 'te-not';
    notEl.innerHTML = '<button type="button" class="te-x" aria-label="Kapat">✕</button><small>ℹ️ ' + KR.un + ' açıklaması (' + KR.y + ' beyanı)</small>' + esc(m);
    notEl.querySelector('.te-x').addEventListener('click', function () { kapatilan[id] = 1; notKapat(); });
    kok.appendChild(notEl); kok.classList.add('te-notlu');
  }

  // ---- oda sayacı ----
  var birikim = {}, aktif = null, basla = Date.now();
  // 28.12.2026: ziyaret özeti. Bu açılışa rastgele bir numara verilir (kişi bilgisi yok); toplam süre, gezilen bölüm
  // sayısı, son bakılan bölüm ve turun nereden açıldığı her gönderimde güncel haliyle gider (sunucu en büyüğünü tutar).
  var oturum = '', toplamSn = 0, gezilen = {}, gezilenSay = 0;
  for (var oi = 0; oi < 20; oi++) oturum += Math.floor((window.crypto && crypto.getRandomValues ? crypto.getRandomValues(new Uint8Array(1))[0] : Math.random() * 256) % 36).toString(36);
  function kaynak() {
    try { if (window.self !== window.top) return 'gomulu'; } catch (e) { return 'gomulu'; }
    var r = ''; try { r = new URL(document.referrer).hostname.replace(/^www\./, ''); } catch (e) {}
    if (!r) return 'dogrudan';
    if (r === location.hostname.replace(/^www\./, '')) return 'site';
    return /(^|\.)(google|bing|yandex|yahoo|duckduckgo)\./.test(r) ? 'arama' : 'diger';
  }
  var nereden = kaynak();
  // 2.1.2027 düzeltme: sayfa gizlenirken (kapatma / sekme değiştirme) o anki odada geçen süre artık sayılıyor. Eskiden
  // gönderim anında sayfa zaten "gizli" olduğu için süre atlanıyor, tek odada kalıp çıkan ziyaretçide süre hep 0 kalıyordu.
  var gorunur = document.visibilityState !== 'hidden';
  function kapat() {
    if (aktif && gorunur) {
      var sn = Math.min(300, Math.round((Date.now() - basla) / 1000));
      var k = birikim[aktif] || (birikim[aktif] = [0, 0]); k[1] += sn; toplamSn += sn;
    }
    basla = Date.now();
  }
  function sahne(id) {
    if (id === aktif) return;
    kapat(); aktif = id;
    var k = birikim[id] || (birikim[id] = [0, 0]); k[0] += 1;
    if (!gezilen[id]) { gezilen[id] = 1; gezilenSay++; }
    notGoster(id);
  }
  function gonder() {
    kapat();
    var dolu = false; for (var k in birikim) { dolu = true; break; }
    if (dolu) { olay({ n: JSON.stringify(birikim), o: oturum, s: toplamSn, b: gezilenSay, x: aktif || '', r: nereden }); birikim = {}; }
  }
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { gonder(); gorunur = false; } else { gorunur = true; basla = Date.now(); } });
  window.addEventListener('pagehide', function () { gonder(); gorunur = false; });
  // Nokta için "hfov" verilmişse (ör. kamera yüksek çekilmiş oda) açılışta o kadar yakınlaştırılır.
  function yakinlik(id) { var h = byId[id] && byId[id].hfov; if (typeof h === 'number') T.viewer.setHfov(h, false); }
  T.viewer.on('scenechange', function (id) { panelKapat(); setTimeout(function () { sahne(id); yakinlik(id); }, 0); });
  setTimeout(function () { sahne(T.viewer.getScene()); yakinlik(T.viewer.getScene()); yerlesim(); }, 0);

  // ---- okul bilgisi (iletişim + açıklamalar) ----
  if (slug && window.fetch) {
    fetch('/sanal-tur-bilgi/' + slug, { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d || !d.ok) return;
      bilgi = d; ilBtn.hidden = false; yerlesim();
      if (!pan && !acilis) notGoster(T.viewer.getScene());
    }).catch(function () {});
  }

  // ---- sıralı gezme (basit tur: ok yok, bölümler sırayla) ----
  if (EK.sirali && V.points.length > 1) {
    var ipucu = kok.querySelector('.tv-hint');
    if (ipucu) ipucu.innerHTML = 'Etrafa bakmak için <b>sürükleyin</b> · Bölümler arasında alttaki <b>Sonraki bölüm</b> düğmesiyle geçin';
    var sira = document.createElement('div'); sira.className = 'te-sira';
    sira.innerHTML = '<button type="button" class="te-b" data-yon="-1" aria-label="Önceki bölüm">◀</button><span class="te-no"></span><button type="button" class="te-b te-ana" data-yon="1">Sonraki bölüm ▶</button>';
    kok.appendChild(sira);
    var sirayaz = function () {
      var i = V.points.findIndex(function (p) { return p.id === T.viewer.getScene(); });
      sira.querySelector('.te-no').textContent = (i + 1) + ' / ' + V.points.length;
      sira.querySelector('[data-yon="-1"]').disabled = i <= 0;
      var ileri = sira.querySelector('[data-yon="1"]');
      ileri.textContent = i >= V.points.length - 1 ? '↺ Başa dön' : 'Sonraki bölüm ▶';
    };
    sira.querySelectorAll('[data-yon]').forEach(function (b) {
      b.addEventListener('click', function () {
        var i = V.points.findIndex(function (p) { return p.id === T.viewer.getScene(); });
        var j = i + parseInt(b.getAttribute('data-yon'), 10);
        if (j >= V.points.length) j = 0;
        if (j >= 0) T.goTo(V.points[j].id);
      });
    });
    T.viewer.on('scenechange', function () { setTimeout(sirayaz, 0); });
    setTimeout(sirayaz, 0);
  }

  // ---- açılış ekranı ----
  var acilis = document.createElement('div'); acilis.className = 'te-acilis';
  acilis.innerHTML = '<div class="te-kutu"><span class="te-r">● 360° SANAL TUR</span><h2>' + esc(EK.okul || V.title || '') + '</h2>' +
    '<div style="color:#475569">' + KR.u + ' oda oda gezin. ' + (EK.sirali ? 'Alttaki <b>Sonraki bölüm</b> düğmesiyle bölümden bölüme geçin' : 'Yerdeki oklara dokunarak ilerleyin') + ', sürükleyerek etrafa bakın.</div>' +
    '<div class="te-oz"><span>🧭 ' + bolumler.length + ' bölüm</span><span>📍 ' + V.points.length + ' nokta</span><span>⏱️ yaklaşık ' + dk + ' dakika</span></div>' +
    '<div style="font-size:13px;font-weight:800;color:#64748b;margin-top:4px">Doğrudan bir bölüme gidin:</div><div class="te-chips" style="margin-top:6px">' +
    bolumler.map(function (b) { return '<button type="button" class="te-c" data-git="' + esc(b.noktalar[0]) + '">' + esc(b.ad) + '</button>'; }).join('') +
    '</div><button type="button" class="te-bas">▶ Turu Başlat</button></div>';
  kok.appendChild(acilis);
  function acilisKapat() { if (acilis) { acilis.remove(); acilis = null; notGoster(T.viewer.getScene()); } }
  acilis.querySelector('.te-bas').addEventListener('click', acilisKapat);
  gitBagla(acilis, acilisKapat);
})();
