@extends('layouts.brand')
@php
  // 3 Kasım 2026: kullanıcının talebi - Search Console'da kurum adı aramalarında
  // çok gösterim ama çok az tıklama vardı (ör. 1.146 gösterim / 3 tıklama).
  // Başlık ve açıklama, arayan ailenin aradığı şeyi (yorum, fiyat, iletişim,
  // puan, açık saatler) söyleyecek şekilde yeniden yazıldı. Yorum sayısı
  // yazılmaz (çekilen yorumlar toplamın sadece bir kısmı, yanıltıcı olur).
  // Tamamı büyük harfle kayıtlı adlar ("ÖZEL DİLEK ANAOKULU") Google'da
  // bağırıyormuş gibi görünüyor; yalnızca başlık/açıklamada Türkçe kurallara
  // uygun düzgün yazıma çevrilir (veritabanındaki ad değişmez).
  $seoAd = $facility->name;
  if (preg_match('/\p{Lu}{3}/u', $seoAd) && $seoAd === mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $seoAd), 'UTF-8')) {
    $kucuk = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $seoAd), 'UTF-8');
    $seoAd = preg_replace_callback('/(?<!\p{L})\p{L}/u', fn ($m) => $m[0] === 'i' ? 'İ' : ($m[0] === 'ı' ? 'I' : mb_strtoupper($m[0], 'UTF-8')), $kucuk);
    $seoAd = preg_replace_callback('/(?<=\s)(Ve|İle|De|Da)(?=\s)/u', fn ($m) => ['Ve' => 've', 'İle' => 'ile', 'De' => 'de', 'Da' => 'da'][$m[1]], $seoAd);
  }
  $seoYer = trim(($facility->district ? $facility->district.'/' : '').($facility->city->name ?? ''), '/');
  $seoPuan = ($facility->rating && $facility->rating > 0 && ! $facility->hidesPatientReviews()) ? number_format((float) $facility->rating, 1, ',', '') : null;
  // 23 Kasım 2026 (SEO fırsatları "görünüyoruz ama tıklanmıyoruz", kullanıcı onayı): başlıklar 80-98 karakterdi,
  // Google ~60 karakterden sonrasını kesiyordu; ilçe ve "yorum/fiyat" kesilen kısımda kalıyordu. Artık ilçe adın
  // hemen arkasında; ek, toplam 60 karakteri aşmayacak en uzun seçenekten seçilir. Ad ilçeyi zaten içeriyorsa
  // ilçe tekrar yazılmaz (il yazılır).
  $__sade = fn ($s) => str_replace(['ı', 'İ', 'ş', 'ğ', 'ü', 'ö', 'ç'], ['i', 'i', 's', 'g', 'u', 'o', 'c'], mb_strtolower((string) $s, 'UTF-8'));
  $seoKisaYer = $facility->district && ! str_contains($__sade($seoAd), $__sade($facility->district))
      ? $facility->district
      : (($facility->city->name ?? null) && ! str_contains($__sade($seoAd), $__sade($facility->city->name)) ? $facility->city->name : null);
  $seoBaslik = $seoAd.($seoKisaYer ? ' – '.$seoKisaYer : '');
  // 2 Aralık 2026 (SEO fırsatları): adı uzun kurumlarda hiçbir ek sığmıyordu (ör. "Mini Mavi Akademi (Çocuk Etkinlik
  // ve Oyun Evi) – Kartal": sırada 7 ama tıklanma %0,7). Ek sığmazsa adın parantez içi kısmı başlıktan atılıp yeniden
  // denenir (sayfadaki ad ve açıklama değişmez).
  $__ekler = $seoPuan ? [': Yorum, Fiyat, Telefon', ': Yorum ve Fiyat', ': Yorumlar'] : [': Fiyat ve Telefon', ': Fiyat'];
  $__kisaAd = trim(preg_replace('/\s*\([^)]*\)\s*/u', ' ', $seoAd));
  foreach (array_unique(array_filter([$seoAd, $__kisaAd])) as $__ad) {
      $__aday = $__ad.($seoKisaYer ? ' – '.$seoKisaYer : '');
      foreach ($__ekler as $__ek) {
          if (mb_strlen($__aday.$__ek) <= 60) {
              $seoBaslik = $__aday.$__ek;
              break 2;
          }
      }
  }
  // Açıklama: her kurumda aynı olan genel cümle yerine kuruma özgü gerçek bilgi (puan, çalışma saatleri).
  $seoSaatOzet = method_exists($facility, 'openingHoursSummary') ? $facility->openingHoursSummary(3) : null;
  $seoSaatOzet = $seoSaatOzet ? preg_replace('/\s*…$/u', '', $seoSaatOzet) : null;   // kısaltılmış özetin '…' sonu nokta ile çakışmasın
  $seoAciklama = $seoAd.($seoYer ? ', '.$seoYer.'.' : '.')
    .($seoPuan ? ' ★ '.$seoPuan.' aile puanı.' : '')
    .($seoSaatOzet ? ' Çalışma saatleri: '.$seoSaatOzet.'.' : '')
    .' '.($facility->phone ? 'Telefon, adres, ' : 'Adres, ').'fotoğraflar ve yorumlar; ücretsiz fiyat teklifi alın.';
@endphp
@section('title', $seoBaslik)
@if(($serviceSection['slug'] ?? null) !== (current_brand()['default_section'] ?? null))
  {{-- bkz. layouts/brand.blade.php - envanter 3 markada da paylasildigi
       icin bu kurum kendi bolumune ait OLMAYAN markada da erisilebiliyor;
       kopya icerik olarak indekslenmesin, sadece kendi markasinda indexlensin. --}}
  @section('robots_meta', 'noindex,follow')
@endif
@section('og_title', $seoBaslik)
@section('meta_description', \Illuminate\Support\Str::limit($seoAciklama, 300))
@section('og_image', facility_card_image($facility))
@section('breadcrumb_jsonld')
  @include('themes._shared.partials.breadcrumb-jsonld', ['items' => [
      ['name' => current_brand()['name'], 'url' => brand_route('home')],
      {{-- 9 Kasım 2026 (SEO): ara adımlar il ve ilçe rehberi; kurum sayfaları kendi "ilçe + tür" sayfasını güçlendirir. --}}
      ...(($serviceSection['slug'] ?? null) && ($facility->city->slug ?? null) ? array_values(array_filter([
          ['name' => ($facility->city->name ?? '').' '.kurum_turu_cogul($serviceSection['seo_title'] ?? $serviceSection['title']), 'url' => brand_route('location-guide.show', ['sectionSlug' => $serviceSection['slug'], 'citySlug' => $facility->city->slug])],
          $facility->district ? ['name' => $facility->district.' '.kurum_turu_cogul($serviceSection['seo_title'] ?? $serviceSection['title']), 'url' => brand_route('location-guide.show', ['sectionSlug' => $serviceSection['slug'], 'citySlug' => $facility->city->slug, 'districtSlug' => \Illuminate\Support\Str::slug($facility->district)])] : null,
      ])) : [['name' => $facility->city->name ?? '', 'url' => brand_route('facilities.index', ['city' => $facility->city->slug ?? null])]]),
      ['name' => $facility->name, 'url' => brand_route('facilities.show', ['slug' => $facility->slug])],
  ]])
@endsection

@section('content')
{{-- 28 Ekim 2026: TTB kılavuzu - sağlık kuruluşu / fizyoterapist sayfalarında bilgilendirme uyarısı. --}}
@if($facility->isHealthProvider())<div class="max-w-6xl mx-auto px-4 pt-4">@include('themes._shared.partials.hekim-uyari', ['metin' => 'Bu sayfa sadece bilgilendirme amaçlı hazırlanmıştır.'])</div>@endif
@php
  $brand = current_brand();
  $section = $serviceSection;
  $colors = $section['theme'] ?? ['primary' => $brand['primary_color'], 'soft' => '#f8fafc'];
  $sectionSlug = $section['slug'] ?? null;
  $sectionActions = [
    'yasli-bakim' => ['Ziyaret planı çıkar', 'Fiyat ve bakım kapsamını karşılaştır', 'Aile için soru listesi oluştur'],
    'cocuk' => ['Eğitim programını incele', 'Servis ve yemek düzenini sor', 'Gelişim takibi detayını öğren'],
    'rehabilitasyon' => ['Terapi planını sor', 'Uzman kadro ve ekipmanı karşılaştır', 'Ev programı takibini öğren'],
  ][$sectionSlug] ?? ['Detayları incele', 'Teklif iste', 'Karşılaştır'];
  $sectionChecklist = [
    'yasli-bakim' => ['Günlük sağlık takibi yazılı mı?', 'Acil durumda aileye haber süreci net mi?', 'Ziyaret saatleri ve görüntülü görüşme imkanı var mı?', 'Ek bakım ücretleri açıkça belirtilmiş mi?', 'Beslenme ve ilaç takibi kim tarafından yapılıyor?'],
    'cocuk' => ['Yaş grubu ve sınıf mevcudu uygun mu?', 'Servis, yemek ve güvenlik süreçleri yazılı mı?', 'Gelişim takibi aileyle düzenli paylaşılıyor mu?', 'Rehberlik/psikolog desteği var mı?', 'Özel ihtiyaçlarda bireysel plan hazırlanıyor mu?'],
    'rehabilitasyon' => ['İlk değerlendirme uzman tarafından mı yapılıyor?', 'Seans hedefleri ve süreleri yazılı mı?', 'Cihaz ve terapi alanları ihtiyaca uygun mu?', 'Ev programı ve ara takip veriliyor mu?', 'İlerleme raporu aile/kullanıcı ile paylaşılıyor mu?'],
  ][$sectionSlug] ?? [];
  $primaryImage = $facility->primaryImage();
  $heroImage = $primaryImage
    ? facility_asset($primaryImage->path)
    : ($section['hero_image'] ?? null);
  // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - anlasmali
  // (is_broker_managed) ama henuz sahiplenilmemis bir kurumda "Ücret
  // Bilgisi İste"/"Ziyaret Talebi"/"Kontenjan Sor"/"Soru Sor" formlari
  // sadece is_claimed kontrol edildigi icin HIC gorunmuyordu, sayfa hala
  // "Bu kurum henüz sahiplenilmedi" diyordu. Facility::scopeAcceptsFamilyRequests()
  // ile AYNI kural (bkz. o scope'un yorumu) burada da uygulanir.
  $acceptsFamilyRequests = $facility->is_claimed || $facility->is_broker_managed;
@endphp

{{-- 12 Agustos 2026: kullanicinin talebi - kurum detay sayfasi "yarim
     kalmis profil" gibi hissettiriyordu, ozellikle kendi gorseli olmayan
     on kayitli kurumlarda. Sayfa artik duz bir baslikla degil, gercek
     bir fotografla (kurumun kendi gorseli varsa o, yoksa bolumun temsili
     fotografi) acilan bir hero ile basliyor - anasayfa/Hakkimizda ile
     ayni gorsel dil. --}}
@if($heroImage)
<section class="relative bg-gray-950 text-white overflow-hidden">
  <img src="{{ $heroImage }}" alt="{{ $facility->imageAltText() }}" class="absolute inset-0 w-full h-full object-cover opacity-75">
  <div class="absolute inset-0 bg-gradient-to-t from-gray-950 via-gray-950/55 to-gray-950/15"></div>
  <div class="relative max-w-6xl mx-auto px-4 py-10 md:py-14">
    <div class="flex items-center gap-2 mb-3 flex-wrap">
      @if($facility->is_claimed)
        <span class="bg-white/15 border border-white/20 text-white text-xs font-semibold px-2 py-1 rounded-full">✓ Onaylı / sahiplenilmiş kurum</span>
      @elseif($facility->is_broker_managed)
        <span class="bg-blue-500/25 border border-blue-300/40 text-white text-xs font-semibold px-2 py-1 rounded-full">🤝 Anlaşmalı kurum</span>
      @endif
      {{-- 20 Eylul 2026: kullanicinin talebi - "Ön kayıtlı profil" etiketi
           (ve benzer "ön kayit/henuz sahiplenilmedi" ifadeleri) sayfanin
           "isE yaramaz/guvenilmez" hissettirmesine, ailenin formu
           gondermekten vazgecmesine yol aciyordu - kaldirildi. --}}
      @if($facility->is_featured && ! $facility->isHealthProvider())
        <span class="bg-gradient-to-r from-amber-400 via-yellow-400 to-amber-500 text-amber-950 text-xs font-black px-2 py-1 rounded-full shadow-sm">⭐ Öne Çıkan Kurum</span>
      @endif
      {{-- 29 Agustos 2026: kullanicinin talebi - anlasmali kurumlarin
           ekip tarafindan YERINDE ziyaret edildigini durust bir sekilde
           gostermek. SADECE gercekten isaretlenmisse (bkz. Facility::
           site_visited_at, Admin\FacilityController) - bos bir vaat degil. --}}
      @if($facility->site_visited_at)
        <span class="bg-emerald-500/90 text-white text-xs font-semibold px-2 py-1 rounded-full">🤝 Yerinde Ziyaret Edildi</span>
      @endif
      @if($facility->isActiveSubscriber())
        @include('themes._shared.partials.membership-badge', ['facility' => $facility, 'size' => 'md', 'linked' => true])
      @endif
      @if($facility->hasFastResponseBadge())
        <span class="bg-blue-500/90 text-white text-xs font-semibold px-2 py-1 rounded-full">⚡ Hızlı Yanıt</span>
      @elseif($promiseBadge = $facility->responseTimePromiseBadge())
        <span class="bg-blue-500/90 text-white text-xs font-semibold px-2 py-1 rounded-full">⚡ {{ $promiseBadge }}</span>
      @endif
      @if($viewsBadge = $facility->viewsBoostBadge())
        <span class="bg-amber-500/90 text-white text-xs font-semibold px-2 py-1 rounded-full">👀 {{ $viewsBadge }}</span>
      @endif
      @if($facility->hasFreeChildAccidentInsurance())
        <span class="text-xs font-black px-2 py-1 rounded-full" style="background:#0f766e;color:#ffffff;">🛡️ Ücretsiz Ferdi Kaza Sigortası</span>
      @endif
      @if($section)<span class="text-xs font-semibold px-2 py-1 rounded-full bg-white text-gray-950">{{ $section['title'] }}</span>@endif
      @include('themes._shared.partials.price-tier-badge', ['facility' => $facility])
      @if($ministryBadge = $facility->ministryVerificationBadge())<span class="{{ $ministryBadge['classes'] }} text-xs font-semibold px-2 py-1 rounded-full">{{ $ministryBadge['label'] }}</span>@endif
      {{-- 18 Eylul 2026: kullanicinin talebi - rakip site kiyasindan gelen
           sosyal kanit rozeti, bkz. Facility::reviewRankLabel() yorumu. --}}
      @if(! $facility->hidesPatientReviews() && ($rankLabel = $facility->reviewRankLabel()))<span class="bg-slate-200 text-slate-800 text-xs font-semibold px-2 py-1 rounded-full">🏆 {{ $rankLabel }}</span>@endif
    </div>
    <h1 class="text-3xl md:text-4xl font-black text-balance">{{ $facility->name }}</h1>
    <p class="text-white/80 mt-2">{{ $facility->city->name }} · {{ $facility->district }} · {{ $facility->category->name }}</p>
  </div>
</section>
@endif

<div class="max-w-6xl mx-auto px-4 py-10 grid md:grid-cols-3 gap-8">
  <div class="md:col-span-2">
    @unless($heroImage)
    <div class="flex items-center gap-2 mb-2 flex-wrap">
      @if($facility->is_claimed)
        <span class="bg-green-100 text-green-700 text-xs font-semibold px-2 py-1 rounded-full">Onaylı / sahiplenilmiş kurum</span>
      @elseif($facility->is_broker_managed)
        <span class="bg-blue-100 text-blue-700 text-xs font-semibold px-2 py-1 rounded-full">🤝 Anlaşmalı kurum</span>
      @endif
      @if($facility->is_featured && ! $facility->isHealthProvider())
        <span class="bg-gradient-to-r from-amber-400 via-yellow-400 to-amber-500 text-amber-950 text-xs font-black px-2 py-1 rounded-full shadow-sm">⭐ Öne Çıkan Kurum</span>
      @endif
      @if($facility->site_visited_at)
        <span class="bg-emerald-100 text-emerald-800 text-xs font-semibold px-2 py-1 rounded-full">🤝 Yerinde Ziyaret Edildi</span>
      @endif
      @if($facility->isActiveSubscriber())
        @include('themes._shared.partials.membership-badge', ['facility' => $facility, 'size' => 'md', 'linked' => true])
      @endif
      @if($facility->hasFastResponseBadge())
        <span class="bg-blue-100 text-blue-700 text-xs font-semibold px-2 py-1 rounded-full">⚡ Hızlı Yanıt</span>
      @endif
      @if($facility->hasFreeChildAccidentInsurance())
        <span class="text-xs font-black px-2 py-1 rounded-full" style="background:#0f766e;color:#ffffff;">🛡️ Ücretsiz Ferdi Kaza Sigortası</span>
      @endif
      @if($section)<span class="text-xs font-semibold px-2 py-1 rounded-full" style="background: {{ $colors['soft'] }}; color: {{ $colors['primary'] }};">{{ $section['title'] }}</span>@endif
      @include('themes._shared.partials.price-tier-badge', ['facility' => $facility])
      @include('themes._shared.partials.segment-info-icon', ['categories' => [$facility->category], 'id' => 'segment-info-facility-'.$facility->id])
      @if($ministryBadge = $facility->ministryVerificationBadge())<span class="{{ $ministryBadge['classes'] }} text-xs font-semibold px-2 py-1 rounded-full">{{ $ministryBadge['label'] }}</span>@endif
      {{-- 18 Eylul 2026: kullanicinin talebi - rakip site kiyasindan gelen
           sosyal kanit rozeti, bkz. Facility::reviewRankLabel() yorumu. --}}
      @if(! $facility->hidesPatientReviews() && ($rankLabel = $facility->reviewRankLabel()))<span class="bg-slate-200 text-slate-800 text-xs font-semibold px-2 py-1 rounded-full">🏆 {{ $rankLabel }}</span>@endif
    </div>
    <h1 class="text-3xl font-black text-gray-950">{{ $facility->name }}</h1>
    <p class="text-gray-500 mt-1">{{ $facility->city->name }} · {{ $facility->district }} · {{ $facility->category->name }}</p>
    @endunless
    <p class="text-sm text-gray-600 {{ $heroImage ? 'mt-5' : 'mt-3' }} italic">{{ facility_brand_framing($facility, $brand)['intro'] }}</p>

    {{-- 11 Ekim 2026: kullanicinin talebi - okul.com.tr analizinden sonra
         "hizli bakis" (yas araligi/calisma saatleri/yaz okulu gibi) bilgiler
         sayfanin en ustunde, aile scroll etmeden gorsun istendi. Alt
         taraftaki "Kurum Detayları" kutusu (ayni veriyi zaten kapsamli
         listeler) HIC degistirilmedi - bu sadece oradan secilmis 2-3 alanin
         ust taraftaki, gozden kacmayan bir ozeti. Deger yoksa chip hic
         gorunmez (bos/"Belirtilmedi" ust tarafta gosterilmez). --}}
    @php
      $quickGlanceDetail = match($sectionSlug) {
        'yasli-bakim' => $facility->elderlyDetail,
        'cocuk' => $facility->childDetail,
        'rehabilitasyon' => $facility->rehabDetail,
        default => null,
      };
      $quickGlanceValues = $quickGlanceDetail->details ?? [];
      $quickGlanceFields = match($sectionSlug) {
        'cocuk' => [['icon' => '🎈', 'label' => 'Yaş aralığı'], ['icon' => '🕒', 'label' => 'Çalışma saatleri']],
        'yasli-bakim' => [['icon' => '🛏️', 'label' => 'Kapasite'], ['icon' => '🕒', 'label' => 'Ziyaret saatleri']],
        'rehabilitasyon' => [['icon' => '⏱️', 'label' => 'Seans süresi'], ['icon' => '🏠', 'label' => 'Evde hizmet']],
        default => [],
      };
      $quickGlanceChips = collect($quickGlanceFields)
        ->map(fn ($f) => ['icon' => $f['icon'], 'label' => $f['label'], 'value' => $quickGlanceValues[\Illuminate\Support\Str::slug($f['label'])] ?? null])
        ->filter(fn ($f) => filled($f['value']));
      $hasSummerSchool = $sectionSlug === 'cocuk' && in_array('Yaz okulu programı', $facility->services ?? [], true);
    @endphp
    @if($quickGlanceChips->isNotEmpty() || $hasSummerSchool)
      <div class="mt-4 flex items-center gap-2 flex-wrap">
        @foreach($quickGlanceChips as $chip)
          <span class="inline-flex items-center gap-1.5 bg-gray-50 border border-gray-200 text-gray-700 text-xs font-bold px-3 py-1.5 rounded-full">
            <span class="text-base leading-none">{{ $chip['icon'] }}</span>{{ $chip['value'] }}
          </span>
        @endforeach
        @if($hasSummerSchool)
          <span class="inline-flex items-center gap-1.5 bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold px-3 py-1.5 rounded-full">
            <span class="text-base leading-none">☀️</span>Yaz okulu programı
          </span>
        @endif
      </div>
    @endif

    {{-- 29 Agustos 2026: kullanicinin talebi - anlasmali kurumlarda boş yer
         bilgisinin guncel tutulma ihtimali daha yuksek (biz yonetiyoruz),
         bu yuzden POZITIF (Var) durumda sayfanin EN USTUNDE, kacirilamaz
         bir seride vurgulanir. Rakam YOK, sadece Var/Yok - bkz. onceki
         Facility::usesGenderSplitVacancy() yorumu, kurumlar birbirine
         tam doluluk sayisini gostermek istemiyor. Sadece "Yok" durumunda
         hic gosterilmez (asagidaki detay tabloda zaten var), cesaret
         kirici bir sey one cikarilmaz. --}}
    @if($facility->is_broker_managed)
      @php
        $vacancyHighlight = null;
        if ($facility->usesGenderSplitVacancy()) {
          if ($facility->vacancy_male === true && $facility->vacancy_female === true) {
            $vacancyHighlight = 'Bay ve Bayan için boş yer mevcut';
          } elseif ($facility->vacancy_male === true) {
            $vacancyHighlight = 'Bay için boş yer mevcut';
          } elseif ($facility->vacancy_female === true) {
            $vacancyHighlight = 'Bayan için boş yer mevcut';
          }
        } elseif ($facility->vacancy_general === true) {
          $vacancyHighlight = 'Boş yer mevcut';
        }
      @endphp
      @if($vacancyHighlight)
        <div class="mt-4 flex items-center gap-2 rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3">
          <span class="text-emerald-600 font-black">✓</span>
          <span class="text-sm font-black text-emerald-800">{{ $vacancyHighlight }}</span>
        </div>
      @endif
    @endif

    {{-- 10 Eylul 2026: kullanicinin talebi - anlasmali kres/anaokullarina
         kayit yaptiran cocuk icin bakimevleri.com'un UCRETSIZ yaptirdigi
         1 yillik ferdi kaza sigortasini dikkat cekici sekilde anlatan
         kutu. Kosul: Facility::hasFreeChildAccidentInsurance() (SADECE
         anlasmali + 'kres-ve-anaokulu' kategorisi). --}}
    @if($facility->hasFreeChildAccidentInsurance())
      <div class="mt-5 rounded-2xl border-2 p-5 shadow-sm" style="border-color:#5eead4;background:#f0fdfa;">
        <div class="flex items-start gap-3">
          <span class="text-3xl leading-none">🛡️</span>
          <div>
            <h3 class="font-black text-lg" style="color:#134e4a;">Çocuğunuza 1 Yıl Ücretsiz Ferdi Kaza Sigortası</h3>
            {{-- 28 Ekim 2026: kullanıcının talebi - uzun açıklama metni kaldırıldı (ana sayfadaki kutuda olduğu gibi). --}}
            <p class="text-xs mt-2" style="color:#0f766e;">
              Bu ayrıcalıktan yararlanabilmeniz için kurumla doğrudan değil, platformumuz üzerinden iletişime geçmeniz gerekir;
              sigorta süreci yalnızca bu şekilde tamamlanan kayıtlar için bakimevleri.com tarafından başlatılır.
              Yalnızca anlaşmalı kreş ve anaokullarında geçerlidir.
            </p>
          </div>
        </div>
      </div>
    @endif

    {{-- 12 Agustos 2026: kullanicinin talebi - "ucret bilgisi al" formu
         sayfada VAR ama sag sutunda (mobilde galeri/yorum/soru/benzer
         kurumlar gibi UZUN bir icerigin ALTINA dusuyor) - aile mobilde
         hic gormeden vazgecebiliyordu. Bu buyuk, birincil renkli buton
         asagidaki forma dogrudan kaydiriyor, boylece en onemli aksiyon
         sayfanin en ustunde HER ZAMAN gorunur/erisilebilir. --}}
    @if($acceptsFamilyRequests)
      <a href="#teklif-talebi" class="mt-5 flex items-center justify-center gap-2 rounded-xl px-5 py-4 text-base font-black text-white text-center shadow-sm hover:shadow-md transition" style="background: {{ $colors['primary'] }};">
        💬 Ücret / Teklif Bilgisi Al
      </a>
    @endif
    <div class="mt-3 grid sm:grid-cols-3 gap-3">
      @if($acceptsFamilyRequests)
        <button type="button" class="js-engagement-toggle rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-black text-gray-700" data-mode="favorites" data-id="{{ $facility->id }}" data-slug="{{ $facility->slug }}">Favori</button>
        <button type="button" class="js-engagement-toggle rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-black text-gray-700" data-mode="compare" data-id="{{ $facility->id }}">Karşılaştır</button>
      @endif
      <a href="{{ brand_route('engagement.wizard', $sectionSlug ? ['bolum' => $sectionSlug] : []) }}" class="rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-black text-center text-gray-700">Sihirbaza git</a>
    </div>


    @php
      $brandTheme = current_brand()['theme'];
      $quality = $facility->profileQuality();
      $scoreBase = $quality['score'];
      $scoreLabel = $brandTheme === 'bakimeviara' ? 'Aile uygunluk skoru' : ($brandTheme === 'bakimevleri' ? 'Veri kalite skoru' : 'Hızlı skor');
    @endphp
    <div class="mt-6 grid sm:grid-cols-3 gap-3">
      <div class="rounded-xl border border-gray-100 bg-white p-4 shadow-sm">
        <div class="text-sm font-black text-gray-500">{{ $scoreLabel }}</div>
        <div class="text-3xl font-black mt-1" style="color: {{ $colors['primary'] }};">{{ round($scoreBase) }}/100</div>
      </div>
      <div class="rounded-xl border border-gray-100 bg-white p-4 shadow-sm">
        @if($facility->hidesPatientReviews())
          {{-- 28 Ekim 2026: TTB kılavuzu - sağlık kuruluşlarında puan gösterilmez. --}}
          <div class="text-sm font-black text-gray-500">Değerlendirmeler</div>
          @if($facility->google_maps_url)<a href="{{ $facility->google_maps_url }}" target="_blank" rel="noopener nofollow" class="block text-base font-black mt-2 underline" style="color: {{ $colors['primary'] }};">Google'da gör →</a>@else<div class="text-lg font-black text-gray-400 mt-2">—</div>@endif
        @elseif($facility->approved_reviews_avg_rating)
          <div class="text-sm font-black text-gray-500">Yorum puanı</div>
          <div class="text-3xl font-black text-amber-500 mt-1">★ {{ number_format($facility->approved_reviews_avg_rating, 1) }}</div>
        @elseif($facility->rating > 0)
          <div class="text-sm font-black text-gray-500">Google puanı</div>
          <div class="text-3xl font-black text-amber-500 mt-1">★ {{ number_format($facility->rating, 1) }}</div>
        @else
          <div class="text-sm font-black text-gray-500">Yorum puanı</div>
          <div class="text-lg font-black text-gray-400 mt-2">Henüz puan yok</div>
        @endif
      </div>
      <div class="rounded-xl border border-gray-100 bg-white p-4 shadow-sm">
        <div class="text-sm font-black text-gray-500">Güven sinyali</div>
        @if($facility->site_visited_at)
          <div class="text-lg font-black text-emerald-700 mt-2">Ekibimizce ziyaret edildi</div>
        @else
          <div class="text-lg font-black text-gray-950 mt-2">{{ $acceptsFamilyRequests ? 'Onaylı kurum' : 'Profil doğrulama bekliyor' }}</div>
        @endif
      </div>
    </div>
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
    {{-- 27 Agustos 2026: kullanicinin talebi - SADECE anlasmali kurumlar
         icin tanitim videosu (bkz. Admin\FacilityController::storeUploadedVideo()
         ayni tarihli yorum). Galeriden ONCE, cunku video fotografdan
         daha ikna edici bir arac - aile once onu gormeli. --}}
    @if($facility->video_path)
      {{-- 3 Eylul 2026: kullanicinin bildirdigi gercek hata - "video daha
           kucuk olmali ekrana sigmiyor". Kok neden: video dikey (portre,
           9:16) cekilmis olabiliyor, w-full (tam genislik) ile bu oranda
           devasa bir yukseklige cikip sayfayi/ekrani kapliyordu. Artik
           kucuk sabit boyutlu bir onizleme gosterilir, tiklaninca
           buyuyup oynayan basit bir lightbox acilir (mobilde de calisir).
           Boyutlandirma BILEREK inline style ile yapildi - Tailwind'in
           arbitrary-value siniflarinin (ör. eski max-h-[480px]) derlemeye
           girmeme riskini (bu projede daha once gercekten yasanmis "stale
           build" hatasi, bkz. 28 Temmuz 2026 CSS duzeltmesi) tamamen
           ortadan kaldirir - geri kalan siniflar zaten uygulamanin her
           yerinde kullanilan, kesinlikle derlenmis temel siniflardir. --}}
      <section class="mt-6 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
        <div class="text-sm font-black mb-3" style="color: {{ $colors['primary'] }};">Tanıtım Videosu</div>
        <button type="button" id="js-video-thumb-trigger" class="relative block rounded-xl overflow-hidden bg-black mx-auto sm:mx-0" style="width:200px;" aria-label="Videoyu büyüt ve oynat">
          <video src="{{ facility_asset($facility->video_path) }}#t=0.5" preload="metadata" muted playsinline style="width:100%;aspect-ratio:9/16;object-fit:cover;pointer-events:none;display:block;"></video>
          <span class="absolute inset-0 flex items-center justify-center" style="background:rgba(0,0,0,0.25);">
            <span class="flex items-center justify-center rounded-full bg-white" style="width:48px;height:48px;font-size:20px;">▶</span>
          </span>
        </button>

        <div id="js-video-lightbox" class="fixed inset-0 hidden items-center justify-center p-4" style="z-index:60;background:rgba(0,0,0,0.92);">
          <button type="button" id="js-video-lightbox-close" class="absolute text-white" style="top:16px;right:20px;font-size:32px;line-height:1;" aria-label="Kapat">&times;</button>
          <video id="js-video-lightbox-video" src="{{ facility_asset($facility->video_path) }}" controls playsinline style="max-width:100%;max-height:85vh;border-radius:12px;"></video>
        </div>

        <script>
        (function () {
          var trigger = document.getElementById('js-video-thumb-trigger');
          var lightbox = document.getElementById('js-video-lightbox');
          var lightboxVideo = document.getElementById('js-video-lightbox-video');
          var closeBtn = document.getElementById('js-video-lightbox-close');
          if (!trigger || !lightbox || !lightboxVideo) return;

          function openLightbox() {
            lightbox.classList.remove('hidden');
            lightbox.classList.add('flex');
            lightboxVideo.currentTime = 0;
            lightboxVideo.play().catch(function () {});
            document.body.style.overflow = 'hidden';
          }
          function closeLightbox() {
            lightbox.classList.add('hidden');
            lightbox.classList.remove('flex');
            lightboxVideo.pause();
            document.body.style.overflow = '';
          }

          trigger.addEventListener('click', openLightbox);
          closeBtn.addEventListener('click', closeLightbox);
          lightbox.addEventListener('click', function (e) {
            if (e.target === lightbox) closeLightbox();
          });
        })();
        </script>
      </section>
    @endif

    <section class="mt-6 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
      <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between mb-4">
        <div>
          <div class="text-sm font-black" style="color: {{ $colors['primary'] }};">Kurum görselleri</div>
          <h2 class="text-xl font-black text-gray-950">Fotoğraf galerisi</h2>
        </div>
        <div class="text-xs font-semibold text-gray-500">{{ $galleryCount }}/10 görsel</div>
      </div>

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
        <div class="grid lg:grid-cols-[1.5fr_1fr] gap-3">
          <div class="relative">
            <img id="{{ $galleryId }}-main" src="{{ facility_asset(($primaryImage ?? $galleryImages->first())->path) }}" onclick="openFacilityGalleryAt('{{ $galleryId }}', window.facilityGalleryIndex['{{ $galleryId }}'] ?? {{ $primaryIndex }})" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openFacilityGalleryAt('{{ $galleryId }}', window.facilityGalleryIndex['{{ $galleryId }}'] ?? {{ $primaryIndex }});}" tabindex="0" role="button" aria-label="Galeriyi büyük görüntüle" class="h-72 w-full rounded-xl object-cover border border-gray-100 cursor-zoom-in hover:opacity-90 transition focus:outline-none focus:ring-2 focus:ring-offset-2" style="--tw-ring-color: {{ $colors['primary'] }};" alt="{{ $facility->imageAltText() }} - ana görsel">
            @if($galleryCount > 1)
              <button type="button" onclick="event.stopPropagation(); shiftFacilityMainImage('{{ $galleryId }}', -1)" aria-label="Önceki görsel" class="absolute left-2 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-gray-950/60 text-white text-lg flex items-center justify-center hover:bg-gray-950/80 transition">‹</button>
              <button type="button" onclick="event.stopPropagation(); shiftFacilityMainImage('{{ $galleryId }}', 1)" aria-label="Sonraki görsel" class="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-gray-950/60 text-white text-lg flex items-center justify-center hover:bg-gray-950/80 transition">›</button>
              <span id="{{ $galleryId }}-counter" class="absolute top-2 right-2 bg-gray-950/70 text-white text-xs font-bold px-2 py-1 rounded-full pointer-events-none">{{ $primaryIndex + 1 }}/{{ $galleryCount }}</span>
            @endif
          </div>
          @if($galleryCount > 1)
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

    {{-- 19 Agustos 2026: kullanicinin talebi - kurum yetkilisinin panelden
         yukledigi haftalik yemek listesi, ziyaretcinin tiklayip
         buyutebilecegi sekilde kurum sayfasinda gosterilir. Kullanicinin
         ek talebi: "farkli bir alanda yayinlanmali, dikkat cekmeli" -
         galeriden/diger kartlardan bilerek farkli (turuncu/amber vurgulu,
         rozetli) bir tasarim; sade beyaz kart yerine goze carpsin. --}}
    {{-- 20 Eylul 2026: kullanicinin bildirdigi gercek mantik hatasi -
         Rehabilitasyon bolumundeki bir kurumda (fizik tedavi merkezi vb.)
         "Yemek Listesi" karti anlamsiz gorunuyordu, kategoriden bagimsiz
         SADECE menu_image_path doluysa gosteriliyordu. Artik sadece yemek
         hizmetinin gercekten anlamli oldugu bolumlerde (yasli bakim,
         cocuk) gosterilir. --}}
    @if($facility->menu_image_path && in_array($sectionSlug, ['yasli-bakim', 'cocuk'], true))
      @php
        $menuGalleryId = 'ps-menu-'.$facility->id;
        $menuIsPdf = str_ends_with(strtolower($facility->menu_image_path), '.pdf');
      @endphp
      <div class="mt-6 bg-gradient-to-br from-orange-50 to-amber-50 border-2 border-orange-300 rounded-xl p-5 shadow-sm">
        <div class="flex items-center gap-2 mb-3">
          <span class="text-2xl leading-none">🍽️</span>
          <h3 class="font-black text-orange-950 text-lg">Yemek Listesi</h3>
          @if($facility->menu_image_updated_at && $facility->menu_image_updated_at->gt(now()->subDays(7)))
            <span class="bg-orange-600 text-white text-[10px] font-black px-2 py-0.5 rounded-full">GÜNCEL</span>
          @endif
        </div>
        @if($menuIsPdf)
          <a href="{{ facility_asset($facility->menu_image_path) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-lg bg-white border-2 border-orange-300 px-4 py-3 text-sm font-black text-orange-900 hover:bg-orange-100 transition">
            📄 Yemek Listesini Görüntüle (PDF)
          </a>
        @else
          <div id="{{ $menuGalleryId }}">
            <a href="{{ facility_asset($facility->menu_image_path) }}" data-pswp-width="1600" data-pswp-height="2000" target="_blank" rel="noopener" class="relative inline-block group">
              <img loading="lazy" decoding="async" src="{{ facility_asset($facility->menu_image_path) }}" class="rounded-lg h-20 object-cover border-2 border-white shadow cursor-zoom-in group-hover:opacity-90 transition" alt="{{ $facility->name }} yemek listesi">
              <span class="absolute bottom-1 right-1 bg-gray-950/80 text-white text-[10px] font-semibold px-1.5 py-0.5 rounded-full flex items-center gap-1">🔍 Büyüt</span>
            </a>
          </div>
          <script>document.addEventListener('DOMContentLoaded', function () { initFacilityGallery('{{ $menuGalleryId }}'); });</script>
        @endif
        @if($facility->menu_image_updated_at)
          <p class="text-xs text-orange-800/70 mt-2">Son güncelleme: {{ $facility->menu_image_updated_at->diffForHumans() }}</p>
        @endif
      </div>
    @endif

    {{-- 17 Agustos 2026: kullanicinin talebi - Kurum Performansi karti
         galerinin hemen altina tasindi. Herkese acik alanda SADECE
         goruntulenme rakami gosterilir; telefon/WhatsApp tiklamasi baslik
         olarak gorunur ama rakami kilitlidir - bu veriyi sadece sahiplenmis
         kurumun yetkilisi kendi panelinden gorebilir (bkz. facility/
         dashboard.blade.php Performans Trendi). Amac: somut talep kanitini
         gostermek ama detayi sahiplenme icin bir tesvik olarak saklamak.
         28 Agustos 2026: kullanicinin talebi - bu karttaki goruntulenme
         sayisi eskiden SON 30 GUN (engagementStats30d) idi, sahiplenme
         sayfasindaki TUM ZAMANLAR sayisiyla (views_count) FARKLI
         gorunuyordu ("111 vs 9" gibi) ve kafa karistiriyordu. Artik HER
         YERDE (bu kart, sahiplenme sayfasi, kurum panelinin kendi
         gosterge paneli) AYNI TEK sayi (views_count, hic kucuk gorunmez,
         sadece buyur) kullaniliyor - iki farkli sayi asla gorunmez. --}}
    @php $perf = $facility->performanceSummary(); @endphp
    <div class="mt-6 bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
      <h3 class="font-black text-gray-950 mb-1">Kurum Performansı</h3>
      {{-- 30 Eylul 2026: kullanicinin talebi - goruntulenme artik "bu ay"
           sayaci oldugu icin "yayina basladigindan bu yana" ifadesi
           celisiyordu, notu asagidaki metrige tasidik (bkz. yukarida). --}}
      <p class="text-xs text-gray-400 mb-3">Güncel performans özeti</p>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
        <div>
          <div class="text-gray-500 text-xs">👁️ Profil görüntüleme</div>
          <div class="font-black">{{ number_format($perf['views_count'], 0, ',', '.') }}</div>
          {{-- 30 Eylul 2026: kullanicinin talebi - ana rakam "bu AY"
               (her ay basinda sifirlanir), yaninda kucuk bir "bu hafta"
               trend rozeti + ikisini de aciklayan kisa bir not (kucuk,
               dikkat cekici olmali - bkz. Facility::monthlyDisplayViewsCount()/
               displayViewsCount(), Console\Commands\ResetMonthlyViewCounters/
               ResetWeeklyViewCounters). --}}
          <div class="flex flex-wrap items-center gap-1 mt-1">
            <span class="inline-block text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700">📅 Bu ay</span>
            <span class="inline-block text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700">🔄 {{ number_format($perf['weekly_views_count'], 0, ',', '.') }} bu hafta</span>
          </div>
          <div class="text-[10px] text-gray-400 mt-1 max-w-[160px]">Aylık sayaç her ay başında, haftalık sayaç her Pazar akşamı yenilenir.</div>
        </div>
        <div>
          <div class="text-gray-500 text-xs">📞 Telefon tıklaması</div>
          <div class="font-black text-gray-300">🔒</div>
        </div>
        <div>
          <div class="text-gray-500 text-xs">💬 WhatsApp tıklaması</div>
          <div class="font-black text-gray-300">🔒</div>
        </div>
        <div>
          <div class="text-gray-500 text-xs">Son Güncelleme</div>
          <div class="font-black">{{ $perf['last_updated_at']->diffForHumans() }}</div>
        </div>
      </div>
      <p class="text-xs text-gray-400 mt-2">🔒 Bu veriyi sadece kurum yetkilileri görebilir.</p>
      <div class="mt-3 flex gap-2 flex-wrap">
        @if($perf['is_claimed'])
          <span class="bg-green-100 text-green-700 text-xs font-semibold px-2 py-0.5 rounded-full">Yetkilisi tarafından doğrulandı{{ $perf['claimed_at'] ? ' · '.$perf['claimed_at']->format('d.m.Y') : '' }}</span>
        @elseif($facility->is_broker_managed)
          <span class="bg-blue-100 text-blue-700 text-xs font-semibold px-2 py-0.5 rounded-full">🤝 Anlaşmalı kurum</span>
        @endif
      </div>
    </div>

    {{-- 30 Ekim 2026: kullanıcının talebi - çalışma saatleri. Bugünün satırı ve
         "şu an açık/kapalı" bilgisi tarayıcıda (Türkiye saatiyle) hesaplanır;
         sayfa önbelleğe alınsa bile doğru kalır. --}}
    @if($saatSatirlari = $facility->openingHoursRows())
      <div class="mt-6 bg-white border border-gray-100 rounded-xl p-5 shadow-sm" id="calisma-saatleri">
        <div class="flex items-center justify-between gap-3 mb-3 flex-wrap">
          <h3 class="font-black text-gray-950">🕒 Çalışma saatleri</h3>
          <span class="js-saat-durum text-xs font-black px-2.5 py-1 rounded-full" style="display:none;"></span>
        </div>
        <table style="width:100%;border-collapse:collapse;font-size:14px;">
          @foreach($saatSatirlari as $gun => $saat)
            <tr class="js-saat-satir" data-gun="{{ $loop->index }}" data-saat="{{ $saat }}" style="border-top:1px solid #f3f4f6;">
              <td style="padding:7px 8px;font-weight:700;color:#374151;">{{ $gun }}</td>
              <td style="padding:7px 8px;text-align:right;color:{{ $saat === 'Kapalı' ? '#9ca3af' : '#111827' }};font-weight:600;">{{ $saat }}</td>
            </tr>
          @endforeach
        </table>
        <p class="mt-3 text-xs text-gray-500">Saatler değişebilir; ziyaretten önce kurumu arayarak teyit etmenizi öneririz.</p>
      </div>
      <script>
        (function () {
          try {
            var simdi = new Date(new Date().toLocaleString('en-US', { timeZone: 'Europe/Istanbul' }));
            var bugun = (simdi.getDay() + 6) % 7;
            var dakika = simdi.getHours() * 60 + simdi.getMinutes();
            var acik = false, satir = document.querySelector('.js-saat-satir[data-gun="' + bugun + '"]');
            if (!satir) return;
            satir.style.background = '#f0fdfa';
            satir.cells[0].textContent += ' (bugün)';
            var saat = satir.getAttribute('data-saat');
            if (saat === '24 saat açık') { acik = true; }
            else {
              (saat.match(/\d{1,2}:\d{2}–\d{1,2}:\d{2}/g) || []).forEach(function (a) {
                var p = a.split('–').map(function (x) { var s = x.split(':'); return +s[0] * 60 + +s[1]; });
                if (p[1] <= p[0]) p[1] += 1440;
                if (dakika >= p[0] && dakika < p[1]) acik = true;
              });
            }
            var etiket = document.querySelector('.js-saat-durum');
            etiket.textContent = acik ? '● Şu an açık' : '● Şu an kapalı';
            etiket.style.background = acik ? '#dcfce7' : '#fee2e2';
            etiket.style.color = acik ? '#166534' : '#991b1b';
            etiket.style.display = 'inline-block';
          } catch (e) {}
        })();
      </script>
    @endif

    @if($facility->hasPreciseLocation())
      {{-- 17 Agustos 2026: kullanicinin talebi - Google Haritalar konumu.
           SADECE gercek adresten geocode edilmis kurumlarda gosterilir
           (bkz. Facility::hasPreciseLocation) - il merkezi yedek
           koordinatiyla aileyi yanlis yere yonlendirmemek icin. --}}
      <div class="mt-6 bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
        <h3 class="font-black text-gray-950 mb-3">Konum</h3>
        <div class="rounded-lg overflow-hidden border border-gray-100">
          <iframe
            title="{{ $facility->name }} konumu"
            src="https://maps.google.com/maps?q={{ $facility->lat }},{{ $facility->lng }}&z=15&output=embed"
            width="100%" height="280" style="border:0" loading="lazy" referrerpolicy="no-referrer-when-downgrade">
          </iframe>
        </div>
        <a href="https://www.google.com/maps/dir/?api=1&destination={{ $facility->lat }},{{ $facility->lng }}" data-kurum-iletisim="yol" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-2 text-sm font-black" style="color: {{ $colors['primary'] }};">📍 Yol tarifi al</a>
      </div>
    @endif

    {{-- 25 Ekim 2026: kurumun yayındaki web sitesi - ziyaretçiye ve arama motorlarına güçlü bağlantı. --}}
    @php $kurumSitesi = \App\Models\FacilityWebsite::where('facility_id', $facility->id)->where('status', 'yayinda')->first(); @endphp
    @if($kurumSitesi)
      <a href="{{ $kurumSitesi->publicUrl() }}" target="_blank" rel="noopener" class="mt-6 flex items-center justify-between gap-3 rounded-xl border bg-white p-5 shadow-sm hover:shadow-md transition" style="border-color: {{ $colors['primary'] }}; text-decoration:none;">
        <span><span class="block text-xs font-black uppercase tracking-wider" style="color: {{ $colors['primary'] }};">Kurumun web sitesi</span><span class="block font-black text-gray-950 mt-1">{{ $facility->name }} — resmi sitesini ziyaret edin</span><span class="block text-sm font-bold mt-1" style="color: {{ $colors['primary'] }}; word-break: break-all;">{{ \App\Models\FacilityWebsite::displayAddress($kurumSitesi->publicUrl()) }}</span></span>
        <span class="text-2xl" aria-hidden="true">🌐</span>
      </a>
    @endif

    <div class="mt-6 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
      <div class="text-sm font-black mb-3" style="color: {{ $colors['primary'] }};">Bu bölümde sorulacak aksiyonlar</div>
      <div class="grid sm:grid-cols-3 gap-3">
        @foreach($sectionActions as $action)
          <div class="rounded-lg px-3 py-3 text-sm font-semibold" style="background: {{ $colors['soft'] }}; color: {{ $colors['primary'] }};">{{ $action }}</div>
        @endforeach
      </div>
    </div>

    @if(!empty($sectionChecklist))
    <div class="mt-6 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
      <div class="flex items-center justify-between gap-4 mb-4">
        <div>
          <div class="text-sm font-black" style="color: {{ $colors['primary'] }};">Detaylı kontrol listesi</div>
          <h2 class="text-xl font-black text-gray-950">Görüşmeden önce işaretleyin</h2>
        </div>
        <a href="{{ brand_route('engagement.compare') }}" class="text-sm font-black text-primary">Karşılaştırmaya git →</a>
      </div>
      <div class="grid sm:grid-cols-2 gap-3">
        @foreach($sectionChecklist as $item)
          <label class="flex items-start gap-3 rounded-lg border border-gray-100 bg-gray-50 px-3 py-3 text-sm font-semibold text-gray-700">
            <input type="checkbox" class="mt-1 rounded border-gray-300">
            <span>{{ $item }}</span>
          </label>
        @endforeach
      </div>
    </div>
    @endif

    {{-- 31 Agustos 2026: kullanicinin talebi - "kurum kartlarinda bazi
         ozellikler yazmadan kullanicilar goremiyor, bos dahi olsa BUTUN
         ozellik ve alanlari kullanicilar gorsun". Eskiden SADECE kurumun
         isaretledigi ozellikler (varsa) rozet olarak goruluyordu, hicbiri
         isaretlenmemisse bolum tamamen kayboluyordu. Artik bolumun TUM
         olasi ozellikleri (config/brands.php service_sections.*.features)
         her zaman listelenir, kurumda VARSA vurgulu/isaretli, YOKSA soluk
         gorunur - "hicbir sey girilmemis" ile "hicbir ozelligi yok" farki
         artik gorunur, bilgi eksikligi gizlenmiyor. --}}
    {{-- 11 Ekim 2026: kullanicinin bildirdigi gercek hata - "cocuk" bolumu
         45 ozellige cikarildiktan sonra (bkz. 11 Ekim 2026 ayni konulu
         config/brands.php yorumu) hepsi TEK "Çocuk Özellikleri" basligi
         altinda tek bir karma listeye donusmustu - "Yaş grubu" ile
         "Montessori" ile "Yüzme" ile "İngilizce" ayni semsiye baslikta
         anlamsiz duruyordu. config/brands.php'deki feature_groups (zaten
         profile.blade.php duzenleme formunda kullaniliyordu, bkz. 11 Ekim
         2026 ayni tarihli yorum) VARSA, her grup kendi basligiyla AYRI bir
         bolum olarak gosterilir; YOKSA (yasli-bakim/rehabilitasyon, henuz
         grup tanimlanmamis bolumler) eski tek-liste davranisi devam eder. --}}
    @if(!empty($section['features']) && !empty($facility->services))
      @if(!empty($section['feature_groups']))
        @foreach($section['feature_groups'] as $groupTitle => $groupFeatures)
          <div class="mt-5">
            <div class="text-sm font-black text-gray-950 mb-2">{{ $groupTitle }}</div>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
              @foreach($groupFeatures as $feature)
                @php $hasFeature = in_array($feature, $facility->services ?? [], true); @endphp
                <div class="flex items-center gap-2 text-xs px-3 py-2 rounded-lg border {{ $hasFeature ? 'bg-green-50 border-green-200 text-green-800 font-semibold' : 'bg-gray-50 border-gray-100 text-gray-400' }}">
                  <span>{{ $hasFeature ? '✓' : '—' }}</span>
                  <span>{{ $feature }}</span>
                </div>
              @endforeach
            </div>
          </div>
        @endforeach
      @else
        <div class="mt-5">
          <div class="text-sm font-black text-gray-950 mb-2">{{ $section['title'] ?? 'Kurum' }} Özellikleri</div>
          <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
            @foreach($section['features'] as $feature)
              @php $hasFeature = in_array($feature, $facility->services ?? [], true); @endphp
              <div class="flex items-center gap-2 text-xs px-3 py-2 rounded-lg border {{ $hasFeature ? 'bg-green-50 border-green-200 text-green-800 font-semibold' : 'bg-gray-50 border-gray-100 text-gray-400' }}">
                <span>{{ $hasFeature ? '✓' : '—' }}</span>
                <span>{{ $feature }}</span>
              </div>
            @endforeach
          </div>
        </div>
      @endif
    @endif

    @php $extraServices = collect($facility->services ?? [])->diff($section['features'] ?? []); @endphp
    @if($extraServices->isNotEmpty())
      <div class="flex gap-2 flex-wrap mt-3">
        @foreach($extraServices as $service)
          <span class="bg-gray-100 text-gray-700 text-xs px-3 py-1 rounded-full">{{ $service }}</span>
        @endforeach
      </div>
    @endif

    {{-- 22 Eylul 2026: kullanicinin talebi - yorum bazli aciklamalar birden
         fazla cumle/satirdan olusuyor (bkz. OpsController::generateDescriptions
         FromReviews), ama duz bir <p> icindeki "\n\n" tarayicida gorunmez
         hale geliyordu (HTML bosluklari birlestirir) - hepsi TEK satira
         yapisiyordu. white-space:pre-line satir sonlarini KORUR. --}}
    @if(filled($facility->publicDescription()))<p class="mt-6 text-gray-700 leading-relaxed" style="white-space: pre-line;">{{ $facility->publicDescription() }}</p>@endif

    <div class="mt-6 grid grid-cols-2 gap-4 text-sm">
      @if($facility->capacity)
      <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100">
        <div class="text-gray-500">Kapasite</div>
        <div class="font-black text-gray-950">{{ $facility->capacity }} kişi</div>
      </div>
      @endif
      <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100">
        <div class="text-gray-500">Fiyat Aralığı</div>
        <div class="font-black text-gray-950">
          {{-- 7 Eylul 2026: kullanicinin talebi - bkz. price-locked.blade.php ayni tarihli yorum. --}}
          @if(! session('family_user_id') && ($facility->price_min || $facility->price_max))
            @include('themes._shared.partials.price-locked', ['class' => 'text-sm font-bold text-gray-500'])
          @elseif($facility->price_min && $facility->price_max)
            {{ number_format($facility->price_min,0,',','.') }} TL - {{ number_format($facility->price_max,0,',','.') }} TL
          @elseif($facility->price_min)
            {{ number_format($facility->price_min,0,',','.') }} TL'den başlıyor
          @else
            Bilgi için iletişime geçin
          @endif
        </div>
      </div>
    </div>

    @if($facility->usesGenderSplitVacancy() ? ($facility->vacancy_male !== null || $facility->vacancy_female !== null) : $facility->vacancy_general !== null)
      <div class="mt-4 grid grid-cols-2 gap-4 text-sm">
        @if($facility->usesGenderSplitVacancy())
          @if($facility->vacancy_male !== null)
            <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100">
              <div class="text-gray-500">Bay için Yer</div>
              <div class="font-black {{ $facility->vacancy_male ? 'text-green-700' : 'text-red-600' }}">{{ $facility->vacancy_male ? 'Var' : 'Yok' }}</div>
            </div>
          @endif
          @if($facility->vacancy_female !== null)
            <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100">
              <div class="text-gray-500">Bayan için Yer</div>
              <div class="font-black {{ $facility->vacancy_female ? 'text-green-700' : 'text-red-600' }}">{{ $facility->vacancy_female ? 'Var' : 'Yok' }}</div>
            </div>
          @endif
        @else
          <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100">
            <div class="text-gray-500">Boş Yer</div>
            <div class="font-black {{ $facility->vacancy_general ? 'text-green-700' : 'text-red-600' }}">{{ $facility->vacancy_general ? 'Var' : 'Yok' }}</div>
          </div>
        @endif
      </div>
    @endif

    {{-- 31 Agustos 2026: kullanicinin talebi - bkz. yukaridaki "Ozellikleri"
         blogundaki ayni tarihli yorum. Kuruma-ozel detay alanlari (Oda
         tipleri, Hemsire destegi, Yas araligi vb. - config/brands.php
         service_sections.*.profile_fields) daha once ADMIN/kurum panelinde
         doldurulsa bile genel kurum sayfasinda HIC GORUNMUYORDU. Artik
         hepsi listelenir, doldurulmamissa "Belirtilmedi" yazar. --}}
    @php
      $sectionDetailRecord = match($sectionSlug) {
        'yasli-bakim' => $facility->elderlyDetail,
        'cocuk' => $facility->childDetail,
        'rehabilitasyon' => $facility->rehabDetail,
        default => null,
      };
      $sectionDetailValues = $sectionDetailRecord->details ?? [];
      // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - "Oda tipleri"
      // (yasli-bakim) / "Yaş aralığı" (cocuk) detay alani, admin panelinde
      // AYRI bir serbest metin/secim alani oldugu icin, hemen altindaki
      // "Oda Tipine Göre Fiyat Aralığı"/"Yaş Grubuna Göre Fiyat Aralığı"
      // tablosunda GERÇEK fiyatlar girilmis olsa bile bos ("Belirtilmedi")
      // kalabiliyordu - aile icin celiskili gorunuyordu ("fiyati var ama
      // hangi tipler oldugu belirtilmemis" diyordu). Admin ayri bir metin
      // GIRMEDIYSE, fiyat tablosunda GIRILMIS tiplerin isimlerinden
      // otomatik bir ozet uretilir - ikisi arasinda artik celiski olmaz.
      $derivedFromPriceTable = match($sectionSlug) {
        'yasli-bakim' => $facility->roomTypes->isNotEmpty() ? $facility->roomTypes->map->label()->implode(', ') : null,
        'cocuk' => $facility->ageGroups->isNotEmpty() ? $facility->ageGroups->map->label()->implode(', ') : null,
        default => null,
      };
      if ($derivedFromPriceTable) {
        $derivedKey = match($sectionSlug) {
          'yasli-bakim' => \Illuminate\Support\Str::slug('Oda tipleri'),
          'cocuk' => \Illuminate\Support\Str::slug('Yaş aralığı'),
        };
        $sectionDetailValues[$derivedKey] = $sectionDetailValues[$derivedKey] ?? $derivedFromPriceTable;
      }

      // 1 Eylul 2026: kullanicinin bildirdigi devam eden gercek hata - ayni
      // celiski "Kapasite" (facility.capacity, sayfada AYRICA gosteriliyor,
      // bkz. asagidaki "Kapasite/Fiyat Aralığı" kutulari) ve "Hemşire/doktor
      // desteği"/"Demans/Alzheimer bakımı" (yukaridaki "Özellikleri" onay
      // kutusu listesinde ZATEN isaretli olabilen 7/24 hemşire, Doktor
      // kontrolü, Alzheimer bakımı, Demans bakımı ozellikleriyle birebir
      // ayni anlama geliyor) icin de gecerliydi. Bu 3 alan da BASKA bir
      // yerde ZATEN girilmis/isaretlenmis olabilirken, ayri detay metni hic
      // girilmediyse "Belirtilmedi" gosteriyordu.
      if ($sectionSlug === 'yasli-bakim') {
        if ($facility->capacity) {
          $key = \Illuminate\Support\Str::slug('Kapasite');
          $sectionDetailValues[$key] = $sectionDetailValues[$key] ?? $facility->capacity.' kişi';
        }
        $matchedNurseFeatures = collect(['7/24 hemşire', 'Doktor kontrolü'])->filter(fn ($f) => in_array($f, $facility->services ?? [], true));
        if ($matchedNurseFeatures->isNotEmpty()) {
          $key = \Illuminate\Support\Str::slug('Hemşire/doktor desteği');
          $sectionDetailValues[$key] = $sectionDetailValues[$key] ?? $matchedNurseFeatures->implode(', ');
        }
        $matchedDementiaFeatures = collect(['Alzheimer bakımı', 'Demans bakımı'])->filter(fn ($f) => in_array($f, $facility->services ?? [], true));
        if ($matchedDementiaFeatures->isNotEmpty()) {
          $key = \Illuminate\Support\Str::slug('Demans/Alzheimer bakımı');
          $sectionDetailValues[$key] = $sectionDetailValues[$key] ?? $matchedDementiaFeatures->implode(', ');
        }
      }
      $sectionDetailFieldList = collect($section['profile_fields'] ?? [])->map(fn ($label) => [
        'key' => \Illuminate\Support\Str::slug($label),
        'label' => $label,
      ]);
      // Hic detay girilmemisse blok tamamen gizlenir; en az biri doluysa (31 Agustos talebi) hepsi listelenir.
      if ($sectionDetailFieldList->filter(fn ($f) => filled($sectionDetailValues[$f['key']] ?? null))->isEmpty()) {
        $sectionDetailFieldList = collect();
      }
    @endphp
    @if($sectionDetailFieldList->isNotEmpty())
      <div class="mt-6 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
        <div class="text-sm font-black mb-3" style="color: {{ $colors['primary'] }};">{{ $section['title'] ?? 'Kurum' }} Detayları</div>
        <div class="grid sm:grid-cols-2 gap-3 text-sm">
          @foreach($sectionDetailFieldList as $field)
            <div>
              <div class="text-gray-500">{{ $field['label'] }}</div>
              <div class="font-semibold text-gray-950">{{ $sectionDetailValues[$field['key']] ?? 'Belirtilmedi' }}</div>
            </div>
          @endforeach
        </div>
      </div>
    @endif

    @include('themes._shared.partials.price-options-table', ['optionsTitle' => 'Oda Tipine Göre Fiyat Aralığı', 'optionsItems' => $facility->roomTypes])
    @include('themes._shared.partials.price-options-table', ['optionsTitle' => 'Yaş Grubuna Göre Fiyat Aralığı', 'optionsItems' => $facility->ageGroups])
    @include('themes._shared.partials.price-options-table', ['optionsTitle' => 'Program Süresine Göre Fiyat Aralığı', 'optionsItems' => $facility->programTypes])

    {{-- 20 Eylul 2026: kullanicinin talebi - Google Haritalar'da kuruma
         yapilan son yorumlar. Veri cekici (Playwright tabanli tarayici
         otomasyonu) ile toplanir - resmi/ucretli Google API DEGIL, bkz.
         FacilityGoogleReview modeli ve OpsController::veriCekiciImportGoogleReviews()
         ayni tarihli yorumlar. Platformun kendi aile yorumlarindan
         (asagidaki "Kurum yorumları" bolumu) BILEREK AYRI ve farkli
         basliklandirilmis - karistirilmamali. --}}
    @if($facility->hidesPatientReviews())
      {{-- 28 Ekim 2026: TTB kılavuzu - sağlık kuruluşlarında Google yorumları gösterilmez, yalnızca bağlantı. --}}
      @if($facility->google_maps_url)
        <a href="{{ $facility->google_maps_url }}" target="_blank" rel="noopener nofollow" class="block mt-10 text-center text-sm font-black text-primary underline">Google'daki yorumları gör →</a>
      @endif
    @elseif($facility->googleReviews->isNotEmpty())
      <section class="mt-10 bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
          <h2 class="text-xl font-black text-gray-950">🅖 Google'da Yapılan Son Yorumlar</h2>
          <span class="text-xs text-gray-400">Google'dan alınmıştır</span>
        </div>
        <div class="space-y-3">
          @foreach($facility->googleReviews as $gReview)
            <div class="rounded-lg bg-gray-50 border border-gray-100 p-4">
              <div class="flex items-center justify-between flex-wrap gap-1">
                <div class="font-black text-gray-950">{{ $gReview->author_name }}</div>
                <div class="text-amber-700 font-black">★ {{ $gReview->rating }}</div>
              </div>
              @if($gReview->relative_time_text)
                <div class="text-xs text-gray-400 mt-0.5">{{ $gReview->relative_time_text }}</div>
              @endif
              @if($gReview->body)
                <p class="text-sm text-gray-600 mt-2">{{ $gReview->body }}</p>
              @endif
            </div>
          @endforeach
        </div>
        @if($facility->google_maps_url)
          <a href="{{ $facility->google_maps_url }}" target="_blank" rel="noopener nofollow" class="block text-center mt-4 text-sm font-black text-primary hover:underline">Devamını oku (Google'da görüntüle) →</a>
        @endif
      </section>
    @endif

    {{-- 11 Ekim 2026: kullanicinin talebi - okul.com.tr analizinde oradaki
         SSS/FAQ bolumunun guven artirici bir unsur oldugu goruldu. Burada
         KURUMA OZEL veri yok (aile icin dogru olan tek sey bu), bu yuzden
         bolume gore genel ama gercekten faydali 3 soru + son cumlede
         ("...için bu kurumdan doğrudan sorun") asagidaki teklif formuna
         yonlendiren tesvik edici bir CTA var - statik metin, EK SORGU YOK. --}}
    @php
      $faqItems = match($sectionSlug) {
        'cocuk' => [
          ['s' => 'Kaydolmadan önce kurumu ziyaret edebilir miyim?', 'c' => 'Kreş/anaokulu seçerken yerinde görmek önemlidir; çoğu kurum randevulu ziyarete açıktır.'],
          ['s' => 'Servis ve yemek ücrete dahil mi?', 'c' => 'Bu genellikle kurumdan kuruma değişir; servis güzergahı ve yemek programının ücrete dahil olup olmadığını kaydolmadan önce netleştirmek doğru olur.'],
          ['s' => 'Ücretler pazarlığa açık mı?', 'c' => 'Dönem/kayıt zamanına göre kampanya veya kardeş indirimi uygulayan kurumlar olabilir.'],
        ],
        'yasli-bakim' => [
          ['s' => 'Yakınımı hangi saatlerde ziyaret edebilirim?', 'c' => 'Ziyaret saatleri kurumdan kuruma değişir, bazı kurumlarda randevu gerekebilir.'],
          ['s' => '7/24 hemşire veya doktor desteği var mı?', 'c' => 'Bu, sağlık durumuna bağlı olarak kritik bir kriterdir; kurumun kadro ve nöbet düzenini doğrudan sormanızı öneririz.'],
          ['s' => 'Ücrete hangi hizmetler dahil, ek masraf çıkar mı?', 'c' => 'Oda tipi, bakım yoğunluğu ve ek hizmetlere göre fiyat değişebilir; net ücreti kurumdan teyit edin.'],
        ],
        'rehabilitasyon' => [
          ['s' => 'Kaç seans gerekir, süreç nasıl işler?', 'c' => 'Seans sayısı duruma göre değişir; ilk değerlendirme sonrası kurum size bir plan sunar.'],
          ['s' => 'Evde bakım/tedavi hizmeti sunuyorlar mı?', 'c' => 'Bazı rehabilitasyon merkezleri evde hizmet de sağlar, bunu kurumla doğrudan teyit edin.'],
          ['s' => 'SGK veya özel sigorta ile çalışıyorlar mı?', 'c' => 'Bu kuruma göre değişir; randevu öncesi anlaşmalı olduğu kurum/sigortaları sormanızı öneririz.'],
        ],
        default => [],
      };
    @endphp
    @if(! empty($faqItems))
      <section class="mt-10 bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
        <h2 class="text-xl font-black text-gray-950 mb-3">Sıkça Sorulan Sorular</h2>
        <div class="divide-y divide-gray-100">
          @foreach($faqItems as $faq)
            <details class="group py-3">
              <summary class="flex items-center justify-between gap-3 cursor-pointer list-none font-bold text-gray-800 text-sm">
                {{ $faq['s'] }}
                <span class="text-gray-400 group-open:rotate-45 transition shrink-0 text-lg leading-none">+</span>
              </summary>
              <p class="text-sm text-gray-600 mt-2 leading-relaxed">{{ $faq['c'] }}</p>
            </details>
          @endforeach
        </div>
        <a href="#teklif-talebi" class="block text-center mt-4 text-sm font-black text-primary hover:underline">Bu kurumla ilgili net bilgiyi doğrudan sorun →</a>
      </section>
    @endif

    @php
      // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - anlasmali
      // (is_broker_managed) bir kurumdan gercekten teklif istemis bir
      // aile bile (bkz. FacilityReviewController, ayni tarihli fix) bu
      // kontrol hala SADECE is_claimed oldugu icin yorum birakamiyordu.
      $canReview = $acceptsFamilyRequests
        && session('family_user_id')
        && \App\Models\OfferRequest::where('family_user_id', session('family_user_id'))->where('facility_id', $facility->id)->exists();
    @endphp
    {{-- 28 Ekim 2026: TTB kılavuzu - sağlık kuruluşlarında aile yorumları ve yorum formu yok. --}}
    @unless($facility->hidesPatientReviews())
    <section class="mt-10 grid lg:grid-cols-[1fr_360px] gap-6">
      <div class="bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
        <h2 class="text-xl font-black text-gray-950 mb-4">Sitemizdeki Aile Yorumları</h2>
        <div class="space-y-3">
          @forelse(($facility->approvedReviews ?? collect()) as $review)
            <div class="rounded-lg bg-gray-50 border border-gray-100 p-4">
              <div class="flex items-center justify-between"><div class="font-black text-gray-950">{{ $review->reviewer_name }}</div><div class="text-amber-700 font-black">★ {{ $review->rating }}</div></div>
              <p class="text-sm text-gray-600 mt-2">{{ $review->body }}</p>
              @if($review->facility_reply)
                <div class="mt-3 rounded-lg bg-white border border-gray-200 p-3">
                  <div class="text-xs font-black" style="color: {{ $colors['primary'] }};">Kurum Yanıtı</div>
                  <p class="text-sm text-gray-600 mt-1">{{ $review->facility_reply }}</p>
                </div>
              @endif
            </div>
          @empty
            <div class="text-sm text-gray-500">
              {{-- 20 Eylul 2026: kullanicinin bildirdigi gercek mantik hatasi
                   - bu yazinin hemen ustunde Google yorumlari gorunuyor
                   olabilir, "hic yorum yok" ifadesi kafa karistiriyordu.
                   Artik acikca SITEMIZ UZERINDEN diye belirtiliyor. --}}
              <span>Sitemiz üzerinden henüz yorum yapılmamıştır — ilk yorumu bırakan siz olabilirsiniz.</span>
            </div>
          @endforelse
        </div>
      </div>
      <div class="bg-white border border-gray-100 rounded-xl p-5 shadow-sm h-fit">
        <h3 class="font-black text-gray-950 mb-3">Yorum bırak</h3>
        @if($canReview)
          <form method="POST" action="{{ brand_route('reviews.store', ['slug' => $facility->slug]) }}" class="space-y-3">
            @csrf
            <select name="rating" required class="border rounded-lg px-3 py-2 w-full bg-white"><option value="">Puan seçin</option><option value="5" @selected(old('rating')=='5')>5 - Çok iyi</option><option value="4" @selected(old('rating')=='4')>4 - İyi</option><option value="3" @selected(old('rating')=='3')>3 - Orta</option><option value="2" @selected(old('rating')=='2')>2 - Zayıf</option><option value="1" @selected(old('rating')=='1')>1 - Kötü</option></select>
            <textarea name="body" placeholder="Deneyiminizi veya görüşme notunuzu yazın" rows="4" class="border rounded-lg px-3 py-2 w-full">{{ old('body') }}</textarea>
            <button class="btn-primary w-full rounded-lg py-2 font-black">Yorumu Gönder</button>
            <p class="text-xs text-gray-400">Yorumlar admin onayından sonra yayınlanır.</p>
          </form>
        @elseif(! $acceptsFamilyRequests)
          {{-- 20 Eylul 2026: kullanicinin talebi - "henuz sahiplenilmedi"
               ifadesi kaldirildi, formu isaret eden ayni yumusak yonlendirme
               (asagidaki @else dalindaki AYNI desen) kullanildi. --}}
          <p class="text-sm text-gray-500">Yorum yapabilmek için önce bu kurumdan <a href="#teklif-talebi" class="font-black text-primary underline">bilgi/fiyat talebi</a> göndermelisiniz.</p>
        @else
          <p class="text-sm text-gray-500">Yorum yapabilmek için önce bu kurumdan <a href="#teklif-talebi" class="font-black text-primary underline">ücret/teklif bilgisi</a> istemelisiniz.</p>
        @endif
      </div>
    </section>
    @endunless

    <section class="mt-10 bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
      <h2 class="text-xl font-black text-gray-950 mb-4">Aile Soruları</h2>
      <div class="space-y-3 mb-5">
        @forelse($facility->answeredQuestions as $question)
          <div class="rounded-lg bg-gray-50 border border-gray-100 p-4">
            <div class="text-sm font-black text-gray-900 mb-1">S: {{ $question->question }}</div>
            <div class="text-sm text-gray-600">C: {{ $question->answer }}</div>
          </div>
        @empty
          <div class="text-sm text-gray-500">
            <span>Henüz yanıtlanmış soru yok.@if($acceptsFamilyRequests) İlk soruyu siz sorabilirsiniz; kurum yetkilisi cevapladığında burada görünür.@endif</span>
          </div>
        @endforelse
      </div>
      @if($acceptsFamilyRequests)
        <form method="POST" action="{{ brand_route('questions.store', ['slug' => $facility->slug]) }}" class="flex flex-col sm:flex-row gap-2">
          @csrf
          @include('themes._shared.partials.honeypot')
          <label for="q-asker-name" class="sr-only">Adınız (opsiyonel)</label>
          <input type="text" id="q-asker-name" name="asker_name" value="{{ old('asker_name') }}" placeholder="Adınız (opsiyonel)" class="border rounded-lg px-3 py-2 text-sm sm:w-48">
          <label for="q-question" class="sr-only">Sorunuz</label>
          @php
            // 28 Eylul 2026: kullanicinin bildirdigi gercek hata - soru
            // kutusundaki ornek TEK ve yasli-bakima ozel ("Alzheimer
            // hastası...") idi, cocuk/rehabilitasyon kurumu sayfasinda da
            // aynen gorunup alakasiz/kotu duruyordu. Bolume gore degisir.
            // NOT: brand_scope degerleri config/brands.php'deki 'scopes'
            // gruplariyla AYNI olmali - cocuk bolumu ['cocuk-bakim','ozel-egitim'],
            // rehabilitasyon bolumu ['rehabilitasyon','fizik-tedavi'] kullanir,
            // duz 'cocuk'/'rehabilitasyon' TEK BASINA hicbir kategoriyle eslesmez.
            $questionPlaceholder = match (true) {
                in_array($facility->category?->brand_scope, ['cocuk-bakim', 'ozel-egitim'], true) => 'Örn: Kaç yaşından itibaren kabul ediyorsunuz?',
                in_array($facility->category?->brand_scope, ['rehabilitasyon', 'fizik-tedavi'], true) => 'Örn: Evde bakım/tedavi hizmeti veriyor musunuz?',
                default => 'Örn: Alzheimer hastası kabul ediyor musunuz?',
            };
          @endphp
          <input type="text" id="q-question" name="question" value="{{ old('question') }}" placeholder="{{ $questionPlaceholder }}" required class="border rounded-lg px-3 py-2 text-sm flex-1">
          <button class="btn-primary rounded-lg px-5 py-2 text-sm font-black whitespace-nowrap">Soru Sor</button>
        </form>
      @else
        {{-- 20 Eylul 2026: kullanicinin talebi - "henuz sahiplenilmedi"
             ifadesi kaldirildi, formu isaret eden yumusak bir yonlendirme
             kullanildi. --}}
        <p class="text-sm text-gray-500">Soru sorabilmek için önce bu kurumdan <a href="#teklif-talebi" class="font-black text-primary underline">bilgi/fiyat talebi</a> göndermelisiniz.</p>
      @endif
    </section>

  </div>

  <div>
    {{-- 20 Eylul 2026: kullanicinin bildirdigi gercek hata - "sticky" hicbir
         breakpoint on eki olmadan TUM ekran boyutlarinda uygulaniyordu;
         mobilde (tek sutuna donusen grid'de) bu, formun ana icerigin
         (galeri/harita) UZERINE yapisip "harita henuz yuklenmeden form
         onde" gibi bir his verdigine yol aciyordu. md:sticky Tailwind
         class'i bu projede daha once hic kullanilmamis oldugu icin
         derlenmis CSS'te YOK (bkz. 18 Eylul 2026 ayni koklu hata) - class
         yerine, derlemeye bagli olmayan kucuk bir <style> blogu ile
         SADECE md+ ekranlarda sticky uygulanir, mobilde normal akista
         haritanin/galerinin ALTINDA duz bir blok olarak kalir. --}}
    <style>
      @media (min-width: 768px) { #teklif-talebi { position: sticky; top: 6rem; } }
    </style>
    <div id="teklif-talebi" class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
      {{-- 31 Agustos 2026: kullanicinin talebi - anlasmali (is_broker_managed)
           bir kurum, sahiplenilmemis olsa bile ZATEN yonetiliyor - "bu
           kurumun yetkilisi misiniz" sorusu artik anlamsiz/kafa karistirici.
           Bunun yerine aileye somut bir deger anlatan bir ibare gosterilir.
           Claim durumundan BAGIMSIZ (sahiplenilmis olsa bile bu bilgi
           degerli), ve kullanicinin ikinci talebi uzerine kutunun ustune,
           en dikkat cekici konuma tasindi + daha belirgin (sari) renk
           verildi - once soluk yesil zeminde secilmiyordu. --}}
      {{-- 2 Eylul 2026: kullanicinin bildirdigi gercek hata - bu kart
           "ayda 2 defa ucretsiz yerinde ziyaret" vaat ediyor, ama ziyaret
           hizmeti anlamli/dogru olan TEK bolum yasli bakim (bkz. asagidaki
           allows_visit_service kartinin ayni kategori kontrolu, ve bu
           konudaki gecmis tartisma: cocuk/rehabilitasyon icin "ziyaret"
           vaadi anlamsiz - aile zaten cocugunu/hastasini gunluk goruyor).
           Kontrol eskiden SADECE is_broker_managed idi, kategoriye
           bakmiyordu - cocuk ve rehabilitasyon bolumundeki anlasmali
           kurumlarda da yanlislikla gorunuyordu. --}}
      @if($facility->is_broker_managed && ($facility->category->brand_scope ?? null) === 'yasli-bakim')
        <div class="rounded-lg bg-amber-100 border-2 border-amber-300 p-4 mb-6">
          <p class="text-sm font-black text-amber-900 mb-1">🤝 Bu kurumu seçerseniz</p>
          <p class="text-sm text-amber-800">Güven Bakım Hizmetleri, ayda 2 defa sizin adınıza ücretsiz yerinde ziyaret gerçekleştirir ve sizi bilgilendirir.</p>
        </div>
      @endif
      @if($acceptsFamilyRequests)
        <h3 class="font-black mb-1 text-gray-950">Ücret / Teklif Bilgisi Al</h3>
        {{-- 29 Agustos 2026: kullanicinin talebi - anlasmali kurumlarda daha
             kisisel bir dokunus, ama abartisiz/durust: SADECE gercekten
             ziyaret edilmisse (site_visited_at) gorunur, "biz her kurumu
             taniyoruz" gibi genel/asilsiz bir vaat degil. Satis dili degil,
             sakin ve bilgilendirici - unlem/vurgu/aciliyet kelimesi yok. --}}
        @if($facility->site_visited_at)
          <p class="text-xs text-gray-500 mb-4">Bu kurumu ekibimiz yerinde ziyaret etti ve yakından tanıyor. Sorularınızı gerçek bilgiyle yanıtlarız.</p>
        @else
          <div class="mb-4"></div>
        @endif
        <form method="POST" action="{{ brand_route('offer-requests.store') }}" class="space-y-3">
          @csrf
          @include('themes._shared.partials.honeypot')
          <input type="hidden" name="facility_id" value="{{ $facility->id }}">
          @php
            // 28 Eylul 2026: kullanicinin talebi - "Ücret/Teklif Bilgisi Al"
            // karti kurum turune (bolumune) gore ozellesin. "Kimin icin?"
            // secenekleri ve alt alandaki isim etiketi artik bolume gore
            // degisir - cocuk bolumunde "Kendim icin"/"Anne-Babam icin"
            // anlamsizdi, yasli bakimda "Çocuğum icin" anlamsizdi. Rehabilitasyon
            // herkesi kapsayabildigi icin TUM secenekler orada kalir.
            // NOT: brand_scope degerleri config/brands.php'deki 'scopes'
            // gruplariyla AYNI olmali - cocuk bolumu ['cocuk-bakim','ozel-egitim'],
            // rehabilitasyon bolumu ['rehabilitasyon','fizik-tedavi'] kullanir.
            $isCocukBolumu = in_array($facility->category?->brand_scope, ['cocuk-bakim', 'ozel-egitim'], true);
            $isYasliBolumu = ($facility->category?->brand_scope ?? null) === 'yasli-bakim';
            $careForOptions = match (true) {
                $isCocukBolumu => ['cocuk' => 'Çocuğum için', 'yakin' => 'Yakınım için'],
                $isYasliBolumu => ['kendisi' => 'Kendim için', 'anne-baba' => 'Anne/Babam için', 'yakin' => 'Yakınım için'],
                default => ['kendisi' => 'Kendim için', 'anne-baba' => 'Anne/Babam için', 'cocuk' => 'Çocuğum için', 'yakin' => 'Yakınım için'],
            };
            $patientNamePlaceholder = $isCocukBolumu ? 'Çocuğun adı (opsiyonel)' : 'Hasta adı (opsiyonel)';
            // 30 Eylul 2026: kullanicinin talebi - yeni kriter alanlari
            // (yas/tarih/butce) da bolume ozel etiket ve ikna edici bir
            // aciklamayla sunulmali, boyle bos bir "ekstra alan" gibi
            // durmamali - doldurulma oranini etkiler.
            $isRehabBolumu = in_array($facility->category?->brand_scope, ['rehabilitasyon', 'fizik-tedavi'], true);
            $ageLabel = $isCocukBolumu ? 'Çocuğun yaşı (opsiyonel)' : 'Yaşı (opsiyonel)';
            $startDateLabel = match (true) {
                $isCocukBolumu => 'Ne zaman başlamak istiyorsunuz?',
                $isRehabBolumu => 'Tedaviye ne zaman başlamak istiyorsunuz?',
                default => 'Ne zaman ihtiyacınız var?',
            };
            $criteriaIntro = match (true) {
                $isCocukBolumu => 'Çocuğunuzun yaşını ve bütçenizi paylaşırsanız, kurum size özel, daha hızlı ve isabetli bir teklif hazırlayabilir.',
                $isYasliBolumu => 'Yaşı, ihtiyaç tarihini ve bütçenizi paylaşırsanız, kurum durumunuza en uygun teklifi hızlıca hazırlayabilir.',
                $isRehabBolumu => 'Yaşı ve tedaviye ne zaman başlamak istediğinizi paylaşırsanız, kurum size en uygun planı ve teklifi hazırlayabilir.',
                default => 'Bu bilgileri paylaşırsanız, kurum size daha isabetli ve hızlı bir teklif hazırlayabilir.',
            };
          @endphp
          <label for="offer-care-for" class="sr-only">Kimin için?</label>
          <select id="offer-care-for" name="care_for" class="border rounded-lg px-3 py-2 w-full bg-white">
            <option value="">Kimin için? (opsiyonel)</option>
            @foreach($careForOptions as $value => $label)
              <option value="{{ $value }}" @selected(old('care_for')==$value)>{{ $label }}</option>
            @endforeach
          </select>
          <label for="offer-patient-name" class="sr-only">{{ $patientNamePlaceholder }}</label>
          <input type="text" id="offer-patient-name" name="patient_name" value="{{ old('patient_name') }}" placeholder="{{ $patientNamePlaceholder }}" class="border rounded-lg px-3 py-2 w-full">
          {{-- 30 Eylul 2026: kullanicinin talebi - mevcut, calisan forma
               kucuk ve risksiz bir ek: yas, ihtiyac tarihi, butce araligi.
               Hepsi opsiyonel - dolduran aile daha isabetli/hizli teklif
               alir, doldurmayan formu yine de gonderebilir. Bolume ozel
               etiket + ikna edici aciklama ile sunulur (kullanicinin acik
               talebi - bos/anlamsiz "ekstra alan" gibi durmamali). --}}
          <p class="text-xs text-gray-500 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2">💡 {{ $criteriaIntro }}</p>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label for="offer-patient-age" class="sr-only">{{ $ageLabel }}</label>
              <input type="number" id="offer-patient-age" name="patient_age" min="0" max="120" value="{{ old('patient_age') }}" placeholder="{{ $ageLabel }}" class="border rounded-lg px-3 py-2 w-full">
            </div>
            <div>
              <label for="offer-needed-from" class="text-[11px] text-gray-400 block mb-0.5">{{ $startDateLabel }}</label>
              <input type="date" id="offer-needed-from" name="needed_from" value="{{ old('needed_from') }}" class="border rounded-lg px-3 py-2 w-full text-sm">
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label for="offer-budget-min" class="sr-only">Min bütçe (TL, opsiyonel)</label>
              <input type="number" id="offer-budget-min" name="budget_min" min="0" step="100" value="{{ old('budget_min') }}" placeholder="Min bütçe (TL)" class="border rounded-lg px-3 py-2 w-full">
            </div>
            <div>
              <label for="offer-budget-max" class="sr-only">Max bütçe (TL, opsiyonel)</label>
              <input type="number" id="offer-budget-max" name="budget_max" min="0" step="100" value="{{ old('budget_max') }}" placeholder="Max bütçe (TL)" class="border rounded-lg px-3 py-2 w-full">
            </div>
          </div>
          <label for="offer-full-name" class="sr-only">Adınız Soyadınız</label>
          <input type="text" id="offer-full-name" name="full_name" value="{{ old('full_name') }}" placeholder="Adınız Soyadınız" required class="border rounded-lg px-3 py-2 w-full">
          <label for="offer-phone" class="sr-only">Telefon</label>
          <input type="text" id="offer-phone" name="phone" value="{{ old('phone') }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-full">
          <label for="offer-email" class="sr-only">E-posta</label>
          <input type="email" id="offer-email" name="email" value="{{ old('email') }}" placeholder="E-posta" class="border rounded-lg px-3 py-2 w-full">
          <label for="offer-message" class="sr-only">Mesajınız / ihtiyaç detayı</label>
          <textarea id="offer-message" name="message" placeholder="Mesajınız / ihtiyaç detayı" rows="3" class="border rounded-lg px-3 py-2 w-full">{{ old('message') }}</textarea>
          <button class="btn-primary w-full py-2 rounded-lg font-black">Ücret Bilgisi İste</button>
          {{-- 30 Eylul 2026: kullanicinin talebi - "giris yapma sartini
               kaldir", bu metin artik gercek disi oldugu icin guncellendi. --}}
          <p class="text-xs text-gray-400">Hesap oluşturmanıza gerek yok — talebiniz doğrudan kuruma iletilir.</p>
          {{-- 15 Ekim 2026: kullanicinin talebi - SADECE anlasmali
               (is_broker_managed) kurumlarda bu sure belirtilir (gercek
               operasyonel pratik: 10-30 dakika) - sahipli (is_claimed)
               kurumlarda EKLENMEZ, kullanicinin acik talebi. --}}
          @if($facility->is_broker_managed)
            <p class="text-xs font-semibold mt-1" style="color: {{ $colors['primary'] }};">⚡ Talebiniz ortalama 10-30 dakika içinde değerlendirilir.</p>
          @endif
        </form>
        {{-- 31 Agustos 2026: kullanicinin bildirdigi gercek hata - burada
             anlasmali kurumlarda bile HALA kurumun kendi ham numarasi
             yaziyordu, facility_public_contact_phone() ayni kurali
             (anlasmaliysa Guven Bakim numarasi) burada da uygular.
             1 Eylul 2026: bu numara sadece DUZ METIN olarak yaziyordu
             (tel: linki degildi) ve WhatsApp butonu hic yoktu - anlasmali
             ama sahiplenilmemis bir kurum artik BU dala dustugu icin
             (bkz. $acceptsFamilyRequests), direkt arama/WhatsApp imkani
             kaybolmus olurdu. --}}
        {{-- 8 Eylul 2026: kullanicinin talebi - anlaşmalı (is_broker_managed)
             kurumlarda ham 0850'li numarayi duz metin olarak gostermek
             "itici" geliyordu (ozellikle bu numara zaten kurumun kendi
             hatti degil, facility_public_contact_phone()'un dondurdugu
             paylasimli Güven Bakım hatti). Anlaşmalı kurumlarda artik
             numara YAZILMIYOR, sadece diger buton (📞 Kurumu Ara, asagida
             876. satirdaki AYNI stil) gorunuyor. Gercekten sahiplenilmis
             (kendi hatti olan) kurumlarda numara aynen gosterilmeye devam eder. --}}
        @if(($contactPhoneClaimed = facility_public_contact_phone($facility)) && ! $facility->is_broker_managed)
          <a href="tel:{{ $contactPhoneClaimed }}" data-kurum-iletisim="arama" class="block mt-4 text-sm font-black text-center" style="color: {{ $colors['primary'] }};">📞 {{ $contactPhoneClaimed }}</a>
        @elseif($contactPhoneClaimed)
          <a href="tel:{{ $contactPhoneClaimed }}" data-kurum-iletisim="arama" class="flex items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-black text-white text-center shadow-sm hover:shadow-md transition mt-4" style="background: {{ $colors['primary'] }};">📞 Hemen Ara</a>
        @endif
        @if($claimedWhatsappUrl = facility_public_whatsapp_url($facility))
          <a href="{{ $claimedWhatsappUrl }}" data-kurum-iletisim="whatsapp" target="_blank" rel="noopener" class="block mt-2 text-sm font-black text-center" style="color: #128C4A;">💬 WhatsApp'tan Yaz</a>
        @endif


        <div class="mt-6 pt-6 border-t">
          <h3 class="font-black mb-3 text-gray-950">Ziyaret / randevu talebi</h3>
          <form method="POST" action="{{ brand_route('visit-requests.store', ['slug' => $facility->slug]) }}" class="space-y-3">
            @csrf
            @include('themes._shared.partials.honeypot')
            <label for="visit-full-name" class="sr-only">Adınız Soyadınız</label>
            <input type="text" id="visit-full-name" name="full_name" value="{{ old('full_name') }}" placeholder="Adınız Soyadınız" required class="border rounded-lg px-3 py-2 w-full">
            <label for="visit-phone" class="sr-only">Telefon</label>
            <input type="text" id="visit-phone" name="phone" value="{{ old('phone') }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-full">
            <label for="visit-email" class="sr-only">E-posta</label>
            <input type="email" id="visit-email" name="email" value="{{ old('email') }}" placeholder="E-posta" class="border rounded-lg px-3 py-2 w-full">
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label for="visit-preferred-day" class="sr-only">Tercih edilen gün</label>
                <select id="visit-preferred-day" name="preferred_day" class="border rounded-lg px-3 py-2 w-full bg-white"><option value="">Gün</option><option @selected(old('preferred_day')=='Hafta içi')>Hafta içi</option><option @selected(old('preferred_day')=='Hafta sonu')>Hafta sonu</option><option @selected(old('preferred_day')=='Fark etmez')>Fark etmez</option></select>
              </div>
              <div>
                <label for="visit-preferred-time" class="sr-only">Tercih edilen saat</label>
                <select id="visit-preferred-time" name="preferred_time" class="border rounded-lg px-3 py-2 w-full bg-white"><option value="">Saat</option><option @selected(old('preferred_time')=='Sabah')>Sabah</option><option @selected(old('preferred_time')=='Öğlen')>Öğlen</option><option @selected(old('preferred_time')=='Akşamüstü')>Akşamüstü</option></select>
              </div>
            </div>
            <label for="visit-message" class="sr-only">Ziyaret notu</label>
            <textarea id="visit-message" name="message" placeholder="Ziyaret notu" rows="2" class="border rounded-lg px-3 py-2 w-full">{{ old('message') }}</textarea>
            <button class="w-full rounded-lg border border-primary text-primary font-black py-2">Ziyaret Talebi Gönder</button>
          </form>
        </div>

        {{-- 30 Eylul 2026: kullanicinin talebi - "Kontenjan Sor" bolumu
             TUM kurumlar icin pasife alindi (silinmedi, gerektiginde
             yeniden aktif edilebilir). --}}
        {{--
        <div class="mt-6 pt-6 border-t">
          <h3 class="font-black mb-1 text-gray-950">Kontenjan Sor</h3>
          <p class="text-xs text-gray-500 mb-3">Tek tıkla "Boş yer var mı?" sorusu kuruma iletilir.</p>
          <form method="POST" action="{{ brand_route('visit-requests.availability', ['slug' => $facility->slug]) }}" class="flex gap-2">
            @csrf
            @include('themes._shared.partials.honeypot')
            <label for="avail-full-name" class="sr-only">Adınız</label>
            <input type="text" id="avail-full-name" name="full_name" value="{{ old('full_name') }}" placeholder="Adınız" required class="border rounded-lg px-3 py-2 w-1/2 text-sm">
            <label for="avail-phone" class="sr-only">Telefon</label>
            <input type="text" id="avail-phone" name="phone" value="{{ old('phone') }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-1/2 text-sm">
            <button class="whitespace-nowrap rounded-lg bg-gray-900 text-white font-black px-3 text-sm">Sor</button>
          </form>
        </div>
        --}}
      @else
        {{-- 20 Eylul 2026: kullanicinin talebi - "Bu kurum henüz
             sahiplenilmedi" basligi ve "ön kayit profilidir" aciklamasi
             sayfayi "isE yaramaz" hissettirip ailenin asagidaki formu
             gondermekten vazgecmesine yol aciyordu - kaldirildi. Form
             dogrudan, hicbir olumsuz on bilgi olmadan gosterilir. --}}
        {{-- 17 Agustos 2026: kullanicinin talebi - sahiplenilmemis kurumda
             platform-ici teklif/ziyaret akisi olmadigi icin, ziyaretcinin
             kuruma DOGRUDAN ulasabilecegi 2 buton (arama+WhatsApp) eklendi.
             Tiklamalar Facility::engagementStats30d() icin kaydedilir -
             kurum sahiplenmeye tesvik edilirken gercek talep kanitina
             donusur (bkz. yukaridaki Kurum Performansi karti). --}}
        {{-- 31 Agustos 2026: kullanicinin bildirdigi gercek hata - bu 2 buton
             ailelere gosterildigi halde kurumun KENDI numarasina ve
             (WhatsApp'ta) kuruma hitap eden sahiplenme davet metnine
             gidiyordu. facility_public_contact_phone()/facility_public_whatsapp_url()
             anlasmali (is_broker_managed) kurumlarda Guven Bakim
             numarasina yonlendirir, aile-hitapli normal bir mesaj kullanir. --}}
        {{-- 20 Eylul 2026: kullanicinin talebi - on kayitli (sahiplenilmemis
             VE anlasmali olmayan) kurumlarda artik dogrudan telefon/WhatsApp
             butonu YOK (aile kurumla platform disinda, takipsiz iletisime
             geciyordu). Tek bir "Bilgi ve Fiyat Talep Et" formu var - bu
             veri admin panelinde (Kurum İlgi Talepleri) toplanip kurumu
             anlasmali olmaya ikna etmek icin kullanilacak. bkz.
             FacilityInterestLeadController. --}}
        {{-- 22 Eylul 2026: kullanicinin talebi - abonelik ozelligi. Odemesi
             GECERLI ("aktif") olan kurumlarda dogrudan telefon/WhatsApp
             butonu goruntulenir - odeme suresi dolunca (isActiveSubscriber()
             canli hesaplanir, ayri bir "aktif" bayragi YOK) bu blok bir
             sonraki sayfa yuklemesinde otomatik kaybolur, sadece asagidaki
             form kalir. --}}
        @if($facility->isActiveSubscriber())
          @if($subscriberPhone = facility_public_contact_phone($facility))
            <a href="tel:{{ $subscriberPhone }}" data-contact-track="phone" data-kurum-iletisim="arama" class="flex items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-black text-white text-center shadow-sm hover:shadow-md transition mb-3" style="background: {{ $colors['primary'] }};">📞 Hemen Ara</a>
          @endif
          @if($subscriberWhatsapp = facility_public_whatsapp_url($facility))
            <a href="{{ $subscriberWhatsapp }}" target="_blank" rel="noopener" data-contact-track="whatsapp" data-kurum-iletisim="whatsapp" class="block text-sm font-black text-center mb-4" style="color: #128C4A;">💬 WhatsApp'tan Yaz</a>
          @endif
        @endif
        {{-- 6 Kasım 2026: kullanıcının talebi - ön kayıtlı kurumda da "Ara" ve "WhatsApp" düğmeleri görünür;
             numara kapalı olduğu için basınca kısa form penceresi açılır ("talebiniz kuruma iletilir").
             Basışlar kurum için "aramak / yazmak istedi" olarak sayılır (bkz. EngagementController::olay). --}}
        @if(! $facility->isActiveSubscriber() && ! in_array($facility->id, (array) session('ilgi_talebi_gonderildi', []), true))
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;">
            <button type="button" data-ilgi-ac="arama" data-kurum-iletisim="arama-istek" style="display:flex;align-items:center;justify-content:center;gap:6px;border-radius:12px;padding:12px 10px;font-weight:900;font-size:14px;color:#fff;background:{{ $colors['primary'] }};border:0;cursor:pointer;">📞 Ara</button>
            <button type="button" data-ilgi-ac="whatsapp" data-kurum-iletisim="whatsapp-istek" style="display:flex;align-items:center;justify-content:center;gap:6px;border-radius:12px;padding:12px 10px;font-weight:900;font-size:14px;color:#fff;background:#1fa855;border:0;cursor:pointer;">💬 WhatsApp</button>
          </div>
          <dialog id="ilgi-pencere" aria-labelledby="ilgi-pencere-baslik" style="border:0;border-radius:18px;padding:0;width:min(92vw,420px);box-shadow:0 30px 80px rgba(0,0,0,.35);">
            <form method="POST" action="{{ route('facility-interest-leads.store') }}" data-ilgi-formu style="padding:22px;display:grid;gap:10px;">
              @csrf
              <div style="position:absolute;left:-9999px;top:-9999px;" aria-hidden="true"><label for="hp-website-pencere">Web siteniz</label><input type="text" id="hp-website-pencere" name="website" tabindex="-1" autocomplete="off"></div>
              <input type="hidden" name="facility_id" value="{{ $facility->id }}">
              <input type="hidden" name="kaynak" value="arama" data-ilgi-kaynak>
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                <h3 id="ilgi-pencere-baslik" style="margin:0;font-size:18px;font-weight:900;color:#111827;">{{ $facility->name }} ile iletişime geçin</h3>
                <button type="button" data-ilgi-kapat aria-label="Kapat" style="border:0;background:#f3f4f6;border-radius:999px;width:32px;height:32px;font-size:16px;cursor:pointer;flex:none;">✕</button>
              </div>
              <p style="margin:0;font-size:14px;color:#4b5563;line-height:1.5;">Bu kurumun iletişim bilgileri henüz doğrulanmadı. Adınızı ve telefonunuzu bırakın, <b>talebiniz kuruma iletilir</b>.</p>
              <label for="pencere-ad" class="sr-only">Adınız Soyadınız</label>
              <input type="text" id="pencere-ad" name="full_name" placeholder="Adınız Soyadınız" required autocomplete="name" style="border:1px solid #d1d5db;border-radius:10px;padding:10px 12px;font-size:15px;width:100%;">
              <label for="pencere-tel" class="sr-only">Telefon</label>
              <input type="tel" id="pencere-tel" name="phone" placeholder="Telefon" required autocomplete="tel" inputmode="tel" style="border:1px solid #d1d5db;border-radius:10px;padding:10px 12px;font-size:15px;width:100%;">
              <label for="pencere-not" class="sr-only">Notunuz (isteğe bağlı)</label>
              <textarea id="pencere-not" name="message" rows="2" placeholder="Notunuz (isteğe bağlı)" style="border:1px solid #d1d5db;border-radius:10px;padding:10px 12px;font-size:15px;width:100%;"></textarea>
              <button style="border:0;border-radius:12px;padding:12px;font-weight:900;font-size:15px;color:#fff;background:{{ $colors['primary'] }};cursor:pointer;">📩 Talebimi İlet</button>
            </form>
          </dialog>
          <script>
          (function () {
            var pencere = document.getElementById('ilgi-pencere');
            if (!pencere) return;
            var kaynak = pencere.querySelector('[data-ilgi-kaynak]');
            document.querySelectorAll('[data-ilgi-ac]').forEach(function (btn) {
              btn.addEventListener('click', function () {
                kaynak.value = btn.getAttribute('data-ilgi-ac');
                if (typeof pencere.showModal === 'function') {
                  pencere.showModal();
                  var ad = document.getElementById('pencere-ad');
                  if (ad) ad.focus();
                } else {
                  var hedef = document.getElementById('ilgi-formu');
                  if (hedef) hedef.scrollIntoView({ behavior: 'smooth' });
                }
              });
            });
            pencere.querySelector('[data-ilgi-kapat]').addEventListener('click', function () { pencere.close(); });
            pencere.addEventListener('click', function (e) { if (e.target === pencere) pencere.close(); });
          })();
          </script>
        @endif
        {{-- 28 Ekim 2026: kullanıcının talebi - gönderen kişiye "talebiniz alındı" mutlaka gösterilir
             ve aynı oturumda bu kuruma tekrar gönderilemez (bkz. FacilityInterestLeadController). --}}
        <div id="ilgi-formu" style="scroll-margin-top:90px;"></div>
        @if(in_array($facility->id, (array) session('ilgi_talebi_gonderildi', []), true))
          <div role="status" class="rounded-xl border-2 p-4 text-center" style="border-color:#86efac;background:#f0fdf4;">
            <div class="text-2xl" aria-hidden="true">✅</div>
            <p class="font-black mt-1" style="color:#166534;">Talebiniz alındı</p>
            <p class="text-sm mt-1" style="color:#15803d;">Ortalama 30 dakika - 1 saat içinde size dönüş yapılacaktır. Bu kurum için yeniden form göndermenize gerek yok.</p>
          </div>
        @else
        <form method="POST" action="{{ route('facility-interest-leads.store') }}" class="space-y-3" data-ilgi-formu>
          @csrf
          @include('themes._shared.partials.honeypot')
          <input type="hidden" name="facility_id" value="{{ $facility->id }}">
          <input type="hidden" name="kaynak" value="form">
          <label for="lead-full-name" class="sr-only">Adınız Soyadınız</label>
          <input type="text" id="lead-full-name" name="full_name" value="{{ old('full_name') }}" placeholder="Adınız Soyadınız" required class="border rounded-lg px-3 py-2 w-full">
          <label for="lead-phone" class="sr-only">Telefon</label>
          <input type="text" id="lead-phone" name="phone" value="{{ old('phone') }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-full">
          <label for="lead-email" class="sr-only">E-posta (opsiyonel)</label>
          <input type="email" id="lead-email" name="email" value="{{ old('email') }}" placeholder="E-posta (opsiyonel)" class="border rounded-lg px-3 py-2 w-full">
          <label for="lead-message" class="sr-only">Mesajınız (opsiyonel)</label>
          <textarea id="lead-message" name="message" placeholder="Mesajınız (opsiyonel)" rows="2" class="border rounded-lg px-3 py-2 w-full">{{ old('message') }}</textarea>
          <button class="w-full flex items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-black text-white text-center shadow-sm hover:shadow-md transition" style="background: {{ $colors['primary'] }};">📩 Bilgi ve Fiyat Talep Et</button>
          {{-- 15 Ekim 2026: kullanicinin talebi - on kayitli (sahipsiz,
               anlasmasiz) kurumlarda gercek operasyonel pratik: 30 dakika-1
               saat. --}}
          <p class="text-xs font-semibold mt-1" style="color: {{ $colors['primary'] }};">⚡ Talebiniz ortalama 30 dakika - 1 saat içinde değerlendirilir.</p>
        </form>
        <script>
        // 28 Ekim 2026: ilk basışta düğme kilitlenir - art arda basılsa da tek talep gider.
        document.querySelectorAll('[data-ilgi-formu]').forEach(function (form) {
          form.addEventListener('submit', function (e) {
            if (form.dataset.gonderiliyor) { e.preventDefault(); return; }
            form.dataset.gonderiliyor = '1';
            var btn = form.querySelector('button:not([type="button"])');
            if (btn) { btn.disabled = true; btn.style.opacity = '.7'; btn.textContent = '⏳ Gönderiliyor…'; }
          });
        });
        </script>
        @endif
        {{-- 6 Kasım 2026: tıklama ölçümü sayfa sonundaki tek betiğe taşındı (tüm kurumlar için). --}}
      @endif

      @if(! $facility->is_claimed && ! $facility->is_broker_managed)
        <div class="mt-6 pt-6 border-t">
          <p class="text-sm text-gray-600 mb-2">Bu kurumun yetkilisi misiniz?</p>
          {{-- 28 Agustos 2026: kullanicinin talebi - buton adi daha dogrudan
               bir soru haline getirildi ve WhatsApp butonuyle (yesil)
               karismamasi icin amber tonu secildi - dikkat cekmeli ama
               abartili olmamali diye duz beyaz-yazili degil, yumusak
               amber zeminli/koyu amber yazili bir stil kullanildi. --}}
          <a href="{{ brand_route('facility-claim.create', ['slug' => $facility->slug]) }}" class="block text-center bg-amber-50 border-2 border-amber-400 text-amber-800 font-black py-2 rounded-lg hover:bg-amber-100 transition">Kurum Size mi Ait?</a>
        </div>
      @endif

      {{-- 26 Agustos 2026: kullanicinin talebi - is basvurusu butonu SADECE
           sahiplenilmis veya aracilik (is_broker_managed) kurumlarda, VE
           SADECE yasli-bakim/cocuk bolumlerinde gorunur - hicbir haberi
           olmayan bir on-kayitli kuruma "sana eleman buldum" demek anlamsiz
           olurdu (kullanicinin acik talebi). Ayni gun bulunan gercek hata:
           "!== 'rehabilitasyon'" kontrolu SADECE o tek brand_scope degerini
           disliyordu, ama "Nörolojik Rehabilitasyon Merkezi" kategorisinin
           brand_scope'u 'fizik-tedavi' oldugu icin sizip buton yanlislikla
           bir rehabilitasyon kurumunda goruyordu - DAHIL ETME listesine
           cevrildi (bkz. JobApplicationController::abortUnlessEligible()
           ayni tarihli yorum, sunucu tarafi kontrol de ayni sekilde duzeltildi). --}}
      @if(($facility->is_claimed || $facility->is_broker_managed) && in_array($facility->category->brand_scope ?? null, ['yasli-bakim', 'cocuk-bakim'], true))
        <div class="mt-6 pt-6 border-t">
          <p class="text-sm text-gray-600 mb-2">Bu kurumda çalışmak ister misiniz?</p>
          <a href="{{ brand_route('job-application.create', ['slug' => $facility->slug]) }}" class="block text-center border border-primary text-primary font-black py-2 rounded-lg">Burada Çalışmak İstiyorum</a>
        </div>
      @endif

      {{-- 26 Agustos 2026: kullanicinin talebi - "bakim takip ziyareti"
           (ucretli, aile paneli uzerinden talep edilen periyodik ziyaret+
           rapor hizmeti). SADECE yasli-bakim bolumunde VE admin'in acikca
           izin verdigi (allows_visit_service) kurumlarda gorunur - kurumun
           onayi olmadan ucuncu bir ziyaretci gonderilmesi rahatsizlik
           yaratabilir. Sahiplenme durumundan (is_claimed/is_broker_managed)
           BILEREK BAGIMSIZ - on kayitli bir kurum da admin onayiyla acik
           olabilir (kullanicinin acik talebi). --}}
      @if(($facility->category->brand_scope ?? null) === 'yasli-bakim' && $facility->allows_visit_service)
        <div class="mt-6 pt-6 border-t">
          <p class="text-sm text-gray-600 mb-2">Yakınınız burada mı kalıyor? Ekibimiz düzenli ziyaret edip size raporlayabilir.</p>
          <a href="{{ brand_route('family.visit-service.create', ['facility' => $facility->slug]) }}" class="block text-center bg-primary text-white font-black py-2 rounded-lg">Yakınımı Ziyaret Et</a>
        </div>
      @endif
    </div>
  </div>
</div>

@php
  $rehberYazilari = \App\Models\ContentPage::kapsamIcinYazilar($facility->category?->brand_scope, (int) $facility->id);
@endphp
@if($rehberYazilari->isNotEmpty())
  {{-- 5 Kasım 2026: konuyla ilgili rehber yazıları (aileye yardımcı + yazılara iç bağlantı). --}}
  <div class="max-w-6xl mx-auto px-4 pb-10">
    <h2 class="font-black text-xl mt-4 mb-4">Karar Verirken Yardımcı Yazılar</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
      @foreach($rehberYazilari as $yazi)
        <a href="{{ $yazi['url'] }}" class="flex items-center gap-3 bg-white border border-gray-100 rounded-lg p-2 hover:shadow-md transition group">
          @if($yazi['kapak'])<img src="{{ $yazi['kapak'] }}" alt="" loading="lazy" width="96" height="54" style="width:96px;height:54px;object-fit:cover;border-radius:6px;flex-shrink:0;">@endif
          <div class="text-sm font-black text-gray-950" style="line-height:1.35;">{{ $yazi['baslik'] }}</div>
        </a>
      @endforeach
    </div>
  </div>
@endif

@if($related->isNotEmpty())
  {{-- 12 Agustos 2026: kullanicinin talebi - "Benzer Kurumlar" tum kurum
       detaylari ve islemler BITTIKTEN SONRA, sayfanin gercek sonunda,
       tam genislikte ayri bir kesif bolumu olarak gorunmeli - 2 sutunlu
       izlem/form alaninin ortasina sikismis olmamali. --}}
  {{-- 14 Agustos 2026: kullanicinin talebi - burada listeleme sayfasindaki
       BUYUK karti (foto+aciklama+4 buton) kullanmak, ozellikle mobilde,
       kurumlarin "ic ice gecmis" gibi hissettiren, ekran boyu kartlar
       yiginina yol aciyordu. Bu sadece bir kesif/yonlendirme listesi -
       kucuk, yatay mini-kartlar (kucuk gorsel + isim + ilce) yeterli. --}}
  <div class="max-w-6xl mx-auto px-4 pb-10">
    <h2 class="font-black text-xl mt-4 mb-4">Benzer Kurumlar</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
      @foreach($related as $r)
        @php $rImg = facility_card_image($r, $section); @endphp
        <a href="{{ brand_route('facilities.show', ['slug' => $r->slug]) }}" class="flex items-center gap-3 bg-white border border-gray-100 rounded-lg p-2 hover:shadow-md transition group">
          <div class="w-14 h-14 shrink-0 rounded-md overflow-hidden bg-gray-50">
            <img loading="lazy" decoding="async" src="{{ $rImg }}" alt="{{ $r->name }}" class="w-full h-full object-cover group-hover:scale-105 transition">
          </div>
          <div class="min-w-0">
            <div class="text-sm font-black text-gray-950 line-clamp-1">{{ $r->name }}</div>
            <div class="text-xs text-gray-500 line-clamp-1">{{ $r->city->name }} · {{ $r->district }}</div>
            @if($r->is_featured)<span class="inline-block mt-0.5 text-[10px] font-black text-amber-700">⭐ Öne Çıkan</span>@endif
            @if($r->is_broker_managed)<span class="inline-block mt-0.5 text-[10px] font-black text-blue-700">🤝 Anlaşmalı</span>@endif
          </div>
        </a>
      @endforeach
    </div>
  </div>
@endif
<div class="max-w-6xl mx-auto px-4 pb-10">
    {{-- 9 Kasım 2026 (SEO): kurumun ilçe rehberine metin bağlantısı (tasarım değişmez, tek satır). --}}
    @if(($serviceSection['slug'] ?? null) && ($facility->city->slug ?? null))
      <a href="{{ brand_route('location-guide.show', array_filter(['sectionSlug' => $serviceSection['slug'], 'citySlug' => $facility->city->slug, 'districtSlug' => $facility->district ? \Illuminate\Support\Str::slug($facility->district) : null])) }}" style="display:inline-block;margin-top:14px;font-size:14px;font-weight:800;text-decoration:underline;color:inherit;">{{ $facility->district ?: ($facility->city->name ?? '') }} bölgesindeki tüm {{ mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], kurum_turu_cogul($serviceSection['seo_title'] ?? $serviceSection['title'])), 'UTF-8') }} →</a>
    @endif
</div>

@if($acceptsFamilyRequests)
  {{-- 12 Agustos 2026: kullanicinin talebi - "bu uygulamanin kalbi"
       (fiyat/teklif talebi) mobilde sayfa kaydirilirken GOZDEN
       KAYBOLMAMALI. Masaustunde sag sutundaki form zaten sticky; mobilde
       o sutun icerigin en altina dustugu icin, ekranin altina SABIT,
       her an tiklanabilir bir CTA cubugu eklendi (yalniz mobilde
       gorunur, lg: ve ustunde gizli - masaustunde zaten gorunur form var). --}}
  <div class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white border-t border-gray-200 shadow-[0_-4px_16px_rgba(0,0,0,0.08)] px-4 py-3">
    <a href="#teklif-talebi" class="flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-sm font-black text-white text-center" style="background: {{ $colors['primary'] }};">
      💬 Ücret / Teklif Bilgisi Al
    </a>
  </div>
  <div class="lg:hidden h-20"></div>
  {{-- Sohbet ikonu bu sabit CTA cubuguyla cakismasin diye mobilde yukari itiliyor. --}}
  <style>@media (max-width: 1023px) { :root { --chat-toggle-bottom: 5.75rem; } }</style>
@endif

@php
  // 14 Agustos 2026: kullanicinin talebi uzerine yapilan SEO denetiminde
  // bulundu - aggregateRating HER kurumda kosulsuz yayinlaniyordu,
  // reviewCount site-ici gercek yorum sayisi 0 olsa bile max(1, 0) ile
  // hep en az 1 gosteriliyordu (Google Maps'ten aktarilan rating - onlarca/
  // yuzlerce GERCEK Google yorumunun ortalamasi - sanki sitede 1 yorumla
  // olusmus gibi sunuluyordu, bu Google'in yapilandirilmis veri kurallarina
  // aykiri). Artik SADECE sitede gercekten onayli yorum varsa yayinlaniyor,
  // reviewCount de gercek sayiyi yansitiyor.
  //
  // 17 Agustos 2026: kullanicinin talebi uzerine yapilan SEO gelistirmesi
  // sirasinda canli sayfada bulundu - anahtar '@@context' olarak yazilmisti
  // (cift @), JSON ciktisinda GERCEKTEN "@@context" olarak yayinlaniyordu.
  // Google'in yapilandirilmis veri ayristiricisi tam olarak '@context'
  // bekler, "@@context" gecersiz sayilip TUM blok sessizce yok sayilir -
  // yani bu ozellik simdiye kadar hicbir zaman calismamis. Ayni gecis
  // sirasinda: bos alanlar artik "null" olarak degil hic yazilmiyor, kurum
  // gorseli/tam kategoriye gore tur/fiyat araligi/gercek konum (varsa)
  // eklendi - bkz. GeocodingService ayni tarihli calisma, artik cok daha
  // fazla kurumun gercek koordinati var.
  $reviewCount = $facility->approvedReviews->count();
  $schemaType = match ($sectionSlug) {
    'cocuk' => 'ChildCare',
    'rehabilitasyon' => 'MedicalBusiness',
    default => 'LocalBusiness',
  };
  $facilitySchema = array_filter([
    '@context' => 'https://schema.org',
    '@type' => $schemaType,
    'name' => $facility->name,
    'description' => filled($facility->publicDescription()) ? strip_tags($facility->publicDescription()) : null,
    'telephone' => $facility->phone ?: null,
    'image' => facility_card_image($facility),
    'url' => brand_route('facilities.show', ['slug' => $facility->slug]),
    'address' => array_filter([
      '@type' => 'PostalAddress',
      'streetAddress' => $facility->address ?: null,
      'addressLocality' => trim(($facility->district ? $facility->district.', ' : '').($facility->city->name ?? '')) ?: null,
      'addressCountry' => 'TR',
    ]),
  ]);
  if ($facility->hasPreciseLocation()) {
    $facilitySchema['geo'] = [
      '@type' => 'GeoCoordinates',
      'latitude' => (float) $facility->lat,
      'longitude' => (float) $facility->lng,
    ];
  }
  if ($facility->price_min || $facility->price_max) {
    $facilitySchema['priceRange'] = $facility->price_min && $facility->price_max
      ? number_format($facility->price_min, 0).' - '.number_format($facility->price_max, 0).' TL'
      : number_format($facility->price_min ?: $facility->price_max, 0).' TL';
  }
  // 3 Kasım 2026: kullanıcının talebi (maksimum görünürlük) - taranan çalışma
  // saatleri (opening_hours: "07:30 - 18:00", "24 saat açık", "Kapalı")
  // Google'ın anladığı openingHoursSpecification olarak eklenir. "Kapalı"
  // günler yazılmaz; tanınmayan biçimler sessizce atlanır (uydurma yok).
  $gunler = ['Pazartesi' => 'Monday', 'Salı' => 'Tuesday', 'Çarşamba' => 'Wednesday', 'Perşembe' => 'Thursday', 'Cuma' => 'Friday', 'Cumartesi' => 'Saturday', 'Pazar' => 'Sunday'];
  $saatSemasi = [];
  foreach ((array) ($facility->opening_hours ?? []) as $gun => $deger) {
    if (! isset($gunler[$gun]) || ! is_string($deger)) {
      continue;
    }
    if (preg_match('/24\s*saat/u', $deger)) {
      $saatSemasi[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/'.$gunler[$gun], 'opens' => '00:00', 'closes' => '23:59'];
      continue;
    }
    preg_match_all('/(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})/', $deger, $araliklar, PREG_SET_ORDER);
    foreach ($araliklar as $a) {
      $saatSemasi[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/'.$gunler[$gun], 'opens' => str_pad($a[1], 5, '0', STR_PAD_LEFT), 'closes' => str_pad($a[2], 5, '0', STR_PAD_LEFT)];
    }
  }
  if ($saatSemasi) {
    $facilitySchema['openingHoursSpecification'] = $saatSemasi;
  }
  // 13 Ekim 2026: kullanicinin talebi - semalari zenginlestirme. Kurumun
  // GERCEKTEN yapilandirilmis yas grubu verisi (FacilityAgeGroup, zaten
  // $facility->ageGroups ile on-yuklu - bkz. FacilityController::show())
  // varsa knowsAbout olarak eklenir - uydurma deger degil, veritabanindaki
  // gercek secimler.
  if ($facility->ageGroups->isNotEmpty()) {
    $facilitySchema['knowsAbout'] = $facility->ageGroups->map(fn ($ag) => $ag->label())->values()->all();
  }
  if ($reviewCount > 0 && ! $facility->hidesPatientReviews()) {
    $facilitySchema['aggregateRating'] = [
      '@type' => 'AggregateRating',
      'ratingValue' => (float) $facility->approved_reviews_avg_rating,
      'reviewCount' => $reviewCount,
    ];

    // 15 Eylul 2026: kullanicinin talebi - simdiye kadar SADECE ortalama
    // puan (aggregateRating) yayinlaniyordu, tekil yorum metinleri Google'a
    // hic bildirilmiyordu. Gercek yorumlarin (approvedReviews - zaten
    // yukarida $reviewCount icin yuklendi, ekstra sorgu yok) bir kismini
    // 'review' dizisine ekliyoruz - Google arama sonucunda yildiz + yorum
    // alintisi gosterme ihtimalini artirir. Sadece dolu (bos olmayan)
    // yorum metni olanlar eklenir, ilk 10 ile sinirlanir (asiri buyuk
    // sayfa kaynagi olusturmasin diye).
    $reviewEntries = $facility->approvedReviews
      ->filter(fn ($r) => filled($r->body))
      ->take(10)
      ->map(fn ($r) => array_filter([
        '@type' => 'Review',
        'reviewRating' => [
          '@type' => 'Rating',
          'ratingValue' => (int) $r->rating,
          'bestRating' => 5,
        ],
        'author' => [
          '@type' => 'Person',
          'name' => $r->reviewer_name ?: 'Aile üyesi',
        ],
        'reviewBody' => strip_tags($r->body),
        'datePublished' => optional($r->approved_at ?? $r->created_at)->toDateString(),
      ]))
      ->values()
      ->all();

    if ($reviewEntries) {
      $facilitySchema['review'] = $reviewEntries;
    }
  }
@endphp
<script type="application/ld+json">
{!! json_encode($facilitySchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
</script>

{{-- 6 Kasım 2026: kullanıcının talebi (yıllık üyelik satışı için kuruma kanıt) - gerçek ilgi ölçümü.
     Sayfada gezinen ziyaretçi (kaydırma/dokunma ya da 8 sn görünür kalma) ve Ara / WhatsApp / Yol tarifi
     tıklamaları kaydedilir; betiği çalıştırmayan botlar sayılmaz. Bkz. EngagementController::olay. --}}
<script>
(function () {
  var url = @json(brand_route('facilities.olay', ['slug' => $facility->slug]));
  var gonder = function (tur) {
    try {
      var govde = JSON.stringify({ tur: tur });
      if (!(navigator.sendBeacon && navigator.sendBeacon(url, new Blob([govde], { type: 'application/json' })))) {
        fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: govde, keepalive: true }).catch(function () {});
      }
    } catch (e) {}
  };
  var sayildi = false;
  var ziyaret = function () {
    if (sayildi || document.visibilityState !== 'visible') return;
    sayildi = true;
    gonder('ziyaret');
  };
  ['scroll', 'pointerdown', 'keydown', 'touchstart'].forEach(function (olay) { window.addEventListener(olay, ziyaret, { once: true, passive: true }); });
  setTimeout(ziyaret, 8000);
  // Yalnızca kurumun KENDİ iletişim bağlantıları sayılır (data-kurum-iletisim); sitenin genel
  // yardım/WhatsApp düğmesi gibi platform bağlantıları kuruma yazılmaz.
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('[data-kurum-iletisim]') : null;
    if (a) gonder(a.getAttribute('data-kurum-iletisim'));
  }, true);
})();
</script>

@include('themes._shared.partials.engagement-script')
@endsection
