// Sanal tur görüntüleyicisi (programdaki önizleme ve dışa aktarılan tur aynı kodu kullanır).
// Pannellum üzerine: yerde yürüme okları, yürüyüş geçişi, köşede kat planı + bakış yönü, oda şeridi.
(function (G) {
  'use strict';

  const STR = {
    loadButtonLabel: 'Yüklemek için tıklayın', loadingLabel: 'Yükleniyor...', bylineLabel: '%s',
    noPanoramaError: 'Fotoğraf bulunamadı.', fileAccessError: '%s dosyası açılamadı.',
    malformedURLError: 'Fotoğraf adresi hatalı.', iOS8WebGLError: 'Bu cihazda görüntülenemiyor.',
    genericWebGLError: 'Tarayıcınız 360° görüntülemeyi desteklemiyor.',
    textureSizeError: 'Bu fotoğraf cihazınız için çok büyük (%spx). Cihazınızın sınırı %spx.',
    unknownError: 'Bilinmeyen bir hata oluştu.'
  };

  const ICONS = {
    full: '<svg viewBox="0 0 24 24"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>',
    map: '<svg viewBox="0 0 24 24"><path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2zM9 4v14M15 6v14"/></svg>',
    rotate: '<svg viewBox="0 0 24 24"><path d="M20 12a8 8 0 1 1-2.3-5.6M20 4v5h-5"/></svg>',
    grid: '<svg viewBox="0 0 24 24"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/></svg>',
    plus: '<svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>',
    minus: '<svg viewBox="0 0 24 24"><path d="M5 12h14"/></svg>'
  };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }

  function create(container, data, opts) {
    opts = opts || {};
    const byId = new Map(data.points.map(p => [p.id, p]));
    container.classList.add('tv-root');
    if (opts.fullPage) container.classList.add('tv-fullpage');
    container.innerHTML = `
      <div class="tv-pano"></div>
      <div class="tv-cross" hidden></div>
      <div class="tv-top">
        <div class="tv-title">${esc(data.title || '')}</div>
        <div class="tv-here"></div>
      </div>
      <div class="tv-btns">
        <button class="tv-b tv-zin" title="Yakınlaştır">${ICONS.plus}</button>
        <button class="tv-b tv-zout" title="Uzaklaştır">${ICONS.minus}</button>
        <button class="tv-b tv-rot" title="Otomatik dönme">${ICONS.rotate}</button>
        <button class="tv-b tv-mapb" title="Kat planı">${ICONS.map}</button>
        <button class="tv-b tv-stripb" title="Tüm odalar">${ICONS.grid}</button>
        <button class="tv-b tv-full" title="Tam ekran">${ICONS.full}</button>
      </div>
      <div class="tv-floors"></div>
      <div class="tv-map"><svg></svg></div>
      <div class="tv-strip"></div>
      <div class="tv-hint">Etrafa bakmak için <b>sürükleyin</b> · İlerlemek için yerdeki <b>oklara</b> dokunun</div>`;
    const $ = s => container.querySelector(s);
    const panoEl = $('.tv-pano'), mapSvg = $('.tv-map svg'), strip = $('.tv-strip'), here = $('.tv-here');
    if (opts.editor) { $('.tv-cross').hidden = false; container.classList.add('tv-editor'); }
    if (opts.hideStrip || data.points.length < 2) container.classList.add('tv-nostrip');
    if (!data.rooms.length && data.points.length < 2) container.classList.add('tv-nomap');

    // Açılışta bakış hafif aşağıda: tavan ekranı kaplamasın, oda ve yerdeki oklar görünsün.
    const BAKIS = typeof data.startPitch === 'number' ? data.startPitch : -20;
    const multi = !!(data.floors && data.floors.length > 1);
    const floorOf = p => (p && p.floor) || (multi ? data.floors[0].id : null);
    let curFloor = null;
    const onFloor = o => !multi || floorOf(o) === curFloor;
    let walking = false;
    const scenes = {};
    for (const p of data.points) scenes[p.id] = sceneConfig(p);

    function sceneConfig(p) {
      const sc = {
        type: 'equirectangular', panorama: p.img, northOffset: -(p.heading || 0),
        yaw: p.startYaw || 0, pitch: typeof p.startPitch === 'number' ? p.startPitch : BAKIS, hfov: 100,
        hotSpots: p.links.map(hs).concat((p.labels || []).map(e => ({ yaw: e.yaw, pitch: e.pitch, cssClass: 'tv-etiket', createTooltipFunc: d => { d.textContent = e.name; } })))
      };
      // Tam çözünürlük: fotoğraf küçük parçalara bölünmüşse yakınlaştırdıkça net parçalar iner.
      if (p.tiles) {
        delete sc.panorama; sc.type = 'multires'; sc.minHfov = 20;
        sc.multiRes = { basePath: p.tiles.path, path: '/%l/%s%y_%x', fallbackPath: '/fallback/%s', extension: 'jpg',
          tileResolution: p.tiles.tileResolution, maxLevel: p.tiles.maxLevel, cubeResolution: p.tiles.cubeResolution };
      }
      if (p.partial) {
        sc.haov = p.haov; sc.vaov = p.vaov; sc.vOffset = 0; sc.avoidShowingBackground = true;
        sc.hfov = Math.min(100, p.haov); sc.minHfov = 30;
      }
      // Aşağı bakış sınırı: kamera ayağı ekrana gelmesin (sahneye özel değer, yoksa turun genel değeri).
      const altSinir = typeof p.minPitch === 'number' ? p.minPitch : data.minPitch;
      if (typeof altSinir === 'number') sc.minPitch = altSinir;
      return sc;
    }
    function hs(l) {
      return {
        pitch: l.pitch, yaw: l.yaw, cssClass: 'tv-hs', id: 'hs_' + l.to,
        createTooltipFunc: (div, a) => {
          const ok = a.dir === 'up' ? 'M6 11l6-6 6 6M6 18l6-6 6 6' : a.dir === 'down' ? 'M6 6l6 6 6-6M6 13l6 6 6-6' : 'M6 14l6-6 6 6';
          div.innerHTML = `<div class="tv-ring${a.dir ? ' tv-kat' : ''}"><svg viewBox="0 0 24 24"><path d="${ok}"/></svg></div><span class="tv-hs-l">${esc(a.name)}</span>`;
        },
        createTooltipArgs: l,
        clickHandlerFunc: (ev, a) => { ev && ev.stopPropagation && ev.stopPropagation(); walk(a); },
        clickHandlerArgs: l
      };
    }

    const first = data.first && byId.has(data.first) ? data.first : (data.points[0] && data.points[0].id);
    curFloor = floorOf(byId.get(first));
    const viewer = G.pannellum.viewer(panoEl, {
      default: {
        firstScene: first, sceneFadeDuration: 650, autoLoad: true,
        showControls: false, compass: false, keyboardZoom: true, mouseZoom: true,
        autoRotate: data.autorotate && !opts.editor ? -2.5 : false,
        autoRotateInactivityDelay: data.autorotate && !opts.editor ? 7000 : undefined,
        friction: 0.12, strings: STR, crossOrigin: 'anonymous'
      },
      scenes
    });
    let rotating = data.autorotate && !opts.editor;
    if (!rotating) $('.tv-rot').classList.remove('on'); else $('.tv-rot').classList.add('on');

    function walk(l) {
      if (walking || !byId.has(l.to)) return;
      walking = true;
      const p = Math.max(-25, Math.min(5, l.pitch * 0.35));
      viewer.lookAt(p, l.yaw, 55, 420, () => {
        viewer.loadScene(l.to, typeof l.targetPitch === 'number' ? l.targetPitch : BAKIS, typeof l.targetYaw === 'number' ? l.targetYaw : 'sameAzimuth', 100);
      });
      setTimeout(() => { walking = false; }, 1600);
    }
    // ---- ekran dışında kalan oklar: kenarda adı yazar, dokununca kamera o oka döner ----
    const yon = document.createElement('div'); yon.className = 'tv-yon'; container.appendChild(yon);
    let yonSon = '';
    setInterval(() => {
      const p = byId.get(viewer.getScene && viewer.getScene()); if (!p || opts.editor) return;
      const y = viewer.getYaw(), sol = [], sag = [], R0 = Math.PI / 180, e0 = viewer.getPitch() * R0;
      const gw = container.clientWidth / 2, gh = container.clientHeight / 2, odak = gw / Math.tan(viewer.getHfov() / 2 * R0);
      // okun ekrandaki gerçek yeri: görünüyorsa kenar yazısı çıkmaz
      const gorunur = (f, pt) => {
        const a = f * R0, b = pt * R0, x = Math.cos(b) * Math.sin(a), u = Math.sin(b), z = Math.cos(b) * Math.cos(a);
        const d = z * Math.cos(e0) + u * Math.sin(e0); if (d < .05) return false;
        return Math.abs(odak * x / d) < gw - 20 && Math.abs(odak * (u * Math.cos(e0) - z * Math.sin(e0)) / d) < gh - 15;
      };
      for (const l of p.links) { const f = ((l.yaw - y + 540) % 360 + 360) % 360 - 180; if (!gorunur(f, l.pitch)) (f < 0 ? sol : sag).push([Math.abs(f), l]); }
      const sirala = d => d.sort((a, b) => a[0] - b[0]).map(x => x[1]);
      const S = sirala(sol), R = sirala(sag), k = walking ? '-' : p.id + '|' + S.map(l => l.to) + '|' + R.map(l => l.to);
      if (k === yonSon) return; yonSon = k;
      const b = (l, o) => `<button data-to="${esc(l.to)}">${o < 0 ? '<i>‹</i>' : ''}${esc(l.name)}${o > 0 ? '<i>›</i>' : ''}</button>`;
      yon.innerHTML = walking ? '' : `<div class="tv-yl">${S.map(l => b(l, -1)).join('')}</div><div class="tv-yr">${R.map(l => b(l, 1)).join('')}</div>`;
      yon.querySelectorAll('button').forEach(e => e.addEventListener('click', () => {
        const l = p.links.find(x => x.to === e.dataset.to); viewer.lookAt(Math.min(BAKIS, l.pitch + 18), l.yaw, 100, 700);
      }));
    }, 150);

    function goTo(id) {
      const p = byId.get(id); if (!p) return;
      if (viewer.getScene() === id) return;
      viewer.loadScene(id, typeof p.startPitch === 'number' ? p.startPitch : BAKIS, p.startYaw || 0, 100);
    }

    // ---- kat planı (mini harita) ----
    let bounds = null;
    function computeBounds() {
      let x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
      for (const r of data.rooms) { if (!onFloor(r)) continue; x0 = Math.min(x0, r.x); y0 = Math.min(y0, r.y); x1 = Math.max(x1, r.x + r.w); y1 = Math.max(y1, r.y + r.h); }
      for (const p of data.points) { if (!onFloor(p)) continue; x0 = Math.min(x0, p.x - 1); y0 = Math.min(y0, p.y - 1); x1 = Math.max(x1, p.x + 1); y1 = Math.max(y1, p.y + 1); }
      if (x0 > x1) { x0 = 0; y0 = 0; x1 = 10; y1 = 10; }
      const pad = 0.6;
      bounds = { x: x0 - pad, y: y0 - pad, w: x1 - x0 + 2 * pad, h: y1 - y0 + 2 * pad };
    }
    function drawMap() {
      computeBounds();
      const b = bounds, s = Math.max(b.w, b.h) / 180; // yaklaşık 1 piksel (metre cinsinden)
      mapSvg.setAttribute('viewBox', `${b.x} ${b.y} ${b.w} ${b.h}`);
      const drawn = new Set();
      let links = '';
      for (const p of data.points) for (const l of p.links) {
        const k = p.id < l.to ? p.id + l.to : l.to + p.id; if (drawn.has(k)) continue; drawn.add(k);
        const q = byId.get(l.to); if (!q || !onFloor(p) || !onFloor(q)) continue;
        links += `<line x1="${p.x}" y1="${p.y}" x2="${q.x}" y2="${q.y}" class="tv-ml" stroke-width="${s * 1.5}" stroke-dasharray="${s * 4} ${s * 3}"/>`;
      }
      mapSvg.innerHTML =
        data.rooms.filter(onFloor).map(r => `<rect x="${r.x}" y="${r.y}" width="${r.w}" height="${r.h}" fill="${r.color || '#eee'}" class="tv-mr" stroke-width="${s * 1.2}"/>` +
          `<text x="${r.x + r.w / 2}" y="${r.y + Math.min(s * 11, r.w / Math.max(4, r.name.length) * 1.5) * 0.95}" font-size="${Math.min(s * 11, r.w / Math.max(4, r.name.length) * 1.5)}" class="tv-mt">${esc(r.name)}</text>`).join('') +
        links +
        `<path class="tv-cone" d=""/>` +
        data.points.filter(onFloor).map(p => `<circle data-id="${p.id}" cx="${p.x}" cy="${p.y}" r="${s * 5}" class="tv-mp" stroke-width="${s * 1.6}"><title>${esc(p.name)}</title></circle>`).join('');
      mapSvg.querySelectorAll('.tv-mp').forEach(c => c.addEventListener('click', (e) => { e.stopPropagation(); goTo(c.dataset.id); }));
    }
    let lastCone = '';
    function updateCone() {
      const id = viewer.getScene && viewer.getScene();
      const p = byId.get(id);
      if (!p || !bounds) return;
      const yaw = viewer.getYaw(), hf = viewer.getHfov();
      const brg = yaw - (p.heading || 0);
      const R = Math.max(bounds.w, bounds.h) * 0.16;
      const a0 = (brg - hf / 2) * Math.PI / 180, a1 = (brg + hf / 2) * Math.PI / 180;
      const pt = a => `${(p.x + Math.sin(a) * R).toFixed(3)} ${(p.y - Math.cos(a) * R).toFixed(3)}`;
      const d = `M${p.x} ${p.y} L${pt(a0)} A${R} ${R} 0 0 1 ${pt(a1)} Z`;
      if (d !== lastCone) { mapSvg.querySelector('.tv-cone').setAttribute('d', d); lastCone = d; }
    }
    // Kat düğmeleri her zaman üst başlığın altında dursun: dar ekranda başlık iki satıra inince üst üste binmesin.
    function katKonumu() {
      const top = container.querySelector('.tv-top'), box = container.querySelector('.tv-floors');
      if (top && box) box.style.top = (top.offsetTop + top.offsetHeight + 8) + 'px';
    }
    window.addEventListener('resize', katKonumu);
    function drawFloors() {
      const box = container.querySelector('.tv-floors');
      if (!multi) { box.style.display = 'none'; return; }
      box.innerHTML = data.floors.map(f => `<button class="tv-fl${f.id === curFloor ? ' on' : ''}" data-f="${esc(f.id)}">${esc(f.name)}</button>`).join('');
      box.querySelectorAll('.tv-fl').forEach(b => b.addEventListener('click', () => goFloor(b.dataset.f)));
    }
    // Başka kata geç: o katta, şu anki kata merdivenle bağlı nokta varsa oraya, yoksa katın ilk noktasına.
    function goFloor(fid) {
      if (fid === curFloor) return;
      const list = data.points.filter(p => floorOf(p) === fid); if (!list.length) return;
      const stair = list.find(p => p.links.some(l => floorOf(byId.get(l.to)) === curFloor));
      goTo((stair || list[0]).id);
    }
    function markActive() {
      const id = viewer.getScene();
      const p = byId.get(id);
      if (multi && p && floorOf(p) !== curFloor) { curFloor = floorOf(p); drawMap(); drawStrip(); drawFloors(); }
      here.textContent = p ? p.name : '';
      here.style.display = p && p.name ? '' : 'none';
      katKonumu();
      mapSvg.querySelectorAll('.tv-mp').forEach(c => c.classList.toggle('on', c.dataset.id === id));
      strip.querySelectorAll('.tv-th').forEach(t => t.classList.toggle('on', t.dataset.id === id));
      const on = strip.querySelector('.tv-th.on');
      if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
      if (opts.onScene) opts.onScene(id);
    }
    function drawStrip() {
      strip.innerHTML = data.points.filter(onFloor).map(p => `<button class="tv-th" data-id="${p.id}"><img loading="lazy" src="${esc(p.thumb)}" alt=""><span>${esc(p.name)}</span></button>`).join('');
      strip.querySelectorAll('.tv-th').forEach(b => b.addEventListener('click', () => goTo(b.dataset.id)));
    }
    drawMap(); drawStrip(); drawFloors();

    let raf = 0, alive = true;
    const loop = () => { if (!alive) return; try { updateCone(); } catch (e) { } raf = requestAnimationFrame(loop); };
    raf = requestAnimationFrame(loop);
    viewer.on('scenechange', () => setTimeout(markActive, 0));
    viewer.on('load', () => { markActive(); if (opts.onLoad) opts.onLoad(viewer.getScene()); oncedenIndir(viewer.getScene()); });
    // Önceden indirme: bir noktaya varınca, oradan gidilebilecek noktaların düşük ve orta netlikteki
    // parçaları (1-3. seviye, nokta başına ~1-2 MB) arka planda tarayıcı önbelleğine alınır.
    // Oka basınca yeni oda hemen açılır, tam netlik birkaç saniyede gelir. Nokta değişince eski sıra bırakılır.
    const indirildi = new Set();
    let indirmeSirasi = 0;
    function oncedenIndir(id) {
      const p = byId.get(id); if (!p) return;
      const sira = ++indirmeSirasi;
      const liste = [];
      for (const l of p.links) {
        const h = byId.get(l.to); if (!h || !h.tiles || indirildi.has(h.id)) continue;
        indirildi.add(h.id);
        const t = h.tiles, ust = Math.min(3, t.maxLevel);
        for (let lv = 1; lv <= ust; lv++) {
          const n = Math.ceil(t.cubeResolution / Math.pow(2, t.maxLevel - lv) / t.tileResolution);
          for (const f of 'fbudlr') for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) liste.push(t.path + '/' + lv + '/' + f + y + '_' + x + '.jpg');
        }
      }
      if (!liste.length) return;
      let i = 0;
      const sonraki = () => {
        if (sira !== indirmeSirasi || i >= liste.length) return;
        const img = new Image(); img.crossOrigin = 'anonymous'; img.onload = img.onerror = sonraki; img.src = liste[i++];
      };
      // Önce bulunulan odanın kendi parçaları insin; 1,2 sn sonra 4 kanalla arka planda başla.
      setTimeout(() => { for (let k = 0; k < 4; k++) sonraki(); }, 1200);
    }
    setTimeout(markActive, 0);
    viewer.on('error', (m) => { if (opts.onError) opts.onError(m); });

    // ---- düğmeler ----
    $('.tv-zin').onclick = () => viewer.setHfov(viewer.getHfov() - 15);
    $('.tv-zout').onclick = () => viewer.setHfov(viewer.getHfov() + 15);
    $('.tv-rot').onclick = (e) => {
      rotating = !rotating;
      if (rotating) viewer.startAutoRotate(-2.5); else viewer.stopAutoRotate();
      e.currentTarget.classList.toggle('on', rotating);
    };
    $('.tv-mapb').onclick = () => container.classList.toggle('tv-map-big');
    $('.tv-map').onclick = () => container.classList.toggle('tv-map-big');
    $('.tv-stripb').onclick = () => container.classList.toggle('tv-nostrip');
    $('.tv-full').onclick = () => {
      const d = document;
      if (d.fullscreenElement || d.webkitFullscreenElement) (d.exitFullscreen || d.webkitExitFullscreen).call(d);
      else (container.requestFullscreen || container.webkitRequestFullscreen || (() => { })).call(container);
    };
    const hint = $('.tv-hint');
    const hideHint = () => hint.classList.add('gone');
    setTimeout(hideHint, 6000);
    panoEl.addEventListener('pointerdown', hideHint, { once: true });
    if (opts.editor) hint.remove();

    return {
      viewer, goTo,
      // Düzenleyici için: bir sahnenin oklarını ve yönünü canlı güncelle
      updatePoint(p) {
        const old = byId.get(p.id); if (!old) return;
        Object.assign(old, p);
        const cfg = viewer.getConfig();
        if (viewer.getScene() === p.id) {
          (cfg.hotSpots || []).slice().forEach(h => viewer.removeHotSpot(h.id));
          p.links.forEach(l => viewer.addHotSpot(hs(l)));
          viewer.setNorthOffset(-(p.heading || 0));
        }
        drawMap(); markActive();
      },
      destroy() { alive = false; cancelAnimationFrame(raf); try { viewer.destroy(); } catch (e) { } container.innerHTML = ''; container.className = container.className.replace(/\btv-\S+/g, '').trim(); }
    };
  }

  G.TourViewer = { create };
})(window);
