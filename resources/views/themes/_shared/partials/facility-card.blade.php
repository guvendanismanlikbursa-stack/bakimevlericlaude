@php
  $section = service_section_for_scope($facility->category->brand_scope);
  $cardImage = facility_card_image($facility, $section);
  $ownImagePath = $facility->relationLoaded('images') ? $facility->primaryImage()?->path : null;
  // 12 Agustos 2026: kullanicinin talebi - listeleme "sahte" hissettiriyordu
  // cunku cogu kart ayni ornek gorseli kullaniyor; gorseli gercek kurum
  // yuklemesi olmayan kartlarda kucuk, durust bir "Ornek gorsel" etiketi
  // gosteriyoruz - gizlemek yerine seffaf olmak guveni artirir.
  $isSampleImage = ! $ownImagePath || str_starts_with($ownImagePath, 'facilities/demo/');
  $isActiveSubscriberCard = $facility->isActiveSubscriber();
  // 30 Eylul 2026: kullanicinin talebi - TUM kurumlar (ön kayıtlı dahil)
  // ARTIK AYNI buyuk kart tipini kullanir, kucuk mini-kart kaldirildi.
  // Ayrim artik kart BOYUTUYLA degil, 3 net rozetle yapilir (bkz.
  // Facility::scopeOrderByListingPriority ayni tarihli yorum - AYNI
  // oncelik sirasi): Anlaşmalı / Öne Çıkan (abone VEYA admin'in elle
  // one cikardigi is_featured) / Önerilen (sahiplenilmis, digerleri
  // degil). Ön kayitli kurumlar hic rozet almaz.
  $isBrokerManaged = $facility->is_broker_managed;
  // 28 Ekim 2026: TTB kılavuzu - sağlık kuruluşlarında "Öne Çıkan"/"Önerilen" yok, yalnızca "Onaylı".
  $saglikKarti = $facility->isHealthProvider();
  // 30 Aralık 2026 (kullanıcının talebi): üyeler artık "Öne Çıkan" değil, üyelik tipi rozeti alır (Premium / Standart / Üye Kurum).
  // "Öne Çıkan" yalnız admin'in elle öne çıkardığı, üye olmayan kuruma kalır.
  $uyelikTipi = $saglikKarti ? null : $facility->uyelikTipi();
  $uyelikRozet = $uyelikTipi ? \App\Models\Facility::UYELIK_ROZETLERI[$uyelikTipi] : null;
  $isFeaturedCard = ! $saglikKarti && ! $isBrokerManaged && ! $uyelikTipi && $facility->is_featured;
  $isRecommendedCard = ! $saglikKarti && ! $isBrokerManaged && ! $uyelikTipi && ! $isFeaturedCard && $facility->is_claimed;
@endphp
{{-- 2 Aralık 2026 (kullanıcının talebi): telefonda 2 sütunlu dar kartlar yazıları bölüyor ("Karşılaştı-r"), tek sütun ise
     sayfayı çok uzatıyordu. 640 pikselden dar ekranda YATAY kompakt kart: solda küçük kare fotoğraf, sağda ad / yer / puan /
     saat / en fazla 2 etiket; açıklama ve "fiyat için giriş" satırı gizli (kurum sayfasında var); butonlar tek satır.
     Tablet ve bilgisayarda kart aynen (dikey, 2-4 sütun). Izgara: .kart-izgara telefonda tek sütun. --}}
@once
<style>
  @media (max-width: 639px) {
    .kart-izgara { grid-template-columns: 1fr !important; gap: 12px !important; }
    [data-kurum-kart] .kk-ust { display: grid; grid-template-columns: 112px 1fr; gap: 12px; padding: 12px 12px 8px; align-items: start; }
    [data-kurum-kart] .kk-foto { height: 112px !important; border-radius: 10px; }
    [data-kurum-kart] .kk-foto-sayi { font-size: 10px !important; padding: 1px 6px !important; bottom: 4px !important; right: 4px !important; }
    [data-kurum-kart] .kk-rozet { top: 16px !important; left: 16px !important; }
    [data-kurum-kart] .kk-rozet span { font-size: 9px !important; padding: 2px 5px !important; }
    [data-kurum-kart] .kk-icerik { padding: 0 !important; min-width: 0; }
    [data-kurum-kart] .kk-icerik h2 { font-size: 15px; line-height: 1.25; margin-bottom: 2px; }
    [data-kurum-kart] .kk-icerik > p { font-size: 12.5px; margin-bottom: 2px !important; }
    [data-kurum-kart] .js-kart-saat { margin: 3px 0 !important; font-size: 11.5px !important; padding: 2px 6px !important; }
    [data-kurum-kart] .kk-etiketler { margin: 4px 0 0 !important; gap: 4px !important; }
    [data-kurum-kart] .kk-etiketler > *:nth-child(n+3) { display: none !important; }
    [data-kurum-kart] .kk-etiketler > * { font-size: 10.5px !important; padding: 1px 6px !important; }
    [data-kurum-kart] .kk-aciklama, [data-kurum-kart] .kk-fiyat { display: none !important; }
    [data-kurum-kart] .kk-cta { padding: 0 12px 8px !important; }
    [data-kurum-kart] .kk-cta a { flex-direction: row !important; padding-top: 8px !important; padding-bottom: 8px !important; }
    [data-kurum-kart] .kk-cta-alt { display: none !important; }
    [data-kurum-kart] .kk-butonlar { padding: 0 12px 12px !important; gap: 6px !important; }
    [data-kurum-kart] .kk-butonlar[data-adet="3"] { grid-template-columns: repeat(3, 1fr) !important; }
    [data-kurum-kart] .kk-butonlar[data-adet="3"] > * { grid-column: auto !important; }
  }
</style>
@endonce
{{--
  14 Agustos 2026: kullanicinin talebi - "one cikan" kurumlar gorsel
  olarak da fark edilmeli, diger kartlarla ayni gorunmemeli (aksi halde
  kurum yetkilisi "one cikan"in gercek bir deger oldugunu hissetmez).
  Altin/amber tonlu bir cerceve + kose seridi ekleniyor - marka rengine
  bagli degil (premium = altin, evrensel bir dil), digerlerinden aciyor.
--}}
{{--
  4 Eylul 2026: kullanicinin talebi - anlaşmalı (is_broker_managed) kurumlar
  da gorsel olarak fark edilsin, ama "⭐ ÖNE ÇIKAN" (is_featured, admin'in
  bilerek one cikardigi) ile KARISTIRILMASIN diye BILEREK farkli renk
  (amber degil mavi) ve kurdele yerine sade cerceve kullanildi - iki
  etiketin anlami farkli (biri "vitrin", digeri "bizimle ticari anlasmasi
  var"), gorsel olarak da ayirt edilebilir kalmali.
--}}
<article data-kurum-kart="1" data-lg="{{ $facility->id }}" @if($uyelikRozet) style="{{ $uyelikRozet[2] }}" @elseif($isRecommendedCard) style="border:2px solid #34d399;box-shadow:0 10px 25px -5px rgba(16,185,129,.35);background:linear-gradient(to bottom,#ecfdf5,#ffffff 45%,#ffffff);" @endif class="bg-white rounded-xl overflow-hidden group relative transition
  {{ $isFeaturedCard
      ? 'border-2 border-amber-300 shadow-lg shadow-amber-200/50 hover:shadow-xl hover:shadow-amber-300/50'
      : ($isBrokerManaged
          ? 'border-2 border-blue-400 shadow-lg shadow-blue-300/60 hover:shadow-xl hover:shadow-blue-400/60 bg-gradient-to-b from-blue-50/70 via-white to-white'
          : 'border border-gray-100 shadow-sm hover:shadow-lg') }}">
  {{-- 28 Eylul 2026: kullanicinin talebi - kosegen kurdeleler ("sacma
       sapan" gorunuyordu) kaldirildi, gorselin sol-ust kosesinde kucuk,
       duz, alt alta rozetlere cevrildi. Sadece daha once buyuk kartta zaten
       kullanilmis (dogrulanmis) renkler/desen tekrarlanir - Tailwind class'i
       degil satir ici style (bkz. asagidaki eski yorum - FTP deploy'da CSS
       yeniden derlenmiyor, kesin calismasi icin). --}}
  <div class="kk-rozet absolute top-2 left-2 z-10 flex flex-col items-start gap-1 pointer-events-none">
    @if($uyelikRozet)
      <span class="text-[10px] font-black px-2 py-1 rounded-md shadow" style="{{ $uyelikRozet[1] }}">{{ $uyelikRozet[0] }}</span>
    @endif
    @if($isBrokerManaged)
      <span class="text-[10px] font-black px-2 py-1 rounded-md shadow" style="background:linear-gradient(to right,#2563eb,#0ea5e9);color:#ffffff;">🤝 Anlaşmalı</span>
    @elseif($isFeaturedCard)
      <span class="text-[10px] font-black px-2 py-1 rounded-md shadow" style="background:linear-gradient(to right,#fbbf24,#f59e0b);color:#451a03;">⭐ ÖNE ÇIKAN</span>
    @elseif($isRecommendedCard)
      <span class="text-[10px] font-black px-2 py-1 rounded-md shadow" style="background:linear-gradient(to right,#059669,#10b981);color:#ffffff;">⭐ ÖNERİLEN</span>
    @endif
  </div>
  {{-- 15 Ekim 2026: kullanicinin talebi - favori kalp ikonu SIMDILIK
       gizlendi (silinmedi, "hidden" ile - istenirse tek kelime kaldirilip
       geri acilabilir). --}}
  <button type="button" class="js-engagement-toggle hidden absolute top-2 right-2 z-10 w-8 h-8 rounded-full bg-white/90 shadow flex items-center justify-center text-lg text-gray-400" data-mode="favorites" data-id="{{ $facility->id }}" data-slug="{{ $facility->slug }}" data-icon="1" aria-label="Favori">♥</button>
  <a href="{{ brand_route('facilities.show', ['slug' => $facility->slug]) }}" class="block kk-ust">
    <div class="kk-foto h-44 overflow-hidden bg-gradient-to-br from-gray-100 to-gray-50 flex items-center justify-center relative">
      {{-- 16 Aralık 2026 (kullanıcının talebi): sanal turu olan kurumda kart görseli turdan seçilen kare (kart.jpg) olur ve yavaşça kayar. --}}
      @php $turKart = is_file(public_path('sanal-tur/'.$facility->slug.'/kart.jpg')) ? '/sanal-tur/'.$facility->slug.'/kart.jpg?v='.filemtime(public_path('sanal-tur/'.$facility->slug.'/kart.jpg')) : null; @endphp
      @if($turKart)
        @once
          <style>@keyframes kartTurKay{0%{transform:scale(1.2) translateX(-8%)}100%{transform:scale(1.2) translateX(8%)}}@media (prefers-reduced-motion:reduce){.kart-tur-gorsel{animation:none!important}}</style>
        @endonce
        <img src="{{ $turKart }}" alt="{{ $facility->imageAltText() }}" loading="lazy" class="kart-tur-gorsel" style="width:100%;height:100%;object-fit:cover;object-position:center 20%;transform-origin:50% 15%;animation:kartTurKay 8s ease-in-out infinite alternate;">
        @include('themes._shared.partials.tur-el-ikonu', ['boyut' => 44, 'ust' => '42%'])
      @else
      <img src="{{ $cardImage }}" alt="{{ $facility->imageAltText() }}" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition duration-300">
      @endif
      {{-- 16 Aralık 2026 (kullanıcının talebi): 360° sanal turu olan kurumun kartında görselin üstünde rozet. --}}
      @if(is_file(public_path('sanal-tur/'.$facility->slug.'/index.html')))
        <span style="position:absolute;bottom:8px;left:8px;z-index:5;display:inline-flex;align-items:center;gap:5px;padding:3px 8px;border-radius:999px;background:rgba(15,23,42,.8);color:#fff;font-size:11px;font-weight:900;white-space:nowrap;line-height:1.3;"><span style="flex:none;width:7px;height:7px;border-radius:50%;background:#ef4444;display:inline-block;"></span>360° Tur</span>
      @endif
      @if($isSampleImage)
        <span class="absolute bottom-2 left-2 bg-gray-950/70 text-white text-[10px] font-semibold px-2 py-0.5 rounded-full">Örnek görsel</span>
      @endif
      {{-- 28 Eylul 2026: kullanicinin talebi - kartta gercek (demo haric)
           gorsel sayisi + yorum sayisi, gorselin uzerinde kompakt bir
           rozetle gosterilsin. Ikisi de 0 ise rozet HIC gorunmez (bos bir
           kutu gostermek yerine). --}}
      {{-- 2 Aralık 2026 (kart sadeleştirme, kullanıcı onayı): yorum sayısı yalnız puanın yanında (iki kez yazıyordu). --}}
      @php
        $cardRealImageCount = $facility->realImageCount();
      @endphp
      {{-- 16 Aralık 2026: turu olan kurumda foto sayısı yerine 360° rozeti durur (mobilde küçük görselde üst üste biniyordu). --}}
      @if($cardRealImageCount > 0 && ! $turKart && ! is_file(public_path('sanal-tur/'.$facility->slug.'/index.html')))
        <div class="kk-foto-sayi absolute bottom-2 right-2 flex items-center gap-2 bg-gray-950/70 text-white text-[11px] font-bold px-2.5 py-1 rounded-full backdrop-blur-sm">
          @if($cardRealImageCount > 0)
            <span class="flex items-center gap-1"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-3.5 h-3.5"><path fill-rule="evenodd" d="M1 5.25A2.25 2.25 0 0 1 3.25 3h1.5A2.25 2.25 0 0 1 6.628 3.982l.44.882A1 1 0 0 0 7.965 5.5h4.07a1 1 0 0 0 .897-.618l.44-.882A2.25 2.25 0 0 1 15.25 3h1.5A2.25 2.25 0 0 1 19 5.25v9.5A2.25 2.25 0 0 1 16.75 17H3.25A2.25 2.25 0 0 1 1 14.75v-9.5ZM10 8a3.25 3.25 0 1 0 0 6.5A3.25 3.25 0 0 0 10 8Z" clip-rule="evenodd"/></svg>{{ $cardRealImageCount }}</span>
          @endif
        </div>
      @endif
    </div>
    <div class="kk-icerik p-4">
      {{-- 2 Aralık 2026 (kart sadeleştirme, kullanıcı onayı): önce kurumun adı, yeri ve puanı; etiketler en fazla 3 ve
           önem sırasıyla. Karttan çıkanlar (kurum sayfasında duruyor): bölüm adı (tür zaten yazıyor), yanıt süresi,
           görüntülenme sayıları (iki ayrı rakam çelişkili görünüyordu), fiyat seviyeleri (aralık iki seviyeye düşünce
           ikisi birden çıkıyordu), köşedeki rozetin tekrarı. --}}
      <h2 class="font-black text-gray-950 mb-1">{{ $facility->name }}</h2>
      <p class="text-sm text-gray-500 mb-1">{{ $facility->district ? $facility->district.' · ' : '' }}{{ $facility->city->name }} · {{ $facility->category->name }}</p>
      @php
        $totalReviewCount = $facility->hidesPatientReviews() ? 0 : $facility->totalReviewCount();
      @endphp
      @if(($facility->rating > 0 && ! $facility->hidesPatientReviews()) || $totalReviewCount > 0)
        <p class="text-sm mb-1" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          @if($facility->rating > 0 && ! $facility->hidesPatientReviews())
            <span class="text-amber-700 font-black">★ {{ number_format($facility->rating, 1) }}</span>
            @if($facility->source === 'google_maps_veri_cekici')<span class="text-gray-500" style="font-size:11px;font-weight:600;">(Google)</span>@endif
          @endif
          @if($totalReviewCount > 0)<span class="text-gray-500 text-xs font-semibold">· {{ $totalReviewCount }} yorum</span>@endif
        </p>
      @endif
      {{-- 30 Ekim 2026: kullanıcının talebi - çalışma saatleri kartta belirgin bir kutuda;
           "Şu an açık/kapalı" etiketi tarayıcıda Türkiye saatiyle hesaplanır (önbellekte de doğru kalır). --}}
      @if($kartSaatOzeti = $facility->openingHoursSummary())
        <div class="js-kart-saat" data-saatler="{{ json_encode(array_values($facility->openingHoursRows()), JSON_UNESCAPED_UNICODE) }}" style="background:#ecfeff;border:1px solid #67e8f9;border-radius:8px;padding:4px 8px;margin:4px 0 6px;font-size:12px;line-height:1.5;font-weight:800;color:#0e4f5c;">
          {{-- 31 Ekim 2026: kullanıcının talebi - kutu çok yer kaplıyordu; tek akışta, en fazla 2 satır. --}}
          {{-- 9 Kasım 2026: kullanıcının isteği - kartta gün adları yok; yalnız "şu an açık/kapalı" ve bugünün saat aralığı
               (tarayıcı bugünü bilir; önbellekli sayfada ilk görünen değer en sık saat aralığıdır). --}}
          <span class="js-kart-saat-durum" style="display:none;font-size:10.5px;font-weight:900;padding:0 7px;border-radius:999px;white-space:nowrap;margin-right:5px;"></span><span aria-hidden="true">🕒</span> <span class="js-kart-saat-metin">{{ collect($facility->openingHoursRows())->values()->filter(fn ($v) => trim((string) $v) !== '' && mb_strtolower((string) $v, 'UTF-8') !== 'kapalı')->countBy()->sortDesc()->keys()->first() ?? $kartSaatOzeti }}</span>
        </div>
        @once
          <script>
            (function () {
              function isle() {
                var simdi;
                try { simdi = new Date(new Date().toLocaleString('en-US', { timeZone: 'Europe/Istanbul' })); } catch (e) { simdi = new Date(); }
                var bugun = (simdi.getDay() + 6) % 7, dakika = simdi.getHours() * 60 + simdi.getMinutes();
                document.querySelectorAll('.js-kart-saat:not([data-islendi])').forEach(function (k) {
                  k.setAttribute('data-islendi', '1');
                  try {
                    var saat = JSON.parse(k.getAttribute('data-saatler'))[bugun] || '', acik = saat === '24 saat açık';
                    (saat.match(/\d{1,2}:\d{2}–\d{1,2}:\d{2}/g) || []).forEach(function (a) {
                      var p = a.split('–').map(function (x) { var s = x.split(':'); return +s[0] * 60 + +s[1]; });
                      if (p[1] <= p[0]) p[1] += 1440;
                      if (dakika >= p[0] && dakika < p[1]) acik = true;
                    });
                    var metin = k.querySelector('.js-kart-saat-metin');
                    if (metin && saat) metin.textContent = saat === 'Kapalı' ? 'Bugün kapalı' : saat;
                    var e = k.querySelector('.js-kart-saat-durum');
                    e.textContent = acik ? '● Şu an açık' : '● Şu an kapalı';
                    e.style.background = acik ? '#16a34a' : '#fee2e2';
                    e.style.color = acik ? '#ffffff' : '#991b1b';
                    e.style.display = 'inline-block';
                  } catch (e) {}
                });
              }
              if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', isle); else isle();
              // Sonradan (filtre/sayfalama ile) yüklenen kartlar için.
              var zaman;
              new MutationObserver(function () { clearTimeout(zaman); zaman = setTimeout(isle, 150); }).observe(document.documentElement, { childList: true, subtree: true });
            })();
          </script>
        @endonce
      @endif
      @php
        $kartEtiketleri = [];
        if ($ministryBadge = $facility->ministryVerificationBadge()) {
            $kartEtiketleri[] = '<span class="'.e($ministryBadge['classes']).' text-xs font-semibold px-2 py-0.5 rounded-full">'.e($ministryBadge['label']).'</span>';
        }
        // Kazanılmış rozet (gerçek ortalama yanıt süresi) - "10-30 dk içinde yanıt" sözü değil.
        if ($facility->hasFastResponseBadge()) {
            $kartEtiketleri[] = '<span class="bg-blue-100 text-blue-700 text-xs font-semibold px-2 py-0.5 rounded-full">⚡ Hızlı Yanıt</span>';
        }
        if ($facility->site_visited_at) {
            $kartEtiketleri[] = '<span class="bg-emerald-100 text-emerald-700 text-xs font-bold px-2 py-0.5 rounded-full">✓ Yerinde Ziyaret</span>';
        }
        if ($isActiveSubscriberCard) {
            $kartEtiketleri[] = view('themes._shared.partials.membership-badge', ['facility' => $facility])->render();
        }
        // Sağlık kuruluşunda köşe rozeti yok (TTB, 28 Ekim) - sahiplenilmişse "Onaylı" burada kalır.
        if ($saglikKarti && $facility->is_claimed) {
            $kartEtiketleri[] = '<span class="bg-green-100 text-green-700 text-xs font-semibold px-2 py-0.5 rounded-full">Onaylı</span>';
        }
        $kartEtiketleri = array_slice(array_values(array_filter(array_map('trim', $kartEtiketleri))), 0, 3);
      @endphp
      @if($kartEtiketleri || isset($badge))
        <div class="kk-etiketler flex items-center gap-2 flex-wrap" style="margin:6px 0 8px;">
          @foreach($kartEtiketleri as $kartEtiket){!! $kartEtiket !!}@endforeach
          @isset($badge){!! $badge !!}@endisset
        </div>
      @else
        <div class="mb-2"></div>
      @endif
      <p class="kk-aciklama text-sm text-gray-600 line-clamp-2 mb-4">{{ $facility->publicDescription() }}</p>
      <div class="kk-fiyat flex items-center justify-between">
        <span></span>
        {{-- 7 Eylul 2026: kullanicinin talebi - bkz. price-locked.blade.php ayni tarihli yorum. --}}
        @if(session('family_user_id'))
          @if($facility->price_min)<span class="text-gray-700 font-black text-sm">{{ number_format($facility->price_min,0,',','.') }} TL<span class="text-gray-500 font-normal">/ay</span></span>@else<span class="text-primary text-sm font-black">Fiyat iste</span>@endif
        @else
          @include('themes._shared.partials.price-locked', ['inLink' => true])
        @endif
      </div>
    </div>
  </a>
  {{-- 30 Ekim 2026: kullanıcının talebi - site satışı yapılmış (yayındaki) kurumun sitesi. --}}
  @if($kartSiteAdresi = \App\Models\FacilityWebsite::liveUrlMap()[(int) $facility->id] ?? null)
    <div class="px-4 pb-2">
      <a href="{{ $kartSiteAdresi }}" target="_blank" rel="noopener" style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:800;color:#0d6e6a;text-decoration:none;word-break:break-all;">🌐 {{ \App\Models\FacilityWebsite::displayAddress($kartSiteAdresi) }}</a>
    </div>
  @endif
  {{-- 4 Eylul 2026: kullanicinin acik talebi - anlaşmalı kurumlar sadece
       gorsel olarak degil, AILEYI GERCEKTEN TEKLIF ISTEMEYE tesvik edecek
       sekilde one cikmali. Buyuk, tek basina, ikonlu bir birincil CTA -
       diger 4 buton (İncele/Karşılaştır/Toplu Fiyat Al dahil "Fiyat Al")
       kucuk/ikincil kalir, tekrar etmez.
       22 Eylul 2026: kullanicinin talebi - aktif abone (Yardımsever Kurum)
       kurumlar da ayni tesvik edici CTA'yi alir. --}}
  @if($facility->is_broker_managed || $isActiveSubscriberCard)
    <div class="kk-cta px-4 pb-3">
      <a href="{{ brand_route('facilities.show', ['slug' => $facility->slug]) }}#teklif-talebi" class="flex flex-col items-center justify-center rounded-lg px-2 py-2.5 text-sm font-black text-white text-center leading-tight bg-gradient-to-r from-blue-600 to-sky-500 shadow-md shadow-blue-400/40 hover:shadow-lg hover:shadow-blue-400/60 transition">
        <span>💬 Hemen Ücret Sor</span>
        <span class="kk-cta-alt font-normal opacity-90 text-xs">Öncelikli Yanıt</span>
      </a>
    </div>
  @endif
  {{-- 4 Ekim 2026: kullanicinin bildirdigi gercek hata - "Karşılaştır" tek
       kelime oldugu icin dogal satir kirma noktasi yok; CSS Grid'de hucreler
       varsayilan min-width:auto oldugundan (icerigin kirilamayan en genis
       kelimesi kadar) dar ekranlarda metin kutudan tasiyordu. min-w-0 hucreyi
       sutun genisligine kuculmeye zorlar, break-words gerekirse kelimeyi
       kendi icinde kirar.
       5 Ekim 2026: kullanicinin bildirdigi gercek hata - yukaridaki ikisi
       tasmayi teknik olarak engelliyordu ama "Karşılaştır" cok dar ekranlarda
       kenara YAPISIYOR gorunuyordu (gercek piksel payı yoktu). text-sm (14px)
       yerine text-xs (12px) + px-1 (daha az yatay dolgu) ile en uzun kelime
       icin HER ekranda rahat bir bosluk payi birakilir - artik sinirda degil,
       acikca sigacak kadar kucuk render edilir. --}}
  <div class="kk-butonlar px-4 pb-4 grid grid-cols-2 gap-2" data-adet="{{ $facility->is_broker_managed ? 3 : 4 }}">
    <a href="{{ brand_route('facilities.show', ['slug' => $facility->slug]) }}" class="min-w-0 break-words rounded-lg border border-gray-200 px-1 py-2 text-xs font-black text-gray-700 text-center hover:bg-gray-50">İncele</a>
    @if($facility->is_broker_managed)
      <button type="button" class="js-engagement-toggle min-w-0 break-words rounded-lg border-2 border-blue-400 px-1 py-2 text-xs font-black text-blue-700 hover:bg-gray-50" data-mode="compare" data-id="{{ $facility->id }}">Karşılaştır</button>
      <button type="button" class="js-engagement-toggle min-w-0 break-words rounded-lg border border-gray-200 px-1 py-2 text-xs font-black text-gray-700 hover:bg-gray-50 col-span-2" data-mode="bulk-quote" data-id="{{ $facility->id }}">Toplu Fiyat Al</button>
    @else
      <a href="{{ brand_route('facilities.show', ['slug' => $facility->slug]) }}#teklif-talebi" class="min-w-0 break-words rounded-lg px-1 py-2 text-xs font-black text-white text-center" style="background: {{ $section['theme']['primary'] ?? $brand['primary_color'] }};">Fiyat Al</a>
      <button type="button" class="js-engagement-toggle min-w-0 break-words rounded-lg border-2 border-blue-400 px-1 py-2 text-xs font-black text-blue-700 hover:bg-gray-50" data-mode="compare" data-id="{{ $facility->id }}">Karşılaştır</button>
      <button type="button" class="js-engagement-toggle min-w-0 break-words rounded-lg border border-gray-200 px-1 py-2 text-xs font-black text-gray-700 hover:bg-gray-50" data-mode="bulk-quote" data-id="{{ $facility->id }}">Toplu Fiyat Al</button>
    @endif
  </div>
</article>
