@extends('layouts.brand')
@section('title', $facility->name.' için Üyelik Teklifi')
{{-- 18 Ekim 2026: kullanıcının talebi - kuruma özel İyilik Hareketi teklif
     sayfası. Fiyatlar yalnızca burada ve kurum panelinde görünür; sayfa her
     zaman Google'a kapalıdır, linki bilmeyen açamaz. İstatistikler GERÇEK
     verilerdir (real_view olayları, ücret/teklif talepleri, telefon/WhatsApp
     tıklamaları) - artırılmış görüntülenme sayıları bilerek kullanılmaz. --}}
@section('robots_meta', 'noindex,nofollow')
@section('content')
@php
  $platformWhatsapp = normalize_whatsapp_number(\App\Models\Setting::get('whatsapp_number', config('platform.default_whatsapp.number')));
  $waText = rawurlencode("Merhaba, {$facility->name} için İyilik Hareketi üyeliği hakkında bilgi almak istiyorum.");
  $contactsHidden = ! $facility->isActiveSubscriber() && ! $facility->is_broker_managed;
  // 25 Aralık 2026 (kullanıcının talebi): her bölümün altında, o bölüme özel açılış mesajıyla WhatsApp düğmesi.
  $waDugme = fn (string $konu) => $platformWhatsapp
      ? '<div style="margin-top:18px;"><a href="https://wa.me/'.$platformWhatsapp.'?text='.rawurlencode("Merhaba, {$facility->name} olarak teklif sayfanızı inceledim. {$konu} hakkında bilgi almak istiyorum.").'" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:8px;padding:11px 18px;border-radius:12px;background:#16a34a;color:#fff;font-weight:900;font-size:15px;text-decoration:none;">💬 WhatsApp\'tan yazın</a></div>'
      : '';
@endphp

@if($isPreview)
  <div class="text-center text-sm font-bold px-4 py-2" style="background:#fde047;color:#422006;">Önizleme — İyilik Hareketi henüz yayında değil. Bu teklif sayfası şu an yalnızca admin oturumunda açılır.</div>
@endif

<section class="text-white" style="background:linear-gradient(135deg,#4a044e 0%,#701a75 50%,#92400e 100%);">
  <div class="max-w-4xl mx-auto px-4 py-12">
    <div class="text-xs font-black uppercase tracking-wide text-white/80 mb-2">💛 İyilik Hareketi · Kurumunuza özel teklif</div>
    <h1 class="text-2xl md:text-4xl font-black leading-tight">{{ $facility->name }}</h1>
    <p class="text-white/80 mt-1">{{ $facility->category->name ?? '' }}@if($facility->city) · {{ $facility->district ? $facility->district.', ' : '' }}{{ $facility->city->name }}@endif</p>
  </div>
</section>

{{-- KURUMUN GERÇEK RAKAMLARI --}}
<section class="bg-white">
  <div class="max-w-4xl mx-auto px-4 py-10">
    <h2 class="text-xl font-black text-gray-900 mb-4">Son 30 günde kurumunuza gösterilen ilgi</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="rounded-2xl p-5 text-center" style="background:#fdf4ff;">
        <div class="text-4xl font-black" style="color:#701a75;">{{ number_format($stats['real_views'], 0, ',', '.') }}</div>
        <div class="text-sm text-gray-600 mt-1">kişi kurum sayfanızı ziyaret etti</div>
      </div>
      <div class="rounded-2xl p-5 text-center" style="background:#fef3c7;">
        <div class="text-4xl font-black" style="color:#92400e;">{{-- 25 Aralık 2026: 0 yerine merak uyandıran ? --}}{{ $stats['price_requests'] > 0 ? number_format($stats['price_requests'], 0, ',', '.') : '?' }}</div>
        <div class="text-sm text-gray-600 mt-1">aile size ücret veya teklif sordu</div>
      </div>
      <div class="rounded-2xl p-5 text-center bg-gray-50">
        <div class="text-4xl font-black text-gray-800">{{-- 25 Aralık 2026: 0 yerine merak uyandıran ? --}}{{ $stats['contact_clicks'] > 0 ? number_format($stats['contact_clicks'], 0, ',', '.') : '?' }}</div>
        <div class="text-sm text-gray-600 mt-1">kez telefon / WhatsApp butonunuza tıklandı</div>
      </div>
    </div>
    @if($contactsHidden)
      <p class="text-sm text-gray-700 mt-4 bg-gray-50 rounded-xl p-4">📞 Telefon ve WhatsApp butonlarınız şu an <strong>gizli</strong>; sayfanızı ziyaret eden aileler size doğrudan ulaşamıyor. Üye olduğunuzda butonlarınız görünür olur ve gelen tüm talepler doğrudan size ulaşır.</p>
    @endif
    {!! $waDugme('Kurumuma gelen ilgi ve aileleri bana yönlendirmeniz') !!}
  </div>
</section>

{{-- ŞEHRE GÖRE MESAJ --}}
<section class="bg-gray-50">
  <div class="max-w-4xl mx-auto px-4 py-10 text-gray-700 leading-relaxed space-y-3">
    <h2 class="text-xl font-black text-gray-900">Üyeliğiniz nereye harcanıyor?</h2>
    @if($isBursa)
      <p>Üyelik gelirinin bir bölümü <strong>Güven Bakım Hizmetleri</strong> iş birliğiyle, <strong>Bursa Şehir Hastanesi</strong>'nde yatan kimsesiz ve maddi imkânı bulunmayan yaşlı komşularımızın profesyonel bakımına; bir bölümü de kurumunuzun ve platformun Bursa'daki tanıtımına ayrılır.</p>
      <p>Siz kurumunuzu büyütürken, hastanedeki bir yaşlımızın yatak içi hijyen bakımı, refakatçi desteği ve şefkat ihtiyacı karşılanır.</p>
    @else
      <p>Üyelik gelirinin bir bölümü, şehrinizdeki{{ $facility->city ? ' ('.$facility->city->name.')' : '' }} ailelerin kurumunuzu bulması için tanıtıma harcanır.</p>
      <p>Diğer bölümü, sosyal sorumluluk projemizin ilk ayağı olan <strong>Bursa Şehir Hastanesi</strong>'nde <strong>Güven Bakım Hizmetleri</strong> iş birliğiyle kimsesiz ve maddi imkânı bulunmayan yaşlılarımızın bakımına ayrılır.</p>
    @endif
    @if($impact['patients'])
      <p class="font-bold" style="color:#701a75;">{{ $impact['period'] }} üyelerimiz sayesinde {{ number_format($impact['patients'], 0, ',', '.') }} hastamızın bakımı üstlenildi.</p>
    @endif
    <p><a href="{{ brand_route('pages.membership') }}" class="underline font-semibold">İyilik Hareketi hakkında ayrıntılı bilgi</a></p>
    {!! $waDugme('İyilik Hareketi üyeliği') !!}
  </div>
</section>

{{-- PAKETLER (FİYATLI) - 22 Ekim 2026: Ekonomik / Standart / Premium, hepsi yıllık. --}}
<section class="bg-white">
  <div class="max-w-5xl mx-auto px-4 py-10">
    <h2 class="text-xl font-black text-gray-900 mb-2">Üyelik seçenekleri</h2>
    @if($launchNotice = membership_launch_notice())
      <div class="rounded-xl px-4 py-3 mb-6 text-center font-black" style="background:#fef3c7;color:#92400e;">🎉 {{ $launchNotice }}</div>
    @endif
    <p class="text-sm text-gray-600 mb-6">Tüm paketlerde ortak: 3 sitede yayın, tek kurum paneli, doğrulanmış üye rozeti, <strong>sınırsız ücretsiz teklif</strong> ve bölgenizde kurumunuz dışındaki taleplerin size yönlendirilmesi. Bütün üyelikler yıllıktır.</p>
    @include('themes._shared.membership._tier-cards', ['packages' => $packages, 'showPrice' => true])
    @if($packages->count() === 3)
      {{-- 22 Aralık 2026 (kullanıcının talebi): karşılaştırma tablosu sayfada çok yer kaplıyordu; kapalı gelen akordiyon oldu, mobilde hiç gösterilmez. --}}
      <style>.pbb-akordiyon{margin-top:40px;border:1px solid #e5e7eb;border-radius:16px;background:#fff}.pbb-akordiyon>summary{cursor:pointer;list-style:none;padding:14px 18px;font-size:18px;font-weight:900;color:#111827;display:flex;align-items:center;gap:10px}.pbb-akordiyon>summary::-webkit-details-marker{display:none}.pbb-akordiyon>summary::after{content:'▾';font-size:18px;transition:transform .2s}.pbb-akordiyon[open]>summary::after{transform:rotate(180deg)}.pbb-ipucu{margin-left:auto;font-size:13px;font-weight:700;color:#6b7280}.pbb-akordiyon[open] .pbb-ipucu{display:none}.pbb-icerik{padding:0 12px 14px}@media (max-width:767px){.pbb-akordiyon{display:none}}</style>
      <details class="pbb-akordiyon">
        <summary>Paketler bir bakışta <span class="pbb-ipucu">karşılaştırmayı aç</span></summary>
        <div class="pbb-icerik">@include('themes._shared.membership._compare-table', ['packages' => $packages, 'showPrice' => true])</div>
      </details>
    @endif
    <div class="space-y-6 mt-10">
      @foreach($packages as $package)
        @include('themes._shared.membership._package-detail', ['package' => $package, 'showPrice' => true])
      @endforeach
    </div>
    <div class="rounded-2xl p-4 mt-6 text-sm text-gray-700" style="background:#ecfeff;">
      <strong>🌐 3 sitede yayın, tek panel:</strong> Kurumunuz bakimevleri.com, bakimevibul.com ve bakimeviara.com'da aynı anda yayınlanır; üç siteden gelen tüm aile talepleri, mesajlar, ziyaret istekleri ve sorular tek kurum panelinize düşer.
    </div>
    <p class="text-xs text-gray-500 mt-4">Faturanız "Dijital Listeleme, Reklam ve Aracılık Hizmet Bedeli" olarak düzenlenir.</p>
    {!! $waDugme('Üyelik paketleri ve fiyatları') !!}
  </div>
</section>

{{-- 22 Aralık 2026 (kullanıcı kararı): yalnız internet sitesi / site + sanal tur paketleri. Örnek site: kurumun kendi Sıcak Yuva deneme sitesi. --}}
@php
  $ahs = \App\Support\AyriHizmet::class;
  $ornekSite = $facility->offer_token ? '/kurum-teklifi/'.$facility->offer_token.'/ornek-site' : null;
@endphp
<section style="background:#fff;">
  <div class="max-w-5xl mx-auto px-4 py-10">
    <h2 style="font-size:20px;font-weight:900;color:#0c4a6e;margin:0 0 6px;">Üyelik istemiyorsanız sadece internet sitesi ya da internet sitesi + sanal tur</h2>
    <p style="font-size:14px;color:#334155;margin:0 0 16px;">Kurumunuza özel, kendi alan adınızla (ör. kurumadi.com) yayınlanan internet sitesi. Alan adı fiyata dahildir. Sanal turlu paketlerde tur sitenizin içinde açılır.</p>
    <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));">
      @foreach([['profesyonel', '🖥️ İnternet sitesi', '1 yıl yayın, alan adı dahil'], ['site_tur', '🖥️ + 🌐 İnternet sitesi + sanal tur', 'Tur hem sitenizde hem bu sitedeki sayfanızda'], ['site_tur_video', '🖥️ + 🌐 + 🎬 Site + sanal tur + tanıtım videosu', 'Hepsi bir arada; en kapsamlı paket']] as [$p, $ad, $acik])
        <div style="background:#f8fafc;border:1.5px solid #e0f2fe;border-radius:16px;padding:16px 18px;">
          <div style="font-weight:900;color:#0f172a;font-size:16px;">{{ $ad }}</div>
          <div style="font-size:13px;color:#475569;margin-top:2px;">{{ $acik }}</div>
          <div style="margin-top:10px;font-size:14px;color:#0f172a;">
            @if($ahs::fiyat($p, 'kucuk') === $ahs::fiyat($p, 'buyuk'))
              <b style="font-size:18px;">{{ $ahs::tl($ahs::fiyat($p)) }}</b> <span style="color:#64748b;">+ KDV / yıl</span>
            @else
              Küçük kurum: <b style="font-size:18px;">{{ $ahs::tl($ahs::fiyat($p, 'kucuk')) }}</b><br>
              Büyük kurum: <b style="font-size:18px;">{{ $ahs::tl($ahs::fiyat($p, 'buyuk')) }}</b> <span style="color:#64748b;">+ KDV</span>
            @endif
          </div>
        </div>
      @endforeach
    </div>
    <p style="font-size:13px;color:#475569;margin:14px 0 0;">Sonraki yıllarda yayın, o yılın güncel paket fiyatının yarısıyla yenilenir. Bursa dışındaki çekimlerde yol ve konaklama ayrıca eklenir.</p>
    @if($ornekSite)
      <div style="margin-top:16px;"><a href="{{ $ornekSite }}" target="_blank" rel="noopener" style="display:inline-block;padding:11px 18px;border-radius:12px;background:#0369a1;color:#fff;font-weight:900;font-size:15px;text-decoration:none;">👁 Kurumunuzun sitesi böyle görünür</a></div>
    @endif
    {!! $waDugme('Kurumuma özel internet sitesi') !!}
  </div>
</section>

{{-- 22 Aralık 2026 (kullanıcı kararı): üyelik istemeyen kuruma ayrı hizmetler. Fiyatlar App\Support\AyriHizmet. --}}
@php
  $ah = \App\Support\AyriHizmet::class;
  $ornekTurlar = collect(['bursa-simya-koleji-anaokulu-ucevler-nilufer'])
      ->filter(fn ($s) => is_file(public_path('sanal-tur/'.$s.'/index.html')))->values();
  $ahWaText = rawurlencode("Merhaba, {$facility->name} için 360° sanal tur ve tanıtım videosu hakkında bilgi almak istiyorum.");
  $ahKart = 'background:#fff;border:1.5px solid #e0f2fe;border-radius:16px;padding:16px 18px;';
@endphp
<section style="background:#f0f9ff;">
  <div class="max-w-5xl mx-auto px-4 py-10">
    <h2 style="font-size:20px;font-weight:900;color:#0c4a6e;margin:0 0 6px;">Üyelik istemiyorsanız: 360° sanal tur ve tanıtım videosu</h2>
    <p style="font-size:14px;color:#334155;margin:0 0 16px;">Ekibimiz kurumunuza gelir, tüm alanlarınızı 360° çeker. Tur hem bu sitedeki sayfanızda hem de size vereceğimiz kodla kendi internet sitenizde yayınlanır. Tanıtım videosu aynı çekimden hazırlanan, yaklaşık 1 dakikalık müzikli videodur; dosyası sizde kalır, sosyal medyada kullanabilirsiniz.</p>
    <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));">
      @foreach([['sanal_tur', '🌐 360° sanal tur', 'İlk yıl yayın ve sitenize ekleme kodu dahil'], ['tur_video', '🎬 Sanal tur + tanıtım videosu', 'Aynı çekimden; en çok tercih edilen'], ['video', '🎥 Yalnız tanıtım videosu', 'Çekim dahil'], ['tablet', '📱 Tablet uygulaması', 'Turun internetsiz çalışan hâli; ziyarete gelen ailelere gösterirsiniz']] as [$p, $ad, $acik])
        <div style="{{ $ahKart }}">
          <div style="font-weight:900;color:#0f172a;font-size:16px;">{{ $ad }}</div>
          <div style="font-size:13px;color:#475569;margin-top:2px;">{{ $acik }}</div>
          <div style="margin-top:10px;font-size:14px;color:#0f172a;">
            @if($p === 'tablet')
              <b style="font-size:18px;">+{{ $ah::tl($ah::fiyat($p)) }}</b> <span style="color:#64748b;">+ KDV</span>
            @else
              Küçük kurum: <b style="font-size:18px;">{{ $ah::tl($ah::fiyat($p, 'kucuk')) }}</b><br>
              Büyük kurum: <b style="font-size:18px;">{{ $ah::tl($ah::fiyat($p, 'buyuk')) }}</b> <span style="color:#64748b;">+ KDV</span>
            @endif
          </div>
        </div>
      @endforeach
    </div>
    <p style="font-size:13px;color:#475569;margin:14px 0 0;">Sonraki yıllarda turun yayını, o yılın güncel tur fiyatının yarısıyla yenilenir. Bursa dışındaki çekimlerde yol ve konaklama ayrıca eklenir. Premium üyelikte 360° sanal tur ve tanıtım videosu zaten dahildir.</p>
    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:16px;">
      @foreach($ornekTurlar as $i => $ornek)
        <a href="/sanal-tur/{{ $ornek }}/" target="_blank" rel="noopener" style="display:inline-block;padding:11px 18px;border-radius:12px;background:#fff;color:#0369a1;font-weight:800;font-size:15px;border:1.5px solid #7dd3fc;text-decoration:none;">{{ $ornekTurlar->count() > 1 ? 'Örnek tur '.($i + 1)."'i gezin" : 'Örnek turu gezin' }}</a>
      @endforeach
      @if($platformWhatsapp)
        <a href="https://wa.me/{{ $platformWhatsapp }}?text={{ $ahWaText }}" target="_blank" rel="noopener" style="display:inline-block;padding:11px 18px;border-radius:12px;background:#16a34a;color:#fff;font-weight:900;font-size:15px;text-decoration:none;">WhatsApp'tan bilgi alın</a>
      @endif
    </div>
    {{-- 22 Aralık 2026 (kullanıcının talebi): örnek turun kapağı (ana sayfadaki kart gibi kayan görsel + ortada el ikonu) ve örnek tanıtım videosu (Simya) yan yana. --}}
    @php
      $ornekVideo = \App\Models\Facility::where('slug', 'bursa-simya-koleji-anaokulu-ucevler-nilufer')->value('video_path');
      $ornekKapakSlug = $ornekTurlar->first(fn ($s) => is_file(public_path('sanal-tur/'.$s.'/kart.jpg')));
      $ornekKapak = $ornekKapakSlug ? '/sanal-tur/'.$ornekKapakSlug.'/kart.jpg?v='.filemtime(public_path('sanal-tur/'.$ornekKapakSlug.'/kart.jpg')) : null;
    @endphp
    @if($ornekKapak || $ornekVideo)
      <style>@keyframes ornekTurKay{0%{transform:scale(1.2) translateX(-8%)}100%{transform:scale(1.2) translateX(8%)}}@media (prefers-reduced-motion:reduce){.ornek-tur-gorsel{animation:none!important}}</style>
      <div style="display:flex;flex-wrap:wrap;gap:20px;margin-top:18px;">
        @if($ornekKapak)
          <div style="width:100%;max-width:340px;">
            <div style="font-weight:900;color:#0c4a6e;font-size:16px;margin-bottom:8px;">🌐 Örnek 360° sanal tur</div>
            <a href="/sanal-tur/{{ $ornekKapakSlug }}/" target="_blank" rel="noopener" aria-label="Örnek sanal turu açın" style="position:relative;display:block;aspect-ratio:16/9;border-radius:14px;overflow:hidden;background:#0f172a;">
              <img src="{{ $ornekKapak }}" alt="Örnek 360° sanal tur" loading="lazy" class="ornek-tur-gorsel" style="width:100%;height:100%;object-fit:cover;object-position:center 20%;transform-origin:50% 15%;animation:ornekTurKay 8s ease-in-out infinite alternate;">
              @include('themes._shared.partials.tur-el-ikonu', ['boyut' => 64])
              <span style="position:absolute;bottom:10px;left:10px;z-index:5;display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;background:rgba(15,23,42,.8);color:#fff;font-size:12px;font-weight:900;"><span style="width:7px;height:7px;border-radius:50%;background:#ef4444;display:inline-block;"></span>360° Tur · Gezmek için tıklayın</span>
            </a>
          </div>
        @endif
        @if($ornekVideo)
          <div style="width:100%;max-width:340px;">
            <div style="font-weight:900;color:#0c4a6e;font-size:16px;margin-bottom:8px;">🎬 Örnek tanıtım videosu</div>
            <video src="{{ facility_asset($ornekVideo) }}" controls playsinline preload="metadata" style="display:block;width:100%;border-radius:14px;background:#000;"></video>
          </div>
        @endif
      </div>
    @endif
  </div>
</section>

{{-- NASIL ÜYE OLUNUR --}}
<section class="text-white" style="background:linear-gradient(135deg,#4a044e 0%,#701a75 100%);">
  <div class="max-w-3xl mx-auto px-4 py-12 text-center">
    <h2 class="text-2xl font-black mb-3">Nasıl üye olurum?</h2>
    @if($hasPanelAccount)
      <p class="text-white/90 mb-6">Kurum panelinize giriş yapın, <strong>Paketler</strong> bölümünden üyeliğinizi seçip havale/EFT dekontunuzu yükleyin. Onaylandığı anda üyeliğiniz başlar.</p>
      <a href="{{ brand_route('facility.login') }}" class="inline-block bg-white font-black px-6 py-3 rounded-xl" style="color:#701a75;">Kurum Panelime Giriş Yap</a>
    @else
      <p class="text-white/90 mb-6">Sahiplenme formunda paketinizi seçin ve yetki belgenizi yükleyin (birkaç dakika sürer). Başvurunuz onaylanınca 7 günlük ücretsiz deneme başlar; kurum panelinizden dekontunuzu yükleyip üyeliğinizi başlatırsınız.</p>
      <a href="{{ brand_route('facility-claim.create', ['slug' => $facility->slug]) }}" class="inline-block bg-white font-black px-6 py-3 rounded-xl" style="color:#701a75;">Sahiplen / Üye Ol</a>
    @endif
    @if($platformWhatsapp)
      <div class="mt-4"><a href="https://wa.me/{{ $platformWhatsapp }}?text={{ $waText }}" target="_blank" rel="noopener" class="inline-block border font-bold px-5 py-2 rounded-xl text-sm" style="border-color:rgba(255,255,255,.4);">Sorularınız için WhatsApp'tan yazın</a></div>
    @endif
  </div>
</section>
@endsection
