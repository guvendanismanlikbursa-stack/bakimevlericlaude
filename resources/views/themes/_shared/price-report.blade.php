@extends('layouts.brand')
{{-- 16 Aralık 2026 (kullanıcı talebi: ilk sayfada üstte görünmek + yapay zekâların bizi kaynak göstermesi):
     yıllık fiyat raporu. Tarihli, kaynağı belli, alıntılanabilir tek sayfa. Uydurma rakam yok: resmi tarifeler
     (config/resmi_ucretler.php), çevrimiçi ilan edilmiş kreş ücretleri (config/piyasa_ucretleri.php), kurumların
     platforma girdiği ücretler (en az 3 kurum varsa) ve il il kurum sayısı / aile puanı (PriceGuideController::ulkeVerisi).
     Not: canlıda Tailwind yeniden derlenmediği için yalnız fiyat sayfalarında zaten kullanılan sınıflar + satır içi stil. --}}
@php
  $yil = now()->year;
  $bolum = $section['slug'];
  $konu = [
      'yasli-bakim' => 'Huzurevi ve Yaşlı Bakımevi',
      'cocuk' => 'Kreş ve Anaokulu',
      'rehabilitasyon' => 'Fizik Tedavi ve Rehabilitasyon',
  ][$bolum] ?? ($section['fiyat_seo_title'] ?? $section['seo_title'] ?? $section['title']);
  $baslik = $konu.' Fiyat Raporu '.$yil;
  $tl = fn ($v) => number_format((float) $v, 0, ',', '.').' TL';
  $sayi = fn ($v) => number_format((float) $v, 0, ',', '.');
  $sehirAdlari = \App\Models\City::cachedAll()->keyBy('slug');
  $resmiYil = config('resmi_ucretler.yil');
  $resmiYasli = $bolum === 'yasli-bakim' ? (config('resmi_ucretler.yasli_bakim') ?: []) : [];
  $meb = in_array($bolum, ['rehabilitasyon', 'cocuk'], true) ? config('resmi_ucretler.meb_ozel_egitim') : null;
  $piyasaGenel = $bolum === 'cocuk' ? config('piyasa_ucretleri.genel') : null;
  $piyasaIller = $bolum === 'cocuk' ? collect(config('piyasa_ucretleri.iller') ?: [])->sortByDesc('n') : collect();
  $piyasaAy = \Illuminate\Support\Carbon::parse((config('piyasa_ucretleri.tarih') ?: now()->format('Y-m')).'-01')->locale('tr')->translatedFormat('F Y');
  $ilSayisi = count($iller);
  $puanli = collect($iller)->filter(fn ($i) => $i['puan']);
  $ilkUc = collect($iller)->take(3)->map(fn ($i) => $i['ad'].' ('.$sayi($i['kurum']).')')->implode(', ');
  $guncel = now()->locale('tr')->translatedFormat('j F Y');
  $site = 'https://'.$brand['name'];
  $adres = $site.'/fiyat-raporu/'.$bolum;
  $atif = $brand['name'].', "'.$baslik.'", '.$adres;

  // Öne çıkan bulgular: yalnız sayfada tablo hâlinde de gösterilen rakamlar.
  $bulgular = [];
  if ($piyasaGenel) {
      $bulgular[] = 'Türkiye genelinde özel kreş ve anaokullarının aylık ücreti ortalama '.$tl($piyasaGenel['ort']).', ortanca (medyan) ücret '.$tl($piyasaGenel['medyan']).'.';
      $bulgular[] = 'Okulların yarısı '.$tl($piyasaGenel['alt']).' ile '.$tl($piyasaGenel['ust']).' arasında ücret alıyor; ilan edilen en düşük ücret '.$tl($piyasaGenel['en_az']).', en yüksek ücret '.$tl($piyasaGenel['en_cok']).'.';
      if ($piyasaIller->count() >= 2) {
          $pahali = $piyasaIller->filter(fn ($r) => $r['n'] >= 10)->sortByDesc('ort');
          if ($pahali->count() >= 2) {
              $enP = $pahali->keys()->first();
              $enU = $pahali->keys()->last();
              $bulgular[] = 'En az 10 okulun ücret ilan ettiği iller içinde ortalaması en yüksek il '.($sehirAdlari[$enP]->name ?? $enP).' ('.$tl($pahali->first()['ort']).'), en düşük il '.($sehirAdlari[$enU]->name ?? $enU).' ('.$tl($pahali->last()['ort']).').';
          }
      }
  }
  if ($resmiYasli) {
      foreach ($resmiYasli as $slug => $r) {
          $bulgular[] = ($sehirAdlari[$slug]->name ?? $slug).' için '.$resmiYil.' resmi özel huzurevi ücret aralığı aylık '.$tl($r['taban']).' – '.$tl($r['tavan']).' (KDV hariç).';
      }
      $bulgular[] = 'Diğer illerin resmi ücret tabloları kamuya açık yayımlanmadığı için bu raporda il ortalaması verilmemiştir.';
  }
  if ($meb && $bolum === 'rehabilitasyon') {
      $bulgular[] = 'MEB, özel eğitim raporu olan bireyler için izinli merkezlere '.$resmiYil.' yılında ayda '.$meb['bireysel_saat'].' saat bireysel eğitim karşılığı '.$tl($meb['bireysel']).', '.$meb['grup_saat'].' saat grup eğitimi karşılığı '.$tl($meb['grup']).' öder (KDV hariç).';
  }
  // Kurumların platforma girdiği ücretler bilerek bulgu yapılmadı: sayısı az (çoğu bölümde 10'un altında), kimi aylık
  // kimi seans ücreti; resmi/ilan edilmiş rakamlarla yan yana yanıltıcı olur.
  $bulgular[] = 'Platformda '.$ilSayisi.' ilde '.$sayi($toplam).' '.mb_strtolower($konu).' kurumu listeleniyor; en çok kurum '.$ilkUc.' illerinde.';
  if ($puanli->count() >= 5) {
      $bulgular[] = 'Aile puanı ortalaması en yüksek iller (en az 5 kurum): '.$puanli->filter(fn ($i) => $i['kurum'] >= 5)->sortByDesc('puan')->take(3)->map(fn ($i) => $i['ad'].' ★ '.number_format($i['puan'], 1, ',', '.'))->implode(', ').'.';
  }

  $sss = [
      [$konu.' fiyatları '.$yil.' yılında ne kadar?', $bulgular[0]],
      ['Bu rapordaki rakamlar nereden geliyor?', 'Resmi tarifeler ilgili Valilik / Aile ve Sosyal Hizmetler İl Müdürlüğü ve Resmî Gazete duyurularından; kreş ücretleri okulların çevrimiçi ilan ettiği aylık ücretlerden; kurum sayıları ve aile puanları '.$brand['name'].' veritabanından alınmıştır. Tahmini rakam kullanılmamıştır.'],
      ['Bu rapor kaynak gösterilerek kullanılabilir mi?', 'Evet. Kaynak olarak şu şekilde belirtebilirsiniz: '.$atif.'.'],
  ];
@endphp
@section('title', $baslik.': İl İl Ücretler ve Veriler')
@section('og_title', $baslik)
@php
  $__acik = $baslik.': '.$bulgular[0].' '.$sayi($toplam).' kurum, '.$ilSayisi.' il.';
  if (mb_strlen($__acik) > 158) {
      $__acik = mb_substr($__acik, 0, 156);
      $__acik = mb_substr($__acik, 0, mb_strrpos($__acik, ' ')).'…';
  }
@endphp
@section('meta_description', $__acik)
@section('og_image', seo_og_image($section))
@section('canonical', $adres)
@section('breadcrumb_jsonld')
  @include('themes._shared.partials.breadcrumb-jsonld', ['items' => [
      ['name' => $brand['name'], 'url' => brand_route('home')],
      ['name' => ($section['fiyat_seo_title'] ?? $section['seo_title'] ?? $section['title']).' Fiyatları', 'url' => brand_route('price-guide.national', ['sectionSlug' => $bolum])],
      ['name' => $baslik, 'url' => $adres],
  ]])
  @include('themes._shared.partials.faqpage-jsonld', ['questions' => $sss])
<script type="application/ld+json">
{!! json_encode([
  '@@context' => 'https://schema.org',
  '@type' => 'Article',
  'headline' => $baslik,
  'description' => $bulgular[0],
  'datePublished' => '2026-12-16',
  'dateModified' => now()->toDateString(),
  'inLanguage' => 'tr-TR',
  'mainEntityOfPage' => $adres,
  'author' => ['@type' => 'Organization', 'name' => $brand['name'], 'url' => $site],
  'publisher' => ['@type' => 'Organization', 'name' => $brand['name'], 'url' => $site],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
<script type="application/ld+json">
{!! json_encode([
  '@@context' => 'https://schema.org',
  '@type' => 'Dataset',
  'name' => $baslik,
  'description' => implode(' ', $bulgular),
  'url' => $adres,
  'dateModified' => now()->toDateString(),
  'temporalCoverage' => (string) $yil,
  'spatialCoverage' => ['@type' => 'Place', 'name' => 'Türkiye'],
  'creator' => ['@type' => 'Organization', 'name' => $brand['name'], 'url' => $site],
  'isAccessibleForFree' => true,
  // 30 Aralık 2026: Search Console "license alanı eksik" uyarısı - sitenin kullanım şartları sayfası gösterilir.
  'license' => $site.'/sayfa/kullanim-sartlari',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endsection
@section('content')
<div class="max-w-6xl mx-auto px-4 py-10">
  <div class="text-xs font-black text-primary mb-2">Fiyat Raporu · Türkiye geneli</div>
  <h1 class="text-3xl font-black text-gray-950 mb-2">{{ $baslik }}</h1>
  <p class="text-sm text-gray-500 mb-6">Yayın: 16 Aralık 2026 · Son güncelleme: {{ $guncel }} · Hazırlayan: {{ $brand['name'] }}</p>

  <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100 mb-8">
    <h2 class="font-black text-xl mb-3">Öne çıkan bulgular</h2>
    <ul class="text-sm text-gray-800" style="list-style:disc;padding-left:20px;display:grid;gap:6px;">
      @foreach($bulgular as $b)
        <li>{{ $b }}</li>
      @endforeach
    </ul>
  </div>

  @if($piyasaGenel && $piyasaIller->isNotEmpty())
    <h2 class="font-black text-xl mb-2">İllere göre özel kreş ve anaokulu aylık ücretleri ({{ $piyasaAy }})</h2>
    <p class="text-sm text-gray-600 mb-3">{{ $sayi($piyasaGenel['n']) }} özel okulun çevrimiçi ilan ettiği aylık ücretlerden derlenmiştir; aralık verilmişse ortası alınmıştır. "Çoğu" sütunu okulların ortadaki yarısını gösterir. En az 5 okulun ücret ilan ettiği iller listelenmiştir.</p>
    <div class="mb-10" style="overflow-x:auto;">
      <table class="text-sm" style="width:100%;border-collapse:collapse;">
        <thead><tr style="text-align:left;border-bottom:2px solid #e5e7eb;">
          <th style="padding:8px;">İl</th><th style="padding:8px;">Okul</th><th style="padding:8px;">Ortalama</th><th style="padding:8px;">Çoğu</th><th style="padding:8px;">En düşük – en yüksek</th>
        </tr></thead>
        <tbody>
          @foreach($piyasaIller as $slug => $r)
            <tr style="border-bottom:1px solid #f1f5f9;">
              <td style="padding:8px;"><a href="{{ brand_route('price-guide.show', ['sectionSlug' => $bolum, 'citySlug' => $slug]) }}" class="font-bold text-gray-900 hover:text-primary">{{ $sehirAdlari[$slug]->name ?? $slug }}</a></td>
              <td style="padding:8px;">{{ $r['n'] }}</td>
              <td style="padding:8px;font-weight:700;">{{ $tl($r['ort']) }}</td>
              <td style="padding:8px;">{{ $tl($r['alt']) }} – {{ $tl($r['ust']) }}</td>
              <td style="padding:8px;">{{ $tl($r['en_az']) }} – {{ $tl($r['en_cok']) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif

  @if($resmiYasli)
    <h2 class="font-black text-xl mb-2">Resmi özel huzurevi ücret aralıkları ({{ $resmiYil }}, aylık, KDV hariç)</h2>
    <div class="mb-10" style="overflow-x:auto;">
      <table class="text-sm" style="width:100%;border-collapse:collapse;">
        <thead><tr style="text-align:left;border-bottom:2px solid #e5e7eb;">
          <th style="padding:8px;">İl</th><th style="padding:8px;">Taban</th><th style="padding:8px;">Tavan</th><th style="padding:8px;">Kaynak</th>
        </tr></thead>
        <tbody>
          @foreach($resmiYasli as $slug => $r)
            <tr style="border-bottom:1px solid #f1f5f9;">
              <td style="padding:8px;"><a href="{{ brand_route('price-guide.show', ['sectionSlug' => $bolum, 'citySlug' => $slug]) }}" class="font-bold text-gray-900 hover:text-primary">{{ $sehirAdlari[$slug]->name ?? $slug }}</a></td>
              <td style="padding:8px;">{{ $tl($r['taban']) }}</td>
              <td style="padding:8px;">{{ $tl($r['tavan']) }}</td>
              <td style="padding:8px;">@if(! empty($r['url']))<a href="{{ $r['url'] }}" rel="nofollow noopener" target="_blank" class="text-primary hover:underline">{{ $r['kaynak'] }}</a>@else{{ $r['kaynak'] }}@endif</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif

  @if($meb && $bolum === 'rehabilitasyon')
    <h2 class="font-black text-xl mb-2">Devlet desteği: MEB özel eğitim ({{ $resmiYil }})</h2>
    <p class="text-sm text-gray-700 mb-10">Özel eğitim raporu olan bireyler için MEB, izinli özel eğitim ve rehabilitasyon merkezlerine ayda {{ $meb['bireysel_saat'] }} saat bireysel eğitimde <b>{{ $tl($meb['bireysel']) }}</b>, {{ $meb['grup_saat'] }} saat grup eğitiminde <b>{{ $tl($meb['grup']) }}</b> öder (KDV hariç). Kaynak: {{ $meb['kaynak'] }}.</p>
  @endif

  <h2 class="font-black text-xl mb-2">İllere göre kurum sayısı ve aile puanı</h2>
  <p class="text-sm text-gray-600 mb-3">{{ $brand['name'] }} üzerinde yayında olan kurumlar ({{ $guncel }}). Aile puanı, kurumların aldığı puanların il ortalamasıdır.</p>
  <div class="mb-10" style="overflow-x:auto;">
    <table class="text-sm" style="width:100%;border-collapse:collapse;">
      <thead><tr style="text-align:left;border-bottom:2px solid #e5e7eb;">
        <th style="padding:8px;">İl</th><th style="padding:8px;">Kurum</th><th style="padding:8px;">Aile puanı</th>
      </tr></thead>
      <tbody>
        @foreach(collect($iller)->take(30) as $i)
          <tr style="border-bottom:1px solid #f1f5f9;">
            <td style="padding:8px;"><a href="{{ brand_route('price-guide.show', ['sectionSlug' => $bolum, 'citySlug' => $i['slug']]) }}" class="font-bold text-gray-900 hover:text-primary">{{ $i['ad'] }}</a></td>
            <td style="padding:8px;">{{ $sayi($i['kurum']) }}</td>
            <td style="padding:8px;">{{ $i['puan'] ? '★ '.number_format($i['puan'], 1, ',', '.') : '—' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    @if($ilSayisi > 30)
      <p class="text-sm text-gray-600 mt-2">Diğer {{ $ilSayisi - 30 }} il için <a href="{{ brand_route('price-guide.national', ['sectionSlug' => $bolum]) }}" class="text-primary font-bold hover:underline">ülke geneli fiyat rehberine</a> bakın.</p>
    @endif
  </div>

  <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100 mb-6">
    <h2 class="font-black text-lg mb-2">Yöntem</h2>
    <p class="text-sm text-gray-700">Bu raporda yalnız kaynağı belli rakamlar kullanılmıştır: resmi kurumların yayımladığı ücret tarifeleri, okul ve kurumların çevrimiçi ilan ettiği ücretler ve {{ $brand['name'] }} veritabanındaki kurum, ücret ve aile puanı kayıtları. Tahmini ya da tek kuruma dayanan ortalama yazılmamıştır. Ücretler oda tipi, bakım ihtiyacı, yaş grubu, seans sayısı ve dahil olan hizmetlere göre kurumdan kuruma değişir; kesin ücret için kurumla görüşülmelidir. Rapor, veriler yenilendikçe güncellenir.</p>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100 mb-8">
    <h2 class="font-black text-lg mb-2">Kaynak gösterme</h2>
    <p class="text-sm text-gray-700">Bu rapordaki verileri haber, yazı veya araştırmalarınızda kaynak göstererek kullanabilirsiniz:</p>
    <p class="text-sm text-gray-900 font-bold mt-2" style="background:#f8fafc;border-radius:8px;padding:10px 12px;">{{ $atif }}</p>
  </div>

  <div class="mb-6">
    <h2 class="font-black text-xl mb-3">Sık sorulan sorular</h2>
    @foreach($sss as [$q, $a])
      <div class="mb-3">
        <div class="font-bold text-gray-900">{{ $q }}</div>
        <p class="text-gray-600 text-sm mt-1">{{ $a }}</p>
      </div>
    @endforeach
  </div>
  <p class="text-sm"><a href="{{ brand_route('price-guide.national', ['sectionSlug' => $bolum]) }}" class="text-primary font-bold hover:underline">{{ ($section['fiyat_seo_title'] ?? $section['seo_title'] ?? $section['title']) }} fiyatları: ilinizi seçin, ücretsiz fiyat isteyin →</a></p>
</div>
@endsection
