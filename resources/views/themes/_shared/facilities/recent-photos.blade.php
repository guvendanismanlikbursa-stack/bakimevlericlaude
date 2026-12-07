@extends('layouts.brand')
{{-- 7 Aralık 2026 (SEO denetimi): başlık/açıklama yoktu, site sloganı çıkıyordu. --}}
@section('title', 'Kurumlardan Son Eklenen Fotoğraflar')
@section('meta_description', 'Kreş, anaokulu, huzurevi ve özel eğitim kurumlarının en son eklediği gerçek fotoğraflar. Ziyaret etmeden önce ortamı ve olanakları inceleyin.')
{{-- 9 Kasım 2026 (Search Console verisi): akışın ileri sayfaları (ör. 249. sayfa) zayıf içerik; Google'a kapalı. --}}
@if(! ($activeSection['slug'] ?? null) || $activeSection['slug'] !== (current_brand()['default_section'] ?? null) || (int) request('page', 1) > 1)
  @section('robots_meta', 'noindex,follow')
@endif
@section('content')
@php $primary = current_brand()['primary_color']; @endphp
<section style="background: linear-gradient(135deg, {{ $primary }}, {{ $primary }}cc);" class="text-white">
  <div class="max-w-6xl mx-auto px-4 py-12">
    <h1 class="text-2xl md:text-3xl font-black">Son Eklenen Fotoğraflar</h1>
    <p class="text-white/85 mt-2">Kurumların galerilerine en son eklenen görseller.</p>
  </div>
</section>
<div class="max-w-6xl mx-auto px-4 py-10">
  @if(isset($sections))
    <div class="grid sm:grid-cols-4 gap-2 mb-6">
      <a href="{{ url()->current() }}" class="rounded-xl border px-4 py-3 text-sm font-black {{ ! ($activeSection ?? null) ? 'bg-gray-900 text-white border-gray-900' : 'bg-white text-gray-700' }}">Tüm Bölümler</a>
      @foreach($sections as $slug => $section)
        <a href="{{ request()->fullUrlWithQuery(['bolum' => $slug]) }}" class="inline-flex items-center justify-center rounded-xl border px-4 py-3 text-sm font-black {{ ($activeSection['slug'] ?? null) === $slug ? 'bg-gray-900 text-white border-gray-900' : 'bg-white text-gray-700' }}">
          @include('themes._shared.partials.section-icon', ['section' => $section, 'class' => 'w-4 h-4 mr-1'])<span>{{ $section['title'] }}</span>
        </a>
      @endforeach
    </div>
  @endif

  @if($images->isEmpty())
    <div class="text-center py-16 text-gray-500 bg-white rounded-xl border border-dashed">
      <p>Henüz görsel eklenmemiş.</p>
    </div>
  @else
    <div class="grid sm:grid-cols-3 md:grid-cols-4 gap-4">
      @foreach($images as $image)
        <a href="{{ brand_route('facilities.show', ['slug' => $image->facility->slug]) }}" class="group block min-w-0">
          <div class="h-36 rounded-xl overflow-hidden bg-gray-100 border border-gray-100">
            <img src="{{ facility_asset($image->path) }}" alt="{{ $image->facility->name }}" class="w-full h-full object-cover group-hover:scale-105 transition duration-300">
          </div>
          <p class="text-xs font-semibold text-gray-700 mt-1.5 truncate">{{ $image->facility->name }}</p>
          <p class="text-xs text-gray-400">{{ $image->facility->city->name ?? '' }} · {{ $image->created_at->diffForHumans() }}</p>
        </a>
      @endforeach
    </div>
    <div class="mt-8">{{ $images->links() }}</div>
  @endif
</div>
@endsection
