@extends('layouts.brand')

@section('content')
@php
  $quoteStatus = [
    'pending' => 'Beklemede',
    'accepted' => 'Kabul edildi',
    'declined' => 'Reddedildi',
  ];
  $profileQuality = $facility->profileQuality();
@endphp

@php $primary = current_brand()['primary_color']; @endphp
{{-- 12 Agustos 2026: kullanicinin talebi - kurum paneli sayfalari duz
     beyaz basliklarla "kod odakli/hazir kalip" hissi veriyordu; artik
     diger sayfalarla ayni gorsel dili (renkli gradyan serit) kullaniyor. --}}
<div style="background: linear-gradient(135deg, {{ $primary }}, {{ $primary }}cc);" class="text-white">
  <div class="max-w-6xl mx-auto px-4 py-8 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
    <div>
      <p class="text-sm text-white/70">Kurum Paneli</p>
      <h1 class="text-2xl font-black">{{ $facility->name }}</h1>
      <p class="text-sm text-white/80 mt-1">{{ $user->name }} · {{ $facility->category->name ?: 'Kategori yok' }} · {{ $facility->city->name ?: 'Şehir yok' }}</p>
    </div>
    <div class="flex items-center gap-3">
      {{-- 10 Aralık 2026 (kullanıcının talebi): küçük beyaz "Profili Düzenle" fark edilmiyordu. --}}
      <a href="{{ brand_route('facility.profile.edit') }}" style="display:inline-flex;align-items:center;gap:8px;padding:13px 22px;border-radius:14px;background:var(--secondary);color:#111827;font-size:16px;font-weight:900;text-decoration:none;box-shadow:0 6px 16px rgba(0,0,0,.2);">✏️ Kurum Bilgilerini Düzenle</a>
      <form method="POST" action="{{ brand_route('facility.logout') }}">@csrf<button class="text-sm font-semibold text-white/80 hover:text-white">Çıkış Yap</button></form>
    </div>
  </div>
</div>

<div class="max-w-6xl mx-auto px-4" style="margin-top:22px;">
  @include('themes._shared.facility.partials.sanal-tur-kodu')
  {{-- 10 Aralık 2026: yeni sahiplenen kurum ilk 7 gün önce bilgilerini kontrol etsin. --}}
  @if($facility->claimed_at && $facility->claimed_at->gt(now()->subDays(7)))
    <div style="margin-bottom:18px;padding:20px 22px;border-radius:18px;background:#fffbeb;border:2px solid var(--secondary);display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;">
      <div style="min-width:0;flex:1 1 320px;">
        <div style="font-size:19px;font-weight:900;color:#111827;">👋 Hoş geldiniz! İlk iş: kurum bilgilerinizi kontrol edin</div>
        <div style="font-size:14px;color:#4b5563;margin-top:4px;">Adres, telefon, ücret veya açıklamada yanlış bir şey varsa buradan düzeltin. Değişiklikler kurum sayfanızda hemen görünür.</div>
      </div>
      <a href="{{ brand_route('facility.profile.edit') }}" style="display:inline-block;padding:13px 22px;border-radius:14px;background:var(--primary);color:#fff;font-size:16px;font-weight:900;text-decoration:none;white-space:nowrap;">Bilgilerimi kontrol et →</a>
    </div>
  @endif
  @include('themes._shared.facility.partials.kurumunuzu-yonetin')
</div>

<div class="max-w-6xl mx-auto px-4 py-10">

  {{-- 9 Aralık 2026 (kullanıcı kararı - kilitli talep sayacı): üyeliği / denemesi biten kurum kaçırdığı aileleri görür. --}}
  @if(($__kilit = $facility->talepKilidi()) && ($__kilitliSayi = $facility->kilitliTalepler()->count()) > 0)
    <a href="{{ brand_route('facility.talepler.index') }}" class="block mb-6 rounded-xl border-2 p-5 transition" style="border-color: {{ $primary }}55; background: {{ $primary }}0d;">
      <div class="font-black text-gray-950">🔒 {{ $__kilit['sebep'] === 'uyelik' ? 'Üyeliğiniz' : 'Ücretsiz denemeniz' }} {{ $__kilit['tarih']->locale('tr')->translatedFormat('j F Y') }} tarihinde bitti. O günden beri <span style="color: {{ $primary }};">{{ $__kilitliSayi }} aile</span> size ulaşmak istedi.</div>
      <div class="text-sm text-gray-600 mt-1">Talepleri görmek için tıklayın; ailelerin adı ve telefonu üyelikte açılır.</div>
    </a>
  @endif

  @if(isset($facilityInBrandScope) && ! $facilityInBrandScope)
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
      Bu kurum hesabı bu sitede açılabilir, ancak kurum kategorisi aktif sitenin hizmet kapsamına girmediği için bu siteden yeni talep alamaz veya teklif veremez.
    </div>
  @endif

  @if($profileQuality['score'] < 100)
    <a href="{{ brand_route('facility.profile.edit') }}" class="block mb-6 rounded-xl border border-amber-200 bg-amber-50 p-5 hover:bg-amber-100 transition">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div class="text-sm font-black text-amber-800">Kurum bilgileriniz %{{ $profileQuality['score'] }} tamamlandı</div>
          <p class="text-sm text-amber-700 mt-1">
            Tam profil daha fazla ziyaretçi güveni ve daha çok teklif talebi demektir. Eksik:
            <strong>{{ implode(', ', $profileQuality['missing']) }}</strong>.
          </p>
        </div>
        <div class="w-full sm:w-48 shrink-0">
          <div class="h-2.5 rounded-full bg-amber-200 overflow-hidden"><div class="h-full bg-amber-600" style="width: {{ $profileQuality['score'] }}%"></div></div>
          <div class="text-xs font-semibold text-amber-700 mt-2 text-right">Şimdi tamamla →</div>
        </div>
      </div>
    </a>
  @endif

  <div class="mb-8 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
    <h2 class="font-bold text-lg mb-1">Profiliniz Ne Kadar İlgi Görüyor</h2>
    <p class="text-sm text-gray-500 mb-4">Ailelerin kurum profilinizle ilgili gerçek etkileşimleri.</p>
    {{-- 15 Aralık 2026 (kullanıcının talebi): arama sonuçlarında ve listelerde gösterilme (gerçek sayım). Zayıf rakam
         gösterilmesin diye yalnız bu ay en az LISTE_GOSTERIM_ESIGI kez gösterildiyse (kullanıcı kararı: 50). --}}
    @if((int) $facility->list_impressions_month >= \App\Models\Facility::LISTE_GOSTERIM_ESIGI)
      <div style="margin-bottom:14px;padding:12px 14px;border-radius:12px;background:#f0fdfa;border:1px solid #99f6e4;">
        <div style="font-size:22px;font-weight:900;color:#0f766e;line-height:1.2;">📋 {{ number_format((int) $facility->list_impressions_month, 0, ',', '.') }}</div>
        <div style="font-size:13px;font-weight:700;color:#134e4a;margin-top:2px;">Bu ay arama sonuçlarında ve listelerde gösterildiniz</div>
        <div style="font-size:12px;color:#4b5563;margin-top:4px;">Tüm zamanlar: {{ number_format((int) $facility->list_impressions_total, 0, ',', '.') }} kez.
          @unless($facility->isActiveSubscriber() || $facility->is_featured) Üye kurumlar listelerde üst sıralarda gösterilir, bu sayı daha da artar.@endunless</div>
      </div>
    @endif
    <div class="grid grid-cols-3 gap-3">
      <div class="text-center">
        {{-- 2 Aralık 2026 (kullanıcının talebi): son 30 gün, altında son 24 saat ve son 7 gün (bkz. Facility::gorunumPencereleri). --}}
        <div class="text-2xl font-black text-gray-950">{{ number_format($performance['pencereler']['30g']['goruntuleme'], 0, ',', '.') }}</div>
        <div class="text-xs text-gray-500 mt-1">Profil Görüntülenme (son 30 gün)</div>
        <div class="text-xs text-gray-400 mt-1">Son 24 saat: {{ number_format($performance['pencereler']['24s']['goruntuleme'], 0, ',', '.') }} · Son 7 gün: {{ number_format($performance['pencereler']['7g']['goruntuleme'], 0, ',', '.') }}</div>
      </div>
      <div class="text-center">
        <div class="text-2xl font-black text-gray-950">{{ number_format($performance['favorites_count'], 0, ',', '.') }}</div>
        <div class="text-xs text-gray-500 mt-1">Favoriye Eklenme</div>
      </div>
      <div class="text-center">
        <div class="text-2xl font-black text-gray-950">{{ number_format($performance['reviews_count'], 0, ',', '.') }}</div>
        <div class="text-xs text-gray-500 mt-1">Onaylı Yorum</div>
      </div>
    </div>
  </div>

  {{-- 12 Agustos 2026: kullanicinin talebi - "gecen aya gore nasilim
       goremiyorum, para harcayip sonucunu goremiyorum" --}}
  <div class="mb-8 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
    <h2 class="font-bold text-lg mb-1">Performans Trendi</h2>
    <p class="text-sm text-gray-500 mb-4">Son 7 gün, önceki 7 günle karşılaştırıldığında.</p>

    @if(!$trend['has_data'])
      <p class="text-sm text-gray-400">Trend verisi birikmeye başladı, birkaç gün sonra burada görünecek.</p>
    @else
      <div class="grid sm:grid-cols-3 gap-3 mb-5">
        @php
          $viewsDiff = $trend['views_this_week'] - $trend['views_last_week'];
          $viewsPct = $trend['views_last_week'] > 0 ? round($viewsDiff / $trend['views_last_week'] * 100) : ($trend['views_this_week'] > 0 ? 100 : 0);
          $offersDiff = $trend['offer_requests_this_week'] - $trend['offer_requests_last_week'];
          $offersPct = $trend['offer_requests_last_week'] > 0 ? round($offersDiff / $trend['offer_requests_last_week'] * 100) : ($trend['offer_requests_this_week'] > 0 ? 100 : 0);
        @endphp
        <div class="rounded-lg bg-gray-50 p-4">
          <div class="text-xs text-gray-500">Bu hafta görüntülenme</div>
          <div class="text-xl font-black text-gray-950 mt-1">{{ number_format($trend['views_this_week'], 0, ',', '.') }}</div>
          <div class="text-xs font-bold mt-1 {{ $viewsDiff >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ $viewsDiff >= 0 ? '▲' : '▼' }} %{{ abs($viewsPct) }} geçen haftaya göre</div>
        </div>
        <div class="rounded-lg bg-gray-50 p-4">
          <div class="text-xs text-gray-500">Bu hafta gelen talep</div>
          <div class="text-xl font-black text-gray-950 mt-1">{{ number_format($trend['offer_requests_this_week'], 0, ',', '.') }}</div>
          <div class="text-xs font-bold mt-1 {{ $offersDiff >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ $offersDiff >= 0 ? '▲' : '▼' }} %{{ abs($offersPct) }} geçen haftaya göre</div>
        </div>
        <div class="rounded-lg bg-primary/10 p-4">
          <div class="text-xs text-gray-500">Bu ay kabul edilen tekliflerin toplam değeri</div>
          <div class="text-xl font-black text-gray-950 mt-1">{{ number_format($trend['lead_value_this_month'], 0, ',', '.') }} ₺</div>
        </div>
      </div>

      @if(count($trend['daily_deltas']) > 1)
        @php $maxDelta = max(1, collect($trend['daily_deltas'])->max('views_delta')); @endphp
        <div class="text-xs font-black text-gray-500 mb-2">Günlük görüntülenme (son 14 gün)</div>
        <div class="flex items-end gap-1.5 h-20">
          @foreach($trend['daily_deltas'] as $day)
            <div class="flex-1 flex flex-col items-center gap-1" title="{{ $day['date'] }}: {{ $day['views_delta'] }} görüntülenme">
              <div class="w-full rounded-t bg-primary/70" style="height: {{ max(3, round($day['views_delta'] / $maxDelta * 64)) }}px;"></div>
              <div class="text-[10px] text-gray-400">{{ $day['date'] }}</div>
            </div>
          @endforeach
        </div>
      @endif
    @endif
  </div>

  {{-- 17 Agustos 2026: kullanicinin talebi - herkese acik kurum sayfasinda
       kilitli gosterilen (sadece rozet, rakam yok) telefon/WhatsApp tiklama
       sayilari, kurum yetkilisine BURADA tam rakamla gosterilir. Yukaridaki
       Performans Trendi facility_daily_stats'a (gunluk zamanlanmis goreve)
       bagimliyken, bu bolum Facility::engagementStats30d() ile CANLI ve
       zamanlamaya bagimsiz hesaplanir. --}}
  @php $contactStats30d = $facility->engagementStats30d(); $iletisimKilit = $facility->iletisimSayilariKilitli(); @endphp
  <div class="mb-8 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
    <h2 class="font-bold text-lg mb-1">İletişim İlgisi</h2>
    <p class="text-sm text-gray-500 mb-4">Son 30 gün - profilinize gelen doğrudan iletişim ilgisi.</p>
    <div class="grid grid-cols-3 gap-3">
      <div class="rounded-lg bg-gray-50 p-4">
        <div class="text-xs text-gray-500">👁️ Profil görüntüleme</div>
        <div class="text-xl font-black text-gray-950 mt-1">{{ number_format($contactStats30d['views'], 0, ',', '.') }}</div>
      </div>
      <div class="rounded-lg bg-gray-50 p-4">
        <div class="text-xs text-gray-500">📞 Telefon tıklaması</div>
        <div class="text-xl font-black text-gray-950 mt-1">{{ $iletisimKilit ? '?' : number_format($contactStats30d['phone_clicks'], 0, ',', '.') }}</div>
      </div>
      <div class="rounded-lg bg-gray-50 p-4">
        <div class="text-xs text-gray-500">💬 WhatsApp tıklaması</div>
        <div class="text-xl font-black text-gray-950 mt-1">{{ $iletisimKilit ? '?' : number_format($contactStats30d['whatsapp_clicks'], 0, ',', '.') }}</div>
      </div>
    </div>
    @if($iletisimKilit)<p class="text-xs text-gray-400 mt-3">🔒 Telefon ve WhatsApp sayıları üyelikle açılır.</p>@endif
  </div>

  {{-- 13 Agustos 2026: kullanicinin talebi - "hangi gorselim daha cok
       ilgi cekiyor goremiyorum". --}}
  @if($topImages->isNotEmpty())
    <div class="mb-8 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
      <h2 class="font-bold text-lg mb-1">En Çok İlgi Gören Görselleriniz</h2>
      <p class="text-sm text-gray-500 mb-4">Ziyaretçilerin galeride büyütüp incelediği görseller.</p>
      <div class="grid grid-cols-3 gap-3">
        @foreach($topImages as $img)
          <div class="relative rounded-lg overflow-hidden border border-gray-100">
            <img src="{{ facility_asset($img->path) }}" class="w-full h-24 object-cover" alt="Kurum görseli">
            <div class="absolute bottom-0 inset-x-0 bg-gray-950/70 text-white text-xs font-bold text-center py-1">{{ number_format($img->views_count, 0, ',', '.') }} görüntülenme</div>
          </div>
        @endforeach
      </div>
    </div>
  @endif

  {{-- 27 Aralık 2026 (kullanıcı kararı): ücretsiz teklif hakkı biten sahipli kuruma 7 gün üyelik süresi. --}}
  @if($facility->teklif_hakki_bitti_at && $facility->is_claimed && ! $facility->isMember())
    @php
      $kalanGun = max(0, (int) ceil(now()->diffInHours($facility->teklifHakkiSonGun(), false) / 24));
    @endphp
    <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900">
      <div class="font-semibold">Ücretsiz teklif haklarınız doldu</div>
      <p class="text-sm mt-1">Ailelerden gelen talepleri almaya devam etmek için lütfen üye olun. {{ $facility->teklifHakkiSonGun()->format('d.m.Y') }} tarihine kadar üye olmazsanız kurumunuz ön kayıtlı kuruma döner. <b>Kalan süre: {{ $kalanGun }} gün</b></p>
      <a href="{{ brand_route('facility.packages.index') }}" class="inline-block mt-3 btn-primary px-4 py-2 rounded-lg text-sm font-semibold">Üyelik paketlerini gör</a>
    </div>
  @endif

  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-8">
    {{-- 9 Aralık 2026: hediye hak artık verilmiyor - kutu yalnız eski hakkı kalan kurumda görünür. --}}
    @if($facility->free_quote_credits > 0)
    <div class="bg-white rounded-lg shadow-sm p-4 border border-gray-100">
      <div class="text-xs text-gray-500">Ücretsiz Hak</div>
      <div class="text-2xl font-bold mt-1">{{ number_format($facility->free_quote_credits, 0, ',', '.') }}</div>
    </div>
    @endif
    <div class="bg-white rounded-lg shadow-sm p-4 border border-gray-100">
      <div class="text-xs text-gray-500">Doğrudan Talep</div>
      <div class="text-2xl font-bold mt-1">{{ number_format($stats['direct_requests'], 0, ',', '.') }}</div>
    </div>
    <div class="bg-white rounded-lg shadow-sm p-4 border border-gray-100">
      <div class="text-xs text-gray-500">Uygun Talep</div>
      <div class="text-2xl font-bold mt-1">{{ number_format($stats['broadcast_leads'], 0, ',', '.') }}</div>
    </div>
    <div class="bg-white rounded-lg shadow-sm p-4 border border-gray-100">
      <div class="text-xs text-gray-500">Tekliflerim</div>
      <div class="text-2xl font-bold mt-1">{{ number_format($stats['sent_quotes'], 0, ',', '.') }}</div>
    </div>
    {{-- 10 Aralık 2026: işlem düğmeleri sayfanın başındaki "Kurumunuzu Yönetin" bölümüne taşındı. --}}
  </div>

  <div class="grid lg:grid-cols-[1fr_320px] gap-6">
    <div>
      @if(isset($visitRequests) && $visitRequests->isNotEmpty())
      {{-- 27 Aralık 2026 (mantık denetimi): ziyaret / randevu ve kontenjan talepleri (önceden panelde hiç görünmüyordu).
           Ailenin adı ve telefonu ilgi talepleriyle aynı kurala bağlı: deneme / üyelik döneminde gelenler açık. --}}
      <section id="ziyaretler" class="mb-8 scroll-mt-28">
        <div class="flex items-center justify-between mb-3">
          <h2 class="font-bold text-lg">Ziyaret ve Kontenjan Talepleri</h2>
          <span class="text-xs text-gray-400">{{ $visitRequests->count() }} kayıt</span>
        </div>
        <div class="space-y-3">
          @foreach($visitRequests as $vr)
            @php
              $vrAcik = $facility->kayitAcikMi($vr);
              $vrWa = $vrAcik && classify_phone_type($vr->phone) === 'mobile' ? 'https://wa.me/'.normalize_whatsapp_number($vr->phone).'?text='.rawurlencode('Merhaba '.$vr->full_name.', '.$facility->name.' olarak '.($vr->type === 'kontenjan' ? 'kontenjan sorunuz' : 'ziyaret talebiniz').' için size ulaşıyoruz.') : null;
            @endphp
            <div class="bg-white rounded-lg border border-gray-100 shadow-sm p-4">
              <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <div class="font-bold text-gray-900">{{ $vrAcik ? $vr->full_name : 'Bir aile' }}
                    <span class="ml-1 text-xs font-bold rounded-full px-2 py-0.5" style="background:{{ $vr->type === 'kontenjan' ? '#eff6ff' : '#f5f3ff' }};color:{{ $vr->type === 'kontenjan' ? '#1d4ed8' : '#6d28d9' }};">{{ $vr->type === 'kontenjan' ? 'Kontenjan sorusu' : 'Ziyaret / randevu talebi' }}</span>
                    @if($vr->status === 'new')<span class="ml-1 text-xs font-bold rounded-full px-2 py-0.5" style="background:#fef3c7;color:#92400e;">Yeni</span>@elseif($vr->status === 'contacted')<span class="ml-1 text-xs font-bold rounded-full px-2 py-0.5" style="background:#dcfce7;color:#166534;">Arandı</span>@endif
                  </div>
                  <div class="text-xs text-gray-500 mt-1">{{ $vr->created_at?->format('d.m.Y H:i') }}@if($vr->preferred_day) · Tercih: {{ $vr->preferred_day }}@endif @if($vr->preferred_time) / {{ $vr->preferred_time }}@endif</div>
                </div>
                @if($vrAcik)
                <div class="flex flex-wrap gap-2">
                  <a href="tel:{{ $vr->phone }}" class="rounded-lg px-3 py-1.5 text-xs font-black text-white" style="background:var(--primary);">📞 {{ $vr->phone }}</a>
                  @if($vrWa)<a href="{{ $vrWa }}" target="_blank" rel="noopener" class="rounded-lg px-3 py-1.5 text-xs font-black text-white" style="background:#128C4A;">WhatsApp</a>@endif
                  @if($vr->status === 'new')<form method="POST" action="{{ brand_route('facility.visit-requests.contacted', ['visitRequest' => $vr->id]) }}">@csrf<button class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-black text-gray-700">✓ Arandı</button></form>@endif
                </div>
                @endif
              </div>
              @if($vrAcik)
                @if($vr->email)<div class="text-xs text-gray-500 mt-2">E-posta: <a href="mailto:{{ $vr->email }}" class="underline">{{ $vr->email }}</a></div>@endif
                @if($vr->message)<p class="text-sm text-gray-700 mt-2" style="white-space:pre-line;">{{ $vr->message }}</p>@endif
              @else
                <p class="text-sm text-gray-500 mt-2">🔒 Ailenin adı ve telefonu üyelikte açılır. <a href="{{ brand_route('facility.packages.index') }}" class="font-bold underline" style="color:var(--primary);">Üyelik paketleri</a></p>
              @endif
            </div>
          @endforeach
        </div>
      </section>
      @endif

      <section class="mb-8">
        <div class="flex items-center justify-between mb-3">
          <h2 class="font-bold text-lg">Size Doğrudan Gelen Talepler</h2>
          <span class="text-xs text-gray-400">{{ $directRequests->count() }} kayıt</span>
        </div>
        <div class="space-y-3">
          @forelse($directRequests as $req)
            @include('themes._shared.facility._request-card', ['req' => $req, 'facility' => $facility])
          @empty
            <div class="bg-white rounded-lg border border-dashed border-gray-300 p-5 text-sm text-gray-500">Henüz doğrudan talep yok.</div>
          @endforelse
        </div>
      </section>

      <section class="mb-8">
        <div class="flex items-center justify-between mb-3">
          <h2 class="font-bold text-lg">Şehir/Kategorinize Uygun Yeni Talepler</h2>
          <span class="text-xs text-gray-400">{{ $broadcastLeads->count() }} kayıt</span>
        </div>
        <div class="space-y-3">
          @forelse($broadcastLeads as $req)
            @include('themes._shared.facility._request-card', ['req' => $req, 'facility' => $facility])
          @empty
            <div class="bg-white rounded-lg border border-dashed border-gray-300 p-5 text-sm text-gray-500">Şu anda uygun yeni talep yok.</div>
          @endforelse
        </div>
      </section>
    </div>

    <aside class="space-y-4">
      <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5">
        <h2 class="font-bold mb-3">Kurum Durumu</h2>
        <div class="space-y-3 text-sm">
          <div class="flex justify-between gap-4"><span class="text-gray-500">Yayın</span><span class="font-semibold">{{ $facility->is_published ? 'Yayında' : 'Pasif' }}</span></div>
          <div class="flex justify-between gap-4"><span class="text-gray-500">Hesap onayı</span><span class="font-semibold">{{ $facility->is_claimed ? 'Onaylı' : 'Onaysız' }}</span></div>
          <div class="flex justify-between gap-4"><span class="text-gray-500">Kapasite</span><span class="font-semibold">{{ $facility->capacity ?: '-' }}</span></div>
          <div class="flex justify-between gap-4"><span class="text-gray-500">Fiyat Aralığı</span><span class="font-semibold text-right">@if($facility->price_min && $facility->price_max) {{ number_format($facility->price_min,0,',','.') }}₺ - {{ number_format($facility->price_max,0,',','.') }}₺ @elseif($facility->price_min) {{ number_format($facility->price_min,0,',','.') }}₺'den başlıyor @else - @endif</span></div>
        </div>
      </div>

      <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5">
        <h2 class="font-bold mb-3">Teklif Özeti</h2>
        <div class="grid grid-cols-2 gap-3 text-sm">
          <div class="rounded-lg bg-gray-50 p-3"><div class="text-gray-500 text-xs">Bekleyen</div><div class="font-bold text-lg">{{ number_format($stats['pending_quotes'], 0, ',', '.') }}</div></div>
          <div class="rounded-lg bg-green-50 p-3"><div class="text-gray-500 text-xs">Kabul</div><div class="font-bold text-lg">{{ number_format($stats['accepted_quotes'], 0, ',', '.') }}</div></div>
        </div>
      </div>
    </aside>
  </div>

  <section class="mt-2">
    <h2 class="font-bold text-lg mb-3">Gönderdiğim Teklifler</h2>
    <div class="bg-white rounded-lg shadow-sm overflow-hidden border border-gray-100">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="p-3">Aile</th><th class="p-3">Talep</th><th class="p-3">Fiyat</th><th class="p-3">Durum</th><th class="p-3"></th></tr></thead>
        <tbody class="divide-y">
          @forelse($sentQuotes as $q)
            <tr>
              <td class="p-3">{{ $q->offerRequest->familyUser->name ?? $q->offerRequest->full_name ?? '-' }}</td>
              <td class="p-3 text-gray-500">{{ $q->offerRequest->category->name ?? '-' }} · {{ $q->offerRequest->city->name ?? '-' }}</td>
              <td class="p-3">{{ number_format($q->price,0,',','.') }}₺</td>
              <td class="p-3">{{ $quoteStatus[$q->status] ?? $q->status }}</td>
              <td class="p-3">
                @if($q->offerRequest->facility_id || $q->offerRequest->accepted_quote_id === $q->id)
                  <a href="{{ brand_route('facility.thread', $q->offerRequest) }}" class="text-primary font-semibold">Mesajlar</a>
                @else
                  <span class="text-gray-400 text-xs">Kabul edilirse açılır</span>
                @endif
              </td>
            </tr>
          @empty
            <tr><td class="p-3 text-gray-400" colspan="5">Henüz teklif göndermediniz.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
</div>
@endsection