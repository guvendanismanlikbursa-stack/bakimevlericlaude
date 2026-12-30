{{--
    11 Eylul 2026: kullanicinin talebi - bolum secim kartlarinin hemen
    altina, secilen bolume gore degisen, anlasmali (is_broker_managed)
    kurumlari tercih etmeyi tesvik eden dikkat cekici bir bilgilendirme
    kutusu. Vaat KOSULLU olarak yazildi ("sitemiz uzerinden bize ulasin") -
    amac hem aileye somut bir fayda anlatmak hem de yerlestirmenin platform
    disinda, hic haberimiz olmadan gerceklesmesini (takip/komisyon/hizmet
    kaybi riski) azaltmak. $section degiskeni cagiran sayfada zaten mevcut.
--}}
@php
  $brokerBanner = match($section['slug'] ?? null) {
    // 30 Aralık 2026: kullanıcının talebi - "1 Yıl Ferdi Kaza Sigortası" kutusu kaldırıldı, yerine Okul Yaşı Hesaplama kartı (aşağıda).
    'yasli-bakim' => [
      'icon' => '🤝',
      'title' => 'Anlaşmalı Kurumlarımıza Yerleştirin, Takibini Biz Üstlenelim',
      // 25 Ekim 2026: kullanıcının talebi - açıklama metni çok yer kaplıyordu, kaldırıldı.
      'body' => '',
      'cta' => 'Bu hizmetten faydalanmak için yerleştirme sürecini kurumla doğrudan değil, sitemiz üzerinden başlatmanız yeterli.',
    ],
    default => null,
  };
@endphp
@if(($section['slug'] ?? null) === 'cocuk')
  <a href="{{ brand_route('school-age.calculator') }}" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:24px;border-radius:12px;padding:16px 20px;background:#faf5ff;border:2px solid #e9d5ff;text-decoration:none;">
    <span><span style="display:block;font-size:17px;font-weight:900;color:#111827;">🎒 Çocuğunuz bu yıl hangi sınıfa başlar?</span><span style="display:block;font-size:13px;color:#4b5563;margin-top:3px;">Doğum tarihini girin, kreş, anaokulu, ana sınıfı ya da 1. sınıf durumunu MEB kurallarına göre görün.</span></span>
    <span style="flex-shrink:0;border-radius:8px;padding:10px 16px;font-size:14px;font-weight:900;color:#fff;background:var(--primary);">Okul Yaşı Hesapla</span>
  </a>
@endif
@if($brokerBanner)
  <div class="rounded-xl border-2 p-4 sm:p-5 mb-6" style="background:#f0fdfa;border-color:#5eead4;">
    <div class="flex items-start gap-3">
      <span class="text-2xl leading-none" aria-hidden="true">{{ $brokerBanner['icon'] }}</span>
      <div>
        <div class="font-black text-base sm:text-lg leading-snug" style="color:#134e4a;">{{ $brokerBanner['title'] }}</div>
        @if($brokerBanner['body'] !== '')<p class="text-sm mt-1" style="color:#115e59;">{{ $brokerBanner['body'] }}</p>@endif
        <p class="text-xs font-bold mt-2" style="color:#0f766e;">📩 {{ $brokerBanner['cta'] }}</p>
      </div>
    </div>
  </div>
@endif
