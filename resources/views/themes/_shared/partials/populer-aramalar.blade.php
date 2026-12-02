{{-- 2 Aralık 2026 (SEO fırsatları, kullanıcının talebi "ilk sayfada çıkmamız için gereken her şey"):
     "kreş fiyatları", "bursa kreş", "huzurevi fiyatları", "fizik tedavi ücretleri" gibi genel aramalarda Google
     genel /kurumlar listesini ya da yüzlerce ilçe sayfasından birini gösteriyordu (31.–52. sıra). Ana sayfadan
     ülke geneli fiyat sayfasına ve büyük illerin fiyat + liste sayfalarına aranan kelimeyle aynı metinli doğrudan
     bağlantı verilir. Her site yalnız kendi bölümünü gösterir (bkz. bolum_sahibi_url - siteler birbiriyle yarışmasın). --}}
@php
  $__pa = [];
  $__paBrand = current_brand();
  $__paBolum = active_service_section($__paBrand['default_section'] ?? null, $__paBrand);
  if ($__paBolum && ($__paBolum['slug'] ?? null) === ($__paBrand['default_section'] ?? null)) {
      $__paKonu = $__paBolum['fiyat_seo_title'] ?? $__paBolum['seo_title'] ?? $__paBolum['title'];
      $__paListe = kurum_turu_cogul($__paBolum['seo_title'] ?? $__paBolum['title']);
      $__paFiyatlar = [['ad' => 'Türkiye Geneli '.$__paKonu.' Fiyatları '.now()->year, 'url' => brand_route('price-guide.national', ['sectionSlug' => $__paBolum['slug']])]];
      $__paListeler = [];
      foreach (['istanbul', 'ankara', 'izmir', 'bursa', 'antalya', 'kocaeli', 'konya', 'gaziantep', 'adana', 'kayseri'] as $__paSlug) {
          $__paIl = \App\Models\City::findBySlugCached($__paSlug);
          if (! $__paIl) {
              continue;
          }
          $__paFiyatlar[] = ['ad' => $__paIl->name.' '.$__paKonu.' Fiyatları', 'url' => brand_route('price-guide.show', ['sectionSlug' => $__paBolum['slug'], 'citySlug' => $__paIl->slug])];
          $__paListeler[] = ['ad' => $__paIl->name.' '.$__paListe, 'url' => brand_route('location-guide.show', ['sectionSlug' => $__paBolum['slug'], 'citySlug' => $__paIl->slug])];
      }
      $__pa = ['Fiyatlar' => $__paFiyatlar, 'Şehirlere göre '.mb_strtolower($__paListe) => $__paListeler];
  }
@endphp
@if($__pa)
<section class="max-w-6xl mx-auto px-4 py-10">
  <h2 class="text-xl font-black text-gray-950 mb-4">Popüler aramalar</h2>
  @foreach($__pa as $__paBaslik => $__paLinkler)
    <div class="text-xs font-black text-gray-500 mb-2" style="margin-top:12px;">{{ $__paBaslik }}</div>
    <div class="flex flex-wrap gap-2">
      @foreach($__paLinkler as $__paLink)
        <a href="{{ $__paLink['url'] }}" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-sm font-bold text-gray-700 hover:shadow-md transition">{{ $__paLink['ad'] }}</a>
      @endforeach
    </div>
  @endforeach
</section>
@endif
