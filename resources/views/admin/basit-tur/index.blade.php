@extends('admin.layout')
@section('title', 'Basit 360° Tur · '.$facility->name)

@section('content')
{{-- 27 Aralık 2026 (kullanıcının talebi, Elitokullar'dan taşındı): kurum ziyaretinde Insta360'tan alınan 360° görseller bölüm bölüm yüklenir.
     Yalnız admin yükler. Görsel tarayıcıda küçültülür (sunucu sınırı 2 MB, yükseltilmez). Kart düzeni, yatay kaydırma yok, inline stil. --}}
@php
  $btn = 'display:inline-block;border:1.5px solid #d6dde0;background:#fff;border-radius:10px;padding:6px 11px;font-weight:700;font-size:13px;text-decoration:none;color:#111827;white-space:nowrap;cursor:pointer;';
  $kart = 'border-radius:14px;padding:14px 16px;border:1.5px solid #e5e7eb;background:#fff;color:#111827;';
  $girdi = 'border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;max-width:100%;';
  $gruplu = $bolumler->groupBy('sablon');
  $turAdres = '/sanal-tur/'.$facility->slug.'/';
@endphp
<div style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:12px;">
  <div style="min-width:0;">
    <h1 class="text-2xl font-bold" style="overflow-wrap:anywhere;">🌐 Basit 360° Tur</h1>
    <div style="font-size:15px;font-weight:800;color:#0f172a;margin-top:2px;overflow-wrap:anywhere;">{{ $facility->name }}</div>
    <div style="font-size:13px;color:#6b7280;">{{ $facility->city?->name }}{{ $facility->district ? ' / '.$facility->district : '' }} · {{ $facility->category?->name }}</div>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:8px;">
    @if($turVar)<a href="{{ $turAdres }}" target="_blank" rel="noopener" style="{{ $btn }}background:#0d6e6a;border-color:#0d6e6a;color:#fff;">▶ Turu Aç</a>@endif
    <a href="{{ brand_route('facilities.show', ['slug' => $facility->slug]) }}" target="_blank" rel="noopener" style="{{ $btn }}">Kurum Sayfası</a>
    <a href="{{ route('admin.facilities.edit', $facility) }}" style="{{ $btn }}">Kurumu Düzenle</a>
  </div>
</div>
@if(session('success'))<div style="background:#ecfdf5;color:#065f46;border-radius:12px;padding:10px 14px;font-weight:700;margin-bottom:12px;">{{ session('success') }}</div>@endif
@if(session('error'))<div style="background:#fef2f2;color:#b91c1c;border-radius:12px;padding:10px 14px;font-weight:700;margin-bottom:12px;">{{ session('error') }}</div>@endif
<div id="bt-durum" role="status" style="display:none;border-radius:12px;padding:10px 14px;font-weight:700;margin-bottom:12px;"></div>

<div style="{{ $kart }}background:#eff6ff;border-color:#93c5fd;margin-bottom:14px;">
  <div style="font-weight:900;color:#1e3a8a;">🚶 Gezmeli tur (Stüdyo'da hazırlanan, oklarla yürünen tur)</div>
  @if($profesyonel)
    <div style="font-size:14px;color:#334155;margin-top:4px;">Bu kurumun gezmeli turu <b>yayında</b>. Gezmeli tur varken basit tur gösterilmez; yüklediğiniz basit bölümler saklanır.</div>
  @else
    <div style="font-size:14px;color:#334155;margin-top:4px;">Stüdyo'da tur hazırladıysanız <b>Turlarim</b> klasöründeki <b>...-siteye-yukle.zip</b> dosyasını seçin. Kurulunca basit turun yerine gezmeli tur görünür.</div>
  @endif
  <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;">
    <label style="{{ $btn }}background:#1e3a8a;border-color:#1e3a8a;color:#fff;">📦 {{ $profesyonel ? 'Yeni zip yükle (eskisinin yerine)' : 'Gezmeli tur zip yükle' }}
      <input type="file" data-sinir-yok accept=".zip,application/zip" id="bt-zip" style="display:none;">
    </label>
    @if($profesyonel && is_dir(public_path('sanal-tur/'.$facility->slug)))
      <form method="POST" action="{{ route('admin.basit-tur.gezmeli-kaldir', $facility) }}" onsubmit="return confirm('Gezmeli tur yayından alınsın mı? Silinmez, yedeği saklanır. Basit bölüm varsa basit tur görünür.')">
        @csrf
        <button type="submit" style="{{ $btn }}border-color:#fecaca;color:#b91c1c;">Gezmeli turu yayından al</button>
      </form>
    @endif
  </div>
</div>

@if($profesyonel)
@else
  <div style="{{ $kart }}background:#fffbeb;border-color:#fcd34d;margin-bottom:14px;font-size:14px;color:#334155;">
    <b style="color:#78350f;">Nasıl yüklenir:</b> Insta360 uygulamasında fotoğrafı açın → <b>Dışa aktar</b> → JPG olarak telefona kaydedin → aşağıda ilgili bölümün <b>360° görsel yükle</b> düğmesine basıp seçin. Görsel kalitesi %92 korunur; gerekirse yalnız ölçüsü 4096×2048'e indirilir.
    <div style="margin-top:6px;"><b style="color:#b91c1c;">⚠️ Yüz kontrolü:</b> 360° görsel her yönü çeker. Kurumda kalanların, çocukların, personelin ya da ziyaretçilerin yüzü görünen fotoğrafı yüklemeyin.</div>
    <div style="margin-top:6px;">{{ $bolumler->count() }} bölüm yüklü. @if($bolumler->count())Tur yayında; kurum sayfasında "Sanal Turu Başlat" görünüyor.@else En az 1 bölüm yüklenince tur yayına girer.@endif</div>
  </div>

  @foreach($gruplar as $grupAnahtar => $grupAd)
    @php
      $grupSablon = array_filter($sablonlar, fn ($s) => $s[1] === $grupAnahtar);
      $ozeller = ($gruplu['ozel'] ?? collect())->where('grup', $grupAnahtar);
    @endphp
    @if($grupSablon || $ozeller->isNotEmpty())
      <h2 style="font-size:13px;font-weight:900;letter-spacing:.05em;text-transform:uppercase;color:#64748b;margin:18px 0 8px;">{{ $grupAd }}</h2>
      <div style="display:grid;gap:10px;">
        @foreach($grupSablon as $anahtar => [$ad, $g, $coklu])
          @php $yuklu = $gruplu[$anahtar] ?? collect(); @endphp
          <div style="{{ $kart }}{{ $yuklu->isNotEmpty() ? 'border-color:#86efac;' : '' }}">
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;">
              <div style="font-weight:900;">{{ $yuklu->isNotEmpty() ? '✅' : '⬜' }} {{ $ad }}{{ $coklu ? ' (birden fazla eklenebilir)' : '' }}</div>
              @if($coklu || $yuklu->isEmpty())
                <label style="{{ $btn }}background:#2563eb;border-color:#2563eb;color:#fff;">📷 360° görsel yükle
                  <input type="file" data-sinir-yok accept="image/jpeg,.jpg,.jpeg,.insp" data-sablon="{{ $anahtar }}" class="bt-dosya" style="display:none;">
                </label>
              @endif
            </div>
            @include('admin.basit-tur._bolumler', ['liste' => $yuklu])
          </div>
        @endforeach
        @if($ozeller->isNotEmpty())
          <div style="{{ $kart }}border-color:#86efac;">
            <div style="font-weight:900;">✅ Eklediğiniz diğer bölümler</div>
            @include('admin.basit-tur._bolumler', ['liste' => $ozeller->values()])
          </div>
        @endif
      </div>
    @endif
  @endforeach

  <div style="{{ $kart }}margin-top:16px;">
    <div style="font-weight:900;">➕ Listede olmayan bölüm ekle</div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;align-items:center;">
      <input type="text" id="bt-ozel-ad" maxlength="80" placeholder="Bölüm adı (ör. Kış Bahçesi)" style="{{ $girdi }}flex:1 1 200px;">
      <select id="bt-ozel-grup" style="{{ $girdi }}">
        @foreach($gruplar as $k => $g)<option value="{{ $k }}">{{ $g }}</option>@endforeach
      </select>
      <label style="{{ $btn }}background:#2563eb;border-color:#2563eb;color:#fff;">📷 360° görsel yükle
        <input type="file" data-sinir-yok accept="image/jpeg,.jpg,.jpeg,.insp" data-sablon="ozel" class="bt-dosya" style="display:none;">
      </label>
    </div>
  </div>
@endif

@if($turVar && count($noktalar))
  <div id="aciklamalar" style="{{ $kart }}margin-top:16px;">
    <div style="font-weight:900;">ℹ️ Oda açıklamaları (turda "kurum beyanı" olarak görünür)</div>
    <div style="font-size:13px;color:#6b7280;margin-top:2px;">Yalnız kurumun verdiği bilgiyi yazın. Boş bırakılan odada açıklama görünmez.</div>
    <form method="POST" action="{{ route('admin.basit-tur.notlar', $facility) }}" style="margin-top:10px;">
      @csrf
      <div style="display:grid;gap:8px;">
        @foreach($noktalar as $n)
          <label style="display:block;"><span style="display:block;font-size:13px;font-weight:800;">{{ $n['ad'] }}</span>
            <input type="text" name="not[{{ $n['id'] }}]" value="{{ $notlar[$n['id']] ?? '' }}" maxlength="300" placeholder="Açıklama (isteğe bağlı)" style="{{ $girdi }}width:100%;margin-top:3px;"></label>
        @endforeach
      </div>
      <button type="submit" style="{{ $btn }}margin-top:10px;background:#0369a1;border-color:#0369a1;color:#fff;padding:9px 16px;">Açıklamaları Kaydet</button>
    </form>
  </div>
@endif

<form id="bt-form" style="display:none;">@csrf</form>
<script>
(function () {
  var url = @json(route('admin.basit-tur.yukle', $facility));
  var token = document.querySelector('#bt-form input[name=_token]').value;
  var durum = document.getElementById('bt-durum');
  function yaz(m, iyi) { durum.style.display = 'block'; durum.style.background = iyi ? '#ecfdf5' : (iyi === false ? '#fef2f2' : '#eff6ff'); durum.style.color = iyi ? '#065f46' : (iyi === false ? '#b91c1c' : '#1e3a8a'); durum.textContent = m; durum.scrollIntoView({ block: 'nearest' }); }
  // JPEG başlığından genişlik/yükseklik (görseli belleğe açmadan).
  function olcu(dosya) {
    return dosya.slice(0, 262144).arrayBuffer().then(function (b) {
      var v = new DataView(b), i = 2;
      if (v.getUint16(0) !== 0xFFD8) return null;
      while (i + 9 < v.byteLength) {
        if (v.getUint8(i) !== 0xFF) { i++; continue; }
        var m = v.getUint8(i + 1), u = v.getUint16(i + 2);
        if (m >= 0xC0 && m <= 0xCF && m !== 0xC4 && m !== 0xC8 && m !== 0xCC) return { h: v.getUint16(i + 5), w: v.getUint16(i + 7) };
        i += 2 + u;
      }
      return null;
    });
  }
  function ciz(dosya, W) {
    var H = W / 2;
    var bitti = function (kaynak) {
      var c = document.createElement('canvas'); c.width = W; c.height = H;
      c.getContext('2d').drawImage(kaynak, 0, 0, W, H);
      return c;
    };
    if (window.createImageBitmap) {
      return createImageBitmap(dosya, { resizeWidth: W, resizeHeight: H, resizeQuality: 'high' }).then(bitti).catch(function () { return resimle(); });
    }
    return resimle();
    function resimle() {
      return new Promise(function (ok, red) {
        var img = new Image(), u = URL.createObjectURL(dosya);
        img.onload = function () { try { ok(bitti(img)); } catch (e) { red(e); } URL.revokeObjectURL(u); };
        img.onerror = function () { red(new Error('acilmadi')); };
        img.src = u;
      });
    }
  }
  function blob(c, q) { return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', q); }); }
  // Kullanıcı kararı: kalite %92 korunur. Yalnız 4096 pikselden geniş görsel 4096×2048'e indirilir
  // (çoğu telefonun 360° gösterebildiği en büyük ölçü); daha küçük görsel hiç yeniden sıkıştırılmaz.
  async function hazirla(dosya) {
    if (/\.insp$/i.test(dosya.name)) throw new Error('Bu dosya Insta360\'ın kendi biçimi (.insp). Insta360 uygulamasında fotoğrafı JPG olarak dışa aktarın.');
    var o = await olcu(dosya);
    if (!o) throw new Error('Yalnız JPG görsel yüklenebilir.');
    if (Math.abs(o.w / o.h - 2) > 0.04 || o.w < 2000) throw new Error('360° görsel değil gibi görünüyor (' + o.w + '×' + o.h + '). Insta360 uygulamasından 360° fotoğrafı JPG olarak dışa aktarın.');
    if (o.w <= 4096) return dosya;
    var b = await blob(await ciz(dosya, 4096), 0.92);
    if (!b) throw new Error('Görsel küçültülemedi. Insta360 uygulamasından 4K (4096 piksel) olarak dışa aktarıp tekrar deneyin.');
    return b;
  }
  // Sunucu sınırı 2 MB (yükseltilmez): dosya 1,5 MB'lık parçalarla sırayla gönderilir.
  async function gonder(adres, veri, alanlar, ilerleme) {
    var P = 1536 * 1024, n = Math.max(1, Math.ceil(veri.size / P));
    var kimlik = Array.from(crypto.getRandomValues(new Uint8Array(10)), function (x) { return x.toString(36).padStart(2, '0'); }).join('').slice(0, 20);
    for (var i = 0; i < n; i++) {
      var f = new FormData(); f.append('_token', token); f.append('kimlik', kimlik); f.append('sira', i); f.append('son', i === n - 1 ? 1 : 0);
      for (var k in alanlar) f.append(k, alanlar[k]);
      f.append('parca', veri.slice(i * P, (i + 1) * P), 'parca.bin');
      var d = null;
      for (var deneme = 0; deneme < 3 && !d; deneme++) {
        try {
          var r = await fetch(adres, { method: 'POST', body: f, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
          d = await r.json().catch(function () { return { ok: false, mesaj: 'Sunucu yanıt vermedi (' + r.status + ').' }; });
        } catch (e) { if (deneme === 2) throw new Error('Bağlantı koptu, tekrar deneyin.'); }
      }
      if (!d.ok) throw new Error(d.mesaj || 'Yüklenemedi.');
      if (ilerleme) ilerleme(Math.round((i + 1) * 100 / n));
      if (i === n - 1) return d;
    }
  }
  document.querySelectorAll('.bt-dosya').forEach(function (inp) {
    inp.addEventListener('change', async function () {
      var dosya = inp.files[0]; if (!dosya) return;
      var alanlar = { sablon: inp.dataset.sablon, dosya_adi: dosya.name };
      if (inp.dataset.sablon === 'ozel') {
        var ad = document.getElementById('bt-ozel-ad').value.trim();
        if (!ad) { yaz('Önce bölüm adını yazın.', false); inp.value = ''; return; }
        alanlar.ad = ad; alanlar.grup = document.getElementById('bt-ozel-grup').value;
      }
      try {
        yaz('Görsel hazırlanıyor…');
        var hazir = await hazirla(dosya);
        var mb = (hazir.size / 1048576).toFixed(1);
        var d = await gonder(url, hazir, alanlar, function (y) { yaz('Yükleniyor… %' + y + ' (' + mb + ' MB)'); });
        yaz('✓ ' + d.mesaj, true);
        setTimeout(function () { location.reload(); }, 700);
      } catch (e) { yaz(e.message || 'Yüklenemedi.', false); inp.value = ''; }
    });
  });
  var zip = document.getElementById('bt-zip');
  if (zip) zip.addEventListener('change', async function () {
    var dosya = zip.files[0]; if (!dosya) return;
    if (!/\.zip$/i.test(dosya.name)) { yaz('Stüdyo\'nun "...-siteye-yukle.zip" dosyasını seçin.', false); zip.value = ''; return; }
    try {
      var mb = (dosya.size / 1048576).toFixed(1);
      var d = await gonder(@json(route('admin.basit-tur.gezmeli', $facility)), dosya, {}, function (y) { yaz(y < 100 ? 'Gezmeli tur yükleniyor… %' + y + ' (' + mb + ' MB)' : 'Tur kuruluyor…'); });
      yaz('✓ ' + d.mesaj, true);
      setTimeout(function () { location.reload(); }, 900);
    } catch (e) { yaz(e.message || 'Yüklenemedi.', false); zip.value = ''; }
  });
})();
</script>
@endsection
