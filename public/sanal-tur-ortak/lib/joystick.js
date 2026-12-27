/* 16 Aralık 2026 (kullanıcının isteği; önizlemede beğenildi, tüm turlarda): joystick ile gezinti.
   Joystick'i yukarı itmek baktığınız yöndeki en yakın noktaya yürür (yakınlaşarak geçiş), aşağı itmek geri gider,
   sağa/sola itmek etrafınızda döndürür. Basılı tutunca yürümeye devam eder. Klavyede ok tuşları / WASD de çalışır. */
(function () {
  const T = window.TUR, data = window.TUR_VERISI;
  if (!T || !data) return;
  const v = T.viewer;
  const byId = new Map(data.points.map(p => [p.id, p]));
  const fark = (a, b) => { let d = ((a - b) % 360 + 540) % 360 - 180; return Math.abs(d); };
  let yuruyor = false, jx = 0, jy = 0, tus = { x: 0, y: 0 };

  const css = document.createElement('style');
  css.textContent = `
  .js-joy{position:absolute;right:22px;bottom:112px;width:124px;height:124px;border-radius:50%;z-index:6;touch-action:none;
    background:radial-gradient(circle,rgba(15,23,42,.35),rgba(15,23,42,.6));border:2px solid rgba(255,255,255,.75);box-shadow:0 6px 20px rgba(0,0,0,.35)}
  .js-joy:before,.js-joy:after{content:"";position:absolute;left:50%;top:50%;background:rgba(255,255,255,.25)}
  .js-joy:before{width:2px;height:80%;transform:translate(-50%,-50%)}.js-joy:after{height:2px;width:80%;transform:translate(-50%,-50%)}
  .js-ok{position:absolute;color:rgba(255,255,255,.9);font:900 13px system-ui;pointer-events:none}
  .js-top{position:absolute;left:50%;top:50%;width:52px;height:52px;margin:-26px 0 0 -26px;border-radius:50%;z-index:2;
    background:radial-gradient(circle at 35% 30%,#fff,#cbd5e1);box-shadow:0 4px 12px rgba(0,0,0,.45);transition:transform .15s}
  .js-joy.surukle .js-top{transition:none}
  .js-not{position:absolute;left:50%;bottom:122px;transform:translateX(-50%);z-index:6;padding:8px 14px;border-radius:999px;background:rgba(15,23,42,.8);
    color:#fff;font:600 13px system-ui;opacity:0;transition:opacity .3s;pointer-events:none;white-space:nowrap}
  .js-not.acik{opacity:1}
  .js-ipucu{position:absolute;right:158px;bottom:160px;z-index:6;padding:6px 10px;border-radius:10px;background:rgba(15,23,42,.75);color:#fff;font:600 12px system-ui;transition:opacity .5s}
  .tv-nostrip .js-joy{bottom:22px}.tv-nostrip .js-ipucu{bottom:154px}
  @media (max-width:640px){.js-joy{width:108px;height:108px;right:14px;bottom:100px}.js-top{width:46px;height:46px;margin:-23px 0 0 -23px}.js-ipucu{right:132px;bottom:146px}}`;
  document.head.appendChild(css);

  const kok = document.querySelector('#tur .tv-root') || document.getElementById('tur');
  const joy = document.createElement('div'); joy.className = 'js-joy';
  joy.innerHTML = '<span class="js-ok" style="top:6px;left:50%;transform:translateX(-50%)">▲</span><span class="js-ok" style="bottom:6px;left:50%;transform:translateX(-50%)">▼</span><span class="js-ok" style="left:8px;top:50%;transform:translateY(-50%)">◀</span><span class="js-ok" style="right:8px;top:50%;transform:translateY(-50%)">▶</span><div class="js-top"></div>';
  const top = joy.querySelector('.js-top');
  const not = document.createElement('div'); not.className = 'js-not';
  const ipucu = document.createElement('div'); ipucu.className = 'js-ipucu'; ipucu.textContent = 'Joystick: ileri yürü · dön';
  kok.appendChild(joy); kok.appendChild(not); kok.appendChild(ipucu);
  setTimeout(() => { ipucu.style.opacity = '0'; }, 6000);
  let notZaman = 0;
  function uyar(m) { not.textContent = m; not.classList.add('acik'); clearTimeout(notZaman); notZaman = setTimeout(() => not.classList.remove('acik'), 1600); }

  // Baktığın yöne (ya da tam arkana) en uygun bağlantı.
  function hedefBul(geri) {
    const p = byId.get(v.getScene()); if (!p) return null;
    const bak = (v.getYaw() + (geri ? 180 : 0));
    let en = null, enFark = 999;
    for (const l of p.links) { if (!byId.has(l.to)) continue; const d = fark(l.yaw, bak); if (d < enFark) { en = l; enFark = d; } }
    return enFark <= 55 ? en : null;
  }

  function yuru(geri) {
    if (yuruyor) return;
    const l = hedefBul(geri);
    if (!l) { uyar(geri ? 'Arkada gidilecek nokta yok' : 'Bu yönde gidilecek nokta yok · sağa/sola dönün'); return; }
    yuruyor = true;
    const varisYaw = typeof l.targetYaw === 'number' ? l.targetYaw : 'sameAzimuth';
    // Yürüme hissi: önce o yöne dönüp yakınlaş (ileri adım), yeni noktaya geç, sonra yakından normale açıl.
    const sure = geri ? 380 : 520;
    const sonra = () => {
      v.loadScene(l.to, typeof l.targetPitch === 'number' ? l.targetPitch : data.startPitch, varisYaw, geri ? 115 : 62);
      const bitir = () => { v.off('load', bitir); v.setHfov(100, 700); setTimeout(() => { yuruyor = false; }, 650); };
      v.on('load', bitir);
      setTimeout(() => { yuruyor = false; }, 4000);
    };
    if (geri) v.setHfov(112, sure, sonra);
    else v.lookAt(Math.max(-25, l.pitch * 0.35), l.yaw, 58, sure, sonra);
  }

  // Sürekli döngü: yatay itiş döndürür, dikey itiş yürür (basılı tutunca tekrar).
  let sonAdim = 0;
  function dongu(t) {
    const x = jx || tus.x, y = jy || tus.y;
    if (!yuruyor && Math.abs(x) > 0.15) { v.setYaw(v.getYaw() + x * 2.2, false); }
    if (!yuruyor && Math.abs(y) > 0.55 && t - sonAdim > 350) { sonAdim = t; yuru(y > 0); }
    requestAnimationFrame(dongu);
  }
  requestAnimationFrame(dongu);

  // Dokunma / fare ile joystick.
  let aktif = null;
  function konum(e) {
    const r = joy.getBoundingClientRect(), R = r.width / 2;
    let dx = e.clientX - (r.left + R), dy = e.clientY - (r.top + R);
    const m = Math.hypot(dx, dy), en = R * 0.62;
    if (m > en) { dx = dx / m * en; dy = dy / m * en; }
    top.style.transform = `translate(${dx}px,${dy}px)`;
    jx = dx / en; jy = dy / en;
  }
  joy.addEventListener('pointerdown', e => { e.preventDefault(); e.stopPropagation(); aktif = e.pointerId; joy.setPointerCapture(e.pointerId); joy.classList.add('surukle'); ipucu.style.opacity = '0'; konum(e); });
  joy.addEventListener('pointermove', e => { if (e.pointerId === aktif) konum(e); });
  const birak = e => { if (e.pointerId !== aktif) return; aktif = null; jx = jy = 0; joy.classList.remove('surukle'); top.style.transform = ''; };
  joy.addEventListener('pointerup', birak); joy.addEventListener('pointercancel', birak);

  // Klavye: ok tuşları / WASD.
  const harita = { ArrowUp: ['y', -1], KeyW: ['y', -1], ArrowDown: ['y', 1], KeyS: ['y', 1], ArrowLeft: ['x', -1], KeyA: ['x', -1], ArrowRight: ['x', 1], KeyD: ['x', 1] };
  addEventListener('keydown', e => { const h = harita[e.code]; if (!h) return; e.preventDefault(); e.stopPropagation(); tus[h[0]] = h[1]; }, true);
  addEventListener('keyup', e => { const h = harita[e.code]; if (!h) return; tus[h[0]] = 0; }, true);
})();
