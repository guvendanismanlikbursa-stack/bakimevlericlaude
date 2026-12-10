@extends('layouts.brand')
@php
  $kategoriAdi = $kategori ? ($kategoriler[$kategori] ?? null) : null;
  $sayfaNo = $guides->currentPage();
  $filtreli = $ara !== '' || $sirala !== 'yeni';
  $cip = 'padding:6px 12px;border-radius:999px;font-size:13px;font-weight:800;text-decoration:none;white-space:nowrap;';
  $cipPasif = 'background:#fff;color:#374151;border:1px solid #e5e7eb;';
  $cipAktif = 'background:var(--primary);color:#fff;border:1px solid transparent;';
@endphp
@section('title', ($ara !== '' ? '"'.$ara.'" araması - Makaleler' : ($kategoriAdi ? $kategoriAdi.' Yazıları' : 'Makaleler - Karar Vermenize Yardımcı Yazılar')).($sayfaNo > 1 ? ' - Sayfa '.$sayfaNo : ''))
@section('meta_description', $kategoriAdi
  ? current_brand()['name'].' makalelerinde '.$kategoriAdi.' konusundaki yazılar: ailelerin karar vermesine yardımcı pratik bilgiler ve kontrol listeleri.'
  : current_brand()['name'].' ile bakım kararlarınıza yardımcı olabilecek makaleleri, sık sorulan soruları ve kontrol listelerini keşfedin.')
{{-- 10 Aralık 2026: arama ve sıralama sonuçları Google'a kapalı (kopya sayfa olmasın); konu sayfaları açık kalır. --}}
@if($filtreli)@section('robots_meta', 'noindex,follow')@endif
@section('content')
{{-- 5 Kasım 2026: konu sekmeleri, kapaklı kartlar, sayfalama. 10 Aralık 2026 (kullanıcı isteği, Elitokullar'daki gibi):
     "Makaleler" adı, arama kutusu, sıralama, öne çıkan yazı, okuma süresi. Adres /bakim-rehberi aynı kaldı (SEO). --}}
<div class="max-w-5xl mx-auto px-4 py-10">
  <h1 class="text-3xl font-black text-gray-950 mb-2">{{ $kategoriAdi ?? 'Makaleler' }}</h1>
  <p class="text-sm text-gray-500 mb-5">Karar verirken işinize yarayacak {{ number_format($toplam, 0, ',', '.') }} yazı.</p>

  <form method="GET" action="{{ brand_route('guides.index') }}" role="search" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
    @if($kategori)<input type="hidden" name="kategori" value="{{ $kategori }}">@endif
    <input type="search" name="q" value="{{ $ara }}" placeholder="Makalelerde ara… (örn. ücret, uyum, beslenme)" aria-label="Makalelerde ara"
           style="flex:1 1 220px;min-width:0;border:1px solid #d1d5db;border-radius:10px;padding:10px 14px;font-size:15px;background:#fff;">
    <select name="sirala" aria-label="Sırala" onchange="this.form.submit()" style="flex:0 0 auto;border:1px solid #d1d5db;border-radius:10px;padding:10px 12px;font-size:14px;background:#fff;">
      <option value="yeni" @selected($sirala === 'yeni')>En yeni</option>
      <option value="az" @selected($sirala === 'az')>A–Z</option>
    </select>
    <button style="flex:0 0 auto;background:var(--primary);color:#fff;border:0;border-radius:10px;padding:10px 18px;font-size:14px;font-weight:800;cursor:pointer;">Ara</button>
  </form>

  @if($kategoriler)
    <nav style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:24px;" aria-label="Makale konuları">
      <a href="{{ brand_route('guides.index', array_filter(['q' => $ara !== '' ? $ara : null, 'sirala' => $sirala !== 'yeni' ? $sirala : null])) }}" style="{{ $cip }}{{ $kategori ? $cipPasif : $cipAktif }}">Tümü</a>
      @foreach($kategoriler as $k => $ad)
        @if(($sayilar[$k] ?? 0) > 0)
          <a href="{{ brand_route('guides.index', array_filter(['kategori' => $k, 'q' => $ara !== '' ? $ara : null, 'sirala' => $sirala !== 'yeni' ? $sirala : null])) }}" style="{{ $cip }}{{ $kategori === $k ? $cipAktif : $cipPasif }}">{{ $ad }} <span style="opacity:.7;">({{ $sayilar[$k] }})</span></a>
        @endif
      @endforeach
    </nav>
  @endif

  @if($ara !== '')
    <p style="font-size:14px;color:#4b5563;margin:-8px 0 18px;">
      "<strong>{{ $ara }}</strong>" için {{ number_format($guides->total(), 0, ',', '.') }} yazı bulundu{{ $kategoriAdi ? ' ('.$kategoriAdi.' konusunda)' : '' }}.
      <a href="{{ brand_route('guides.index', array_filter(['kategori' => $kategori])) }}" style="color:var(--primary);font-weight:800;">Aramayı temizle</a>
    </p>
  @endif

  @if($onecikan)
    <a href="{{ brand_route('pages.show', ['slug' => $onecikan->slug]) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 hover:shadow-md transition"
       style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));overflow:hidden;text-decoration:none;margin-bottom:24px;">
      <img src="{{ $onecikan->kapakUrl() }}" alt="{{ $onecikan->title }}" width="960" height="540" fetchpriority="high" style="display:block;width:100%;height:100%;min-height:200px;aspect-ratio:16/9;object-fit:cover;background:#f3f4f6;">
      <div style="padding:22px;display:flex;flex-direction:column;justify-content:center;">
        <div style="font-size:12px;font-weight:800;color:var(--primary);margin-bottom:6px;">{{ $onecikan->kategoriAdi() ? $onecikan->kategoriAdi().' · ' : '' }}En yeni yazı</div>
        <h2 class="font-black text-gray-950" style="font-size:22px;line-height:1.3;margin-bottom:8px;">{{ $onecikan->title }}</h2>
        @if($onecikan->summary)<p class="text-sm text-gray-600 line-clamp-3">{{ $onecikan->summary }}</p>@endif
        <div style="font-size:12px;color:#9ca3af;margin-top:10px;">{{ $onecikan->okumaDakika() }} dk okuma</div>
      </div>
    </a>
  @endif

  @if($guides->isEmpty() && ! $onecikan)
    <div class="text-center py-16 text-gray-500 bg-white rounded-xl border border-dashed">
      @if($ara !== '')
        <p>"{{ $ara }}" ile ilgili yazı bulunamadı.</p>
        <p style="margin-top:8px;"><a href="{{ brand_route('guides.index') }}" style="color:var(--primary);font-weight:800;">Tüm makaleleri gör →</a></p>
      @else
        <p>Henüz makale eklenmedi.</p>
      @endif
    </div>
  @else
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px;">
      @foreach($guides as $guide)
        <a href="{{ brand_route('pages.show', ['slug' => $guide->slug]) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 hover:shadow-md transition" style="display:flex;flex-direction:column;overflow:hidden;text-decoration:none;">
          @if($guide->cover_path)
            <img src="{{ $guide->kapakUrl() }}" alt="{{ $guide->title }}" loading="lazy" width="960" height="540" style="display:block;width:100%;aspect-ratio:16/9;object-fit:cover;background:#f3f4f6;">
          @endif
          <div style="padding:18px;display:flex;flex-direction:column;flex:1;">
            @if($guide->kategoriAdi())<div style="font-size:12px;font-weight:800;color:#6b7280;margin-bottom:4px;">{{ $guide->kategoriAdi() }}</div>@endif
            <h2 class="font-black text-lg text-gray-950 mb-2">{{ $guide->title }}</h2>
            @if($guide->summary)<p class="text-sm text-gray-600 line-clamp-3">{{ $guide->summary }}</p>@endif
            <div style="margin-top:auto;padding-top:12px;display:flex;justify-content:space-between;align-items:center;gap:8px;">
              <span class="text-xs text-primary font-black">Devamını oku →</span>
              <span style="font-size:12px;color:#9ca3af;">{{ $guide->okumaDakika() }} dk okuma</span>
            </div>
          </div>
        </a>
      @endforeach
    </div>
    @if($guides->hasPages())
      <div class="mt-8">{{ $guides->links() }}</div>
    @endif
  @endif
</div>
@endsection
