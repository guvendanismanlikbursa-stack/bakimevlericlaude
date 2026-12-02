{{-- 2 Aralık 2026 (kullanıcının talebi: "detay sayfası kurum görselleriyle başlasa daha şık olmaz mı"): fotoğraf galerisi
     show.blade.php'den ayrıldı; gerçek fotoğrafı olan kurumda sayfanın en üstünde ($ust = true, başlık satırı gizli),
     yoksa eski yerinde. --}}
    @php
      $galleryImages = $facility->images->take(10);
      $galleryCount = $galleryImages->count();
      // 19 Agustos 2026: kullanicinin talebi - admin/kurum yetkilisi hangi
      // gorselin ANA (kapak) gorsel oldugunu secebiliyor (bkz.
      // Facility::primaryImage()). Ana gorsel her zaman BUYUK alanda
      // gosterilir, galerideki dogal sirasi (kucuk resim seridi) BOZULMAZ -
      // sadece hangisinin baslangicta acik oldugu degisir.
      $primaryImage = $facility->primaryImage();
      $primaryIndex = 0;
      $secondaryEntries = [];
      foreach ($galleryImages as $idx => $img) {
        if ($primaryImage && $img->id === $primaryImage->id) {
          $primaryIndex = $idx;
          continue;
        }
        if (count($secondaryEntries) < 4) {
          $secondaryEntries[] = ['index' => $idx, 'image' => $img];
        }
      }
    @endphp
    <section class="{{ $ust ? '' : 'mt-6 ' }}rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
      @unless($ust)
      <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between mb-4">
        <div>
          <div class="text-sm font-black" style="color: {{ $colors['primary'] }};">Kurum görselleri</div>
          <h2 class="text-xl font-black text-gray-950">Fotoğraf galerisi</h2>
        </div>
        <div class="text-xs font-semibold text-gray-500">{{ $galleryCount }}/10 görsel</div>
      </div>
      @endunless

      @php $galleryId = 'ps-gallery-'.$facility->id; @endphp
      @if($galleryImages->isNotEmpty())
        {{-- 19 Agustos 2026: kullanicinin bildirdigi gercek hata - 5'ten az
             gorsel oldugunda kalan slotlar "Ek görsel alanı" yazan bos,
             kesik cizgili kutularla doldueruluyordu; ziyaretcilere bozuk/
             eksik gorunuyordu. Bu doldurma kaldirildi - sadece GERCEKTEN var
             olan gorseller gosterilir. Ayrica kullanicinin talebi: ana
             gorselin uzerine sol/sag ok (tiklayinca sayfa icinde diger
             gorsele gecer, sayfa yenilenmez) ve sag ustte "x/toplam" sayaci
             eklendi - buyutme (lightbox) davranisi ayni sekilde calismaya
             devam ediyor, sadece tiklanan gorselin GUNCEL index'inden acilir. --}}
        {{-- 2 Aralık 2026 (kullanıcının talebi): galeri en üstteyken 4 orta boy fotoğraf gösterilmez - hepsi alttaki küçük şeritte var; ana fotoğraf daha büyük. --}}
        <div class="{{ $ust ? '' : 'grid lg:grid-cols-[1.5fr_1fr] gap-3' }}">
          <div class="relative">
            <img id="{{ $galleryId }}-main" @if($ust) style="height:clamp(240px,58vw,440px);" @endif src="{{ facility_asset(($primaryImage ?? $galleryImages->first())->path) }}" onclick="openFacilityGalleryAt('{{ $galleryId }}', window.facilityGalleryIndex['{{ $galleryId }}'] ?? {{ $primaryIndex }})" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openFacilityGalleryAt('{{ $galleryId }}', window.facilityGalleryIndex['{{ $galleryId }}'] ?? {{ $primaryIndex }});}" tabindex="0" role="button" aria-label="Galeriyi büyük görüntüle" class="h-72 w-full rounded-xl object-cover border border-gray-100 cursor-zoom-in hover:opacity-90 transition focus:outline-none focus:ring-2 focus:ring-offset-2" style="--tw-ring-color: {{ $colors['primary'] }};" alt="{{ $facility->imageAltText() }} - ana görsel">
            @if($galleryCount > 1)
              <button type="button" onclick="event.stopPropagation(); shiftFacilityMainImage('{{ $galleryId }}', -1)" aria-label="Önceki görsel" class="absolute left-2 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-gray-950/60 text-white text-lg flex items-center justify-center hover:bg-gray-950/80 transition">‹</button>
              <button type="button" onclick="event.stopPropagation(); shiftFacilityMainImage('{{ $galleryId }}', 1)" aria-label="Sonraki görsel" class="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-gray-950/60 text-white text-lg flex items-center justify-center hover:bg-gray-950/80 transition">›</button>
              <span id="{{ $galleryId }}-counter" class="absolute top-2 right-2 bg-gray-950/70 text-white text-xs font-bold px-2 py-1 rounded-full pointer-events-none">{{ $primaryIndex + 1 }}/{{ $galleryCount }}</span>
            @endif
          </div>
          @if($galleryCount > 1 && ! $ust)
            <div class="grid grid-cols-2 gap-3">
              @foreach($secondaryEntries as $entry)
                <img loading="lazy" decoding="async" src="{{ facility_asset($entry['image']->path) }}" onclick="openFacilityGalleryAt('{{ $galleryId }}', {{ $entry['index'] }})" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openFacilityGalleryAt('{{ $galleryId }}', {{ $entry['index'] }});}" tabindex="0" role="button" aria-label="Galeri görseli, büyük görüntüle" class="h-[132px] w-full rounded-xl object-cover border border-gray-100 cursor-zoom-in hover:opacity-90 transition focus:outline-none focus:ring-2 focus:ring-offset-2" style="--tw-ring-color: {{ $colors['primary'] }};" alt="{{ $facility->imageAltText() }} - galeri görseli">
              @endforeach
            </div>
          @endif
        </div>
        <script>
          window.facilityGalleryImages = window.facilityGalleryImages || {};
          window.facilityGalleryIndex = window.facilityGalleryIndex || {};
          window.facilityGalleryIndex['{{ $galleryId }}'] = {{ $primaryIndex }};
          window.facilityGalleryImages['{{ $galleryId }}'] = @json($galleryImages->map(fn ($img) => facility_asset($img->path))->values());
          window.shiftFacilityMainImage = window.shiftFacilityMainImage || function (containerId, delta) {
            var imgs = window.facilityGalleryImages[containerId];
            if (!imgs || imgs.length < 2) return;
            var idx = (window.facilityGalleryIndex[containerId] || 0) + delta;
            idx = ((idx % imgs.length) + imgs.length) % imgs.length;
            window.facilityGalleryIndex[containerId] = idx;
            var mainImg = document.getElementById(containerId + '-main');
            if (mainImg) mainImg.src = imgs[idx];
            var counter = document.getElementById(containerId + '-counter');
            if (counter) counter.textContent = (idx + 1) + '/' + imgs.length;
          };
        </script>
      @else
        <div class="h-72 rounded-xl relative overflow-hidden flex flex-col items-center justify-center text-center px-6" style="background: {{ $colors['soft'] }};">
          @if($section['hero_image'] ?? null)
            <img src="{{ $section['hero_image'] }}" alt="" class="absolute inset-0 w-full h-full object-cover opacity-25">
          @endif
          <div class="relative">
            <span class="inline-flex rounded-xl p-3 mb-3 bg-white shadow-sm" style="color: {{ $colors['primary'] }};">
              @if($section)@include('themes._shared.partials.section-icon', ['section' => $section, 'class' => 'w-6 h-6'])@endif
            </span>
            <div class="text-lg font-black text-gray-800">Bu kurum henüz galeri görseli eklememiş</div>
            <p class="text-sm text-gray-500 mt-2 max-w-md">Kurum yetkilisi panelden en fazla 10 gerçek kurum görseli yükleyebilir. Görseller eklendiğinde ziyaretçiler odaları, ortak alanları ve hizmet ortamını burada inceleyebilir.</p>
          </div>
        </div>
      @endif

      <div id="{{ $galleryId }}" class="grid grid-cols-5 sm:grid-cols-10 gap-2 mt-3">
        @foreach($galleryImages as $img)
          <a href="{{ facility_asset($img->path) }}" data-pswp-width="1600" data-pswp-height="1200" data-image-id="{{ $img->id }}" target="_blank" rel="noopener">
            <img loading="lazy" decoding="async" src="{{ facility_asset($img->path) }}" class="h-16 w-full rounded-lg object-cover border border-gray-100 cursor-zoom-in hover:opacity-80 transition" alt="{{ $facility->imageAltText() }} - küçük görsel">
          </a>
        @endforeach
      </div>
    </section>
    @include('themes._shared.partials.image-lightbox')
    <script>document.addEventListener('DOMContentLoaded', function () { initFacilityGallery('{{ $galleryId }}', @json(brand_route('facilities.image.viewed', ['slug' => $facility->slug, 'image' => '__IMAGE_ID__']))); });</script>
