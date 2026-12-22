{{-- 16 Aralık 2026 (kullanıcının talebi): turu olan kurum, turu kendi internet sitesine eklemek için kodu buradan kopyalar. --}}
@if(is_file(public_path('sanal-tur/'.$facility->slug.'/index.html')))
  @php
    $turAdres = 'https://bakimevleri.com/sanal-tur/'.$facility->slug.'/';
    $turKod = '<iframe src="'.$turAdres.'" width="100%" height="500" style="border:0;border-radius:12px;" allow="fullscreen; accelerometer; gyroscope" allowfullscreen loading="lazy" title="360° Sanal Tur"></iframe>';
  @endphp
  <div style="margin-bottom:18px;padding:20px 22px;border-radius:18px;background:#f0f9ff;border:2px solid #7dd3fc;">
    <div style="font-size:19px;font-weight:900;color:#0c4a6e;">🌐 360° sanal turunuzu kendi sitenize ekleyin</div>
    {{-- 22 Aralık 2026: turun kaç kez açıldığı (botlar hariç, aynı kişi günde bir kez). --}}
    @php $turSayi = \App\Http\Controllers\Public\SanalTurSayacController::ozet($facility->slug); @endphp
    <div style="font-size:15px;font-weight:800;color:#0369a1;margin-top:6px;">📈 Turunuz bu ay {{ number_format($turSayi['bu_ay'], 0, ',', '.') }} kez açıldı@if($turSayi['bu_ay_dis'] > 0) ({{ number_format($turSayi['bu_ay_dis'], 0, ',', '.') }} kez kendi sitenizden)@endif · toplam {{ number_format($turSayi['toplam'], 0, ',', '.') }}</div>
    <div style="font-size:14px;color:#334155;margin-top:4px;">Aşağıdaki kodu kopyalayıp internet sitenizi yapan kişiye verin. Kod sitenize yapıştırıldığında turunuz sayfanızın içinde açılır. Turda yapılan güncellemeler sitenize kendiliğinden yansır.</div>
    <textarea id="js-tur-kodu" readonly rows="3" style="width:100%;margin-top:12px;padding:10px 12px;border-radius:10px;border:1px solid #bae6fd;background:#fff;font-family:monospace;font-size:12px;color:#0f172a;resize:none;">{{ $turKod }}</textarea>
    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:10px;">
      <button type="button" id="js-tur-kopyala" style="padding:11px 18px;border-radius:12px;background:#0369a1;color:#fff;font-weight:900;font-size:15px;border:0;cursor:pointer;">Kodu Kopyala</button>
      <a href="{{ $turAdres }}" target="_blank" rel="noopener" style="padding:11px 18px;border-radius:12px;background:#fff;color:#0369a1;font-weight:800;font-size:15px;border:1px solid #7dd3fc;text-decoration:none;">Turu Aç</a>
    </div>
  </div>
  <script>
    document.getElementById('js-tur-kopyala').addEventListener('click', function () {
      var t = document.getElementById('js-tur-kodu'), b = this;
      var bitti = function () { b.textContent = '✓ Kopyalandı'; setTimeout(function () { b.textContent = 'Kodu Kopyala'; }, 2500); };
      if (navigator.clipboard) { navigator.clipboard.writeText(t.value).then(bitti, function () { t.select(); document.execCommand('copy'); bitti(); }); }
      else { t.select(); document.execCommand('copy'); bitti(); }
    });
  </script>
@endif
