{{--
  21 Aralık 2026: kullanıcının talebi - "Editör Seçimi"nde her zaman en son 360° sanal tur
  eklenen kurumlar gösterilir (bkz. HomeController::index() $editorsPicks). Tur yoksa bölüm görünmez.
--}}
@if($editorsPicks->isNotEmpty())
<style>@keyframes editorTurKay{0%{transform:scale(1.2) translateX(-8%)}100%{transform:scale(1.2) translateX(8%)}}@media (prefers-reduced-motion:reduce){.editor-tur-gorsel{animation:none!important}}</style>
<section class="bg-gray-50 border-b border-gray-100">
  <div class="max-w-6xl mx-auto px-4 py-10">
    <div class="flex items-center gap-2 mb-5">
      <span class="text-xl">🏅</span>
      <div>
        <div class="text-xs font-black uppercase tracking-wide" style="color: {{ $colors['primary'] }};">Editör Seçimi</div>
        <h2 class="text-xl font-black text-gray-950">360° sanal turu en son eklenen kurumlar</h2>
      </div>
    </div>
    <div class="grid sm:grid-cols-3 gap-5">
      @foreach($editorsPicks as $facility)
        <a href="{{ brand_route('facilities.show', ['slug' => $facility->slug]) }}" class="block rounded-xl bg-white border border-gray-100 shadow-sm hover:shadow-md transition overflow-hidden">
          <div class="overflow-hidden bg-gray-100 relative" style="height:180px;">
            {{-- Kurum kartlarındaki gibi: turdan seçilen kare yavaşça kayar, üstünde hareketli 360° el/ok simgesi ve rozet. --}}
            @php $turKart = is_file(public_path('sanal-tur/'.$facility->slug.'/kart.jpg')) ? '/sanal-tur/'.$facility->slug.'/kart.jpg?v='.filemtime(public_path('sanal-tur/'.$facility->slug.'/kart.jpg')) : null; @endphp
            <img src="{{ $turKart ?? facility_card_image($facility, service_section_for_scope($facility->category->brand_scope)) }}" alt="{{ $facility->imageAltText() }}" loading="lazy" class="editor-tur-gorsel" style="width:100%;height:100%;object-fit:cover;object-position:center 20%;transform-origin:50% 15%;animation:editorTurKay 8s ease-in-out infinite alternate;">
            @include('themes._shared.partials.tur-el-ikonu', ['boyut' => 52, 'ust' => '45%'])
            <span style="position:absolute;bottom:8px;left:8px;z-index:5;display:inline-flex;align-items:center;gap:5px;padding:3px 8px;border-radius:999px;background:rgba(15,23,42,.8);color:#fff;font-size:11px;font-weight:900;white-space:nowrap;line-height:1.3;"><span style="flex:none;width:7px;height:7px;border-radius:50%;background:#ef4444;display:inline-block;"></span>360° Tur</span>
          </div>
          <div class="p-4">
            <div class="font-black text-gray-950 truncate">{{ $facility->name }}</div>
            <div class="text-xs text-gray-500 mt-0.5">{{ $facility->city->name }} · {{ $facility->district }}</div>
            @unless($facility->hidesPatientReviews())<div class="text-amber-700 font-black text-sm mt-2">★ {{ number_format($facility->rating, 1) }}</div>@endunless
          </div>
        </a>
      @endforeach
    </div>
  </div>
</section>
@endif
