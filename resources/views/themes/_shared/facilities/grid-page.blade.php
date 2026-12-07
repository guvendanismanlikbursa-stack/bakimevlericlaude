@extends('layouts.brand')
@section('title', $title)
{{-- 7 Aralık 2026 (SEO denetimi): açıklama 40-55 karakterdi; Google'ın gösterdiği uzunluğa tamamlandı. --}}
@section('meta_description', rtrim($subtitle ?? $title, '. ').'. Türkiye genelinde fotoğraf, fiyat ve yorumlarıyla inceleyin, ücretsiz teklif alın.')
{{-- 9 Kasım 2026 (Search Console verisi): akışın ileri sayfaları (ör. 249. sayfa) zayıf içerik; Google'a kapalı. --}}
@if(! ($activeSection['slug'] ?? null) || $activeSection['slug'] !== (current_brand()['default_section'] ?? null) || (int) request('page', 1) > 1)
  {{-- bkz. layouts/brand.blade.php - bolum secilmemis (TUM kategoriler
       karisik) hali VEYA baska markanin bolumu, 3 markada da ayni cikan
       kopya icerik; sadece markanin KENDI bolumune gore filtrelenmis hali
       indexlenir. --}}
  @section('robots_meta', 'noindex,follow')
@endif
@section('content')
@php $brand = current_brand(); $primary = $brand['primary_color']; @endphp
{{-- 12 Agustos 2026: kullanicinin talebi - "zaten iyi" kesif sayfalarini
     da maksimum seviyeye tasimak icin, duz siyah basligin yerine diger
     premium sayfalarla ayni renkli baslik seridi eklendi. --}}
<section style="background: linear-gradient(135deg, {{ $primary }}, {{ $primary }}cc);" class="text-white">
  <div class="max-w-6xl mx-auto px-4 py-12">
    <h1 class="text-2xl md:text-3xl font-black">{{ $title }}</h1>
    @if($subtitle ?? null)<p class="text-white/85 mt-2 max-w-2xl">{{ $subtitle }}</p>@endif
  </div>
</section>
<div class="max-w-6xl mx-auto px-4 py-10">
  @isset($statsBar){!! $statsBar !!}@endisset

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

  @if($facilities->isEmpty())
    <div class="text-center py-16 text-gray-500 bg-white rounded-xl border border-dashed">
      <p>Bu kritere uygun kurum bulunamadı.</p>
      <a href="{{ brand_route('facilities.index') }}" class="text-primary underline mt-2 inline-block">Tüm kurumlara git</a>
    </div>
  @else
    <div class="grid grid-cols-2 gap-3 md:gap-6 md:grid-cols-4 kart-izgara">
      @foreach($facilities as $facility)
        @include('themes._shared.partials.facility-card', ['facility' => $facility, 'badge' => $badges[$facility->id] ?? null])
      @endforeach
    </div>
    @if(method_exists($facilities, 'links'))
      <div class="mt-8">
        @include('partials.pagination-info', ['paginator' => $facilities])
        {{ $facilities->links() }}
      </div>
    @endif
  @endif
</div>
@endsection
