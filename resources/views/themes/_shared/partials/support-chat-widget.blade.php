@php
  $waDefaults = config('platform.default_whatsapp');
  $waNumber = \App\Models\Setting::get('whatsapp_number', $waDefaults['number']);
  $waMessage = str_replace('{marka}', $brand['name'], \App\Models\Setting::get('whatsapp_message', $waDefaults['message']));

  // Her markada ikerik/akis birebir ayni, sadece yuzen ikonun SEKLI markaya
  // gore degisiyor - 3 site yan yana kullanildiginda kullanicilar hangi
  // sitede olduklarini ikon uzerinden de ayirt edebilsin diye.
  $chatIcons = [
    'bakimevibul' => '<path d="M12 2C6.48 2 2 5.94 2 10.8c0 2.62 1.32 4.96 3.4 6.56-.09.99-.4 2.4-1.24 3.72-.15.24.06.54.34.5 1.9-.28 3.34-1.05 4.28-1.68.99.26 2.06.4 3.22.4 5.52 0 10-3.94 10-8.8S17.52 2 12 2Z"/>',
    'bakimeviara' => '<path opacity=".55" d="M7.5 2A5.5 5.5 0 0 0 3.24 10.9L2 15l4.24-.9A5.5 5.5 0 1 0 7.5 2Z"/><path d="M15.5 7A6.5 6.5 0 0 0 9.9 16.86 6.47 6.47 0 0 0 15.5 20c1.2 0 2.32-.31 3.3-.86L22 20l-1.09-3.6A6.5 6.5 0 0 0 15.5 7Z"/>',
    'bakimevleri' => '<path d="M12 3a7 7 0 0 0-7 7v5.2A2.8 2.8 0 0 0 7.8 18H9a1 1 0 0 0 1-1v-4.4a1 1 0 0 0-1-1H7.2V10a4.8 4.8 0 0 1 9.6 0v1.6H15a1 1 0 0 0-1 1V17a1 1 0 0 0 1 1h1.2a2.8 2.8 0 0 0 2.8-2.8V13a1 1 0 0 0-1-1v-2a7 7 0 0 0-7-7Z"/><circle cx="12" cy="20.5" r="1.1"/>',
  ];
  $chatIconSvg = $chatIcons[$brand['slug']] ?? $chatIcons['bakimevibul'];
  // 19 Kasım 2026: sohbet formu için il listesi ve "ne arıyorsunuz" seçenekleri.
  $chatIller = \App\Models\City::cachedAll()->pluck('name')->values(); // 31 Aralık 2026: cachedAll Türkçe alfabe sırasıyla gelir
  $chatArananlar = \App\Models\ChatThread::ARANANLAR;
@endphp
{{-- Canli destek ikonu: tek ikon, WhatsApp'a erisim asagidaki menude --}}
{{-- 12 Agustos 2026: kullanicinin talebi - sohbet ikonu yesil (canli/
     WhatsApp tarzi "aktif destek" rengi) olmali; marka rengiyle
     karisinca "aktif bir destek kanali" hissi zayifliyordu. Konum bir
     CSS degiskeniyle veriliyor ki mobilde alt sabit CTA cubugu olan
     sayfalar (bkz. facilities/show.blade.php) ikonu ustune binmeden
     yukari itebilsin. --}}
<button
  type="button"
  id="js-chat-toggle"
  aria-label="Canlı destek"
  class="fixed right-5 z-40 flex items-center justify-center w-14 h-14 rounded-full shadow-lg animate-[wa-bounce-in_.5s_ease-out] hover:scale-105 transition-transform"
  style="background: #25D366; bottom: var(--chat-toggle-bottom, 1.25rem);"
>
  <svg viewBox="0 0 24 24" class="w-7 h-7 fill-white" aria-hidden="true">
    {!! $chatIconSvg !!}
  </svg>
</button>

<div id="js-chat-menu" role="dialog" aria-modal="true" aria-label="Sohbet secenekleri" class="fixed bottom-24 right-5 z-50 hidden w-72 bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden">
  {{-- 19 Kasım 2026: kullanıcının talebi - açılan pencerelerde kapatma (×) olsun; formu doldurmadan çıkmak isteyen çıkamıyordu. --}}
  <div class="px-4 py-3 text-white text-sm font-black" style="background: {{ $brand['primary_color'] }};display:flex;align-items:center;justify-content:space-between;gap:8px;"><span>Size nasıl yardımcı olabiliriz?</span><button type="button" class="js-chat-mini-close" style="flex-shrink:0;margin:-4px -6px -4px 0;width:32px;height:32px;display:flex;align-items:center;justify-content:center;border-radius:9999px;color:#fff;font-size:24px;line-height:1;background:rgba(255,255,255,.12);" aria-label="Kapat" title="Kapat">×</button></div>
  {{-- 30 Eylul 2026: kullanicinin talebi - "Sohbet"/"Dertlesme"/"Fikir"
       secenekleri kafa karistiriyordu, sadece 2 net secenek kaldi. --}}
  <div class="p-2">
    <button type="button" class="js-intent-btn w-full text-left px-3 py-2.5 rounded-lg hover:bg-gray-50 text-sm font-semibold text-gray-800" data-intent="temsilci">🎧 Müşteri temsilcisi lütfen</button>
  </div>
  <a href="https://wa.me/{{ $waNumber }}?text={{ rawurlencode($waMessage) }}" target="_blank" rel="noopener" class="flex items-center gap-2 px-4 py-3 border-t border-gray-100 text-sm font-semibold text-gray-600 hover:bg-gray-50">
    <svg viewBox="0 0 32 32" class="w-5 h-5 fill-[#25D366]" aria-hidden="true"><path d="M16.004 3C9.376 3 4 8.373 4 15c0 2.288.638 4.428 1.744 6.252L4 29l7.94-1.71A11.94 11.94 0 0 0 16.004 27C22.63 27 28 21.627 28 15S22.63 3 16.004 3Z"/></svg>
    WhatsApp'tan yaz
  </a>
</div>

<div id="js-chat-gender" role="dialog" aria-modal="true" aria-label="Kiminle gorusmek istersiniz" class="fixed bottom-24 right-5 z-50 hidden w-72 bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden">
  <div class="px-4 py-3 text-white text-sm font-black" style="background: {{ $brand['primary_color'] }};">Kiminle görüşmek istersiniz?</div>
  <div class="p-3 grid grid-cols-2 gap-2">
    <button type="button" class="js-gender-btn rounded-xl border border-gray-200 py-4 text-sm font-bold text-gray-800 hover:border-gray-400" data-gender="erkek">👨 Bay</button>
    <button type="button" class="js-gender-btn rounded-xl border border-gray-200 py-4 text-sm font-bold text-gray-800 hover:border-gray-400" data-gender="kadin">👩 Bayan</button>
  </div>
  <button type="button" class="js-gender-btn w-full text-center px-4 py-2.5 text-xs font-semibold text-gray-500 hover:bg-gray-50" data-gender="farketmez">Farketmez, önemli değil</button>
</div>

<div id="js-chat-identity" role="dialog" aria-modal="true" aria-label="Nasil hitap edelim" class="fixed bottom-24 right-5 z-50 hidden w-72 bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden">
  <div class="px-4 py-3 text-white text-sm font-black" style="background: {{ $brand['primary_color'] }};display:flex;align-items:center;justify-content:space-between;gap:8px;"><span>Sohbete başlamadan önce</span><button type="button" class="js-chat-mini-close" style="flex-shrink:0;margin:-4px -6px -4px 0;width:32px;height:32px;display:flex;align-items:center;justify-content:center;border-radius:9999px;color:#fff;font-size:24px;line-height:1;background:rgba(255,255,255,.12);" aria-label="Kapat" title="Kapat">×</button></div>
  {{-- 30 Eylul 2026: kullanicinin talebi - "bu botu kullanmak icin uyelik/
       giris yapmis olmak gerekmemeli". "Google ile devam et" ISTEGE BAGLI
       olsa da bir giris adimi gibi goruldugu icin PASIFE ALINDI (silinmedi -
       geregi olursa asagidaki blogu geri acmak yeterli):
    <div id="js-chat-identity-google-note" class="hidden text-xs text-green-700 bg-green-50 rounded-lg px-3 py-2">✓ <span id="js-chat-identity-google-name-label"></span> olarak Google ile giriş yapıldı</div>
    <button type="button" id="js-chat-identity-google-btn" class="w-full flex items-center justify-center gap-2 rounded-lg border border-gray-200 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
      <svg viewBox="0 0 24 24" class="w-4 h-4" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1Z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.99.66-2.26 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.85A10.99 10.99 0 0 0 12 23Z"/><path fill="#FBBC05" d="M5.84 14.1a6.6 6.6 0 0 1 0-4.2V7.05H2.18a11 11 0 0 0 0 9.9l3.66-2.85Z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1a10.99 10.99 0 0 0-9.82 6.05l3.66 2.85C6.71 7.3 9.14 5.38 12 5.38Z"/></svg>
      Google ile devam et
    </button>
    <div id="js-chat-identity-divider" class="text-center text-[10px] text-gray-400 uppercase tracking-wider">veya</div>
  --}}
  <div class="p-3 space-y-2">
    <input type="text" id="js-chat-identity-name" placeholder="Adınız" maxlength="80" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:border-gray-400 focus:ring-2 focus:ring-blue-500 focus:ring-offset-1">
    <input type="number" id="js-chat-identity-age" placeholder="Yaşınız" min="1" max="120" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:border-gray-400 focus:ring-2 focus:ring-blue-500 focus:ring-offset-1">
    {{-- 19 Kasım 2026: kullanıcının talebi - telefon zorunlu (şaka/rahatsız edici yazışmaları eler) + ne aradığı + şehri. --}}
    <input type="tel" id="js-chat-identity-phone" placeholder="Cep telefonunuz (05XX XXX XX XX)" maxlength="20" autocomplete="tel" inputmode="tel" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:border-gray-400 focus:ring-2 focus:ring-blue-500 focus:ring-offset-1">
    <select id="js-chat-identity-looking" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm bg-white focus:outline-none focus:border-gray-400 focus:ring-2 focus:ring-blue-500 focus:ring-offset-1">
      <option value="">Ne arıyorsunuz?</option>
      @foreach($chatArananlar as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
    </select>
    <select id="js-chat-identity-city" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm bg-white focus:outline-none focus:border-gray-400 focus:ring-2 focus:ring-blue-500 focus:ring-offset-1">
      <option value="">Hangi şehirdesiniz?</option>
      @foreach($chatIller as $il)<option value="{{ $il }}">{{ $il }}</option>@endforeach
    </select>
    <p style="font-size:11px;color:#6b7280;line-height:1.35;margin:0;">Talebiniz ve iletişim bilgileriniz, size dönüş yapabilmeleri için ilgilendiğiniz kuruma ve bölgenizdeki uygun kurumlara iletilir.</p>
    <div id="js-chat-identity-error" class="hidden text-xs text-red-600"></div>
    <button type="button" id="js-chat-identity-continue" class="w-full rounded-lg py-2.5 text-sm font-bold text-white" style="background: {{ $brand['primary_color'] }};">Devam Et</button>
  </div>
</div>

<div id="js-chat-panel" role="dialog" aria-modal="true" aria-label="Canli destek sohbeti" class="fixed bottom-5 right-5 z-50 hidden w-[min(92vw,360px)] h-[min(78vh,560px)] bg-white rounded-2xl shadow-2xl border border-gray-100 flex flex-col overflow-hidden">
  <div class="flex items-center gap-3 px-4 py-3 text-white shrink-0" style="background: {{ $brand['primary_color'] }};">
    <div id="js-chat-eye" class="relative w-9 h-9 rounded-full bg-white shrink-0 overflow-hidden">
      <div id="js-chat-pupil" class="absolute w-3.5 h-3.5 rounded-full" style="top:50%;left:50%;margin:-7px 0 0 -7px;"></div>
    </div>
    <div class="flex-1 min-w-0">
      <div class="text-sm font-black">Sizi dinliyoruz</div>
      <div id="js-chat-status" class="text-xs text-white/80">Bağlanıyor…</div>
    </div>
    <button type="button" id="js-chat-topic-btn" aria-label="Konu değiştir" title="Konu değiştir" class="text-white/80 hover:text-white text-lg leading-none px-1">☰</button>
    <button type="button" id="js-chat-close" aria-label="Kapat" class="text-white/80 hover:text-white text-xl leading-none px-1">×</button>
  </div>

  <div id="js-chat-offline-banner" class="hidden px-4 py-2 text-xs font-semibold text-amber-800 bg-amber-50 border-b border-amber-100"></div>

  <div id="js-chat-messages" class="flex-1 overflow-y-auto px-3 py-3 space-y-2 bg-gray-50"></div>

  <div class="border-t border-gray-100 p-2 shrink-0">
    <div id="js-chat-attach-preview" class="hidden px-2 pb-2 text-xs text-gray-500"></div>
    <div class="flex items-end gap-1.5">
      <input type="file" data-kendi-sinir id="js-chat-file" class="hidden" accept="image/jpeg,image/png,image/webp,video/mp4,.pdf,.doc,.docx">
      <button type="button" id="js-chat-attach-btn" aria-label="Dosya ekle" class="shrink-0 w-9 h-9 flex items-center justify-center rounded-full text-gray-500 hover:bg-gray-100">
        <svg viewBox="0 0 24 24" class="w-5 h-5 fill-current"><path d="M17.5 6.5v9a4 4 0 1 1-8 0v-8a2.5 2.5 0 1 1 5 0v7a1 1 0 1 1-2 0v-7a.5.5 0 0 0-1 0v8a2.5 2.5 0 1 0 5 0v-9a4 4 0 0 0-8 0v8a5.5 5.5 0 1 0 11 0v-9h-2Z"/></svg>
      </button>
      <button type="button" id="js-chat-mic-btn" aria-label="Sesli yaz" class="hidden shrink-0 w-9 h-9 flex items-center justify-center rounded-full text-gray-500 hover:bg-gray-100">
        <svg viewBox="0 0 24 24" class="w-5 h-5 fill-current"><path d="M12 15a3 3 0 0 0 3-3V6a3 3 0 1 0-6 0v6a3 3 0 0 0 3 3Zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.93V21h2v-2.07A7 7 0 0 0 19 12h-2Z"/></svg>
      </button>
      <textarea id="js-chat-input" rows="1" placeholder="Mesajınızı yazın…" class="flex-1 resize-none max-h-24 rounded-xl border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:border-gray-400 focus:ring-2 focus:ring-blue-500 focus:ring-offset-1"></textarea>
      <button type="button" id="js-chat-send" aria-label="Gönder" class="shrink-0 w-9 h-9 flex items-center justify-center rounded-full text-white" style="background: {{ $brand['primary_color'] }};">
        <svg viewBox="0 0 24 24" class="w-4 h-4 fill-current"><path d="M3 20l18-8L3 4v6l12 2-12 2v6Z"/></svg>
      </button>
    </div>
  </div>
</div>

<style>
  #js-chat-pupil { background: {{ $brand['primary_color'] }}; transition: transform .05s linear; }
  #js-chat-eye.js-eye-idle #js-chat-pupil { animation: eye-blink 4s ease-in-out infinite; }
  @keyframes eye-blink { 0%, 92%, 100% { transform: scaleY(1); } 96% { transform: scaleY(0.15); } }
  .js-chat-bubble { max-width: 82%; padding: .5rem .75rem; border-radius: .9rem; font-size: .83rem; line-height: 1.35; word-wrap: break-word; }
  .js-chat-bubble.guest { margin-left: auto; background: {{ $brand['primary_color'] }}; color: #fff; border-bottom-right-radius: .25rem; }
  .js-chat-bubble.admin { margin-right: auto; background: #fff; color: #1f2937; border: 1px solid #e5e7eb; border-bottom-left-radius: .25rem; }
  .js-chat-bubble img, .js-chat-bubble video { max-width: 100%; border-radius: .5rem; margin-top: .25rem; }
  /* 17 Kasım 2026: WhatsApp tarzı tikler (✓ gönderildi, ✓✓ iletildi, mavi ✓✓ okundu). */
  .js-chat-tik { display: block; text-align: right; font-size: .9rem; line-height: 1; margin-top: .15rem; letter-spacing: -.3em; padding-right: .3em; color: rgba(255,255,255,.55); font-weight: 800; }
  .js-chat-tik.okundu { color: #4ef0ff; text-shadow: 0 0 2px rgba(0,0,0,.45); }
</style>

<script>
(function () {
  var brandSlug = @json($brand['slug']);
  var storageKey = 'support_chat_token_' + brandSlug;
  var intentStorageKey = 'support_chat_intent_' + brandSlug;
  var genderStorageKey = 'support_chat_gender_' + brandSlug;

  var toggleBtn = document.getElementById('js-chat-toggle');
  var menuEl = document.getElementById('js-chat-menu');
  var genderEl = document.getElementById('js-chat-gender');
  var identityEl = document.getElementById('js-chat-identity');
  var panelEl = document.getElementById('js-chat-panel');
  if (!toggleBtn || !menuEl || !genderEl || !identityEl || !panelEl) return;

  var identityNameInput = document.getElementById('js-chat-identity-name');
  var identityAgeInput = document.getElementById('js-chat-identity-age');
  var identityPhoneInput = document.getElementById('js-chat-identity-phone');
  var identityLookingInput = document.getElementById('js-chat-identity-looking');
  var identityCityInput = document.getElementById('js-chat-identity-city');
  var identityError = document.getElementById('js-chat-identity-error');
  var identityContinueBtn = document.getElementById('js-chat-identity-continue');
  var identityGoogleBtn = document.getElementById('js-chat-identity-google-btn');
  var identityGoogleNote = document.getElementById('js-chat-identity-google-note');
  var identityGoogleNameLabel = document.getElementById('js-chat-identity-google-name-label');
  var identityDivider = document.getElementById('js-chat-identity-divider');

  var statusEl = document.getElementById('js-chat-status');
  var offlineBanner = document.getElementById('js-chat-offline-banner');
  var messagesEl = document.getElementById('js-chat-messages');
  var inputEl = document.getElementById('js-chat-input');
  var sendBtn = document.getElementById('js-chat-send');
  var closeBtn = document.getElementById('js-chat-close');
  var fileInput = document.getElementById('js-chat-file');
  var attachBtn = document.getElementById('js-chat-attach-btn');
  var attachPreview = document.getElementById('js-chat-attach-preview');
  var micBtn = document.getElementById('js-chat-mic-btn');
  var eyeEl = document.getElementById('js-chat-eye');
  var pupilEl = document.getElementById('js-chat-pupil');
  var topicBtn = document.getElementById('js-chat-topic-btn');

  var startUrl = @json(brand_route('support-chat.start'));
  var sendUrlTemplate = @json(brand_route('support-chat.send', ['thread' => 'THREAD_ID']));
  var pollUrlTemplate = @json(brand_route('support-chat.poll', ['thread' => 'THREAD_ID']));
  var facilitiesUrlTemplate = @json(brand_route('facilities.index', ['bolum' => 'SECTION_SLUG']));
  var googleRedirectUrl = @json(brand_route('support-chat.google-redirect'));
  var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

  var state = { threadId: null, guestToken: null, lastMessageId: 0, pollTimer: null, selectedIntent: null, selectedGender: null, googleName: null, googleAvatar: null };
  var pendingFile = null;

  function hideAllPanels() {
    menuEl.classList.add('hidden');
    genderEl.classList.add('hidden');
    identityEl.classList.add('hidden');
    panelEl.classList.add('hidden');
  }

  // 15 Agustos 2026: kullanicinin "asla hata kalmamali" talebi uzerine
  // yapilan erisilebilirlik denetiminde bulundu - bu widget'in tum
  // panelleri sadece fareyle "x" tuslanarak kapatilabiliyordu, ESC ile
  // kapatma yoktu. Klavye kullanicisi panel acikken sikismis hissediyordu.
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (menuEl.classList.contains('hidden') && genderEl.classList.contains('hidden')
      && identityEl.classList.contains('hidden') && panelEl.classList.contains('hidden')) return;
    hideAllPanels();
    toggleBtn.focus();
  });

  document.querySelectorAll('.js-chat-mini-close').forEach(function (b) {
    b.addEventListener('click', function () { hideAllPanels(); toggleBtn.focus(); });
  });

  toggleBtn.addEventListener('click', function () {
    if (!panelEl.classList.contains('hidden')) { hideAllPanels(); if (state.threadId) startPolling(); return; }
    // 19 Kasım 2026: isim/yaş penceresi açıkken yeşil ikona basmak da pencereyi kapatır (önceden menüyü açıyordu).
    if (!menuEl.classList.contains('hidden') || !identityEl.classList.contains('hidden') || !genderEl.classList.contains('hidden')) { hideAllPanels(); return; }

    var savedToken = localStorage.getItem(storageKey);
    var savedIntent = localStorage.getItem(intentStorageKey);
    var savedGender = localStorage.getItem(genderStorageKey);
    if (savedToken && savedIntent) {
      openPanel(savedToken, savedIntent, savedGender);
    } else {
      hideAllPanels();
      menuEl.classList.remove('hidden');
    }
  });

  closeBtn.addEventListener('click', function () {
    hideAllPanels();
    // 17 Kasım 2026: pencere kapanınca yoklama tamamen durmaz, yavaşlar (20 sn) - ziyaretçi sitedeyken
    // temsilcinin mesajı ona "iletildi" (gri ✓✓) sayılabilsin; pencere açılınca "okundu" (mavi ✓✓) olur.
    startPolling();
  });

  // Sohbet devam ederken kullanici konu/niyet degistirmek isteyebilir -
  // menuyu tekrar acar, secim yapinca AYNI thread'in niyeti guncellenir
  // (bkz. captureLocationAndStart -> state.guestToken), mesaj gecmisi kaybolmaz.
  topicBtn.addEventListener('click', function () {
    panelEl.classList.add('hidden');
    menuEl.classList.remove('hidden');
  });

  document.querySelectorAll('.js-intent-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      state.selectedIntent = btn.getAttribute('data-intent');
      // 19 Kasım 2026: kullanıcının talebi - "Kiminle görüşmek istersiniz? (Bay/Bayan)" adımı kaldırıldı;
      // canı sıkılan erkekler sohbet etmek için yazıyordu. Doğrudan isim/yaş adımına (ya da sohbete) geçilir.
      // Seçim ekranı (#js-chat-gender) HTML'de gizli duruyor ama artık hiç açılmıyor.
      state.selectedGender = null;
      hideAllPanels();
      sohbeteGec();
    });
  });

  // 19 Kasım 2026: telefon zorunlu - formu açar (sunucu "kimlik_gerekli" derse de buraya gelinir).
  function kimlikFormunuAc(mesaj) {
    hideAllPanels();
    identityError.textContent = mesaj || '';
    identityError.classList.toggle('hidden', !mesaj);
    identityEl.classList.remove('hidden');
  }

  function sohbeteGec() {

      // Bu tarayicida daha once hic sohbet baslatilmamissa (guest_token yok)
      // isim/yas sormadan devam edilemez - zaten taniyorsak (donen misafir)
      // tekrar sormaya gerek yok, sunucu onceki bilgiyi otomatik tasir.
      if (!localStorage.getItem(storageKey)) {
        identityNameInput.value = '';
        identityAgeInput.value = '';
        identityPhoneInput.value = '';
        identityLookingInput.value = '';
        identityCityInput.value = '';
        kimlikFormunuAc('');
      } else {
        startThread(state.guestToken, state.selectedIntent, state.selectedGender, null, null);
      }
  }

  // 30 Eylul 2026: kullanicinin talebi - Google ile giris butonu pasife
  // alindi (HTML'den Blade yorumuna alindi, DOM'da yok), bu yuzden asagidaki
  // 4 eleman de artik null donebilir - hepsi guard'landi ki widget'in geri
  // kalani calismaya devam etsin.
  if (identityGoogleBtn) {
    // Google ile devam et: mevcut niyet/cinsiyet secimini query string'e koyup
    // Google OAuth turune yollar - donuste checkGoogleReturn() bu secimi geri okur.
    identityGoogleBtn.addEventListener('click', function () {
      var params = new URLSearchParams();
      if (state.selectedIntent) params.set('intent', state.selectedIntent);
      if (state.selectedGender) params.set('gender', state.selectedGender);
      var savedToken = localStorage.getItem(storageKey);
      if (savedToken) params.set('guest_token', savedToken);
      window.location.href = googleRedirectUrl + '?' + params.toString();
    });
  }

  identityContinueBtn.addEventListener('click', function () {
    var name = state.googleName || identityNameInput.value.trim();
    var age = identityAgeInput.value.trim();
    var phone = identityPhoneInput.value.trim();
    var rakam = phone.replace(/\D/g, '').replace(/^90(?=5\d{9}$)/, '').replace(/^0(?=5\d{9}$)/, '');
    var hata = '';
    if (!name || !age || !phone || !identityLookingInput.value || !identityCityInput.value) hata = 'Devam edebilmek için tüm alanları doldurun.';
    else if (!/^5\d{9}$/.test(rakam)) hata = 'Lütfen geçerli bir cep telefonu numarası yazın (05XX XXX XX XX).';
    if (hata) {
      identityError.textContent = hata;
      identityError.classList.remove('hidden');
      return;
    }
    identityError.classList.add('hidden');
    hideAllPanels();
    // Sohbet zaten başlamışsa (kural öncesi açılmış sohbet) aynı kimlikle devam edilir.
    startThread(localStorage.getItem(storageKey), state.selectedIntent, state.selectedGender, name, age, state.googleAvatar,
      { guest_phone: phone, looking_for: identityLookingInput.value, guest_city: identityCityInput.value });
  });

  // Google OAuth turunden donusu yakalar: URL'de chat_google_name varsa,
  // niyet/cinsiyet secimini ve ismi geri yukleyip dogrudan yas adimini acar.
  function checkGoogleReturn() {
    var params = new URLSearchParams(window.location.search);
    var googleName = params.get('chat_google_name');
    // Google ile giris pasif oldugu icin (bkz. yukaridaki yorum) bu dallanma
    // artik hic tetiklenmemeli, ama eski bir link/bookmark ile gelinirse
    // eksik elemanlara guvenli sekilde vazgecer.
    if (!googleName || !identityGoogleBtn || !identityDivider || !identityGoogleNameLabel || !identityGoogleNote) return;

    state.selectedIntent = params.get('chat_google_intent') || 'sohbet';
    state.selectedGender = params.get('chat_google_gender') || null;
    state.googleName = googleName;
    state.googleAvatar = params.get('chat_google_avatar') || null;
    var returnedToken = params.get('chat_google_token');

    // URL'i temizle (yenilemede tekrar isleme girmesin)
    var cleanUrl = window.location.pathname;
    window.history.replaceState({}, document.title, cleanUrl);

    hideAllPanels();
    identityGoogleBtn.classList.add('hidden');
    identityDivider.classList.add('hidden');
    identityNameInput.classList.add('hidden');
    identityGoogleNameLabel.textContent = googleName;
    identityGoogleNote.classList.remove('hidden');
    identityAgeInput.value = '';
    identityError.classList.add('hidden');
    identityEl.classList.remove('hidden');
    identityAgeInput.focus();

    if (returnedToken) {
      // Konu degistirirken Google'a gittiyse (nadiren) mevcut token'i koru.
      state.guestToken = returnedToken;
      localStorage.setItem(storageKey, returnedToken);
    }
  }

  // Konum artik istenmiyor (izin ekrani gostermeden otomatik IP tabanli sehir
  // tespiti sunucu tarafinda yapiliyor - bkz. IpGeoLookupService). guest_name/
  // guest_age sadece bu tarayicida ILK KEZ sohbet baslatilirken gonderilir;
  // donen misafirlerde/konu degisiminde sunucu onceki thread'den otomatik tasir.
  function startThread(existingToken, intent, gender, guestName, guestAge, guestAvatarUrl, ek) {
    var body = {
      guest_token: existingToken || undefined,
      intent: intent || undefined,
      operator_gender_preference: gender || undefined,
      guest_name: guestName || undefined,
      guest_age: guestAge || undefined,
      guest_avatar_url: guestAvatarUrl || undefined,
    };
    if (ek) { for (var k in ek) body[k] = ek[k]; }
    fetch(startUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
      body: JSON.stringify(body),
    }).then(function (r) {
      // 19 Kasım 2026: 422 kimlik_gerekli → form açılır; 403 engelli → sohbet kapalı mesajı.
      if (r.status === 422 || r.status === 403) {
        return r.json().catch(function () { return {}; }).then(function (d) {
          if (d && d.kimlik_gerekli) { kimlikFormunuAc(d.message); throw { islendi: true }; }
          if (d && d.engelli) { engelliGoster(d.message); throw { islendi: true }; }
          throw new Error('HTTP ' + r.status);
        });
      }
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    }).then(function (data) {
      localStorage.setItem(storageKey, data.guest_token);
      localStorage.setItem(intentStorageKey, data.intent);
      if (gender) localStorage.setItem(genderStorageKey, gender);
      state.threadId = data.thread_id;
      state.guestToken = data.guest_token;
      applyOnlineStatus(data.is_online, data.offline_message);
      renderMessages(data.messages, true);
      applyAlindi(data.alindi);
      panelEl.classList.remove('hidden');
      startPolling();
      setupEyeTracking(gender);
    }).catch(function (e) {
      if (e && e.islendi) return;
      statusEl.textContent = 'Bağlantı kurulamadı, lütfen tekrar deneyin.';
      panelEl.classList.remove('hidden');
    });
  }

  function engelliGoster(mesaj) {
    hideAllPanels();
    messagesEl.innerHTML = '';
    statusEl.textContent = '';
    offlineBanner.textContent = mesaj || 'Sohbet hizmeti şu an kullanılamıyor.';
    offlineBanner.classList.remove('hidden');
    inputEl.disabled = true;
    sendBtn.disabled = true;
    panelEl.classList.remove('hidden');
  }

  // Kayitli bir sohbeti (son aktif niyetiyle) sessizce, konum sormadan devam
  // ettirir - konum sadece YENI bir niyet/thread acilirken bir kez sorulur.
  function openPanel(savedToken, savedIntent) {
    startThread(savedToken, savedIntent, null, null, null);
  }

  function applyOnlineStatus(isOnline, offlineMessage) {
    if (isOnline) {
      statusEl.textContent = 'Çevrimiçi';
      offlineBanner.classList.add('hidden');
    } else {
      statusEl.textContent = 'Çevrimdışı';
      offlineBanner.textContent = offlineMessage || 'Şu an çevrimdışıyız. Mesajınızı bırakın, size en kısa sürede döneriz.';
      offlineBanner.classList.remove('hidden');
    }
  }

  function renderMessages(list, replace) {
    if (replace) { messagesEl.innerHTML = ''; state.lastMessageId = 0; }
    (list || []).forEach(function (m) {
      if (!m || typeof m.id !== 'number') return;
      if (m.id <= state.lastMessageId) return;
      state.lastMessageId = Math.max(state.lastMessageId, m.id);
      var bubble = document.createElement('div');
      bubble.className = 'js-chat-bubble ' + (m.sender_type === 'guest' ? 'guest' : 'admin');
      var html = '';
      if (m.body) html += m.body.replace(/</g, '&lt;');
      if (m.attachment_url && m.attachment_type === 'image') html += '<br><img src="' + m.attachment_url + '" alt="ek görsel">';
      else if (m.attachment_url && m.attachment_type === 'video') html += '<br><video src="' + m.attachment_url + '" controls></video>';
      else if (m.attachment_url) html += '<br><a href="' + m.attachment_url + '" target="_blank" rel="noopener" class="underline">Ek dosyayı aç</a>';
      bubble.innerHTML = html || '(boş mesaj)';
      if (m.sender_type === 'guest') {
        bubble.setAttribute('data-id', m.id);
        bubble.insertAdjacentHTML('beforeend', '<span class="js-chat-tik" title="Gönderildi">✓</span>');
      }
      messagesEl.appendChild(bubble);
    });
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  // 17 Kasım 2026: kullanıcının talebi - WhatsApp gibi tikler. Sunucu "bu id'ye kadar olan mesajlarınız
  // temsilciye iletildi / temsilci okudu" bilgisini döner; kendi balonlarımızdaki tikler buna göre güncellenir.
  function applyAlindi(alindi) {
    if (!alindi) return;
    messagesEl.querySelectorAll('.js-chat-bubble.guest[data-id]').forEach(function (b) {
      var id = parseInt(b.getAttribute('data-id'), 10);
      var tik = b.querySelector('.js-chat-tik');
      if (!tik) return;
      if (id <= alindi.okunan) { tik.textContent = '✓✓'; tik.className = 'js-chat-tik okundu'; tik.title = 'Okundu'; }
      else if (id <= alindi.iletilen) { tik.textContent = '✓✓'; tik.className = 'js-chat-tik'; tik.title = 'İletildi'; }
    });
  }

  function pollOnce() {
    if (!state.threadId) return;
    // acik=1: sohbet penceresi açık ve sekme görünür → temsilcinin mesajları "okundu" sayılır (yalnızca açıksa "iletildi").
    var acik = !panelEl.classList.contains('hidden') && document.visibilityState === 'visible' ? 1 : 0;
    var url = pollUrlTemplate.replace('THREAD_ID', state.threadId) + '?after_id=' + state.lastMessageId + '&guest_token=' + encodeURIComponent(state.guestToken) + '&acik=' + acik;
    fetch(url).then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); }).then(function (data) {
      renderMessages(data.messages, false);
      applyAlindi(data.alindi);
      applyOnlineStatus(data.is_online, offlineBanner.textContent);
    }).catch(function () {});
  }

  function startPolling() {
    if (state.pollTimer) clearInterval(state.pollTimer);
    // Pencere açıkken 4,5 sn, kapalıyken 20 sn (bkz. closeBtn).
    state.pollTimer = setInterval(pollOnce, panelEl.classList.contains('hidden') ? 20000 : 4500);
  }

  // 14 Agustos 2026: sekme arka plandayken gereksiz sunucu yuku/pil tuketimini
  // onlemek icin polling'i durdurup, sekme tekrar gorunur oldugunda devam ettiriyoruz.
  document.addEventListener('visibilitychange', function () {
    if (!state.threadId) return;
    if (document.visibilityState === 'visible') {
      pollOnce();
      if (!state.pollTimer) startPolling();
    } else if (state.pollTimer) {
      clearInterval(state.pollTimer);
      state.pollTimer = null;
    }
  });

  function sendMessage() {
    var text = inputEl.value.trim();
    if (!text && !pendingFile) return;
    if (!state.threadId) return;

    var formData = new FormData();
    formData.append('guest_token', state.guestToken);
    if (text) formData.append('body', text);
    if (pendingFile) formData.append('attachment', pendingFile);

    inputEl.value = '';
    var fileToSend = pendingFile;
    pendingFile = null;
    attachPreview.classList.add('hidden');
    fileInput.value = '';

    // 14 Agustos 2026: fetch() HTTP 419 (oturum/CSRF suresi dolmus) gibi
    // hata kodlarinda reddetmiyor - data.message bir hata metni olup
    // renderMessages'a "(bos mesaj)" balonu olarak duserdi, kullanicinin
    // yazdigi metin de geri getirilmeden kaybolurdu. Artik r.ok kontrolu
    // basarisiz istekleri catch blogune dusurup metni (ve varsa dosyayi) geri koyuyor.
    fetch(sendUrlTemplate.replace('THREAD_ID', state.threadId), {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
      body: formData,
    }).then(function (r) {
      if (r.status === 403) {
        return r.json().catch(function () { return {}; }).then(function (d) {
          if (d && d.engelli) { engelliGoster(d.message); throw { islendi: true }; }
          throw new Error('HTTP 403');
        });
      }
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    }).then(function (data) {
      renderMessages([data.message], false);
      if (data.suggested_section) renderSuggestionCard(data.suggested_section);
    }).catch(function (e) {
      if (e && e.islendi) return;
      alert('Mesaj gönderilemedi. Oturumunuz zaman aşımına uğramış olabilir, sayfayı yenileyip tekrar deneyin.');
      inputEl.value = text;
      if (fileToSend) pendingFile = fileToSend;
    });
  }

  var suggestedSections = {};
  function renderSuggestionCard(section) {
    if (suggestedSections[section.slug]) return; // ayni bolum icin tekrar tekrar gosterme
    suggestedSections[section.slug] = true;

    var card = document.createElement('div');
    card.className = 'js-chat-bubble admin';
    card.style.background = '#f8fafc';
    card.innerHTML = 'Bu konuda kurumlara bakmak ister misiniz? <a href="' +
      facilitiesUrlTemplate.replace('SECTION_SLUG', section.slug) +
      '" target="_blank" rel="noopener" class="font-bold underline">' + section.label + ' listesine git →</a>';
    messagesEl.appendChild(card);
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  sendBtn.addEventListener('click', sendMessage);
  inputEl.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
  });

  attachBtn.addEventListener('click', function () { fileInput.click(); });
  fileInput.addEventListener('change', function () {
    var file = fileInput.files[0];
    if (!file) return;
    // 27 Aralık 2026: sunucu en fazla 2 MB kabul eder; fotoğraf küçültülür, küçültülemeyen büyük dosyada uyarı çıkar.
    (window.dosyaSiniri ? window.dosyaSiniri.hazirla(file) : Promise.resolve(file.size <= 2 * 1024 * 1024 ? file : null)).then(function (hazir) {
      fileInput.value = '';
      if (!hazir) return;
      pendingFile = hazir;
      attachPreview.textContent = '📎 ' + hazir.name;
      attachPreview.classList.remove('hidden');
    });
  });

  // Sesli yaziya dokme - tarayici yerlisi, sunucuya hicbir sey gitmez.
  // Sadece guvenli baglamda (https/localhost) calisir.
  var SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (SpeechRecognition && window.isSecureContext) {
    micBtn.classList.remove('hidden');
    var recognition = new SpeechRecognition();
    recognition.lang = 'tr-TR';
    recognition.interimResults = false;
    var listening = false;
    micBtn.addEventListener('click', function () {
      if (listening) { recognition.stop(); return; }
      try {
        recognition.start();
        listening = true;
        micBtn.classList.add('text-red-500');
      } catch (err) {
        // Onceki oturum tam kapanmadan tekrar start() cagrilirsa olusan
        // InvalidStateError'i sessizce yutmak yerine kullaniciya bildiriyoruz.
        alert('Mikrofon başlatılamadı, lütfen tekrar deneyin.');
      }
    });
    recognition.addEventListener('result', function (e) {
      var transcript = e.results[0][0].transcript;
      inputEl.value = (inputEl.value ? inputEl.value + ' ' : '') + transcript;
    });
    recognition.addEventListener('end', function () { listening = false; micBtn.classList.remove('text-red-500'); });
    recognition.addEventListener('error', function (e) {
      listening = false;
      micBtn.classList.remove('text-red-500');
      if (e.error === 'not-allowed') alert('Mikrofon izni reddedildi. Tarayıcı ayarlarından izin verin.');
    });
  }

  // Goz ikonu: masaustunde imleci takip eder, dokunmatikte durgun/kirpan hale duser.
  var eyeTrackingBound = false;
  function setupEyeTracking(gender) {
    pupilEl.style.background = gender === 'kadin' ? '#ec4899' : (gender === 'erkek' ? '#3b82f6' : '{{ $brand["primary_color"] }}');

    var canHover = window.matchMedia && window.matchMedia('(hover: hover)').matches;
    if (!canHover) {
      eyeEl.classList.add('js-eye-idle');
      return;
    }
    if (eyeTrackingBound) return;
    eyeTrackingBound = true;

    document.addEventListener('mousemove', function (e) {
      var rect = eyeEl.getBoundingClientRect();
      var cx = rect.left + rect.width / 2;
      var cy = rect.top + rect.height / 2;
      var angle = Math.atan2(e.clientY - cy, e.clientX - cx);
      var radius = 6;
      var x = Math.cos(angle) * radius;
      var y = Math.sin(angle) * radius;
      pupilEl.style.transform = 'translate(' + x + 'px,' + y + 'px)';
    });
  }

  checkGoogleReturn();
})();
</script>
