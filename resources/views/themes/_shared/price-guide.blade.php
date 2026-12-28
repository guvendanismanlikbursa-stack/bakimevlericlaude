@extends('layouts.brand')
@php
  // 26 Agustos 2026: kullanicinin talebi - "bakimevi fiyatlari" gibi
  // gercek arama terimleri icin bkz. config/brands.php seo_title alani
  // ("Bakimevi", "Kres" vb.) - $section['title'] ("Yasli Bakim" gibi)
  // kimsenin aramadigi bir terim. bkz. location-guide.blade.php ayni
  // tarihli/mantikli duzeltme.
  // 23 Kasım 2026: fiyat sayfasına özel konu adı (bkz. config/brands.php fiyat_seo_title).
  $bolumKonu = $section['fiyat_seo_title'] ?? $section['seo_title'] ?? $section['title'];
  $topicTitle = $category->name ?? $bolumKonu;
  // 10 Aralık 2026: "gündüz bakım evi" araması bu kategoriye düşüyor ama başlıkta geçmiyordu (Search Console).
  if (($category->slug ?? null) === 'cocuk-bakim-merkezi') {
      $topicTitle = 'Gündüz Bakımevi';
  }
  $placeTitle = ($districtName ?? null) ? $city->name.' / '.$districtName : $city->name;
  $breadcrumbItems = [
      ['name' => $brand['name'], 'url' => brand_route('home')],
      // 18 Kasım 2026: ülke geneli fiyat sayfası (bkz. price-guide-national.blade.php) yol izine eklendi.
      ['name' => $bolumKonu.' Fiyatları', 'url' => brand_route('price-guide.national', ['sectionSlug' => $section['slug']])],
      ['name' => $city->name.' '.$bolumKonu.' Fiyatları', 'url' => brand_route('price-guide.show', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug])],
  ];
  if ($category) {
      $breadcrumbItems[] = ['name' => $category->name.' Fiyatları', 'url' => brand_route('price-guide.category', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'categorySlug' => $category->slug])];
  }
  if ($districtName ?? null) {
      $breadcrumbItems[] = ['name' => $districtName, 'url' => url()->current()];
  }

  // 13 Ekim 2026: kullanicinin talebi - pazar arastirmasinda tespit edilen,
  // sik aranan ama platformda karsiligi olmayan uzun kuyruklu ifadeler
  // ("calisan anne kres destegi", "7/24 hemsireli yasli bakim evi") -
  // location-guide.blade.php'deki AYNI mantik, bolume ozel GERCEK bilgi.
  $extraFaq = [];
  if ($section['slug'] === 'cocuk') {
      $extraFaq[] = [
          $placeTitle.' bölgesinde çalışan anne/baba için kreş desteği var mı?',
          'Bazı belediyeler ve işletmeler çalışan ebeveynler için kreş desteği/indirimi sunabilir; bu, kurumdan kuruma ve dönemden döneme değişir. '.$placeTitle.' bölgesindeki kurumlarla doğrudan görüşerek güncel kreş desteği ve erken kayıt fırsatlarını öğrenebilirsiniz.',
      ];
  } elseif ($section['slug'] === 'yasli-bakim') {
      $extraFaq[] = [
          $placeTitle.' bölgesinde 7/24 hemşireli yaşlı bakım evi var mı?',
          $placeTitle.' bölgesindeki kurumların çoğu 7/24 hemşire/bakım personeli desteği sunar; Alzheimer/demans veya yatalak hasta bakımı gibi özel ihtiyaçlar için bu hizmetin kapsamını kuruma doğrudan sormanızı öneririz.',
      ];
  }
  $faqPreview = [...$extraFaq, ...(site_section_content($brand['slug'], $section['slug'])['faq_preview'] ?? [])];
@endphp
{{-- 18 Kasım 2026: kullanıcının talebi - "maksimum tıklama". Başlıkta yıl + kurum sayısı (aramada göze çarpan,
     her ile özgü bilgi), açıklamada ilin gerçek rakamları. Uydurma fiyat yok: yalnız kurumların girdiği ücret ve resmi rakam. --}}
@php
  $fYil = now()->year;
  $fSayi = number_format($stats['total'], 0, ',', '.');
  // 18 Kasım 2026: kullanıcının kararı - kreş/anaokulu için çevrimiçi ilan edilmiş aylık ücretlerin il/ilçe özeti.
  $piyasa = ($section['slug'] ?? null) === 'cocuk' && (! $category || $category->brand_scope === 'cocuk-bakim')
      ? piyasa_ucreti($city->slug, $districtName ?? null, $city->name) : null;
  $pTl = fn ($v) => number_format((float) $v, 0, ',', '.').' TL';
  if ($piyasa) {
      $extraFaq = array_merge([[
          $placeTitle.' '.mb_strtolower($topicTitle).' fiyatları '.$fYil.' ne kadar?',
          ($piyasa['kapsam'] === 'il' && ($districtName ?? null) ? $city->name.' genelinde ' : $piyasa['yer'].' bölgesinde ').'özel anaokulu ve kreşlerin aylık ücreti ortalama '.$pTl($piyasa['ort']).'; okulların çoğu '.$pTl($piyasa['alt']).' ile '.$pTl($piyasa['ust']).' arasında ücret alıyor ('.$piyasa['n'].' okulun ilan ettiği ücretlerden). Ücret; yaş grubu, tam/yarım gün, yemek ve servis dahil olup olmamasına göre değişir.',
      ]], $extraFaq);
      $faqPreview = [...$extraFaq, ...(site_section_content($brand['slug'], $section['slug'])['faq_preview'] ?? [])];
  }
@endphp
@php
  // 2 Aralık 2026 (SEO fırsatları): "0 2 yaş kreş fiyatları", "0 3 yaş kreş fiyatları", "bursa 0 2 yaş kreş fiyatları"
  // ayda yüzlerce kez aranıyor, karşılayan bölüm yoktu. Yaşa göre RAKAM verisi yok - uydurma ücret yazılmaz; yalnız
  // resmi yaş grupları (ASHB kreş 0-24 ay / gündüz bakımevi 25-66 ay - Özel Kreş ve Gündüz Bakımevlerinin Kuruluş ve İşleyiş Esasları Hakkında Yönetmelik md.4, RG 27.12.2025/33120 sürümü; MEB anaokulu 3 yaştan itibaren) ve ücreti
  // belirleyen gerçek etkenler anlatılır. Görünür bölüm + SSS (FAQ şeması görünür içerikle aynı).
  $yasBolumu = ($section['slug'] ?? null) === 'cocuk' && (! $category || $category->brand_scope === 'cocuk-bakim');
  if ($yasBolumu) {
      $faqPreview = [...$faqPreview,
          [$placeTitle.' 0-2 yaş kreş fiyatları neden daha yüksek?',
           '0–2 yaş (bebek) grubunda bakıcı başına düşen çocuk sayısı daha az tutulduğu için kreşlerin çoğu bu yaş grubundan 3 yaş ve üzerine göre daha yüksek ücret alır. Bu yaşı her kurum kabul etmez: Aile ve Sosyal Hizmetler Bakanlığı mevzuatına göre kreşler 0–24 aylık, gündüz bakımevleri 25–66 aylık çocuklara hizmet verir (çoğu kurum ikisini birlikte "kreş ve gündüz bakımevi" olarak sunar); MEB\'e bağlı anaokulları ise genellikle 3 yaşından itibaren kayıt yapar.'],
          [$placeTitle.' 0-3 yaş kreş fiyatını neler belirler?',
           'Tam gün ya da yarım gün olması, yemek ve servisin ücrete dahil olup olmadığı, yabancı dil ve branş dersleri, kayıt ve materyal ücreti, kardeş indirimi ve peşin ödeme indirimi aylık ücreti belirleyen başlıca etkenlerdir. Teklif isterken çocuğunuzun yaşını ve ihtiyacınız olan saatleri belirtirseniz kurum size net ücret verebilir.'],
      ];
  }
@endphp
@php
  // 10 Aralık 2026 (kullanıcı onayı, Search Console): il kreş fiyat sayfaları 3-4. sırada çıkıp neredeyse hiç tıklanmıyordu
  // ("bursa kreş fiyatları" 90 günde 950 gösterim / 1 tıklama). Başlıkta ortalama rakam yerine aranan ifadeler (0-2 yaş, ilçe ilçe);
  // rakamlar sayfada aynen durur. Ülke geneli sayfa (iyi tıklanıyor) değişmedi. Sonuç 2-3 hafta sonra ölçülecek.
  if ($yasBolumu) {
      $__ilce = (bool) ($districtName ?? null);
      // 28 Aralık 2026 (SEO fırsatları, kullanıcı "hepsini yap"): il başlığında rakam yoktu; "istanbul kreş fiyatları" 8. sırada 0 tıklama.
      // Ülke geneli sayfa (başlıkta rakam var) en çok tıklanan sayfa. 10 Aralık'taki "ortalama" yerine aralık + 0-3 yaş birlikte.
      // İlçe: "zeytinburnu kreş", "yenimahalle kreş" gibi liste aramaları 18-34. sıradaydı - başlık "{İlçe} Kreşleri ve Fiyatları".
      // İlçede yalnız ilçeye ait piyasa verisi varsa aralık yazılır (il geneli rakam ilçe başlığına yazılmaz).
      $__aralik = $piyasa ? number_format((float) $piyasa['alt'], 0, ',', '.').'–'.number_format((float) $piyasa['ust'], 0, ',', '.').' TL' : null;
      $__ilceAralik = $__ilce && $piyasa && $piyasa['kapsam'] !== 'il' ? $__aralik : null;
      $__kreBaslik = $__ilce
          ? $districtName.' '.kurum_turu_cogul($topicTitle).' ve Fiyatları '.$fYil.': '.$fSayi.' Kurum'.($__ilceAralik ? ', Aylık '.$__ilceAralik : '')
          : ($__aralik
              ? $placeTitle.' '.$topicTitle.' Fiyatları '.$fYil.': Aylık '.$__aralik.', 0-3 Yaş'
              : $placeTitle.' '.$topicTitle.' Fiyatları '.$fYil.': 0-2 Yaş ve İlçe İlçe Ücretler');
      // Şablon açıklamayı 158 karakterde keser: önemli bilgi başta.
      $__kreAciklama = $placeTitle.' '.mb_strtolower($topicTitle).' fiyatları '.$fYil.': '.$fSayi.' kurumun aylık ücreti'.($__ilce ? '' : ' ilçe ilçe')
          .($piyasa ? '; çoğu '.$pTl($piyasa['alt']).' – '.$pTl($piyasa['ust']).' arası' : '')
          // 15 Aralık 2026 (SEO fırsatları): "kreş ücretleri" ve "0-3 yaş kreş fiyatları" aramaları da karşılansın.
          .'. 0-2 ve 0-3 yaş kreş ücretleri, ücretsiz fiyat isteyin.';
  }
@endphp
@php
  $__resmi = ($section['slug'] ?? null) === 'yasli-bakim' ? config('resmi_ucretler.yasli_bakim.'.$city->slug) : null;
  // 15 Aralık 2026 (SEO fırsatları): bkz. config/brands.php fiyat_kisa_baslik - kategorisiz il/ilçe sayfasında kısa başlık.
  $__kisa = ! $category ? ($section['fiyat_kisa_baslik'] ?? null) : null;
  // 28 Aralık 2026 (SEO fırsatları, kullanıcı "hepsini yap"): başlıkta rakam - huzurevinde resmi tarife aralığı, diğerlerinde
  // ücretini giren en az 3 kurumun ortalaması. İlçe sayfası "{İlçe} Huzurevleri ve Fiyatları" ("etimesgut huzurevi" gibi aramalar).
  $__rakam = $__resmi
      ? 'Aylık '.number_format($__resmi['taban'], 0, ',', '.').'–'.number_format($__resmi['tavan'], 0, ',', '.').' TL'
      : ($stats['priced_count'] >= 3 ? 'Ort. '.$pTl($stats['avg_min']) : null);
  $__konuKisa = $__kisa ?: $topicTitle;
  if ($districtName ?? null) {
      $__baslik = $districtName.' '.kurum_turu_cogul($__konuKisa).' ve Fiyatları '.$fYil.($stats['total'] > 0 ? ': '.$fSayi.' Kurum' : '');
  } else {
      $__baslik = $placeTitle.' '.$__konuKisa.' Fiyatları '.$fYil
          .($piyasa ? ': Aylık Ortalama '.$pTl($piyasa['ort'])
              : ($__rakam ? ': '.$__rakam.($stats['total'] > 0 ? ', '.$fSayi.' Kurum' : '')
                  : ($stats['total'] > 0 ? ': '.$fSayi.' Kurum, Ücretler ve Yorumlar' : '')));
  }
@endphp
{{-- 28 Aralık 2026 (Search Console): ?page=2… liste sayfaları ilk sayfayla aynı başlıkla dizine giriyor, aynı aramada
     onlarca kopya olarak asıl sayfayla yarışıyordu (ör. "bursa kreş fiyatları": 36 sayfa). 2. sayfadan itibaren noindex,follow
     (kurum bağlantıları izlenmeye devam eder) ve başlığa sayfa numarası. --}}
@php
  $__sayfaNo = max(1, (int) request()->query('page', 1));
@endphp
@section('title', ($yasBolumu ? $__kreBaslik : $__baslik).($__sayfaNo > 1 ? ' – Sayfa '.$__sayfaNo : ''))
{{-- 28 Aralık 2026 (SEO fırsatları): bölümün kopyası sayılan kategori sayfası (asıl adres il/ilçe sayfası) Google'da
     asıl sayfayla aynı aramada ayrı ayrı çıkıyordu ("huzurevi fiyatları" İstanbul: iki sayfa 11-16. sırada, "ayaş fizik
     tedavi ücretleri": iki sayfa). Canonical tek başına dinlenmediği için noindex,follow; sayfa açık, bağlantılar izlenir. --}}
@if($__sayfaNo > 1 || ($category && fiyat_kategori_kopyasi($section, $category->slug)))
  @section('robots_meta', 'noindex,follow')
@endif
@section('og_title', $placeTitle.' '.$topicTitle.' Fiyatları '.$fYil)
@section('meta_description', $yasBolumu ? $__kreAciklama : ($__resmi
  ? $placeTitle.' huzurevi fiyatları '.config('resmi_ucretler.yil').': resmi aylık ücret '.number_format($__resmi['taban'], 0, ',', '.').' – '.number_format($__resmi['tavan'], 0, ',', '.').' TL (KDV hariç). Huzur evi ve yaşlı bakım evi ücretleri'.($stats['total'] > 0 ? ', '.$fSayi.' kurum' : '').'; ücretsiz fiyat isteyin.'
  : $placeTitle.' '.mb_strtolower($topicTitle).' fiyatları '.$fYil.': '
    .($piyasa ? 'aylık ortalama '.$pTl($piyasa['ort']).', çoğu '.$pTl($piyasa['alt']).' – '.$pTl($piyasa['ust']).' arası. ' : '')
    .$fSayi.' kurum'
    .(! $piyasa && $stats['priced_count'] > 0 ? ', girilen ücretlerde ortalama '.number_format($stats['avg_min'], 0, ',', '.').' TL' : '')
    .(($stats['ort_puan'] ?? null) ? ', aile puanı ortalaması '.number_format($stats['ort_puan'], 1, ',', '.') : '')
    .'. İlçelere göre karşılaştırın, ücretsiz fiyat isteyin.'))
@section('og_image', seo_og_image($section))
{{-- 9 Kasım 2026: bölümün sahibi başka siteyse asıl adres orası (bkz. bolum_sahibi_url). --}}
{{-- 23 Kasım 2026: bölümün ana kategorisinin sayfası, bölüm sayfasının kopyası - asıl adres bölüm sayfası
     (sahibi başka siteyse o sitedeki bölüm sayfası; zincir canonical olmasın). bkz. config/brands.php ana_kategori. --}}
@php
  $__anaKopya = $category && fiyat_kategori_kopyasi($section, $category->slug);
  $__sahipUrl = bolum_sahibi_url($section['slug'] ?? null);
  if ($__anaKopya) {
      $__yol = parse_url(brand_route('price-guide.show', array_filter(['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'districtSlug' => ($districtName ?? null) ? \Illuminate\Support\Str::slug($districtName) : null])), PHP_URL_PATH);
      $__yol = '/'.ltrim(preg_replace('#^/?site/[^/]+/?#', '', (string) $__yol), '/');
      $__sahipUrl = 'https://'.bolum_sahibi_host($section['slug'] ?? null).$__yol;
  }
@endphp
@if($__sahipUrl)
  @section('canonical', $__sahipUrl)
@endif
{{-- 12 Ekim 2026: kullanicinin acik talebi - "fiyat soranlara siteler
     cikmali 3 sitede de". Daha once bir markanin KENDI bolumu disindaki
     fiyat rehberi sayfalari kopya icerik riskine karsi noindex idi (bkz.
     location-guide.blade.php'deki AYNI kural, o sayfa icin DEGISTIRILMEDI).
     Kullanicinin bilerek verdigi karar: fiyat sayfalarinda kopya icerik
     riskini gozardi edip her 3 markanin da "X fiyatlari" aramalarinda
     gorunmesi tercih edildi. --}}
@section('breadcrumb_jsonld')
  @include('themes._shared.partials.breadcrumb-jsonld', ['items' => $breadcrumbItems])
  @include('themes._shared.partials.itemlist-jsonld', ['facilities' => $facilities])
  @include('themes._shared.partials.faqpage-jsonld', ['questions' => $faqPreview])
@endsection
@section('content')
<div class="max-w-6xl mx-auto px-4 py-10">
  <div class="text-xs font-black text-primary mb-2">Ücret Rehberi</div>
  {{-- 28 Aralık 2026 (SEO fırsatları): ilçe sayfası "{İlçe} Kreşleri" gibi liste aramalarını da karşılasın. --}}
  <h1 class="text-3xl font-black text-gray-950 mb-2">@if($districtName ?? null){{ $placeTitle }} {{ kurum_turu_cogul($yasBolumu ? $topicTitle : $__konuKisa) }} ve Fiyatları {{ $fYil }}@else{{ $placeTitle }} {{ $topicTitle }} Fiyatları {{ $fYil }}@endif</h1>
  {{-- 28 Aralık 2026 (SEO fırsatları): en çok tıklanan "kreş fiyatları" araması il sayfalarına dağılıyor; ülke geneli sayfa
       10. sıradaydı. Her il/ilçe sayfasından ülke geneli sayfaya açık metinli bağlantı. --}}
  <p class="text-sm mb-3"><a href="{{ brand_route('price-guide.national', ['sectionSlug' => $section['slug']]) }}" class="text-primary font-bold underline">Türkiye geneli {{ mb_strtolower($bolumKonu) }} fiyatları {{ $fYil }} →</a></p>
  <p class="text-sm text-gray-500 mb-3">Son güncelleme: {{ now()->locale('tr')->translatedFormat('j F Y') }}@if($stats['ort_puan'] ?? null) · {{ $stats['puanli'] }} kurumun aile puanı ortalaması ★ {{ number_format($stats['ort_puan'], 1, ',', '.') }}@endif</p>
  <p class="text-sm text-gray-500 mb-3">{{ $placeTitle }} bölgesinde yayında olan {{ $stats['total'] }} {{ $topicTitle }} kurumunun fiyat özeti. Fiyatlar kurumlar tarafından girilir, kesin ücret için kuruma teklif talebi gönderin.</p>
  @php
    // 16 Aralık 2026: kısa cevap (bkz. partials/fiyat-kisa-cevap). Yalnız sayfada gösterilen gerçek rakamlar.
    $__ay = now()->locale('tr')->translatedFormat('F Y');
    $__kisaCevap = null;
    if ($piyasa) {
        $__kisaCevap = ($piyasa['kapsam'] === 'il' && ($districtName ?? null) ? $city->name.' genelinde' : $piyasa['yer'].' bölgesinde').' özel kreş ve anaokullarının aylık ücreti ortalama '.$pTl($piyasa['ort']).'; okulların çoğu '.$pTl($piyasa['alt']).' ile '.$pTl($piyasa['ust']).' arasında ücret alıyor ('.$piyasa['n'].' okulun ilan ettiği ücretlerden, '.\Illuminate\Support\Carbon::parse((config('piyasa_ucretleri.tarih') ?: now()->format('Y-m')).'-01')->locale('tr')->translatedFormat('F Y').').';
    } elseif ($__resmi) {
        $__kisaCevap = $city->name.' için '.config('resmi_ucretler.yil').' resmi tarifesine göre özel huzurevi ve yaşlı bakım merkezlerinin aylık ücreti '.$pTl($__resmi['taban']).' – '.$pTl($__resmi['tavan']).' arasındadır (KDV hariç, Valilik ücret tespit komisyonu). Kesin ücret oda tipine ve bakım ihtiyacına göre değişir; '.$placeTitle.' bölgesinde '.$fSayi.' kurum listeleniyor.';
    } elseif ($stats['priced_count'] >= 3) {
        $__kisaCevap = $placeTitle.' bölgesinde ücretini giren '.$stats['priced_count'].' '.mb_strtolower($topicTitle).' kurumunun başlangıç ücreti ortalaması '.$pTl($stats['avg_min']).' ('.$__ay.'). Ücret ilçe ve hizmet kapsamına göre değişir.';
    }
  @endphp
  @include('themes._shared.partials.fiyat-kisa-cevap', ['metin' => $__kisaCevap])
  @if(!empty($guideContent['intro']))
    <p class="text-sm text-gray-700 font-semibold mb-3">{{ $guideContent['intro'] }}</p>
  @endif
  @if($category && !empty($category->seo_description))
    <p class="text-sm text-gray-600 mb-4">{{ $category->seo_description }}</p>
  @endif
  {{-- 23 Kasım 2026 (SEO fırsatları): "bursa kreş", "bebek kreşi" gibi liste aramaları genel /kurumlar sayfasına
       düşüyordu; il/ilçe liste sayfasına (rehber) açık metinli iç bağlantı. --}}
  @php $__listeAd = kurum_turu_cogul($category->name ?? ($section['seo_title'] ?? $section['title'])); @endphp
  <p class="text-sm mb-8"><a href="{{ $category && ! $__anaKopya ? brand_route('location-guide.category', array_filter(['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'categorySlug' => $category->slug, 'districtSlug' => ($districtName ?? null) ? \Illuminate\Support\Str::slug($districtName) : null])) : brand_route('location-guide.show', array_filter(['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'districtSlug' => ($districtName ?? null) ? \Illuminate\Support\Str::slug($districtName) : null])) }}" class="text-primary font-bold hover:underline">📋 {{ $placeTitle }} {{ $__listeAd }}: tüm liste, yorumlar ve iletişim →</a></p>

  @if($piyasa)
    {{-- 18 Kasım 2026: kreş/anaokulu aylık ücret özeti (bkz. config/piyasa_ucretleri.php). --}}
    <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100 mb-6">
      <div class="text-xs text-gray-500">{{ $piyasa['kapsam'] === 'il' && ($districtName ?? null) ? $city->name.' geneli' : $piyasa['yer'] }} · özel anaokulu ve kreş aylık ücretleri ({{ \Illuminate\Support\Carbon::parse((config('piyasa_ucretleri.tarih') ?: now()->format('Y-m')).'-01')->locale('tr')->translatedFormat('F Y') }})</div>
      <div class="text-2xl font-black mt-1">Ortalama {{ $pTl($piyasa['ort']) }} <span class="text-sm font-semibold text-gray-500">/ ay</span></div>
      <div class="text-sm text-gray-700 mt-1">Okulların çoğu <b>{{ $pTl($piyasa['alt']) }} – {{ $pTl($piyasa['ust']) }}</b> arasında ücret alıyor.</div>
      <p class="text-sm text-gray-600 mt-2">{{ $piyasa['n'] }} özel okulun çevrimiçi ilan ettiği aylık ücretlerden derlenmiştir (aralık verilmişse ortası alınmıştır). Ücret; yaş grubu, tam/yarım gün, yemek ve servis dahil olup olmamasına göre değişir. Kesin ücret için aşağıdaki kurumlardan ücretsiz teklif isteyin.</p>
    </div>
  @endif
  @if($yasBolumu)
    <div style="margin:0 0 18px;">@include('themes._shared.partials.en-yakin-kurum', ['bolum' => 'cocuk', 'etiket' => 'Kreşleri'])</div>
    @include('themes._shared.partials.kres-yas-gruplari', ['yer' => $placeTitle])
  @endif
  @if($sectionCategories->isNotEmpty())
    <div class="flex flex-wrap gap-2 mb-8">
      <a href="{{ brand_route('price-guide.show', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug]) }}" class="rounded-lg px-3 py-2 text-xs font-bold {{ ! $category ? 'bg-primary text-white' : 'bg-gray-50 border border-gray-100 text-gray-700' }}">{{ isset($section['seo_scopes']) ? $bolumKonu : 'Tümü' }}</a>
      @foreach($sectionCategories as $sectionCategory)
        <a href="{{ brand_route('price-guide.category', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'categorySlug' => $sectionCategory->slug]) }}" class="rounded-lg px-3 py-2 text-xs font-bold {{ $category?->id === $sectionCategory->id ? 'bg-primary text-white' : 'bg-gray-50 border border-gray-100 text-gray-700' }}">{{ $sectionCategory->name }}</a>
      @endforeach
    </div>
  @endif

  @if(! empty($ilceDagilim))
    {{-- 18 Kasım 2026: her ile özgü gerçek veri - ilçelere göre kurum sayısı, girilmiş ücret, puan; ilçe fiyat sayfasına bağlanır. --}}
    <div class="mb-8">
      <h2 class="font-black text-xl mb-3">İlçelere Göre {{ $city->name }} {{ $topicTitle }} Fiyatları</h2>
      <div style="display:grid;gap:8px;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));">
        @foreach($ilceDagilim as $ilce)
          <a href="{{ $category ? brand_route('price-guide.category', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'categorySlug' => $category->slug, 'districtSlug' => Str::slug($ilce['ad'])]) : brand_route('price-guide.show', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'districtSlug' => Str::slug($ilce['ad'])]) }}" class="bg-white rounded-xl shadow-sm border border-gray-100" style="display:block;padding:10px 12px;">
            <div class="font-black text-gray-950 text-sm">{{ $ilce['ad'] }}</div>
            <div class="text-xs text-gray-600" style="margin-top:2px;">{{ $ilce['kurum'] }} kurum @if($piyasa && ($pi = piyasa_ucreti($city->slug, $ilce['ad'])) && $pi['kapsam'] === 'ilce') · ort. {{ number_format($pi['ort'], 0, ',', '.') }} TL/ay @endif @if(! $piyasa && $ilce['ort_fiyat']) · ort. {{ number_format($ilce['ort_fiyat'], 0, ',', '.') }} TL @endif @if($ilce['puan'])· ★ {{ number_format($ilce['puan'], 1, ',', '.') }}@endif</div>
          </a>
        @endforeach
      </div>
    </div>
  @elseif(($nearDistricts ?? collect())->isNotEmpty())
    <div class="mb-8">
      <div class="text-xs font-black text-gray-500 mb-2">Yakın ilçe fiyat rehberleri</div>
      <div class="flex flex-wrap gap-2">
        @foreach($nearDistricts as $district)
          <a href="{{ $category ? brand_route('price-guide.category', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'categorySlug' => $category->slug, 'districtSlug' => Str::slug($district)]) : brand_route('price-guide.show', ['sectionSlug' => $section['slug'], 'citySlug' => $city->slug, 'districtSlug' => Str::slug($district)]) }}" class="rounded-lg bg-gray-50 border border-gray-100 px-3 py-2 text-xs font-bold text-gray-700 hover:shadow-sm">{{ $district }}</a>
        @endforeach
      </div>
    </div>
  @endif

  {{-- 9 Kasım 2026 (kullanıcı onayı): yalnızca resmi, kaynağı belli ücret bilgisi (bkz. config/resmi_ucretler.php). --}}
  @php
    $resmiYil = config('resmi_ucretler.yil');
    $resmiYasli = ($section['slug'] ?? null) === 'yasli-bakim' ? config('resmi_ucretler.yasli_bakim.'.$city->slug) : null;
    $mebGoster = ($section['slug'] ?? null) === 'rehabilitasyon' || ($category && $category->brand_scope === 'ozel-egitim');
    $meb = config('resmi_ucretler.meb_ozel_egitim');
    $tl = fn ($v) => number_format((float) $v, 0, ',', '.').' TL';
  @endphp
  @if(($section['slug'] ?? null) === 'yasli-bakim')
    <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100 mb-6">
      <div class="text-xs text-gray-500">{{ $city->name }} resmi ücret aralığı ({{ $resmiYil }})</div>
      @if($resmiYasli)
        <div class="text-2xl font-black mt-1">{{ $tl($resmiYasli['taban']) }} – {{ $tl($resmiYasli['tavan']) }} <span class="text-sm font-semibold text-gray-500">/ ay, KDV hariç</span></div>
        <p class="text-sm text-gray-600 mt-2">{{ $city->name }} Valiliği ücret tespit komisyonunun {{ $resmiYil }} kararına göre özel huzurevi ve yaşlı bakım merkezlerinde aylık taban ve tavan ücret. Oda tipi ve bakım ihtiyacına göre kurumun ücreti bu aralıkta belirlenir; tavan ücret aşılamaz.
          Kaynak: <a href="{{ $resmiYasli['url'] }}" rel="nofollow noopener" target="_blank" style="text-decoration:underline">{{ $resmiYasli['kaynak'] }}</a></p>
      @else
        <p class="text-sm text-gray-600 mt-2">Özel huzurevi ve yaşlı bakım merkezi ücretleri her ilde Valilik ücret tespit komisyonunca taban–tavan olarak belirlenir. {{ $city->name }} için {{ $resmiYil }} tablosu kamuya açık olarak yayımlanmadığından burada rakam vermiyoruz; güncel ücreti aşağıdaki kurumlardan ücretsiz isteyebilirsiniz.</p>
      @endif
    </div>
  @endif
  @if($mebGoster && $meb)
    <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100 mb-6">
      <div class="text-xs text-gray-500">Devlet desteği – MEB özel eğitim ({{ $resmiYil }})</div>
      <div class="text-2xl font-black mt-1">{{ $tl($meb['bireysel']) }} <span class="text-sm font-semibold text-gray-500">/ ay bireysel eğitim, KDV hariç</span></div>
      <p class="text-sm text-gray-600 mt-2">Özel eğitim raporu olan bireyler için MEB, izinli özel eğitim ve rehabilitasyon merkezlerine ayda {{ $meb['bireysel_saat'] }} saat bireysel eğitimde {{ $tl($meb['bireysel']) }}, {{ $meb['grup_saat'] }} saat grup eğitiminde {{ $tl($meb['grup']) }} öder (KDV hariç). Bu kapsamı aşan ek seans ve hizmetlerin ücretini aile karşılar. Kaynak: {{ $meb['kaynak'] }}.</p>
    </div>
  @endif

  @if($stats['priced_count'] > 0)
    <div class="grid sm:grid-cols-3 gap-4 mb-10">
      <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100">
        <div class="text-xs text-gray-500">Ortalama Başlangıç Ücreti</div>
        <div class="text-2xl font-black mt-1">{{ number_format($stats['avg_min'], 0, ',', '.') }} TL</div>
      </div>
      <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100">
        <div class="text-xs text-gray-500">En Düşük</div>
        <div class="text-2xl font-black mt-1">{{ number_format($stats['min'], 0, ',', '.') }} TL</div>
      </div>
      <div class="bg-white rounded-xl shadow-sm p-5 border border-gray-100">
        <div class="text-xs text-gray-500">En Yüksek</div>
        <div class="text-2xl font-black mt-1">{{ number_format($stats['max'], 0, ',', '.') }} TL</div>
      </div>
    </div>

    @if(count($tierCounts))
      <div class="flex flex-wrap gap-2 mb-10">
        @foreach(['ekonomik' => ['🟢','Ekonomik','bg-green-100 text-green-800'], 'standart' => ['🔵','Standart','bg-blue-100 text-blue-800'], 'premium' => ['🟣','Premium','bg-purple-100 text-purple-800'], 'ultra_premium' => ['🟡','Ultra Premium','bg-amber-100 text-amber-800']] as $key => [$emoji, $label, $classes])
          @if(($tierCounts[$key] ?? 0) > 0)
            <span class="{{ $classes }} text-xs font-semibold px-3 py-1.5 rounded-full">{{ $emoji }} {{ $label }}: {{ $tierCounts[$key] }} kurum</span>
          @endif
        @endforeach
      </div>
    @endif
  @elseif(! $piyasa)
    <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl p-4 mb-10">Bu il için henüz fiyat bilgisi girilmiş kurum yok. Aşağıdaki kurumlardan doğrudan teklif isteyebilirsiniz.</div>
  @endif

  <h2 class="font-black text-xl mb-4">{{ $placeTitle }} {{ $topicTitle }} Kurumları</h2>
  @if($facilities->isEmpty())
    <div class="text-center py-16 text-gray-500 bg-white rounded-xl border border-dashed">
      <p>Bu il için henüz yayında kurum yok.</p>
    </div>
  @else
    <div class="grid md:grid-cols-4 gap-6">
      @foreach($facilities as $facility)
        @include('themes._shared.partials.facility-card', ['facility' => $facility])
      @endforeach
    </div>
    <div class="mt-8">
      @include('partials.pagination-info', ['paginator' => $facilities])
      {{ $facilities->links() }}
    </div>
  @endif

  {{-- 15 Ekim 2026: kullanicinin talebi - "siteyi daha profesyonel gosterme"
       fikirlerinden biri: fiyat rehberi sayfalarina bolume ozel, gercekten
       kullanisli bir "neye dikkat edilmeli" kontrol listesi. Hem SEO icerigini
       zenginlestirir hem de ailenin somut, pratik bir fayda gormesini saglar -
       genel/soyut "guven" ifadeleri yerine. --}}
  @php
    $seciminKriterleri = [
      'yasli-bakim' => [
        '7/24 hemşire veya sağlık personeli bulunuyor mu, acil durumda hangi hastaneye yönlendiriliyor?',
        'Oda/yatak başına düşen personel sayısı ve gece vardiyası nasıl işliyor?',
        'Alzheimer/demans veya yatalak hasta bakımı için ayrı bir birim/deneyim var mı?',
        'Ziyaret saatleri ve aile ile iletişim (günlük/haftalık bilgilendirme) nasıl sağlanıyor?',
        'Fiyata dahil olan/olmayan kalemler (ilaç, bez, fizyoterapi, özel bakım) net mi?',
      ],
      'cocuk' => [
        'Bina ve bahçe güvenliği (kamera, giriş-çıkış kontrolü, kaza önleyici tedbirler) yeterli mi?',
        'Öğretmen/bakıcı başına düşen çocuk sayısı yaş grubuna uygun mu?',
        'Günlük beslenme menüsü ve alerji/özel diyet durumunda esneklik var mı?',
        'Kurum, Milli Eğitim Bakanlığı\'na bağlı mı, ruhsatı/onayı güncel mi?',
        'Devamsızlık, hastalık veya ani alım gecikmesi gibi durumlarda kurumun politikası ne?',
      ],
      'rehabilitasyon' => [
        'İlk değerlendirme uzman (fizyoterapist/doktor) tarafından mı yapılıyor, yazılı bir program sunuluyor mu?',
        'Seans süresi, sıklığı ve toplam süreç net olarak belirtiliyor mu?',
        'Cihaz/terapi alanları ihtiyaca (ortopedik, nörolojik, gelişimsel vb.) uygun mu?',
        'Ev programı ve aileye ilerleme raporu paylaşılıyor mu?',
        'Seans paketleri iptal/iade koşulları nasıl işliyor?',
      ],
    ];
    $kriterler = $seciminKriterleri[$section['slug']] ?? [];
  @endphp
  @if(!empty($kriterler))
    <div class="bg-white border border-gray-100 rounded-xl p-6 shadow-sm mt-8">
      <h2 class="text-lg font-black text-gray-950 mb-1">{{ $topicTitle }} Seçerken Nelere Dikkat Etmeli?</h2>
      <p class="text-sm text-gray-500 mb-4">Fiyat tek başına yeterli bir kriter değildir — görüşme sırasında kuruma şu soruları sormanızı öneririz:</p>
      <ul class="space-y-2.5" style="display:grid;gap:10px;">
        @foreach($kriterler as $kriter)
          <li class="flex items-start gap-2 text-sm text-gray-700">
            <span class="text-primary font-black mt-0.5">✓</span>
            <span>{{ $kriter }}</span>
          </li>
        @endforeach
      </ul>
    </div>
  @endif

  {{-- 13 Ekim 2026: kullanicinin talebi - JSON-LD'deki SSS gorunur icerikle
       de eslesmeli (Google'in "gizli/sadece schema'da olan icerik" karsiti
       politikasina uymak icin), bkz. yukaridaki $faqPreview ayni tarihli yorum. --}}
  @php
    // 2 Aralık 2026: önce ücreti doğrudan anlatan yazılar (bkz. ContentPage::fiyatYazilari), sonra konuya göre diğerleri.
    $fYazilar = \App\Models\ContentPage::fiyatYazilari($section['slug'] ?? null, 2)
        ->concat(\App\Models\ContentPage::kapsamIcinYazilar($category->brand_scope ?? ($section['scopes'][0] ?? null), crc32($city->slug), 3))
        ->unique('url')->take(4)->values();
  @endphp
  <div class="bg-white border border-gray-100 rounded-xl p-6 shadow-sm mt-8">
    <h2 class="text-lg font-black text-gray-950 mb-3">İlgili rehberler</h2>
    <ul class="space-y-2.5" style="display:grid;gap:10px;">
      <li class="text-sm"><a href="{{ brand_route('price-guide.national', ['sectionSlug' => $section['slug']]) }}" class="text-primary font-bold hover:underline">Türkiye geneli {{ $bolumKonu }} fiyatları {{ $fYil }} – il il karşılaştırma</a></li>
      @foreach($fYazilar as $y)
        <li class="text-sm"><a href="{{ $y['url'] }}" class="text-primary font-bold hover:underline">{{ $y['baslik'] }}</a></li>
      @endforeach
    </ul>
  </div>

  @if(!empty($faqPreview))
    <div class="bg-white border border-gray-100 rounded-xl p-6 shadow-sm mt-8">
      <h2 class="text-lg font-black text-gray-950 mb-4">Sıkça sorulan sorular</h2>
      <div class="space-y-4">
        @foreach($faqPreview as [$question, $answer])
          <div>
            <div class="font-bold text-gray-900">{{ $question }}</div>
            <p class="text-gray-600 text-sm leading-relaxed mt-1">{{ $answer }}</p>
          </div>
        @endforeach
      </div>
    </div>
  @endif
</div>
@endsection
