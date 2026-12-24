{{-- 2 Aralık 2026 (detay sayfası sadeleştirme, kullanıcı onayı): kurum sayfasının üst bilgisi - 1 durum rozeti, en fazla
     3 etiket, düzgün yazılmış ad, yer ve puan. Değişkenler show.blade.php'deki ortak hesaptan gelir ($ustDurum, $ustEtiketler,
     $ustPuan, $ustPuanGoogle, $ustYorumSayisi, $seoAd). $koyu: fotoğraf üzerindeki koyu bant mı, beyaz zemin mi. --}}
{{-- 21 Aralık 2026 (SEO fırsatları, kullanıcı onayı): adın üstünde görünür konum satırı - il ve ilçe rehberi
     sayfalarına bağlantı (breadcrumb JSON-LD ile aynı adımlar, ana sayfa ve kurumun kendisi hariç). --}}
@php
  $konumTur = ($serviceSection['slug'] ?? null) && ($facility->city->slug ?? null) ? kurum_turu_cogul($serviceSection['seo_title'] ?? $serviceSection['title']) : null;
  $konumAdim = $konumTur ? array_values(array_filter([
      [$facility->city->name.' '.$konumTur, brand_route('location-guide.show', ['sectionSlug' => $serviceSection['slug'], 'citySlug' => $facility->city->slug])],
      $facility->district ? [$facility->district.' '.$konumTur, brand_route('location-guide.show', ['sectionSlug' => $serviceSection['slug'], 'citySlug' => $facility->city->slug, 'districtSlug' => \Illuminate\Support\Str::slug($facility->district)])] : null,
  ])) : [];
@endphp
@if($konumAdim)
  <nav aria-label="Konum" style="font-size:13px;margin:0 0 8px;line-height:1.5;display:flex;flex-wrap:wrap;gap:2px 6px;color:{{ $koyu ? 'rgba(255,255,255,.75)' : '#6b7280' }};">
    @foreach($konumAdim as $i => $adim)
      @if($i)<span aria-hidden="true">›</span>@endif
      <a href="{{ $adim[1] }}" style="color:{{ $koyu ? '#ffffff' : '#4b5563' }};text-decoration:underline;text-underline-offset:2px;">{{ $adim[0] }}</a>
    @endforeach
  </nav>
@endif
@if($ustDurum || $ustEtiketler)
  <div class="flex items-center gap-2 mb-3 flex-wrap">
    @if($ustDurum)<span class="text-xs font-black px-2 py-1 rounded-full" style="{{ $ustDurum[1] }}">{{ $ustDurum[0] }}</span>@endif
    @foreach($ustEtiketler as $ustEtiket){!! $ustEtiket !!}@endforeach
  </div>
@endif
<h1 class="{{ $koyu ? 'text-3xl md:text-4xl font-black text-balance' : 'text-3xl font-black text-gray-950' }}">{{ $seoAd }}</h1>
<p class="{{ $koyu ? 'text-white/80 mt-2' : 'text-gray-500 mt-1' }}">{{ $facility->district ? $facility->district.' · ' : '' }}{{ $facility->city->name }} · {{ $facility->category->name }}</p>
{{-- 15 Aralık 2026 (kullanıcının talebi): son 30 günün görüntülenmesi herkese gösterilir (kurum paneliyle aynı sayı). --}}
{{-- 25 Aralık 2026 (kullanıcının talebi): 50'nin altındaki sayı kurumu küçük düşürmesin diye yerine "?" yazılır. --}}
@isset($ust30Gorunum)
  <p class="mt-1" style="font-size:13px;font-weight:700;color:{{ $koyu ? 'rgba(255,255,255,.9)' : '#0e4f5c' }};">👁️ Son 30 günde {{ $ust30Gorunum >= 50 ? number_format($ust30Gorunum, 0, ',', '.') : '?' }} kez görüntülendi</p>
@endisset
@if($ustPuan || $ustYorumSayisi)
  <p class="mt-2" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
    @if($ustPuan)<span class="font-black" style="color:{{ $koyu ? '#fcd34d' : '#b45309' }};font-size:18px;">★ {{ number_format($ustPuan, 1) }}</span>@endif
    @if($ustPuanGoogle)<span style="font-size:12px;font-weight:600;color:{{ $koyu ? 'rgba(255,255,255,.75)' : '#6b7280' }};">(Google)</span>@endif
    @if($ustYorumSayisi)<a href="#yorumlar" style="font-size:14px;font-weight:700;color:{{ $koyu ? '#ffffff' : '#374151' }};text-decoration:underline;">{{ $ustYorumSayisi }} yorum</a>@endif
  </p>
@elseif($facility->hidesPatientReviews() && $facility->google_maps_url)
  {{-- Sağlık kuruluşunda puan gösterilmez (TTB, 28 Ekim) - yalnız bağlantı. --}}
  <a href="{{ $facility->google_maps_url }}" target="_blank" rel="noopener nofollow" class="inline-block mt-2 text-sm font-black underline" style="color:{{ $koyu ? '#ffffff' : '#374151' }};">Google'daki değerlendirmeleri gör →</a>
@endif
{{-- 2 Aralık 2026 (kullanıcının talebi): çalışma saati adın ve küçük bilgilerin hemen altında - şu an açık/kapalı ve bugünün
     saati (tarayıcıda Türkiye saatiyle hesaplanır, önbellekte de doğru kalır); tam tablo aşağıda (#calisma-saatleri). --}}
@if($ustSaatler = $facility->openingHoursRows())
  <p class="js-ust-saat mt-2" data-saatler="{{ json_encode(array_values($ustSaatler), JSON_UNESCAPED_UNICODE) }}" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:14px;font-weight:700;color:{{ $koyu ? '#ffffff' : '#0e4f5c' }};">
    <span class="js-ust-saat-durum" style="display:none;font-size:12px;font-weight:900;padding:1px 8px;border-radius:999px;"></span>
    <span>🕒 <span class="js-ust-saat-metin">{{ $facility->openingHoursSummary() }}</span></span>
    <a href="#calisma-saatleri" style="font-size:12px;text-decoration:underline;color:{{ $koyu ? 'rgba(255,255,255,.85)' : '#0e7490' }};">Tüm saatler</a>
  </p>
  <script>
    (function () {
      try {
        var k = document.currentScript.previousElementSibling;
        var simdi = new Date(new Date().toLocaleString('en-US', { timeZone: 'Europe/Istanbul' }));
        var bugun = (simdi.getDay() + 6) % 7, dakika = simdi.getHours() * 60 + simdi.getMinutes();
        var saat = JSON.parse(k.getAttribute('data-saatler'))[bugun] || '', acik = saat === '24 saat açık';
        (saat.match(/\d{1,2}:\d{2}–\d{1,2}:\d{2}/g) || []).forEach(function (a) {
          var p = a.split('–').map(function (x) { var s = x.split(':'); return +s[0] * 60 + +s[1]; });
          if (p[1] <= p[0]) p[1] += 1440;
          if (dakika >= p[0] && dakika < p[1]) acik = true;
        });
        if (saat) k.querySelector('.js-ust-saat-metin').textContent = saat === 'Kapalı' ? 'Bugün kapalı' : 'Bugün ' + saat;
        var e = k.querySelector('.js-ust-saat-durum');
        e.textContent = acik ? '● Şu an açık' : '● Şu an kapalı';
        e.style.background = acik ? '#16a34a' : '#fee2e2';
        e.style.color = acik ? '#ffffff' : '#991b1b';
        e.style.display = 'inline-block';
      } catch (e) {}
    })();
  </script>
@endif
