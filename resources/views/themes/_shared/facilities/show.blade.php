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
  // 15 Aralık 2026 (SEO fırsatları): tamamı küçük harfle kayıtlı adlar ("gülen gözler kreş") da aynı şekilde düzeltilir.
  $__tumKucuk = preg_match('/\p{Ll}{3}/u', $seoAd) && ! preg_match('/\p{Lu}/u', $seoAd);
  if ($__tumKucuk || (preg_match('/\p{Lu}{3}/u', $seoAd) && $seoAd === mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $seoAd), 'UTF-8'))) {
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
  // 28 Aralık 2026 (SEO fırsatları "görünüyoruz ama tıklanmıyoruz", kullanıcı "hepsini yap"): "… yorumları" aramalarında
  // ilk 5'teyiz ama tıklanmıyoruz (ör. 527 gösterim / 2 tıklama). Puan ve gerçek yorum sayısı başlıkta - sığmazsa eski ekler.
  $__yorumSayi = $seoPuan ? $facility->totalReviewCount() : 0;
  $__ekler = $seoPuan
      ? array_merge($__yorumSayi > 0 ? [': ★'.$seoPuan.', '.$__yorumSayi.' Yorum ve Fiyat', ': ★'.$seoPuan.', '.$__yorumSayi.' Yorum'] : [], [': Yorum, Fiyat, Telefon', ': Yorum ve Fiyat', ': Yorumlar'])
      : [': Fiyat ve Telefon', ': Fiyat'];
  $__kisaAd = trim(preg_replace('/\s*\([^)]*\)\s*/u', ' ', $seoAd));
  // 15 Aralık 2026 (SEO fırsatları): ilçeyle hiçbir ek sığmıyorsa ilçesiz denenir - bu kurumlar adıyla aranıyor,
  // "Yorumlar/Fiyat" eki tıklamayı ilçeden daha çok getirir (ör. Cebeci Özel Eğitim... 150 gösterim / 0 tıklama).
  $__adaylar = [];
  foreach (array_unique(array_filter([$seoAd, $__kisaAd])) as $__ad) {
      $__adaylar[] = $__ad.($seoKisaYer ? ' – '.$seoKisaYer : '');
  }
  if ($seoKisaYer) {
      foreach (array_unique(array_filter([$seoAd, $__kisaAd])) as $__ad) {
          $__adaylar[] = $__ad;
      }
  }
  foreach ($__adaylar as $__aday) {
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
  // 15 Aralık 2026 (SEO fırsatları): saatler açıklamanın başında yer kaplıyor, Google ~155 karakterden sonrasını kesince
  // "fiyat teklifi" görünmüyordu. Fiyat/telefon/yorum bilgisi öne, saatler sona alındı.
  $seoAciklama = $seoAd.($seoYer ? ', '.$seoYer.'.' : '.')
    .($seoPuan ? ' ★ '.$seoPuan.' aile puanı.' : '')
    .' '.now()->year.' fiyatları, '.($facility->phone ? 'telefon, ' : '').'adres, fotoğraflar ve yorumlar; ücretsiz fiyat teklifi alın.'
    .($seoSaatOzet ? ' Çalışma saatleri: '.$seoSaatOzet.'.' : '');
@endphp
@section('title', $seoBaslik)
{{-- 8 Aralık 2026 (SEO fırsatları, kullanıcı onayı): " · bakimevleri.com" eki başlığı 65 karaktere taşıyıp Google'da sondaki
     "Telefon"/"Fiyat" kısmını kesiyordu; Google site adını zaten başlığın üstünde ayrıca gösteriyor. --}}
@section('title_site_adi_yok', '1')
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
  // 2 Aralık 2026 (detay sayfası sadeleştirme, kullanıcı onayı): üstte 11'e varan etiket vardı (fiyat seviyeleri,
  // görüntülenme, yanıt süresi, bölüm adı dahil). Artık 1 durum rozeti + önem sırasıyla en fazla 3 etiket; ad düzgün
  // yazımla ($seoAd, bkz. dosya başı); puan ve yorum sayısı adın hemen altında (bkz. partials/ust-bilgi).
  $ustDurum = $facility->is_broker_managed ? ['🤝 Anlaşmalı kurum', 'background:#2563eb;color:#ffffff;']
      : (($facility->is_featured || $facility->isActiveSubscriber()) && ! $facility->isHealthProvider() ? ['⭐ Öne Çıkan Kurum', 'background:#f59e0b;color:#451a03;']
      : ($facility->is_claimed ? ['✓ Onaylı kurum', 'background:#16a34a;color:#ffffff;'] : null));
  $ustEtiketler = [];
  if ($ministryBadge = $facility->ministryVerificationBadge()) {
      $ustEtiketler[] = '<span class="'.e($ministryBadge['classes']).' text-xs font-semibold px-2 py-1 rounded-full">'.e($ministryBadge['label']).'</span>';
  }
  // Kazanılmış rozet (gerçek ortalama yanıt süresi) - "10-30 dk içinde yanıt" sözü değil.
  if ($facility->hasFastResponseBadge()) {
      $ustEtiketler[] = '<span class="text-xs font-semibold px-2 py-1 rounded-full" style="background:#dbeafe;color:#1d4ed8;">⚡ Hızlı Yanıt</span>';
  }
  if ($facility->hasFreeChildAccidentInsurance()) {
      $ustEtiketler[] = '<span class="text-xs font-black px-2 py-1 rounded-full" style="background:#0f766e;color:#ffffff;">🛡️ Ücretsiz Ferdi Kaza Sigortası</span>';
  }
  if ($facility->site_visited_at) {
      $ustEtiketler[] = '<span class="text-xs font-semibold px-2 py-1 rounded-full" style="background:#d1fae5;color:#065f46;">✓ Yerinde Ziyaret Edildi</span>';
  }
  if ($facility->isActiveSubscriber()) {
      $ustEtiketler[] = view('themes._shared.partials.membership-badge', ['facility' => $facility, 'size' => 'md', 'linked' => true])->render();
  }
  if (! $facility->hidesPatientReviews() && ($rankLabel = $facility->reviewRankLabel())) {
      $ustEtiketler[] = '<span class="bg-slate-200 text-slate-800 text-xs font-semibold px-2 py-1 rounded-full">🏆 '.e($rankLabel).'</span>';
  }
  // 15 Aralık 2026: üst bilgideki "son 30 günde X kez görüntülendi" (partials/ust-bilgi birden çok yerde, sorgu bir kez).
  $gorunumPencereleri = $facility->gorunumPencereleri();
  $ust30Gorunum = (int) ($gorunumPencereleri['30g']['goruntuleme'] ?? 0);
  $ustEtiketler = array_slice(array_values(array_filter(array_map('trim', $ustEtiketler))), 0, 3);
  $ustYorumSayisi = $facility->hidesPatientReviews() ? 0 : $facility->totalReviewCount();
  // Kartla aynı kural: kurumun puanı (çoğunlukla Google'dan), yoksa sitedeki onaylı yorumların ortalaması.
  $ustPuan = ! $facility->hidesPatientReviews() ? ($facility->rating > 0 ? $facility->rating : ($facility->approved_reviews_avg_rating ?: null)) : null;
  $ustPuanGoogle = $ustPuan && $facility->rating > 0 && $facility->source === 'google_maps_veri_cekici';
  // "2, 7 yaş aralığı", "2-6", "0 6" gibi serbest metinler tek biçimde: "2–7 yaş".
  $yasMetni = function ($v) {
      if (! is_string($v) || ! preg_match('/^\s*(\d{1,2})\s*[,\-–\s]\s*(\d{1,2})\s*(yaş)?\s*(aralığı)?\s*$/u', $v, $m)) {
          return $v;
      }
      return $m[1].'–'.$m[2].' yaş';
  };
  // 2 Aralık 2026: gerçek (örnek olmayan) fotoğrafı varsa sayfa galeriyle açılır, koyu fotoğraf bandı kullanılmaz.
  $galeriUstte = $facility->realImageCount() > 0;
@endphp

{{-- 12 Agustos 2026: kullanicinin talebi - kurum detay sayfasi "yarim
     kalmis profil" gibi hissettiriyordu, ozellikle kendi gorseli olmayan
     on kayitli kurumlarda. Sayfa artik duz bir baslikla degil, gercek
     bir fotografla (kurumun kendi gorseli varsa o, yoksa bolumun temsili
     fotografi) acilan bir hero ile basliyor - anasayfa/Hakkimizda ile
     ayni gorsel dil. --}}
@if($heroImage && ! $galeriUstte)
<section class="relative bg-gray-950 text-white overflow-hidden">
  <img src="{{ $heroImage }}" alt="{{ $facility->imageAltText() }}" class="absolute inset-0 w-full h-full object-cover opacity-75">
  <div class="absolute inset-0 bg-gradient-to-t from-gray-950 via-gray-950/55 to-gray-950/15"></div>
  <div class="relative max-w-6xl mx-auto px-4 py-10 md:py-14">
    @include('themes._shared.facilities.partials.ust-bilgi', ['koyu' => true])
  </div>
</section>
@endif

<div class="max-w-6xl mx-auto px-4 py-10 grid md:grid-cols-3 gap-8">
  <div class="md:col-span-2">
    @if($galeriUstte)
      @include('themes._shared.facilities.partials.galeri', ['ust' => true])
      <div class="mt-5">@include('themes._shared.facilities.partials.ust-bilgi', ['koyu' => false])</div>
    @elseif(! $heroImage)
      @include('themes._shared.facilities.partials.ust-bilgi', ['koyu' => false])
    @endif

    {{-- 15 Aralık 2026 (kullanıcının talebi): kurumun 360° sanal turu varsa sayfanın üstünde büyük bir düğme.
         Tur dosyaları public/sanal-tur/{slug}/ klasöründedir (gece yedeğine bilerek alınmaz); klasör yoksa hiçbir şey görünmez.
         Biçimler inline style ile verildi, Tailwind derlemesine girmeyen sınıf riski olmasın. --}}
    {{-- 16 Aralık 2026 (kullanıcının talebi): şerit dikkat çekmiyordu; bina ve bahçe net görünsün diye karartma yalnız altta, yakınlaştırma az; turdan seçilen kare (kapak.jpg) büyük görsel olarak,
         yavaş kayma hareketi ve davet eden başlıkla. kapak.jpg yoksa aynı kart koyu zeminle görünür. --}}
    @if(is_file(public_path('sanal-tur/'.$facility->slug.'/index.html')))
      @php $turKapak = is_file(public_path('sanal-tur/'.$facility->slug.'/kapak.jpg')) ? '/sanal-tur/'.$facility->slug.'/kapak.jpg?v='.filemtime(public_path('sanal-tur/'.$facility->slug.'/kapak.jpg')) : null; @endphp
      {{-- 16 Aralık 2026: mobilde yazılar görselin üstünde sıkışıyordu; dar ekranda görsel üstte, yazı ve düğme altta koyu zeminde. --}}
      <style>
        @keyframes turKay{0%{transform:scale(1.14) translateX(-6%)}100%{transform:scale(1.14) translateX(6%)}}
        @keyframes turNabiz{0%,100%{box-shadow:0 0 0 0 rgba(255,255,255,.55)}50%{box-shadow:0 0 0 12px rgba(255,255,255,0)}}
        .tur-kart{position:relative;display:block;margin-top:18px;border-radius:18px;overflow:hidden;text-decoration:none;color:#fff;background:#0f172a;box-shadow:0 10px 28px rgba(15,23,42,.25)}
        .tur-gorsel{position:relative;display:block;height:300px;overflow:hidden}
        .tur-gorsel img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center 12%;transform-origin:50% 15%;animation:turKay 9s ease-in-out infinite alternate}
        .tur-golge{position:absolute;inset:0;background:linear-gradient(180deg,rgba(15,23,42,0) 0%,rgba(15,23,42,0) 45%,rgba(15,23,42,.8) 100%)}
        .tur-icerik{position:absolute;left:0;right:0;bottom:0;display:flex;flex-direction:column;padding:20px}
        .tur-baslik{display:block;font-weight:900;font-size:22px;line-height:1.2;text-shadow:0 2px 8px rgba(0,0,0,.5)}
        .tur-alt{display:block;margin-top:6px;font-size:14px;opacity:.95;text-shadow:0 1px 6px rgba(0,0,0,.5)}
        .tur-dugme{align-self:flex-start;display:inline-flex;align-items:center;gap:8px;margin-top:14px;padding:11px 20px;border-radius:999px;background:#fff;color:#0f172a;font-weight:900;font-size:15px;transition:transform .2s;animation:turNabiz 2.2s ease-in-out infinite}
        .tur-kart:hover .tur-dugme{transform:scale(1.05)}
        .tur-gorsel .tur-el-ikon{top:34%}
        @media (max-width:640px){.tur-gorsel .tur-el-ikon{top:50%}}
        @media (max-width:640px){
          .tur-gorsel{height:190px}
          .tur-golge{display:none}
          .tur-icerik{position:static;padding:14px 16px 16px;background:linear-gradient(135deg,{{ $colors['primary'] }},#0f172a)}
          .tur-baslik{font-size:18px;text-shadow:none}
          .tur-alt{font-size:13px;text-shadow:none;opacity:.85}
          .tur-dugme{align-self:stretch;justify-content:center;margin-top:12px}
        }
        @media (prefers-reduced-motion:reduce){.tur-gorsel img,.tur-dugme{animation:none!important}}
      </style>
      <a href="/sanal-tur/{{ $facility->slug }}/" target="_blank" rel="noopener" class="tur-kart">
        <span class="tur-gorsel" @unless($turKapak) style="background:linear-gradient(135deg,{{ $colors['primary'] }},#0f172a)" @endunless>
          @if($turKapak)
            <img src="{{ $turKapak }}" alt="{{ $facility->name }} 360° sanal tur" loading="lazy">
          @endif
          <span class="tur-golge"></span>
          @include('themes._shared.partials.tur-el-ikonu', ['boyut' => 70])
          <span style="position:absolute;top:14px;left:14px;display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:rgba(15,23,42,.72);font-weight:900;font-size:12px;letter-spacing:.04em;">
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#ef4444;"></span>360° SANAL TUR
          </span>
        </span>
        <span class="tur-icerik">
          <span class="tur-baslik">Kurumu oda oda, oturduğunuz yerden gezmek ister misiniz?</span>
          <span class="tur-alt">Odaları, bahçeyi ve ortak alanları 360° dolaşın, ziyarete gitmeden önce yakından görün.</span>
          <span class="tur-dugme">▶ Sanal Turu Başlat</span>
        </span>
      </a>
    @elseif(! $facility->isHealthProvider())
      {{-- 27 Aralık 2026 (kullanıcının talebi): turu olmayan kurumda dürüst bilgi kartı; sahte "Turu Başlat" düğmesi yok.
           Aile "Bu kurumu 360° gezmek istiyorum" der; sayı gerçektir (aynı kişi bir kez sayılır). Telefon isteğe bağlı,
           bırakılırsa tur eklendiğinde elle aranır. Kuruma ya da aileye otomatik mesaj gitmez. Biçimler inline style. Sağlık kurumu / uzman sayfasında gösterilmez (sağlık reklam yasağı). --}}
      @php $turTalepSayi = \App\Http\Controllers\Public\SanalTurTalepController::sayi($facility->id); @endphp
      <div id="tur-talep" style="margin-top:18px;border-radius:18px;padding:18px 20px;background:linear-gradient(135deg,var(--primary),#0f172a);color:#fff;box-shadow:0 10px 28px rgba(15,23,42,.18);">
        <span style="display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:999px;background:rgba(255,255,255,.14);font-weight:900;font-size:12px;letter-spacing:.04em;">360° SANAL TUR</span>
        <div style="font-weight:900;font-size:19px;line-height:1.25;margin-top:10px;">Bu kurumun sanal turu henüz eklenmedi</div>
        <div style="font-size:14px;opacity:.9;margin-top:4px;">Kurumu oda oda, oturduğunuz yerden gezmek isterseniz bildirin. Talepler kurumun paneline yansır.</div>
        <div id="tur-talep-sayi" style="font-size:14px;font-weight:800;color:var(--secondary);margin-top:8px;{{ $turTalepSayi > 0 ? '' : 'display:none;' }}"><span>{{ $turTalepSayi }}</span> aile bu kurumun turunu görmek istedi</div>
        @if(session('tur_talep_ok'))
          <div style="margin-top:12px;padding:10px 14px;border-radius:12px;background:rgba(255,255,255,.14);font-weight:800;">✓ {{ session('tur_talep_ok') }}</div>
        @else
          <form id="tur-talep-form" method="POST" action="{{ route('sanal-tur.talep') }}" style="margin-top:12px;">
            @csrf
            <input type="hidden" name="facility_id" value="{{ $facility->id }}">
            <input type="text" name="web_adresi" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0;">
            <button type="button" id="tur-talep-ac" style="display:inline-flex;align-items:center;gap:8px;padding:11px 20px;border-radius:999px;background:#fff;color:#0f172a;font-weight:900;font-size:15px;border:0;cursor:pointer;">🙋 Bu kurumu 360° gezmek istiyorum</button>
            <div id="tur-talep-alanlar" style="display:none;margin-top:12px;background:#fff;color:#0f172a;border-radius:14px;padding:14px 16px;max-width:460px;">
              <label for="tur-talep-tel" style="display:block;font-weight:800;font-size:14px;">Telefonunuz <span style="font-weight:600;color:#6b7280;">(isteğe bağlı)</span></label>
              <input id="tur-talep-tel" type="tel" name="telefon" inputmode="tel" autocomplete="tel" placeholder="05xx xxx xx xx" maxlength="20" style="width:100%;margin-top:6px;padding:10px 12px;border-radius:10px;border:1px solid #d1d5db;font-size:15px;color:#0f172a;">
              <div style="font-size:13px;color:#374151;margin-top:6px;">📞 Telefonunuzu bırakırsanız tur eklendiğinde bilgilendirilirsiniz. Telefon yazmadan da gönderebilirsiniz.</div>
              <label id="tur-talep-onay-kutu" style="display:none;align-items:flex-start;gap:8px;margin-top:8px;font-size:12px;color:#4b5563;line-height:1.4;">
                <input type="checkbox" name="kvkk_onay" value="1" style="margin-top:2px;">
                <span>Telefonumun tur eklendiğinde bilgilendirme amacıyla kullanılmasını kabul ediyorum. <a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" target="_blank" style="text-decoration:underline;">KVKK Aydınlatma Metni</a></span>
              </label>
              <div id="tur-talep-hata" role="alert" style="display:none;margin-top:8px;font-size:13px;font-weight:700;color:#b91c1c;">@if(session('tur_talep_hata')){{ session('tur_talep_hata') }}@endif</div>
              <button type="submit" style="margin-top:10px;padding:10px 18px;border-radius:12px;background:var(--primary);color:#fff;font-weight:900;font-size:15px;border:0;cursor:pointer;">Talebimi gönder</button>
            </div>
          </form>
          <div id="tur-talep-tesekkur" style="display:none;margin-top:12px;padding:10px 14px;border-radius:12px;background:rgba(255,255,255,.14);font-weight:800;"></div>
          <script>
            (function () {
              var f = document.getElementById('tur-talep-form'); if (!f) return;
              var anahtar = 'tur-talep-{{ $facility->id }}';
              var alanlar = document.getElementById('tur-talep-alanlar'), ac = document.getElementById('tur-talep-ac');
              var tel = document.getElementById('tur-talep-tel'), onay = document.getElementById('tur-talep-onay-kutu');
              var hata = document.getElementById('tur-talep-hata'), tesekkur = document.getElementById('tur-talep-tesekkur');
              var bitir = function (mesaj) { f.style.display = 'none'; tesekkur.textContent = '✓ ' + mesaj; tesekkur.style.display = 'block'; };
              try { if (localStorage.getItem(anahtar)) { bitir('Bu kurum için talebiniz alındı.'); return; } } catch (e) {}
              if (hata.textContent.trim()) { alanlar.style.display = 'block'; ac.style.display = 'none'; hata.style.display = 'block'; }
              ac.addEventListener('click', function () { alanlar.style.display = 'block'; ac.style.display = 'none'; tel.focus(); });
              tel.addEventListener('input', function () { onay.style.display = tel.value.trim() ? 'flex' : 'none'; });
              f.addEventListener('submit', function (e) {
                if (!window.fetch) return;
                e.preventDefault(); hata.style.display = 'none';
                fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                  .then(function (r) { return r.json(); })
                  .then(function (d) {
                    if (!d.ok) { hata.textContent = d.mesaj || 'Gönderilemedi, tekrar deneyin.'; hata.style.display = 'block'; return; }
                    try { localStorage.setItem(anahtar, '1'); } catch (e) {}
                    var s = document.getElementById('tur-talep-sayi');
                    if (d.sayi > 0) { s.querySelector('span').textContent = d.sayi; s.style.display = 'block'; }
                    bitir(d.mesaj);
                  })
                  .catch(function () { hata.textContent = 'Gönderilemedi, tekrar deneyin.'; hata.style.display = 'block'; });
              });
            })();
          </script>
        @endif
      </div>
    @endif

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
        // 2 Aralık 2026: çalışma saati artık adın altındaki "bugün" satırında (partials/ust-bilgi) - burada tekrar edilmez.
        'cocuk' => [['icon' => '🎈', 'label' => 'Yaş aralığı']],
        'yasli-bakim' => [['icon' => '🛏️', 'label' => 'Kapasite'], ['icon' => '🕒', 'label' => 'Ziyaret saatleri']],
        'rehabilitasyon' => [['icon' => '⏱️', 'label' => 'Seans süresi'], ['icon' => '🏠', 'label' => 'Evde hizmet']],
        default => [],
      };
      $quickGlanceChips = collect($quickGlanceFields)
        ->map(fn ($f) => ['icon' => $f['icon'], 'label' => $f['label'], 'value' => $yasMetni($quickGlanceValues[\Illuminate\Support\Str::slug($f['label'])] ?? null)])
        ->filter(fn ($f) => filled($f['value']));
      $hasSummerSchool = $sectionSlug === 'cocuk' && in_array('Yaz okulu programı', $facility->services ?? [], true);
      // 2 Aralık 2026 (sayfa sadeleştirme): anlaşmalı kurumda "boş yer var" bilgisi büyük yeşil kutu yerine bu satırda
      // küçük etiket (29 Ağustos kuralı aynen: yalnız olumlu durum, rakam yok).
      $vacancyHighlight = null;
      if ($facility->is_broker_managed) {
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
      }
    @endphp
    @if($quickGlanceChips->isNotEmpty() || $hasSummerSchool || $vacancyHighlight)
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
        @if($vacancyHighlight)
          <span class="inline-flex items-center gap-1.5 text-xs font-black px-3 py-1.5 rounded-full" style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;">✓ {{ $vacancyHighlight }}</span>
        @endif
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
    {{-- 2 Aralık 2026 (kullanıcının talebi): 3 ikincil buton alt alta büyük kutular olarak sayfayı uzatıyordu - tek satır, küçük. --}}
    <div class="mt-3" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(0,1fr));gap:8px;">
      @if($acceptsFamilyRequests)
        <button type="button" class="js-engagement-toggle rounded-lg border border-gray-200 bg-white px-1 py-2 text-xs font-black text-gray-700" data-mode="favorites" data-id="{{ $facility->id }}" data-slug="{{ $facility->slug }}">Favori</button>
        <button type="button" class="js-engagement-toggle rounded-lg border border-gray-200 bg-white px-1 py-2 text-xs font-black text-gray-700" data-mode="compare" data-id="{{ $facility->id }}">Karşılaştır</button>
      @endif
      <a href="{{ brand_route('engagement.wizard', $sectionSlug ? ['bolum' => $sectionSlug] : []) }}" class="rounded-lg border border-gray-200 bg-white px-1 py-2 text-xs font-black text-center text-gray-700">Sihirbaza git</a>
    </div>

    {{-- 2 Aralık 2026: kurumun kendi tanıtımı başlıklı ve üstte (eskiden ~50 satırlık özellik listesinin altında, başlıksızdı). --}}
    @if(filled($facility->publicDescription()))
      <section class="mt-6">
        <h2 class="text-xl font-black text-gray-950 mb-2">{{ $seoAd }} Hakkında</h2>
        <p class="text-gray-700 leading-relaxed" style="white-space: pre-line;">{{ $facility->publicDescription() }}</p>
      </section>
    @endif

    {{-- 2 Aralık 2026 (kullanıcının talebi): tanıtım videosu "Hakkında" yazısının altında. --}}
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
          {{-- 16 Aralık 2026 (kullanıcının talebi): kapak 0,5. saniyede bulanıktı (kamera hareketli); 3. saniye gösterilir.
               Yatay videoda kutu aşağıdaki betikle yatay ve geniş olur, dikey dilim büyütülüp dağılmaz. --}}
          <video id="js-video-thumb" src="{{ facility_asset($facility->video_path) }}#t=3" preload="metadata" muted playsinline style="width:100%;aspect-ratio:9/16;object-fit:cover;pointer-events:none;display:block;"></video>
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

          var thumb = document.getElementById('js-video-thumb');
          function kutuyuUydur() {
            if (thumb && thumb.videoWidth > thumb.videoHeight) {
              trigger.style.width = '100%';
              trigger.style.maxWidth = '420px';
              thumb.style.aspectRatio = thumb.videoWidth + '/' + thumb.videoHeight;
            }
          }
          if (thumb) {
            if (thumb.readyState >= 1) kutuyuUydur();
            thumb.addEventListener('loadedmetadata', kutuyuUydur);
          }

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


    {{-- 2 Aralık 2026 (kullanıcının talebi: "mantıklı bir yapılandırma"): sayfa sırası - üst bilgi (ad, yer, puan, bugünkü
         saat) → yaş/boş yer + teklif butonu → hakkında → temel bilgiler ve detaylar → özellikler → çalışma saatleri, konum,
         web sitesi → yemek listesi, video, sigorta → (yetkiliye performans) → kontrol listesi → yorumlar, SSS, formlar. --}}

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
      // 2 Aralık 2026: yaş biçimi tek tip; "Çalışma saatleri" boşsa kurumun kayıtlı saatleri (eskiden üstte saatler
      // varken burada "Belirtilmedi" yazıyordu); doldurulmamış alanlar gösterilmez (kullanıcı onayı).
      $yasKey = \Illuminate\Support\Str::slug('Yaş aralığı');
      if (isset($sectionDetailValues[$yasKey])) {
          $sectionDetailValues[$yasKey] = $yasMetni($sectionDetailValues[$yasKey]);
      }
      $saatKey = \Illuminate\Support\Str::slug('Çalışma saatleri');
      if (blank($sectionDetailValues[$saatKey] ?? null) && ($saatOzet = $facility->openingHoursSummary())) {
          $sectionDetailValues[$saatKey] = $saatOzet;
      }
      $sectionDetailFieldList = collect($section['profile_fields'] ?? [])->map(fn ($label) => [
        'key' => \Illuminate\Support\Str::slug($label),
        'label' => $label,
      ]);
      // Hic detay girilmemisse blok tamamen gizlenir; en az biri doluysa (31 Agustos talebi) hepsi listelenir.
      $sectionDetailFieldList = $sectionDetailFieldList->filter(fn ($f) => filled($sectionDetailValues[$f['key']] ?? null))->values();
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
        {{-- 2 Aralık 2026 (kullanıcı onayı): yalnız kurumda OLAN özellikler; olmayanlar ("— Uluslararası Bakalorya" gibi)
             aileye kurumu eksik gösteriyordu. Hiç özelliği olmayan grup gizlenir. --}}
        @foreach($section['feature_groups'] as $groupTitle => $groupFeatures)
          @php $groupFeatures = array_values(array_filter($groupFeatures, fn ($f) => in_array($f, $facility->services ?? [], true))); @endphp
          @continue(empty($groupFeatures))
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
            @foreach(array_filter($section['features'], fn ($f) => in_array($f, $facility->services ?? [], true)) as $feature)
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

    {{-- 2 Aralık 2026: gerçek fotoğrafı olan kurumda galeri sayfanın en üstünde (bkz. $galeriUstte); yoksa burada. --}}
    @unless($galeriUstte)
      @include('themes._shared.facilities.partials.galeri', ['ust' => false])
    @endunless

    {{-- 30 Ekim 2026: kullanıcının talebi - çalışma saatleri. Bugünün satırı ve
         "şu an açık/kapalı" bilgisi tarayıcıda (Türkiye saatiyle) hesaplanır;
         sayfa önbelleğe alınsa bile doğru kalır. --}}
    @if($saatSatirlari = $facility->openingHoursRows())
      {{-- 2 Aralık 2026 (kullanıcının talebi): ayrı kart kaldırıldı; adın altındaki "Tüm saatler" ile açılan pencere. --}}
      <style>#calisma-saatleri::backdrop{background:rgba(15,23,42,.55);}</style>
      <dialog id="calisma-saatleri" style="border:0;border-radius:16px;padding:20px;width:min(92vw,420px);max-height:85vh;box-shadow:0 20px 50px rgba(0,0,0,.3);">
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
        <form method="dialog" style="margin-top:12px;text-align:right;"><button class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-black text-gray-700">Kapat</button></form>
      </dialog>
      <script>
        (function () {
          var p = document.getElementById('calisma-saatleri');
          if (!p) return;
          p.addEventListener('click', function (e) { if (e.target === p) p.close(); });   // pencere dışına tıklayınca kapanır
          document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[href="#calisma-saatleri"]');
            if (!a) return;
            e.preventDefault();
            if (p.showModal) p.showModal(); else p.setAttribute('open', '');
          });
        })();
      </script>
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


    {{-- 2 Aralık 2026: sigorta kutusu fotoğraflardan önce geliyordu; galeri ve yemek listesinden sonraya alındı. --}}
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
    {{-- 2 Aralık 2026 (kullanıcı onayı): ailelere iç sayaç gösterilmez (üstteki "416+ görüntülenme" ile çelişiyordu);
         yalnız bu kurumun yetkilisi veya yönetici görür. --}}
    {{-- 25 Aralık 2026 (kullanıcının talebi): kutu herkese görünür. Aile/ziyaretçi yalnız görüntülenme satırını görür;
         telefon / WhatsApp / yol tarifi satırları yalnız bu kurumun yetkilisine (ve yöneticiye) görünür, kurum ücretli
         üye değilse "?" ve üyelik sayfasına davet. --}}
    @php
      $perfYetkili = session('admin_id') || (session('facility_user_id') && (int) (\App\Models\FacilityUser::find(session('facility_user_id'))->facility_id ?? 0) === (int) $facility->id);
      $perf = ['pencereler' => $gorunumPencereleri, 'last_updated_at' => $facility->updated_at, 'is_claimed' => $facility->is_claimed, 'claimed_at' => $facility->claimed_at];
      $iletisimKilit = $facility->iletisimSayilariKilitli();
      // 28 Aralık 2026 (kullanıcının talebi): kurum sayfasındaki kartta herkese (yetkili ve yönetici dahil) yalnız
      // görüntülenme satırı görünür; telefon / WhatsApp / yol tarifi sayıları yalnız kurum panelinde.
      $perfSatirlar = ['goruntuleme' => '👁️ Profil görüntüleme'];
    @endphp
    @if(true)
    <div class="mt-6 bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
      <h3 class="font-black text-gray-950 mb-1">Kurum Performansı</h3>
      {{-- 2 Aralık 2026 (kullanıcının talebi): "bu ay" sayacı ay başında sıfırlandığı için "bu hafta"dan küçük görünüyordu
           (ör. bu ay 9, bu hafta 31). Artık geriye doğru son 24 saat / 7 gün / 30 gün; telefon ve WhatsApp rakamları açık
           (kutuyu yalnız kurum yetkilisi ve yönetici görüyor). bkz. Facility::gorunumPencereleri(). --}}
      <p class="text-xs text-gray-400 mb-3">Son güncelleme: {{ $perf['last_updated_at']->diffForHumans() }}</p>
      <table style="width:100%;border-collapse:collapse;font-size:14px;">
        <tr style="color:#6b7280;font-size:12px;"><td style="padding:4px 6px;"></td><td style="padding:4px 6px;text-align:right;">Son 24 saat</td><td style="padding:4px 6px;text-align:right;">Son 7 gün</td><td style="padding:4px 6px;text-align:right;">Son 30 gün</td></tr>
        @foreach($perfSatirlar as $anahtar => $etiket)
          <tr style="border-top:1px solid #f3f4f6;">
            <td style="padding:7px 6px;font-weight:700;color:#374151;">{{ $etiket }}</td>
            @foreach(['24s', '7g', '30g'] as $pencere)
              <td style="padding:7px 6px;text-align:right;font-weight:900;color:#111827;">{{ $iletisimKilit && $anahtar !== 'goruntuleme' ? '?' : number_format($perf['pencereler'][$pencere][$anahtar], 0, ',', '.') }}</td>
            @endforeach
          </tr>
        @endforeach
      </table>
      {{-- 25 Aralık 2026 (kullanıcının talebi): "Bu kutuyu yalnız kurum yetkilisi görür" yazısı kaldırıldı. --}}
      @if(! $perfYetkili && ! session('facility_user_id'))
        {{-- 25 Aralık 2026: giriş yapmamış yetkili de aile gibi görünür; kendi sayfasına bakan yetkiliyi girişe çağırır. --}}
        <p class="text-xs text-gray-500 mt-2">Bu kurumun yetkilisi misiniz? <a href="{{ brand_route('facility.login') }}" style="font-weight:800;color:#0f766e;text-decoration:underline;">Kurum girişi yapın</a></p>
      @endif
      <div class="mt-3 flex gap-2 flex-wrap">
        @if($perf['is_claimed'])
          <span class="bg-green-100 text-green-700 text-xs font-semibold px-2 py-0.5 rounded-full">Yetkilisi tarafından doğrulandı{{ $perf['claimed_at'] ? ' · '.$perf['claimed_at']->format('d.m.Y') : '' }}</span>
        @elseif($facility->is_broker_managed)
          <span class="bg-blue-100 text-blue-700 text-xs font-semibold px-2 py-0.5 rounded-full">🤝 Anlaşmalı kurum</span>
        @endif
      </div>
    </div>
    @endif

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

    {{-- 15 Aralık 2026 (kullanıcının talebi): sitemizdeki aile yorumları Google yorumlarının üstünde. --}}
    @php
      // 1 Eylul 2026: kullanicinin bildirdigi gercek hata - anlasmali
      // (is_broker_managed) bir kurumdan gercekten teklif istemis bir
      // aile bile (bkz. FacilityReviewController, ayni tarihli fix) bu
      // kontrol hala SADECE is_claimed oldugu icin yorum birakamiyordu.
      // 15 Aralık 2026 (kullanıcı kararı): ön kayıtlı kurumda giriş yapmış ve e-postası doğrulanmış aile yorum yazabilir.
      $yorumAilesi = session('family_user_id') ? \App\Models\FamilyUser::find(session('family_user_id')) : null;
      $canReview = $acceptsFamilyRequests
        ? ($yorumAilesi && \App\Models\OfferRequest::where('family_user_id', $yorumAilesi->id)->where('facility_id', $facility->id)->exists())
        : ($yorumAilesi && $yorumAilesi->hasVerifiedEmail());
      $yorumDonus = '/'.ltrim(request()->path(), '/').'#yorumlar';
    @endphp
    {{-- 28 Ekim 2026: TTB kılavuzu - sağlık kuruluşlarında aile yorumları ve yorum formu yok. --}}
    @unless($facility->hidesPatientReviews())
    <section id="yorumlar" class="mt-10 grid lg:grid-cols-[1fr_360px] gap-6" style="scroll-margin-top: 90px;">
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
        @error('review')
          <p class="text-sm font-bold text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3">{{ $message }}</p>
        @enderror
        @if($canReview)
          <form method="POST" action="{{ brand_route('reviews.store', ['slug' => $facility->slug]) }}" class="space-y-3">
            @csrf
            <select name="rating" required class="border rounded-lg px-3 py-2 w-full bg-white"><option value="">Puan seçin</option><option value="5" @selected(old('rating')=='5')>5 - Çok iyi</option><option value="4" @selected(old('rating')=='4')>4 - İyi</option><option value="3" @selected(old('rating')=='3')>3 - Orta</option><option value="2" @selected(old('rating')=='2')>2 - Zayıf</option><option value="1" @selected(old('rating')=='1')>1 - Kötü</option></select>
            <textarea name="body" placeholder="Deneyiminizi veya görüşme notunuzu yazın" rows="4" class="border rounded-lg px-3 py-2 w-full">{{ old('body') }}</textarea>
            <button class="btn-primary w-full rounded-lg py-2 font-black">Yorumu Gönder</button>
            <p class="text-xs text-gray-400">Yorumlar admin onayından sonra yayınlanır.</p>
          </form>
        @elseif(! $acceptsFamilyRequests && ! $yorumAilesi)
          <p class="text-sm text-gray-500 mb-3">Bu kurumla ilgili deneyiminizi diğer ailelerle paylaşın. Yorum yazmak için ücretsiz aile hesabı açın ya da giriş yapın.</p>
          <a href="{{ brand_route('family.register', ['donus' => $yorumDonus]) }}" class="btn-primary block text-center w-full rounded-lg py-2 font-black">Ücretsiz Hesap Aç</a>
          <a href="{{ brand_route('family.login', ['donus' => $yorumDonus]) }}" class="block text-center mt-2 text-sm font-black text-primary hover:underline">Hesabım var, giriş yap</a>
        @elseif(! $acceptsFamilyRequests)
          <p class="text-sm text-gray-500">Yorum yazabilmek için e-posta adresinizi doğrulayın. Doğrulama bağlantısı kayıt olduğunuzda e-postanıza gönderildi; gelmediyse <a href="{{ brand_route('family.verify-email.notice') }}" class="font-black text-primary underline">buradan tekrar isteyin</a>.</p>
        @else
          <p class="text-sm text-gray-500">Yorum yapabilmek için önce bu kurumdan <a href="#teklif-talebi" class="font-black text-primary underline">ücret/teklif bilgisi</a> istemelisiniz.</p>
        @endif
      </div>
    </section>
    @endunless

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
    @elseif($facility->gosterilecekGoogleYorumlari()->isNotEmpty())
      <section id="yorumlar" class="mt-10 bg-white border border-gray-100 rounded-xl p-5 shadow-sm">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
          <h2 class="text-xl font-black text-gray-950">🅖 Google Yorumları</h2>
          <span class="text-xs text-gray-400">Google'dan alınmıştır</span>
        </div>
        <div class="space-y-3">
          {{-- 2 Aralık 2026: metni olmayan (yalnız isim + yıldız) yorumlar gösterilmez. --}}
          @foreach($facility->gosterilecekGoogleYorumlari() as $gReview)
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


    {{-- 15 Aralık 2026: soru her kurumda (ön kayıtlı dahil) sorulabilir. 17 Aralık 2026: giriş şartı kaldırıldı;
         giriş yapmamış kişiden ad soyad + telefon alınır, soru ücret talebi gibi yöneticinin
         "İlgi ve Ücret Talepleri" listesine düşer (bkz. Public\FacilityQuestionController). --}}
    @php
      $soruAilesi = session('family_user_id') ? \App\Models\FamilyUser::find(session('family_user_id')) : null;
      $soruDonus = '/'.ltrim(request()->path(), '/').'#sorular';
    @endphp
    <section id="sorular" class="mt-10 bg-white border border-gray-100 rounded-xl p-5 shadow-sm" style="scroll-margin-top: 90px;">
      <h2 class="text-xl font-black text-gray-950 mb-4">Aile Soruları</h2>
      <div class="space-y-3 mb-5">
        @forelse($facility->answeredQuestions as $question)
          <div class="rounded-lg bg-gray-50 border border-gray-100 p-4">
            <div class="text-sm font-black text-gray-900 mb-1">S: {{ $question->question }}</div>
            <div class="text-sm text-gray-600">C: {{ $question->answer }}</div>
          </div>
        @empty
          <div class="text-sm text-gray-500">
            <span>Henüz yanıtlanmış soru yok. İlk soruyu siz sorabilirsiniz; kurum yetkilisi cevapladığında burada görünür.</span>
          </div>
        @endforelse
      </div>
      @if($errors->soru->any())
        <p class="text-sm font-bold text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3">{{ $errors->soru->first() }}</p>
      @endif
        <form method="POST" action="{{ brand_route('questions.store', ['slug' => $facility->slug]) }}" class="space-y-2" onsubmit="var b=this.querySelector('button');if(b.disabled)return false;b.disabled=true;b.style.opacity='.6';">
          @csrf
          @include('themes._shared.partials.honeypot')
          @unless($soruAilesi)
            <div class="grid sm:grid-cols-2 gap-2">
              <input type="text" name="full_name" value="{{ old('full_name') }}" placeholder="Adınız Soyadınız" required autocomplete="name" aria-label="Adınız Soyadınız" class="border rounded-lg px-3 py-2 text-sm w-full">
              <input type="tel" name="phone" value="{{ old('phone') }}" placeholder="Telefon (05xx xxx xx xx)" required autocomplete="tel" inputmode="tel" aria-label="Telefon" class="border rounded-lg px-3 py-2 text-sm w-full">
            </div>
          @endunless
          <div class="flex flex-col sm:flex-row gap-2">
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
          </div>
        </form>
        <p class="text-xs text-gray-400 mt-2">Sorunuz adınız ve telefonunuzla birlikte kuruma iletilir; kurum size dönüş yapar (<a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" target="_blank" class="underline">KVKK</a>).</p>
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
        {{-- 22 Aralık 2026 (kullanıcı kararı): giriş yapmış ailenin bilgileri teklif/ziyaret/uygunluk formlarında dolu gelir. --}}
        @php $formAilesi = session('family_user_id') ? \App\Models\FamilyUser::find(session('family_user_id')) : null; @endphp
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
          <input type="text" id="offer-full-name" name="full_name" value="{{ old('full_name', $formAilesi?->name) }}" placeholder="Adınız Soyadınız" required class="border rounded-lg px-3 py-2 w-full">
          <label for="offer-phone" class="sr-only">Telefon</label>
          <input type="text" id="offer-phone" name="phone" value="{{ old('phone', $formAilesi?->phone) }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-full">
          <label for="offer-email" class="sr-only">E-posta</label>
          <input type="email" id="offer-email" name="email" value="{{ old('email', $formAilesi?->email) }}" placeholder="E-posta" class="border rounded-lg px-3 py-2 w-full">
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
            <input type="text" id="visit-full-name" name="full_name" value="{{ old('full_name', $formAilesi?->name) }}" placeholder="Adınız Soyadınız" required class="border rounded-lg px-3 py-2 w-full">
            <label for="visit-phone" class="sr-only">Telefon</label>
            <input type="text" id="visit-phone" name="phone" value="{{ old('phone', $formAilesi?->phone) }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-full">
            <label for="visit-email" class="sr-only">E-posta</label>
            <input type="email" id="visit-email" name="email" value="{{ old('email', $formAilesi?->email) }}" placeholder="E-posta" class="border rounded-lg px-3 py-2 w-full">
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
            <input type="text" id="avail-full-name" name="full_name" value="{{ old('full_name', $formAilesi?->name) }}" placeholder="Adınız" required class="border rounded-lg px-3 py-2 w-1/2 text-sm">
            <label for="avail-phone" class="sr-only">Telefon</label>
            <input type="text" id="avail-phone" name="phone" value="{{ old('phone', $formAilesi?->phone) }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-1/2 text-sm">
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
            {{-- 22 Aralık 2026 (kullanıcı kararı): giriş yapmış ailenin adı/telefonu/e-postası formlarda dolu gelir. --}}
            @php $ilgiAilesi ??= session('family_user_id') ? \App\Models\FamilyUser::find(session('family_user_id')) : null; @endphp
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
              <input type="text" id="pencere-ad" name="full_name" value="{{ old('full_name', $ilgiAilesi?->name) }}" placeholder="Adınız Soyadınız" required autocomplete="name" style="border:1px solid #d1d5db;border-radius:10px;padding:10px 12px;font-size:15px;width:100%;">
              <label for="pencere-tel" class="sr-only">Telefon</label>
              <input type="tel" id="pencere-tel" name="phone" value="{{ old('phone', $ilgiAilesi?->phone) }}" placeholder="Telefon (örn. 0532 123 45 67)" required autocomplete="tel" inputmode="tel" style="border:1px solid #d1d5db;border-radius:10px;padding:10px 12px;font-size:15px;width:100%;">
              <label for="pencere-not" class="sr-only">Notunuz (isteğe bağlı)</label>
              <textarea id="pencere-not" name="message" rows="2" placeholder="Notunuz (isteğe bağlı)" style="border:1px solid #d1d5db;border-radius:10px;padding:10px 12px;font-size:15px;width:100%;"></textarea>
              {{-- 6 Aralık 2026 (kullanıcı kararı): varsayılan işaretli; aile kaldırabilir. Talep en yakın 3 benzer kuruma da iletilir. --}}
              <input type="hidden" name="benzer_kurumlar" value="0">
              <label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;color:#374151;line-height:1.4;cursor:pointer;">
                <input type="checkbox" name="benzer_kurumlar" value="1" checked style="margin-top:2px;width:16px;height:16px;flex:none;">
                <span>Talebim bölgemdeki benzer 3 kuruma da iletilsin. <span style="color:#6b7280;">Adınız ve telefonunuz yalnız bu kurumlarla paylaşılır (<a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" target="_blank" style="text-decoration:underline;">KVKK</a>).</span></span>
              </label>
              <button style="border:0;border-radius:12px;padding:12px;font-weight:900;font-size:15px;color:#fff;background:{{ $colors['primary'] }};cursor:pointer;">📩 Talebimi İlet</button>
              {{-- 22 Aralık 2026 (kullanıcı kararı): misafire ücretsiz aile hesabının faydaları. --}}
              @unless($ilgiAilesi)
                <p style="margin:0;font-size:12px;color:#4b5563;line-height:1.5;">⭐ <a href="{{ brand_route('family.register', ['donus' => '/'.ltrim(request()->path(), '/')]) }}" style="font-weight:800;color:{{ $colors['primary'] }};text-decoration:underline;">Ücretsiz aile hesabı açın</a>: talebiniz öncelikli işlensin, fiyatları görün, taleplerinizi panelinizden takip edin.</p>
              @endunless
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
        @php $ilgiAilesi ??= session('family_user_id') ? \App\Models\FamilyUser::find(session('family_user_id')) : null; @endphp
        <form method="POST" action="{{ route('facility-interest-leads.store') }}" class="space-y-3" data-ilgi-formu>
          @csrf
          @include('themes._shared.partials.honeypot')
          <input type="hidden" name="facility_id" value="{{ $facility->id }}">
          <input type="hidden" name="kaynak" value="form">
          {{-- 7 Aralık 2026: doğrulama hatası artık formun üstünde görünür (önceden sessizce kayboluyordu). --}}
          @if($errors->hasAny(['full_name', 'phone', 'email', 'message']))
            <div role="alert" class="rounded-lg p-3 text-sm font-semibold" style="background:#fef2f2;color:#b91c1c;">@foreach(['full_name', 'phone', 'email', 'message'] as $hataAlani)@if($errors->has($hataAlani))<div>{{ $errors->first($hataAlani) }}</div>@endif @endforeach</div>
          @endif
          <label for="lead-full-name" class="sr-only">Adınız Soyadınız</label>
          <input type="text" id="lead-full-name" name="full_name" value="{{ old('full_name', $ilgiAilesi?->name) }}" placeholder="Adınız Soyadınız" required class="border rounded-lg px-3 py-2 w-full">
          <label for="lead-phone" class="sr-only">Telefon</label>
          <input type="tel" id="lead-phone" name="phone" value="{{ old('phone', $ilgiAilesi?->phone) }}" placeholder="Telefon (örn. 0532 123 45 67)" required autocomplete="tel" inputmode="tel" class="border rounded-lg px-3 py-2 w-full">
          <label for="lead-email" class="sr-only">E-posta (opsiyonel)</label>
          <input type="email" id="lead-email" name="email" value="{{ old('email', $ilgiAilesi?->email) }}" placeholder="E-posta (opsiyonel)" class="border rounded-lg px-3 py-2 w-full">
          <label for="lead-message" class="sr-only">Mesajınız (opsiyonel)</label>
          <textarea id="lead-message" name="message" placeholder="Mesajınız (opsiyonel)" rows="2" class="border rounded-lg px-3 py-2 w-full">{{ old('message') }}</textarea>
          {{-- 6 Aralık 2026 (kullanıcı kararı): varsayılan işaretli; aile kaldırabilir. Talep en yakın 3 benzer kuruma da iletilir. --}}
          <input type="hidden" name="benzer_kurumlar" value="0">
          <label class="flex gap-2 items-start text-xs text-gray-700 leading-snug cursor-pointer">
            <input type="checkbox" name="benzer_kurumlar" value="1" checked style="margin-top:2px;width:16px;height:16px;flex:none;">
            <span>Talebim bölgemdeki benzer 3 kuruma da iletilsin. <span class="text-gray-500">Adınız ve telefonunuz yalnız bu kurumlarla paylaşılır (<a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" target="_blank" class="underline">KVKK</a>).</span></span>
          </label>
          <button class="w-full flex items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-black text-white text-center shadow-sm hover:shadow-md transition" style="background: {{ $colors['primary'] }};">📩 Bilgi ve Fiyat Talep Et</button>
          {{-- 15 Ekim 2026: kullanicinin talebi - on kayitli (sahipsiz,
               anlasmasiz) kurumlarda gercek operasyonel pratik: 30 dakika-1
               saat. --}}
          <p class="text-xs font-semibold mt-1" style="color: {{ $colors['primary'] }};">⚡ Talebiniz ortalama 30 dakika - 1 saat içinde değerlendirilir.</p>
          {{-- 22 Aralık 2026 (kullanıcı kararı): misafire ücretsiz aile hesabının faydaları. --}}
          @unless($ilgiAilesi)
            <p class="text-xs text-gray-600 leading-snug">⭐ <a href="{{ brand_route('family.register', ['donus' => '/'.ltrim(request()->path(), '/')]) }}" class="font-black underline" style="color: {{ $colors['primary'] }};">Ücretsiz aile hesabı açın</a>: talebiniz öncelikli işlensin, fiyatları görün, taleplerinizi panelinizden takip edin.</p>
          @endunless
        </form>
        <script>
        // 28 Ekim 2026: ilk basışta düğme kilitlenir - art arda basılsa da tek talep gider.
        document.querySelectorAll('[data-ilgi-formu]').forEach(function (form) {
          form.addEventListener('submit', function (e) {
            // 7 Aralık 2026: telefon alanına numara yerine yazı (ör. soyad) yazılmasın - gönderimden önce uyarı.
            var tel = form.querySelector('[name="phone"]');
            if (tel) {
              var d = tel.value.replace(/\D+/g, '');
              if (d.length === 12 && d.indexOf('90') === 0) { d = d.slice(2); } else if (d.length === 11 && d.charAt(0) === '0') { d = d.slice(1); }
              if (d.length !== 10 || '23458'.indexOf(d.charAt(0)) < 0) {
                e.preventDefault();
                tel.setCustomValidity('Lütfen geçerli bir telefon numarası yazın (örn. 0532 123 45 67).');
                tel.reportValidity();
                tel.addEventListener('input', function () { tel.setCustomValidity(''); }, { once: true });
                return;
              }
            }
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
          <a href="{{ brand_route('facility-claim.create', ['slug' => $facility->slug]) }}" class="block text-center bg-amber-50 border-2 border-amber-400 text-amber-800 font-black py-2 rounded-lg hover:bg-amber-100 transition">Sahiplen / Üye Ol</a>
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
<div class="max-w-6xl mx-auto px-4 pb-2">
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
  {{-- 2 Aralık 2026 (kullanıcının talebi): sabit buton için ayrılan boşluk içerik ile alt bilgi arasında boş alan bırakıyordu;
       artık sayfanın en altında (alt bilginin altında). Sohbet ikonu bu sabit CTA cubuguyla cakismasin diye mobilde yukari itiliyor. --}}
  <style>@media (max-width: 1023px) { :root { --chat-toggle-bottom: 5.75rem; } body { padding-bottom: 84px; } }</style>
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
    '@'.'context' => 'https://schema.org',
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
