<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
@php
  // 14 Agustos 2026: kullanicinin talebi uzerine yapilan SEO denetiminde
  // bulundu - bazi sayfalar (anasayfa, Hakkimizda, En Cok Aranan Bolgeler
  // vb.) kendi 'title' section'ina ZATEN marka adini ekliyordu, burasi da
  // KOSULSUZ tekrar ekleyince canlida "... | bakimevleri.com · bakimevleri.com"
  // gibi tekrarli baslikllar cikiyordu. O sayfalardaki fazladan ekleme
  // kaldirildi, tek kaynak burasi oldu. Ayni degeri og:title/twitter:title
  // varsayilani icin de kullanip (once hep sabit $brand['tagline']'a
  // dusuyordu, paylasilan sayfanin gercek basligiyla alakasiz goruniyordu).
  // 7 Aralık 2026 (SEO denetimi): @section('title', $x) metni bir kez kaçışlıyor, <title> {{ }} ile bir kez daha - Google'da
  // "Türkiye&#039;nin" görünüyordu. Açıklamadaki gibi önce geri açılır; çıktıda {{ }} / yieldContent varsayılanı tek kez kaçışlar.
  $__pageTitle = html_entity_decode(trim($__env->yieldContent('title', $brand['tagline'])), ENT_QUOTES, 'UTF-8');
  // 9 Kasım 2026 (SEO denetimi): Google ~60 karakterden sonrasını kesiyor; site adı eki yalnız
  // başlık kısaysa eklenir (uzun kurum/doktor başlıklarında konum bilgisi görünür kalsın).
  $__fullTitle = trim($__env->yieldContent('title_site_adi_yok')) === '' && mb_strlen($__pageTitle.' · '.$brand['name']) <= 65 ? $__pageTitle.' · '.$brand['name'] : $__pageTitle;
  // Açıklamanın sonundaki " | site adı" eki atılır, ~158 karakteri aşarsa kelime sınırında kısaltılır.
  $__metaDesc = html_entity_decode(trim($__env->yieldContent('meta_description', $brand['tagline'])), ENT_QUOTES, 'UTF-8');
  $__metaDesc = preg_replace('/\s*\|\s*'.preg_quote($brand['name'], '/').'\s*$/u', '', $__metaDesc);
  if (mb_strlen($__metaDesc) > 158) {
    $__metaDesc = preg_replace('/\s+\S*$/u', '', rtrim(mb_substr($__metaDesc, 0, 157))).'…';
  }
@endphp
<title>{{ $__fullTitle }}</title>
<meta name="description" content="{{ $__metaDesc }}">
<link rel="canonical" href="@yield('canonical', canonical_url())">
{{--
  12 Agustos 2026: kullanicinin talebi - 3 marka ayni veritabanini/ayni
  kurum envanterini paylastigi icin (category_scope hepsinde full), bir
  markanin KENDI varsayilan bolumu DISINDAKI il/ilce rehberi, fiyat
  rehberi ve kurum listeleme sayfalari, DIGER bir markada BIREBIR AYNI
  kurum listesiyle de erisilebilir - bu "3 farkli sitede 3 farkli bolumu
  index'letme" stratejisiyle dogrudan celisen bir duplicate content
  riski. Sitemap'ten cikarmak tek basina yetmez (disaridan link/manuel
  ziyaretle Google yine bulup indeksleyebilir) - bu yuzden asil/otoriter
  koruma budur: o sayfa o markanin kendi bolumu DEGILSE noindex,follow
  gonderilir (kullanicilar yine gezebilir, sadece Google o kopyayi
  indekslemez - bkz. themes._shared.location-guide/price-guide/facilities/index).
--}}
<meta name="robots" content="@yield('robots_meta', 'index,follow')">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/logo-'.$brand['slug'].'-32.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/logo-'.$brand['slug'].'-192.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/logo-'.$brand['slug'].'-180.png') }}">
<link rel="manifest" href="{{ brand_route('manifest') }}">
<meta name="theme-color" content="{{ $brand['primary_color'] }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $brand['name'] }}">
<meta property="og:title" content="@yield('og_title', $__pageTitle)">
<meta property="og:description" content="{{ $__metaDesc }}">
<meta property="og:url" content="@yield('canonical', canonical_url())">
<meta property="og:image" content="@yield('og_image', seo_og_image())">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="@yield('og_title', $__pageTitle)">
<meta name="twitter:description" content="{{ $__metaDesc }}">
<meta name="twitter:image" content="@yield('og_image', seo_og_image())">
@php
  $brandSlug = $brand['slug'] ?? null;
  $ga4MeasurementId = $brandSlug ? (config('services.google_analytics.ids.'.$brandSlug) ?: config('services.google_analytics.id')) : config('services.google_analytics.id');
  $gscVerification = $brandSlug ? config('services.google_search_console.verification.'.$brandSlug) : null;
@endphp
@if($gscVerification)
<meta name="google-site-verification" content="{{ $gscVerification }}">
@endif
{{--
  12 Agustos 2026: kullanicinin talebi - onceki font-yukleme hatasi
  duzeltildikten sonra, "yazi tipi kimligi" raporundaki C secenegi
  (her markada baslik+govde font ikilisi) uygulanmaktadir:
  - bakimevleri (kurumsal/guven): baslik Fraunces (yumusak serif),
    govde IBM Plex Sans.
  - bakimevibul (sicak/samimi): tek font Plus Jakarta Sans (hem
    baslik hem govde) - raporda tek font onerilmisti.
  - bakimeviara (ozenli/dergisel): baslik Newsreader (serif), govde
    Manrope.
  Baslik fontu SADECE gercek baslik etiketlerine (h1-h4) uygulanir,
  govde fontu geri kalan her seye (p, span, div, buton vb.) miras
  kalir - boylece tek satirlik metin/rozet gibi kucuk UI parcalari
  govde fontunda okunakli kalir, sadece buyuk basliklar karakter kazanir.
--}}
@php
  $fontConfig = [
    'bakimevleri' => ['display' => "'Fraunces', serif", 'body' => "'IBM Plex Sans', sans-serif", 'google' => 'family=Fraunces:opsz,wght@9..144,600;9..144,700;9..144,900&family=IBM+Plex+Sans:wght@400;500;600;700'],
    'bakimevibul' => ['display' => "'Plus Jakarta Sans', sans-serif", 'body' => "'Plus Jakarta Sans', sans-serif", 'google' => 'family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900'],
    'bakimeviara' => ['display' => "'Newsreader', serif", 'body' => "'Manrope', sans-serif", 'google' => 'family=Newsreader:wght@500;600;700&family=Manrope:wght@400;500;600;700;800'],
  ];
  $fonts = $fontConfig[$brand['theme']] ?? $fontConfig['bakimevibul'];
@endphp
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
{{--
  24 Agustos 2026: kullanicinin PageSpeed Insights ile bildirdigi gercek
  hata - normal <link rel="stylesheet"> Google Fonts CSS'i indirilene kadar
  sayfanin ilk boyanmasini engelliyordu (~750ms kayip). Standart "once
  arka planda yukle, gelince stylesheet'e cevir" deseni: media="print"
  oldugu icin tarayici bunu render-blocking saymaz, yuklenince onload
  media'yi "all" yapip gercek stylesheet'e donusturur. noscript, JS kapali
  tarayicilar icin garanti fallback saglar.
--}}
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?{{ $fonts['google'] }}&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?{{ $fonts['google'] }}&display=swap" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?{{ $fonts['google'] }}&display=swap"></noscript>
{{-- 20 Ekim 2026: PageSpeed - ana sayfa (Google'ın ölçtüğü ve en çok giriş yapılan
     sayfa) stil dosyasını ayrı indirmeyi beklemeden çizilsin diye site stili
     sayfanın içine gömülür (~9 KB sıkıştırılmış). Diğer sayfalar ayrı dosyayı
     kullanmaya devam eder (tarayıcı önbelleği). Dosya okunamazsa eski yol. --}}
@php
  $gomuluCss = null;
  if (request()->routeIs('home', 'brand.home')) {
      try {
          $gomuluCss = \Illuminate\Support\Facades\Vite::content('resources/css/app.css');
      } catch (\Throwable $e) {
          $gomuluCss = null;
      }
  }
@endphp
@if($gomuluCss)
<style>{!! $gomuluCss !!}</style>
@else
@vite('resources/css/app.css')
@endif
<style>
  :root{ --primary: {{ $brand['primary_color'] }}; --secondary: {{ $brand['secondary_color'] }}; }
  body{ font-family: {{ $fonts['body'] }}; }
  h1, h2, h3, h4{ font-family: {{ $fonts['display'] }}; }
  .btn-primary{ background-color: var(--primary); color:#fff; }
  .btn-primary:hover{ filter: brightness(1.08); }
  .text-primary{ color: var(--primary); }
  .bg-primary{ background-color: var(--primary); }
  .border-primary{ border-color: var(--primary); }
  .badge-secondary{ background-color: var(--secondary); }
</style>
@if($ga4MeasurementId)
{{-- 20 Ekim 2026: PageSpeed raporu - gtag.js (176 KB) sayfa açılırken yükleniyor,
     uzun görevlerle ilk görüntüyü (LCP) geciktiriyordu. Artık sayfa yüklendikten
     sonra (ilk etkileşimde ya da en geç 3 sn içinde) yüklenir. Komutlar
     dataLayer'da bekletildiği için sayfa görüntüleme kaydı kaybolmaz. --}}
<script>
  (function () {
    var yuklendi = false;
    function gaYukle() {
      if (yuklendi) return; yuklendi = true;
      var s = document.createElement('script'); s.async = true;
      s.src = 'https://www.googletagmanager.com/gtag/js?id={{ $ga4MeasurementId }}';
      document.head.appendChild(s);
    }
    ['scroll', 'pointerdown', 'keydown', 'touchstart'].forEach(function (e) {
      window.addEventListener(e, gaYukle, { once: true, passive: true });
    });
    window.addEventListener('load', function () { setTimeout(gaYukle, 3000); });
  })();
</script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  // 18 Kasım 2026: kullanıcının kararı - çerez bandı "Tümünü kabul et / Yalnızca zorunlu çerezler" (Reddet yok,
  // seçim yapılmadan kapanmaz). Google Analytics HER İKİ durumda da çalışır; ancak "Tümünü kabul et" denmedikçe
  // Google'ın izin modu (Consent Mode) ile ÇEREZSİZ çalışır - ziyaretçinin cihazına analiz çerezi bırakılmaz.
  // Önceden band hiçbir şeyi değiştirmiyordu (Reddet'e basan da çerezle ölçülüyordu).
  window.cerezIzniVar = function () {
    try { var v = localStorage.getItem('cookie_consent'); return v === 'tumu' || v === 'accepted'; } catch (e) { return false; }
  };
  // 20 Kasım 2026: kullanıcının kararı (seçenek 1) - Analytics 18 Kasım'dan beri seçim yapmamış ziyaretçiyi de
  // göremiyordu (19.11: Analytics 43 giriş, kendi sayacımız 9 saatte 125). Artık yalnız "Yalnızca zorunlu çerezler"
  // seçen ziyaretçide Analytics çerezsiz çalışır; seçim yapmamış ziyaretçi eskisi gibi sayılır.
  // Facebook pikseli değişmedi: yalnız "Tümünü kabul et" sonrası yüklenir (cerezIzniVar).
  window.analitikReddedildi = function () {
    try { var v = localStorage.getItem('cookie_consent'); return !! v && v !== 'tumu' && v !== 'accepted'; } catch (e) { return false; }
  };
  (function () {
    var izin = window.analitikReddedildi() ? 'denied' : 'granted';
    gtag('consent', 'default', { analytics_storage: izin, ad_storage: izin, ad_user_data: izin, ad_personalization: izin });
    window.addEventListener('cerez-izni-verildi', function () {
      gtag('consent', 'update', { analytics_storage: 'granted', ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted' });
    });
    window.addEventListener('cerez-izni-reddedildi', function () {
      gtag('consent', 'update', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' });
    });
  })();
  gtag('js', new Date());
  gtag('config', @json($ga4MeasurementId), {
    page_title: document.title,
    page_location: window.location.href,
    page_path: window.location.pathname,
    send_page_view: true
  });

  (function () {
    var startedAt = Date.now();
    var maxScroll = 0;
    var sentScrollDepths = {};
    var pageMeta = {
      brand: @json($brand['slug']),
      page_path: window.location.pathname,
      page_title: document.title
    };

    function sendEvent(name, params) {
      if (typeof gtag !== 'function') return;
      gtag('event', name, Object.assign({}, pageMeta, params || {}));
    }

    function currentScrollPercent() {
      var doc = document.documentElement;
      var body = document.body;
      var scrollTop = window.scrollY || doc.scrollTop || body.scrollTop || 0;
      var scrollHeight = Math.max(body.scrollHeight, doc.scrollHeight, body.offsetHeight, doc.offsetHeight, body.clientHeight, doc.clientHeight);
      var viewport = window.innerHeight || doc.clientHeight || 0;
      var available = Math.max(1, scrollHeight - viewport);
      return Math.min(100, Math.round((scrollTop / available) * 100));
    }

    function checkScrollDepth() {
      maxScroll = Math.max(maxScroll, currentScrollPercent());
      [25, 50, 75, 90].forEach(function (depth) {
        if (maxScroll >= depth && !sentScrollDepths[depth]) {
          sentScrollDepths[depth] = true;
          sendEvent('scroll_depth', { percent_scrolled: depth });
        }
      });
    }

    function sendTimeOnPage(reason) {
      var seconds = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
      sendEvent('time_on_page', {
        engagement_time_seconds: seconds,
        max_scroll_percent: maxScroll,
        event_reason: reason || 'pagehide',
        transport_type: 'beacon'
      });
    }

    window.addEventListener('scroll', checkScrollDepth, { passive: true });
    document.addEventListener('click', function (event) {
      var link = event.target.closest && event.target.closest('a[href]');
      if (!link) return;
      var url = new URL(link.href, window.location.href);
      sendEvent(url.hostname === window.location.hostname ? 'internal_link_click' : 'outbound_link_click', {
        link_url: url.href,
        link_text: (link.textContent || '').trim().slice(0, 120)
      });
    }, true);
    document.addEventListener('focusin', function (event) {
      var form = event.target && event.target.closest && event.target.closest('form');
      if (!form || form.dataset.gaFormStarted === '1') return;
      form.dataset.gaFormStarted = '1';
      sendEvent('form_start', { form_action: form.getAttribute('action') || window.location.pathname, form_method: form.getAttribute('method') || 'GET' });
    });
    document.addEventListener('submit', function (event) {
      var form = event.target;
      sendEvent('form_submit_attempt', { form_action: form.getAttribute('action') || window.location.pathname, form_method: form.getAttribute('method') || 'GET' });
    }, true);
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') sendTimeOnPage('visibility_hidden');
    });
    window.addEventListener('pagehide', function () { sendTimeOnPage('pagehide'); });
    window.addEventListener('load', checkScrollDepth);
  })();
</script>
@endif
@if(config('services.meta_pixel.id'))
<script>
  !function(f,b,e,v,n,t,s)
  {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
  n.callMethod.apply(n,arguments):n.queue.push(arguments)};
  if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
  n.queue=[];
  // 20 Ekim 2026: pixel dosyası da sayfa yüklendikten sonra eklenir (bkz. GA notu).
  var ekle=function(){if(f.__fbqYuklendi||!f.cerezIzniVar||!f.cerezIzniVar())return;f.__fbqYuklendi=1;t=b.createElement(e);t.async=!0;
  t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)};
  ['scroll','pointerdown','keydown','touchstart'].forEach(function(x){f.addEventListener(x,ekle,{once:true,passive:true})});
  f.addEventListener('load',function(){setTimeout(ekle,3000)});f.addEventListener('cerez-izni-verildi',ekle)}(window, document,'script',
  'https://connect.facebook.net/en_US/fbevents.js');
  fbq('init', @json(config('services.meta_pixel.id')));
  fbq('track', 'PageView');
</script>
@endif
@stack('head')
</head>
@php
  $theme = $brand['theme'];
  $bodyClass = $theme === 'bakimevleri' ? 'bg-gray-100 text-gray-800' : ($theme === 'bakimeviara' ? 'bg-white text-gray-800' : 'bg-gray-50 text-gray-800');
  // 12 Agustos 2026: kullanicinin talebi - kafa karistirici bir kesif:
  // "Secim Asistani/Karar Sihirbazi/Baslar" linkleri HER SAYFADA markanin
  // SABIT varsayilan bolumune gidiyordu, kullanicinin O AN gezindigi
  // bolumu (ör. "Cocuk") hic dikkate almadan - bir aile "Cocuk" bakim
  // sayfasindayken bu linke tiklarsa kendini "Yasli Bakim" sihirbazinda
  // buluyordu. Artik varsa mevcut sayfanin bolumunu ($activeSection ana
  // sayfa/kurum listesinde, $serviceSection kurum detay sayfasinda) kullanir,
  // yoksa (ör. iletisim/SSS gibi bolum-bagimsiz sayfalarda) markanin
  // varsayilanina duser.
  $defaultSection = ($activeSection['slug'] ?? null) ?? ($serviceSection['slug'] ?? null) ?? ($brand['default_section'] ?? array_key_first(service_sections()));
@endphp
<body class="{{ $bodyClass }}">

<script>
// 7 Ekim 2026: kullanicinin bildirdigi gercek hata - sitedeki TUM
// filtreleme/listeleme sayfalarinda (kurumlar, doktorlar, vb.) sayfalama
// linkiyle (ör. 1. sayfadan 2. sayfaya) gecince tarayici onceki sayfadaki
// kaydirma konumunu (asagida kalmis) KORUYORDU - yeni sayfanin sonuclari
// en basindan degil, kullanicinin eski sayfada kaldigi yerden gorunuyordu.
// Kok neden: tarayicinin varsayilan "scroll restoration" davranisi (ayni
// gorunumlu bir sayfaya gecince eski kaydirma konumunu hatirlamaya
// calisir). Bu SENKRON script (body acilir acilmaz, hicbir gecikme
// olmadan calisir ki goz ile fark edilecek bir "ziplama" olmasin) bu
// davranisi KAPATIR ve URL'de ?page= varsa (bir sayfalama linkinden
// gelindiyse) sayfayi en basa alir.
if ('scrollRestoration' in history) { history.scrollRestoration = 'manual'; }
if (new URLSearchParams(window.location.search).has('page')) {
  // 7 Ekim 2026: tek seferlik erken reset bazen tarayicinin kendi
  // "sayfa yuklenirken kaydirma konumunu koru" davranisi tarafindan
  // GERI EZILIYORDU (resimler/gec yuklenen icerik geldikce tarayici
  // eski konuma geri kayiyordu) - bu yuzden hem hemen, hem sayfa
  // TAMAMEN yuklenince (load), hem de kisa bir gecikmeyle tekrar
  // uygulanir, boylece hangi asamada "geri cekilirse cekilsin" son
  // soz hep en-basa-dondurme olur.
  window.scrollTo(0, 0);
  window.addEventListener('load', function () { window.scrollTo(0, 0); });
  setTimeout(function () { window.scrollTo(0, 0); }, 300);
}
</script>

{{-- 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
     yapilan erisilebilirlik denetiminde bulundu - klavye kullanicisi her
     sayfada ana icerige ulasmadan once 6-10 navigasyon linkini Tab ile tek
     tek geciyordu. Skip-link normalde gorunmez, sadece Tab ile odaklaninca
     gorunur olur. --}}
<a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-[100] focus:bg-white focus:text-gray-950 focus:px-4 focus:py-2 focus:rounded-lg focus:shadow-lg focus:font-black">İçeriğe geç</a>

@if(session('impersonator_admin_id'))
<div class="bg-amber-500 text-amber-950 text-sm font-semibold px-4 py-2 flex items-center justify-between gap-3 flex-wrap sticky top-0 z-50">
  <span>⚠ Şu an <strong>{{ session('facility_user_name') ?? session('family_user_name') ?? 'bu kullanıcı' }}</strong> adına, admin olarak görüntülüyorsunuz.</span>
  <form method="POST" action="{{ route('impersonation.stop') }}" class="m-0">
    @csrf
    <button class="bg-amber-950 text-white text-xs font-bold px-3 py-1.5 rounded-lg">Admin Paneline Dön</button>
  </form>
</div>
@endif

@if($theme === 'bakimevleri')
<header class="bg-gray-950 text-white sticky top-0 z-30 border-b border-white/10">
  <div class="max-w-6xl mx-auto px-4 py-4 flex items-center justify-between gap-4">
    <a href="{{ brand_route('home') }}" class="flex items-center gap-2 text-xl font-black tracking-tight">
      <img src="{{ asset('images/logo-'.$brand['slug'].'-64.webp') }}" width="64" height="64" alt="{{ $brand['name'] }}" class="w-9 h-9 flex-shrink-0">
      <span>{{ $brand['logo_text'] }}</span>
    </a>
    <nav class="hidden lg:flex gap-5 text-sm font-semibold text-white/78">
      <a href="{{ brand_route('home') }}" class="hover:text-white">Ana Sayfa</a>
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="hover:text-white">Seçim Asistanı</a>
      <a href="{{ brand_route('engagement.compare') }}" class="hover:text-white">Karşılaştır</a>
      @if(session('family_user_id'))<a href="{{ brand_route('engagement.favorites') }}" class="hover:text-white">Favoriler</a>@endif
      <a href="{{ brand_route('facilities.index') }}" class="hover:text-white">Kurumları Bul</a>
      <a href="{{ brand_route('guides.index') }}" class="hover:text-white">Makaleler</a>
      @if(membership_live()) <a href="{{ brand_route('pages.membership') }}" class="hover:text-white">💛 İyilik Hareketi</a> @endif
      <a href="{{ brand_route('contact.create') }}" class="hover:text-white">İletişim</a>
    </nav>
    <div class="flex items-center gap-3 text-sm">
      {{-- 27 Agustos 2026: kullanicinin bildirdigi gercek karisiklik - aile
           panelindeyken "Kurum Girişi" (ve tersi) gorunmesi anlamsizdi.
           Herkese acik sayfalarda (hicbir oturum yokken) ikisi de gorunur,
           ama biri oturum acinca DIGERI TAMAMEN gizlenir. --}}
      @unless(session('facility_user_id'))
        @if(session('family_user_id'))<a href="{{ brand_route('family.dashboard') }}" class="font-semibold text-white/80 hover:text-white hidden sm:inline">Aile Panelim</a>@elseif(! request()->routeIs('facility.*', 'brand.facility.*'))<a href="{{ brand_route('family.login') }}" class="font-semibold text-white/80 hover:text-white hidden sm:inline">Aile Girişi</a>@endif
      @endunless
      @unless(session('family_user_id'))
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.dashboard') }}" class="font-semibold text-white/80 hover:text-white hidden sm:inline">Kurum Panelim</a><a href="{{ brand_route('facility.profile.edit') }}" class="font-semibold text-white/80 hover:text-white hidden sm:inline" style="font-weight:900;">✏️ Kurum Bilgilerim</a>@else<a href="{{ brand_route('facility.login') }}" class="font-semibold text-white/80 hover:text-white hidden sm:inline">Kurum Girişi</a>@endif
      @endunless
      @if(session('facility_user_id') || session('family_user_id'))
        <a href="{{ session('facility_user_id') ? brand_route('facility.notifications.index') : brand_route('family.notifications.index') }}" class="relative font-semibold text-white/80 hover:text-white hidden sm:inline">Bildirimler @if($unreadNotificationsCount > 0)<span class="ml-1 bg-red-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $unreadNotificationsCount }}</span>@endif</a>
        <form method="POST" action="{{ session('facility_user_id') ? brand_route('facility.logout') : brand_route('family.logout') }}" class="hidden sm:inline">@csrf<button class="font-semibold text-white/80 hover:text-white">Çıkış Yap</button></form>
      @endif
      {{-- 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
           yapilan erisilebilirlik denetiminde bulundu - bakimevleri marka
           rengi ($brand['secondary_color'], #e63946) beyaz metinle 4.17:1
           kontrast veriyordu, WCAG AA'nin normal metin icin gerektirdigi
           4.5:1'in altinda kaliyordu. Sadece bu buton icin, ayni kirmizi
           tonun biraz koyulastirilmis, AA'yi rahat gecen (5.1:1) hali
           kullaniliyor - marka kimligini bozmadan okunabilirlik saglar. --}}
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="text-sm px-4 py-2 rounded-md font-black" style="background: #cc3341; color:#fff;">Başla</a>
      <button type="button" id="js-mobile-menu-toggle" class="lg:hidden text-white text-2xl leading-none px-1" aria-label="Menüyü aç" aria-expanded="false" aria-controls="js-mobile-menu">&#9776;</button>
    </div>
  </div>
  <div id="js-mobile-menu" class="hidden lg:hidden bg-gray-950 border-t border-white/10">
    <nav class="max-w-6xl mx-auto px-4 py-3 flex flex-col gap-1 text-sm font-semibold text-white/80">
      <a href="{{ brand_route('home') }}" class="py-2 hover:text-white">Ana Sayfa</a>
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="py-2 hover:text-white">Seçim Asistanı</a>
      <a href="{{ brand_route('engagement.compare') }}" class="py-2 hover:text-white">Karşılaştır</a>
      @if(session('family_user_id'))<a href="{{ brand_route('engagement.favorites') }}" class="py-2 hover:text-white">Favoriler</a>@endif
      <a href="{{ brand_route('facilities.index') }}" class="py-2 hover:text-white">Kurumları Bul</a>
      <a href="{{ brand_route('guides.index') }}" class="py-2 hover:text-white">Makaleler</a>
      @if(membership_live()) <a href="{{ brand_route('pages.membership') }}" class="py-2 hover:text-white">💛 İyilik Hareketi</a> @endif
      <a href="{{ brand_route('contact.create') }}" class="py-2 hover:text-white">İletişim</a>
      <hr class="border-white/10 my-1">
      @unless(session('facility_user_id'))
        @if(session('family_user_id'))<a href="{{ brand_route('family.dashboard') }}" class="py-2 hover:text-white">Aile Panelim</a>@elseif(! request()->routeIs('facility.*', 'brand.facility.*'))<a href="{{ brand_route('family.login') }}" class="py-2 hover:text-white">Aile Girişi</a>@endif
      @endunless
      @unless(session('family_user_id'))
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.dashboard') }}" class="py-2 hover:text-white">Kurum Panelim</a>@else<a href="{{ brand_route('facility.login') }}" class="py-2 hover:text-white">Kurum Girişi</a>@endif
      @endunless
      @if(session('facility_user_id') || session('family_user_id'))
        <a href="{{ session('facility_user_id') ? brand_route('facility.notifications.index') : brand_route('family.notifications.index') }}" class="py-2 hover:text-white">Bildirimler @if($unreadNotificationsCount > 0)<span class="ml-1 bg-red-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $unreadNotificationsCount }}</span>@endif</a>
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.profile.edit') }}" class="py-2 hover:text-white">✏️ Kurum Bilgilerim</a>@else<a href="{{ brand_route('family.profile.edit') }}" class="py-2 hover:text-white">Hesap Bilgilerim</a>@endif
        <form method="POST" action="{{ session('facility_user_id') ? brand_route('facility.logout') : brand_route('family.logout') }}">@csrf<button class="py-2 hover:text-white">Çıkış Yap</button></form>
      @endif
    </nav>
  </div>
</header>
@elseif($theme === 'bakimeviara')
<header class="bg-white/92 backdrop-blur sticky top-0 z-30 border-b border-gray-100">
  <div class="max-w-6xl mx-auto px-4 py-4 flex items-center justify-between gap-4">
    <a href="{{ brand_route('home') }}" class="flex items-center gap-2 text-xl font-black rounded-full pl-1.5 pr-3 py-1" style="color: {{ $brand['primary_color'] }}; background: {{ $brand['secondary_color'] }}22;">
      <img src="{{ asset('images/logo-'.$brand['slug'].'-64.webp') }}" width="64" height="64" alt="{{ $brand['name'] }}" class="w-8 h-8 flex-shrink-0">
      <span>{{ $brand['logo_text'] }}</span>
    </a>
    <nav class="hidden lg:flex gap-1 text-sm font-bold bg-gray-50 rounded-full p-1">
      <a href="{{ brand_route('home') }}" class="px-3 py-2 rounded-full hover:bg-white">Ana Sayfa</a>
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="px-3 py-2 rounded-full hover:bg-white">Aile Sihirbazı</a>
      <a href="{{ brand_route('engagement.compare') }}" class="px-3 py-2 rounded-full hover:bg-white">Karşılaştır</a>
      @if(session('family_user_id'))<a href="{{ brand_route('engagement.favorites') }}" class="px-3 py-2 rounded-full hover:bg-white">Favoriler</a>@endif
      <a href="{{ brand_route('facilities.index') }}" class="px-3 py-2 rounded-full hover:bg-white">Kurumlar</a>
      <a href="{{ brand_route('guides.index') }}" class="px-3 py-2 rounded-full hover:bg-white">Makaleler</a>
      @if(membership_live()) <a href="{{ brand_route('pages.membership') }}" class="px-3 py-2 rounded-full hover:bg-white">💛 İyilik Hareketi</a> @endif
    </nav>
    <div class="flex items-center gap-3 text-sm">
      @unless(session('facility_user_id'))
        @if(session('family_user_id'))<a href="{{ brand_route('family.dashboard') }}" class="font-bold hover:text-primary hidden sm:inline">Aile Panelim</a>@elseif(! request()->routeIs('facility.*', 'brand.facility.*'))<a href="{{ brand_route('family.login') }}" class="font-bold hover:text-primary hidden sm:inline">Aile Girişi</a>@endif
      @endunless
      @unless(session('family_user_id'))
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.dashboard') }}" class="font-bold hover:text-primary hidden sm:inline">Kurum Panelim</a><a href="{{ brand_route('facility.profile.edit') }}" class="font-bold hover:text-primary hidden sm:inline" style="font-weight:900;">✏️ Kurum Bilgilerim</a>@else<a href="{{ brand_route('facility.login') }}" class="font-bold hover:text-primary hidden sm:inline">Kurum Girişi</a>@endif
      @endunless
      @if(session('facility_user_id') || session('family_user_id'))
        <a href="{{ session('facility_user_id') ? brand_route('facility.notifications.index') : brand_route('family.notifications.index') }}" class="relative font-bold hover:text-primary hidden sm:inline">Bildirimler @if($unreadNotificationsCount > 0)<span class="ml-1 bg-red-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $unreadNotificationsCount }}</span>@endif</a>
        <form method="POST" action="{{ session('facility_user_id') ? brand_route('facility.logout') : brand_route('family.logout') }}" class="hidden sm:inline">@csrf<button class="font-bold hover:text-primary">Çıkış Yap</button></form>
      @endif
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="btn-primary text-sm px-4 py-2 rounded-full font-black">Başla</a>
      <button type="button" id="js-mobile-menu-toggle" class="lg:hidden text-gray-700 text-2xl leading-none px-1" aria-label="Menüyü aç" aria-expanded="false" aria-controls="js-mobile-menu">&#9776;</button>
    </div>
  </div>
  <div id="js-mobile-menu" class="hidden lg:hidden bg-white border-t border-gray-100">
    <nav class="max-w-6xl mx-auto px-4 py-3 flex flex-col gap-1 text-sm font-bold text-gray-700">
      <a href="{{ brand_route('home') }}" class="py-2 hover:text-primary">Ana Sayfa</a>
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="py-2 hover:text-primary">Aile Sihirbazı</a>
      <a href="{{ brand_route('engagement.compare') }}" class="py-2 hover:text-primary">Karşılaştır</a>
      @if(session('family_user_id'))<a href="{{ brand_route('engagement.favorites') }}" class="py-2 hover:text-primary">Favoriler</a>@endif
      <a href="{{ brand_route('facilities.index') }}" class="py-2 hover:text-primary">Kurumlar</a>
      <a href="{{ brand_route('guides.index') }}" class="py-2 hover:text-primary">Makaleler</a>
      @if(membership_live()) <a href="{{ brand_route('pages.membership') }}" class="py-2 hover:text-primary">💛 İyilik Hareketi</a> @endif
      <hr class="border-gray-100 my-1">
      @unless(session('facility_user_id'))
        @if(session('family_user_id'))<a href="{{ brand_route('family.dashboard') }}" class="py-2 hover:text-primary">Aile Panelim</a>@elseif(! request()->routeIs('facility.*', 'brand.facility.*'))<a href="{{ brand_route('family.login') }}" class="py-2 hover:text-primary">Aile Girişi</a>@endif
      @endunless
      @unless(session('family_user_id'))
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.dashboard') }}" class="py-2 hover:text-primary">Kurum Panelim</a>@else<a href="{{ brand_route('facility.login') }}" class="py-2 hover:text-primary">Kurum Girişi</a>@endif
      @endunless
      @if(session('facility_user_id') || session('family_user_id'))
        <a href="{{ session('facility_user_id') ? brand_route('facility.notifications.index') : brand_route('family.notifications.index') }}" class="py-2 hover:text-primary">Bildirimler @if($unreadNotificationsCount > 0)<span class="ml-1 bg-red-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $unreadNotificationsCount }}</span>@endif</a>
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.profile.edit') }}" class="py-2 hover:text-primary">✏️ Kurum Bilgilerim</a>@else<a href="{{ brand_route('family.profile.edit') }}" class="py-2 hover:text-primary">Hesap Bilgilerim</a>@endif
        <form method="POST" action="{{ session('facility_user_id') ? brand_route('facility.logout') : brand_route('family.logout') }}">@csrf<button class="py-2 hover:text-primary">Çıkış Yap</button></form>
      @endif
    </nav>
  </div>
</header>
@else
<header class="bg-white shadow-sm sticky top-0 z-30">
  <div class="max-w-6xl mx-auto px-4 py-4 flex items-center justify-between gap-4">
    <a href="{{ brand_route('home') }}" class="flex items-center gap-2 text-xl font-black text-primary">
      <img src="{{ asset('images/logo-'.$brand['slug'].'-64.webp') }}" width="64" height="64" alt="{{ $brand['name'] }}" class="w-9 h-9 flex-shrink-0">
      <span>{{ $brand['logo_text'] }}</span>
    </a>
    <nav class="hidden lg:flex gap-5 text-sm font-semibold">
      <a href="{{ brand_route('home') }}" class="hover:text-primary">Ana Sayfa</a>
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="hover:text-primary">Karar Sihirbazı</a>
      <a href="{{ brand_route('engagement.compare') }}" class="hover:text-primary">Karşılaştır</a>
      @if(session('family_user_id'))<a href="{{ brand_route('engagement.favorites') }}" class="hover:text-primary">Favoriler</a>@endif
      <a href="{{ brand_route('facilities.index') }}" class="hover:text-primary">Kurumları Bul</a>
      <a href="{{ brand_route('guides.index') }}" class="hover:text-primary">Makaleler</a>
      @if(membership_live()) <a href="{{ brand_route('pages.membership') }}" class="hover:text-primary">💛 İyilik Hareketi</a> @endif
      <a href="{{ brand_route('contact.create') }}" class="hover:text-primary">İletişim</a>
    </nav>
    <div class="flex items-center gap-3 text-sm">
      @unless(session('facility_user_id'))
        @if(session('family_user_id'))<a href="{{ brand_route('family.dashboard') }}" class="font-semibold hover:text-primary hidden sm:inline">Aile Panelim</a>@elseif(! request()->routeIs('facility.*', 'brand.facility.*'))<a href="{{ brand_route('family.login') }}" class="font-semibold hover:text-primary hidden sm:inline">Aile Girişi</a>@endif
      @endunless
      @unless(session('family_user_id'))
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.dashboard') }}" class="font-semibold hover:text-primary hidden sm:inline">Kurum Panelim</a><a href="{{ brand_route('facility.profile.edit') }}" class="font-semibold hover:text-primary hidden sm:inline" style="font-weight:900;">✏️ Kurum Bilgilerim</a>@else<a href="{{ brand_route('facility.login') }}" class="font-semibold hover:text-primary hidden sm:inline">Kurum Girişi</a>@endif
      @endunless
      @if(session('facility_user_id') || session('family_user_id'))
        <a href="{{ session('facility_user_id') ? brand_route('facility.notifications.index') : brand_route('family.notifications.index') }}" class="relative font-semibold hover:text-primary hidden sm:inline">Bildirimler @if($unreadNotificationsCount > 0)<span class="ml-1 bg-red-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $unreadNotificationsCount }}</span>@endif</a>
        <form method="POST" action="{{ session('facility_user_id') ? brand_route('facility.logout') : brand_route('family.logout') }}" class="hidden sm:inline">@csrf<button class="font-semibold hover:text-primary">Çıkış Yap</button></form>
      @endif
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="btn-primary text-sm px-4 py-2 rounded-lg font-bold">Başla</a>
      <button type="button" id="js-mobile-menu-toggle" class="lg:hidden text-gray-700 text-2xl leading-none px-1" aria-label="Menüyü aç" aria-expanded="false" aria-controls="js-mobile-menu">&#9776;</button>
    </div>
  </div>
  <div id="js-mobile-menu" class="hidden lg:hidden bg-white border-t border-gray-100 shadow-sm">
    <nav class="max-w-6xl mx-auto px-4 py-3 flex flex-col gap-1 text-sm font-semibold text-gray-700">
      <a href="{{ brand_route('home') }}" class="py-2 hover:text-primary">Ana Sayfa</a>
      <a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="py-2 hover:text-primary">Karar Sihirbazı</a>
      <a href="{{ brand_route('engagement.compare') }}" class="py-2 hover:text-primary">Karşılaştır</a>
      @if(session('family_user_id'))<a href="{{ brand_route('engagement.favorites') }}" class="py-2 hover:text-primary">Favoriler</a>@endif
      <a href="{{ brand_route('facilities.index') }}" class="py-2 hover:text-primary">Kurumları Bul</a>
      <a href="{{ brand_route('guides.index') }}" class="py-2 hover:text-primary">Makaleler</a>
      @if(membership_live()) <a href="{{ brand_route('pages.membership') }}" class="py-2 hover:text-primary">💛 İyilik Hareketi</a> @endif
      <a href="{{ brand_route('contact.create') }}" class="py-2 hover:text-primary">İletişim</a>
      <hr class="border-gray-100 my-1">
      @unless(session('facility_user_id'))
        @if(session('family_user_id'))<a href="{{ brand_route('family.dashboard') }}" class="py-2 hover:text-primary">Aile Panelim</a>@elseif(! request()->routeIs('facility.*', 'brand.facility.*'))<a href="{{ brand_route('family.login') }}" class="py-2 hover:text-primary">Aile Girişi</a>@endif
      @endunless
      @unless(session('family_user_id'))
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.dashboard') }}" class="py-2 hover:text-primary">Kurum Panelim</a>@else<a href="{{ brand_route('facility.login') }}" class="py-2 hover:text-primary">Kurum Girişi</a>@endif
      @endunless
      @if(session('facility_user_id') || session('family_user_id'))
        <a href="{{ session('facility_user_id') ? brand_route('facility.notifications.index') : brand_route('family.notifications.index') }}" class="py-2 hover:text-primary">Bildirimler @if($unreadNotificationsCount > 0)<span class="ml-1 bg-red-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $unreadNotificationsCount }}</span>@endif</a>
        @if(session('facility_user_id'))<a href="{{ brand_route('facility.profile.edit') }}" class="py-2 hover:text-primary">✏️ Kurum Bilgilerim</a>@else<a href="{{ brand_route('family.profile.edit') }}" class="py-2 hover:text-primary">Hesap Bilgilerim</a>@endif
        <form method="POST" action="{{ session('facility_user_id') ? brand_route('facility.logout') : brand_route('family.logout') }}">@csrf<button class="py-2 hover:text-primary">Çıkış Yap</button></form>
      @endif
    </nav>
  </div>
</header>
@endif

{{-- 12 Agustos 2026: kullanicinin talebi - "premium hissi" en cok kucuk
     anlarda hissedilir; teklif talebi/sahiplenme/kayit/iletisim/yorum gibi
     TUM formlar bu TEK paylasilan bildirimi kullaniyor, bu yuzden burada
     yapilan tek bir iyilestirme site genelindeki her "gonderildi" anini
     ayni anda yukseltiyor. Duz renkli bir bant yerine ikonlu, golgeli,
     birkaç saniye sonra kendiliginden kaybolan (ama elle de kapatilabilen)
     bir bildirim karti. --}}
@if(session('success') || session('info') || session('error'))
  @php
    $flashType = session('success') ? 'success' : (session('info') ? 'info' : 'error');
    $flashText = session('success') ?: (session('info') ?: session('error'));
    $flashStyles = [
      'success' => ['bg' => '#ecfdf5', 'border' => '#a7f3d0', 'text' => '#065f46', 'icon' => '#10b981', 'symbol' => '✓'],
      'info' => ['bg' => '#eff6ff', 'border' => '#bfdbfe', 'text' => '#1e40af', 'icon' => '#3b82f6', 'symbol' => 'ℹ'],
      'error' => ['bg' => '#fef2f2', 'border' => '#fecaca', 'text' => '#991b1b', 'icon' => '#ef4444', 'symbol' => '!'],
    ][$flashType];
  @endphp
  <div id="js-flash-toast" class="fixed top-4 inset-x-4 sm:inset-x-auto sm:right-5 sm:left-auto z-50 sm:max-w-sm animate-[flash-in_.35s_ease-out]" role="status">
    <div class="flex items-start gap-3 rounded-2xl border shadow-xl p-4" style="background: {{ $flashStyles['bg'] }}; border-color: {{ $flashStyles['border'] }};">
      <span class="shrink-0 w-7 h-7 rounded-full flex items-center justify-center font-black text-white text-sm" style="background: {{ $flashStyles['icon'] }};">{{ $flashStyles['symbol'] }}</span>
      <p class="text-sm font-semibold flex-1" style="color: {{ $flashStyles['text'] }};">{{ $flashText }}</p>
      <button type="button" onclick="document.getElementById('js-flash-toast').remove()" class="shrink-0 text-lg leading-none opacity-50 hover:opacity-100" style="color: {{ $flashStyles['text'] }};" aria-label="Kapat">×</button>
    </div>
  </div>
  <style>
    @keyframes flash-in { 0% { transform: translateY(-12px); opacity: 0; } 100% { transform: translateY(0); opacity: 1; } }
  </style>
  <script>
    setTimeout(function () {
      var el = document.getElementById('js-flash-toast');
      if (el) { el.style.transition = 'opacity .4s ease'; el.style.opacity = '0'; setTimeout(function () { el.remove(); }, 400); }
    }, 6000);
  </script>
@endif
@if($errors->any())
<div class="max-w-6xl mx-auto px-4 mt-4"><div role="alert" class="bg-red-100 text-red-800 px-4 py-3 rounded-lg text-sm"><ul class="list-disc list-inside">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
@endif

<main id="main-content">
  {{-- 18 Ekim 2026: kullanıcının talebi - İyilik Hareketi ana sayfada da
       görünür olsun (yalnızca program yayındayken, yalnızca ana sayfada). --}}
  @if(membership_live() && request()->routeIs('home', 'brand.home'))
    {{-- 28 Ekim 2026: kullanıcının talebi - göze batan renkli şerit yerine haber kanallarındaki gibi
         sakin, akan tek satır yazı. Hareket azaltma tercihinde yazı durur. Tailwind derlenmediği için gömülü stil. --}}
    <style>
      .ih-akan{display:block;overflow:hidden;white-space:nowrap;background:#faf7f2;border-bottom:1px solid #eee5d8;color:#4b5563;font-size:13.5px;line-height:1;padding:9px 0;text-decoration:none;}
      .ih-akan-ic{display:inline-block;padding-left:100%;animation:ihAkan 38s linear infinite;}
      .ih-akan:hover .ih-akan-ic,.ih-akan:focus .ih-akan-ic{animation-play-state:paused;}
      .ih-akan b{font-weight:700;color:#374151;}
      .ih-akan u{color:#6b7280;}
      @keyframes ihAkan{from{transform:translateX(0);}to{transform:translateX(-100%);}}
      @media (prefers-reduced-motion:reduce){.ih-akan-ic{animation:none;padding-left:16px;}}
    </style>
    <a href="{{ brand_route('pages.membership') }}" class="ih-akan" aria-label="İyilik Hareketi: Kurumlarımız üyelikleriyle Bursa Şehir Hastanesi'ndeki kimsesiz yaşlılarımızın bakımına destek oluyor. Detay">
      <span class="ih-akan-ic" aria-hidden="true"><b>İyilik Hareketi:</b> Kurumlarımız üyelikleriyle Bursa Şehir Hastanesi'ndeki kimsesiz yaşlılarımızın bakımına destek oluyor. <u>Detay</u></span>
    </a>
  @endif
  {{ $slot ?? '' }}
  @yield('content')
</main>

<footer class="{{ $theme === 'bakimeviara' ? 'bg-gray-50 text-gray-600 border-t border-gray-100' : 'bg-gray-950 text-gray-300' }} mt-8">
  {{-- 2 Aralık 2026 (kullanıcının talebi): telefonda alt bilgi gereksiz boşluklarla çok yer kaplıyordu (logo yanındaki ve
       2 satırlık "Diğer Sitelerimiz" yanındaki boş sütunlar). Logo üstte tam genişlik; listeler CSS sütunlarıyla dengeli
       yerleşir: telefonda "Keşfet | Kurumsal" ve "Kurum Vitrini | Diğer Sitelerimiz", geniş ekranda 4 sütun; boşluklar küçüldü. --}}
  <style>
    .alt-bilgi-listeler { display: grid; grid-template-columns: 1fr 1fr; gap: 20px 20px; align-items: start; }
    @media (min-width: 768px) { .alt-bilgi-listeler { grid-template-columns: repeat(4, 1fr); gap: 24px 32px; } }
  </style>
  <div class="max-w-6xl mx-auto px-4 text-sm" style="padding-top:28px;padding-bottom:10px;">
    <div style="max-width:520px;">
      <div class="flex items-center gap-2 {{ $theme === 'bakimeviara' ? 'text-gray-950' : 'text-white' }} font-black text-lg mb-2">
        <img src="{{ asset('images/logo-'.$brand['slug'].'-64.webp') }}" width="64" height="64" alt="{{ $brand['name'] }}" class="w-7 h-7 flex-shrink-0">
        <span>{{ $brand['logo_text'] }}</span>
      </div>
      <p>{{ $brand['tagline'] }}</p>
    </div>
    <div class="alt-bilgi-listeler" style="margin-top:20px;">
    <div>
      <div class="{{ $theme === 'bakimeviara' ? 'text-gray-950' : 'text-white' }} font-bold mb-2">Keşfet</div>
      <ul class="space-y-1">
        <li><a href="{{ brand_route('care-advisor.form') }}" class="hover:text-primary">Pusula</a></li>
        <li><a href="{{ brand_route('engagement.wizard', ['bolum' => $defaultSection]) }}" class="hover:text-primary">Karar sihirbazı</a></li>
        <li><a href="{{ brand_route('engagement.compare') }}" class="hover:text-primary">Karşılaştırma</a></li>
        @if(session('family_user_id'))<li><a href="{{ brand_route('engagement.favorites') }}" class="hover:text-primary">Favoriler</a></li>@endif
        <li><a href="{{ brand_route('location-guide.index', ['sectionSlug' => $defaultSection]) }}" class="hover:text-primary">İl / İlçe Rehberi</a></li>
        {{-- 2 Aralık 2026 (SEO): bölüm seçme ekranı yerine bu sitenin ülke geneli fiyat sayfası (genel "X fiyatları" aramalarının asıl sayfası). --}}
        <li><a href="{{ brand_route('price-guide.national', ['sectionSlug' => $brand['default_section'] ?? $defaultSection]) }}" class="hover:text-primary">Ücret Rehberi</a></li>
        <li><a href="{{ brand_route('guides.index') }}" class="hover:text-primary">Makaleler</a></li>
        <li><a href="{{ brand_route('stats.index') }}" class="hover:text-primary">Türkiye İstatistikleri</a></li>
        <li><a href="{{ brand_route('faq.index') }}" class="hover:text-primary">Sıkça Sorulan Sorular</a></li>
        {{-- 25 Ekim 2026: Doktorlar bölümü yayındaysa alt bilgide bağlantı (iç bağlantı / keşif). --}}
        @if(doctors_live())<li><a href="{{ brand_route('experts.index') }}" class="hover:text-primary">Özel Doktorlar</a></li>@endif
      </ul>
    </div>
    <div>
      <div class="{{ $theme === 'bakimeviara' ? 'text-gray-950' : 'text-white' }} font-bold mb-2">Kurumsal</div>
      <ul class="space-y-1">
        <li><a href="{{ brand_route('pages.show', ['slug' => 'hakkimizda']) }}" class="hover:text-primary">Hakkımızda</a></li>
        @if(membership_live())<li><a href="{{ brand_route('pages.membership') }}" class="hover:text-primary">💛 İyilik Hareketi</a></li>@endif
        <li><a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" class="hover:text-primary">KVKK</a></li>
        <li><a href="{{ brand_route('pages.show', ['slug' => 'gizlilik-politikasi']) }}" class="hover:text-primary">Gizlilik Politikası</a></li>
        <li><a href="{{ brand_route('pages.show', ['slug' => 'kullanim-sartlari']) }}" class="hover:text-primary">Kullanım Şartları</a></li>
        <li><a href="{{ brand_route('pages.show', ['slug' => 'cerez-politikasi']) }}" class="hover:text-primary">Çerez Politikası</a></li>
        {{-- 29 Eylul 2026: kullanicinin talebi - okul.com.tr'deki gibi
             pazarlama izni ve (gercek odemeler icin yasal olarak gerekli)
             mesafeli satis sozlesmesi footer'a eklendi. --}}
        <li><a href="{{ brand_route('pages.show', ['slug' => 'pazarlama-izni']) }}" class="hover:text-primary">Pazarlama İzni</a></li>
        <li><a href="{{ brand_route('pages.show', ['slug' => 'mesafeli-satis-sozlesmesi']) }}" class="hover:text-primary">Mesafeli Satış Sözleşmesi</a></li>
        <li><a href="{{ brand_route('contact.create') }}" class="hover:text-primary">İletişim</a></li>
      </ul>
    </div>
    <div>
      <div class="{{ $theme === 'bakimeviara' ? 'text-gray-950' : 'text-white' }} font-bold mb-2">Kurum Vitrini</div>
      <ul class="space-y-1">
        <li><a href="{{ brand_route('discovery.verified') }}" class="hover:text-primary">Doğrulanmış Kurumlar</a></li>
        <li><a href="{{ brand_route('discovery.new') }}" class="hover:text-primary">Yeni Eklenen Kurumlar</a></li>
        <li><a href="{{ brand_route('discovery.recent-updated') }}" class="hover:text-primary">Son Güncellenen Kurumlar</a></li>
        <li><a href="{{ brand_route('discovery.recent-claimed') }}" class="hover:text-primary">Son Sahiplenilen Kurumlar</a></li>
        <li><a href="{{ brand_route('discovery.most-viewed') }}" class="hover:text-primary">En Çok Görüntülenenler</a></li>
        <li><a href="{{ brand_route('discovery.most-searched') }}" class="hover:text-primary">En Çok Aranan Bölgeler</a></li>
        <li><a href="{{ brand_route('discovery.recent-photos') }}" class="hover:text-primary">Son Eklenen Fotoğraflar</a></li>
      </ul>
    </div>
    <div>
      <div class="{{ $theme === 'bakimeviara' ? 'text-gray-950' : 'text-white' }} font-bold mb-2">Diğer Sitelerimiz</div>
      <ul class="space-y-1">
        @foreach(config('brands.brands') as $slug => $b)
          @if($slug !== $brand['slug'])
            <li><a href="https://{{ $b['domains'][0] }}/" class="hover:text-primary">{{ $b['name'] }}</a></li>
          @endif
        @endforeach
      </ul>
    </div>
    </div>
  </div>
  <div class="text-center text-xs py-3 {{ $theme === 'bakimeviara' ? 'border-t border-gray-200' : 'border-t border-white/10' }}">© {{ date('Y') }} {{ $brand['logo_text'] }}. Tüm hakları saklıdır. <span aria-hidden="true">·</span> Web tasarım: <a href="https://guvenwebhizmetleri.com/" rel="noopener" style="text-decoration:underline">Güven Web Hizmetleri</a></div>
</footer>

{{-- Pusula'nın kendi sayfasındayken aynı sayfaya giden kayan butonu
     göstermenin anlamı yok, bu yüzden orada gizli. Adım/ilerleme script'i
     hem bu sayfada hem widget panelinde kullanıldığı için her zaman dahil
     edilir (veri gerektirmez, ücretsiz). --}}
@include('themes._shared.partials.care-advisor-quiz-stepper')
@unless(request()->routeIs('*care-advisor*'))
  @include('themes._shared.partials.pusula-float-widget')
@endunless
@include('themes._shared.partials.support-chat-widget')
{{-- 17 Eylul 2026: kullanicinin talebi - "Uygulamayi Yukle" bannerinin
     bazi tarayici ortamlarinda kalici kapatma isaretine ragmen tekrar
     tekrar cikmasi sikayet edildi, kok neden bulunamadan komple kaldirildi.
     Push bildirim icin service worker kaydi notification-permission.blade.php
     icinde ayrica yapiliyor, bu kaldirma onu etkilemez. --}}
@include('themes._shared.partials.cookie-consent')
@include('themes._shared.partials.panel-notification-alerts')
@include('themes._shared.partials.organization-jsonld')
@include('themes._shared.partials.scroll-restore')
@yield('breadcrumb_jsonld')

<script>
(function () {
  var toggle = document.getElementById('js-mobile-menu-toggle');
  var menu = document.getElementById('js-mobile-menu');
  if (!toggle || !menu) return;
  toggle.addEventListener('click', function () {
    var nowHidden = menu.classList.toggle('hidden');
    toggle.setAttribute('aria-expanded', nowHidden ? 'false' : 'true');
  });
  menu.querySelectorAll('a').forEach(function (a) {
    a.addEventListener('click', function () { menu.classList.add('hidden'); toggle.setAttribute('aria-expanded', 'false'); });
  });
})();
</script>
{{-- 1 Kasım 2026: gerçek ziyaretçi sayacı - tarayıcı başına günde bir kez; 18 Aralık 2026'dan beri ilk gerçek harekette. --}}
<script>
(function () {
  try {
    // 5 Kasım 2026: gün Türkiye saatine göre (eskiden UTC idi; gece 00-03 arası gelen biri aynı gün iki kez sayılabiliyordu).
    var gun = '';
    try { gun = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Istanbul' }).format(new Date()); } catch (e) {}
    if (!/^\d{4}-\d{2}-\d{2}$/.test(gun)) gun = new Date(Date.now() + 3 * 3600000).toISOString().slice(0, 10);
    var k = 'gz:{{ app()->bound('currentBrand') ? app('currentBrand')['slug'] : '' }}:' + gun;
    if (localStorage.getItem(k)) return;
    // 18 Aralık 2026 (kullanıcının talebi): 15 Aralık'a kadar ev internetlerinden geçen bir veri toplayıcı (doktor
    // sayfaları, günde ~1.000) betiği çalıştırıp sayacı şişiriyordu. Artık giriş sayacıyla aynı kural: ziyaretçinin
    // sayfadaki ilk gerçek hareketinde (kaydırma, dokunma, tıklama, fare, tuş) sayılır; otomasyon tarayıcıları hiç sayılmaz.
    if (navigator.webdriver) return;
    var u = @json(brand_route('site-visit.beacon'));
    var gitti = false, olaylar = ['scroll', 'pointerdown', 'touchstart', 'mousemove', 'keydown', 'wheel'];
    var gonder = function () {
      if (gitti) return; gitti = true;
      olaylar.forEach(function (o) { window.removeEventListener(o, gonder, true); });
      try { if (localStorage.getItem(k)) return; localStorage.setItem(k, '1'); } catch (e) {}
      if (navigator.sendBeacon) navigator.sendBeacon(u); else fetch(u, { method: 'POST', keepalive: true });
    };
    olaylar.forEach(function (o) { window.addEventListener(o, gonder, { capture: true, passive: true }); });
  } catch (e) {}
})();
</script>
{{-- 19 Kasım 2026: çerezsiz giriş sayacı - siteye DIŞARIDAN girildiği anda bir kez (sayfa yenileme / geri tuşu sayılmaz).
     Çerez ve yerel kayıt kullanmaz; yalnız nereden gelindiği (google.com gibi alan adı) sunucuya gider. --}}
<script>
(function () {
  try {
    var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    if (nav && nav.type && nav.type !== 'navigate') return;
    var ref = '';
    try { ref = document.referrer ? new URL(document.referrer).hostname : ''; } catch (e) {}
    var kok = function (h) { return (h || '').replace(/^www\./, ''); };
    if (ref && kok(ref) === kok(location.hostname)) return;   // site içi geçiş: giriş değil
    var u = @json(brand_route('giris-sayaci'));
    // 9 Aralık 2026 (kullanıcının bildirimi - bakimeviara'da 885 girişin 791'i "doğrudan"): ev internet adreslerinden gerçek
    // Chrome taklidiyle gelen veri toplama botları tek bir doktor sayfasını açıp hiçbir hareket yapmadan sayacı tetikliyordu.
    // Artık giriş, ziyaretçinin sayfadaki ilk gerçek hareketinde (kaydırma, dokunma, tıklama, fare, tuş) sayılır;
    // otomasyon işaretli (navigator.webdriver) tarayıcılar hiç sayılmaz.
    if (navigator.webdriver) return;
    var gitti = false, olaylar = ['scroll', 'pointerdown', 'touchstart', 'mousemove', 'keydown', 'wheel'];
    var gonder = function () {
      if (gitti) return; gitti = true;
      olaylar.forEach(function (o) { window.removeEventListener(o, gonder, true); });
      var f = new FormData(); f.append('r', ref);
      if (navigator.sendBeacon) navigator.sendBeacon(u, f); else fetch(u, { method: 'POST', body: f, keepalive: true });
    };
    olaylar.forEach(function (o) { window.addEventListener(o, gonder, { capture: true, passive: true }); });
  } catch (e) {}
})();
</script>
{{-- 15 Aralık 2026 (kullanıcının talebi): listelerde gösterilme sayacı. Sayfadaki kurum kartları (data-lg) ziyaretçinin ilk
     gerçek hareketinde bir kez sayılır; sonradan gelen kartlar (filtre / sonraki sayfa) da eklendikçe sayılır. Otomasyon
     tarayıcıları ve hareketsiz botlar sayılmaz. --}}
<script>
(function () {
  try {
    if (navigator.webdriver) return;
    var u = @json(brand_route('liste-gosterim')), basladi = false, bekleyen = null;
    var gonder = function () {
      bekleyen = null;
      var k = [];
      document.querySelectorAll('[data-lg]:not([data-lg-ok])').forEach(function (e) { e.setAttribute('data-lg-ok', '1'); k.push(e.getAttribute('data-lg')); });
      for (var i = 0; i < k.length; i += 60) {
        var f = new FormData(); f.append('k', k.slice(i, i + 60).join(','));
        if (navigator.sendBeacon) navigator.sendBeacon(u, f); else fetch(u, { method: 'POST', body: f, keepalive: true });
      }
    };
    var olaylar = ['scroll', 'pointerdown', 'touchstart', 'mousemove', 'keydown', 'wheel'];
    var ilk = function () {
      if (basladi) return; basladi = true;
      olaylar.forEach(function (o) { window.removeEventListener(o, ilk, true); });
      gonder();
      if (window.MutationObserver) new MutationObserver(function () { if (!bekleyen) bekleyen = setTimeout(gonder, 800); }).observe(document.body, { childList: true, subtree: true });
    };
    olaylar.forEach(function (o) { window.addEventListener(o, ilk, { capture: true, passive: true }); });
  } catch (e) {}
})();
</script>
<script>
// 27 Kasım 2026: ziyaretçiler Gönder'e art arda basınca aynı form defalarca kaydediliyordu
// (iletişimde 20, kurum kaydında 3 başvuru). Gönderilen her POST formunun düğmesi kilitlenir;
// kendi JavaScript'iyle gönderen (preventDefault) formlara dokunulmaz, geri tuşuyla dönülünce kilit açılır.
(function () {
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f || (f.getAttribute('method') || 'get').toLowerCase() !== 'post' || f.target === '_blank' || f.hasAttribute('data-coklu-gonderim')) return;
    if (f.dataset.kilit === '1') { e.preventDefault(); return; }
    f.dataset.kilit = '1';
    setTimeout(function () {
      f.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach(function (b) { b.disabled = true; b.style.opacity = '0.6'; });
    }, 0);
    setTimeout(function () { kilidiAc(f); }, 20000);
  });
  function kilidiAc(f) {
    delete f.dataset.kilit;
    f.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach(function (b) { b.disabled = false; b.style.opacity = ''; });
  }
  window.addEventListener('pageshow', function () { document.querySelectorAll('form[data-kilit]').forEach(kilidiAc); });
})();
</script>

{{-- 27 Aralık 2026: 2 MB yükleme sınırı için fotoğraf küçültme, uyarı ve yükleme durumu göstergesi. --}}
@include('partials.dosya-siniri')
</body>
</html>




