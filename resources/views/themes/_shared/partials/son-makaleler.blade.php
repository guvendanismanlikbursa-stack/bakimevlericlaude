{{-- 10 Aralık 2026 (kullanıcı isteği, Elitokullar'daki gibi): ana sayfada bu sitenin son 3 kapaklı makalesi. --}}
@php
  $sonMakaleler = \Illuminate\Support\Facades\Cache::remember('ana-sayfa-son-makaleler:'.current_brand()['slug'], now()->addMinutes(30), fn () =>
    \App\Models\ContentPage::guides()->yayinda()->where('brand', current_brand()['slug'])->whereNotNull('cover_path')
      ->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get(['id', 'brand', 'title', 'summary', 'slug', 'cover_path', 'category', 'updated_at']));
@endphp
@if($sonMakaleler->isNotEmpty())
<section class="max-w-6xl mx-auto px-4 py-10">
  <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:18px;">
    <div>
      <h2 class="text-2xl font-black text-gray-950">Makaleler</h2>
      <p class="text-sm text-gray-500">Karar verirken işinize yarayacak yazılar</p>
    </div>
    <a href="{{ brand_route('guides.index') }}" class="text-primary" style="font-size:14px;font-weight:900;text-decoration:none;">Tüm Makaleler →</a>
  </div>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;">
    @foreach($sonMakaleler as $m)
      <a href="{{ brand_route('pages.show', ['slug' => $m->slug]) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 hover:shadow-md transition" style="display:block;overflow:hidden;text-decoration:none;">
        <img src="{{ $m->kapakUrl() }}" alt="{{ $m->title }}" loading="lazy" width="960" height="540" style="display:block;width:100%;aspect-ratio:16/9;object-fit:cover;background:#f3f4f6;">
        <div style="padding:16px;">
          @if($m->kategoriAdi())<div style="font-size:12px;font-weight:800;color:#6b7280;margin-bottom:4px;">{{ $m->kategoriAdi() }}</div>@endif
          <h3 class="font-black text-gray-950" style="font-size:16px;line-height:1.35;">{{ $m->title }}</h3>
        </div>
      </a>
    @endforeach
  </div>
</section>
@endif
