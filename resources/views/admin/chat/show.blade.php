@extends('admin.layout')
@section('title', 'Sohbet #'.$thread->id)

@section('content')
<div class="flex items-center justify-between mb-4">
  <div class="flex items-center gap-3">
    @if($thread->guest_avatar_url)
      <img src="{{ $thread->guest_avatar_url }}" alt="" class="w-10 h-10 rounded-full shrink-0">
    @endif
    <div>
      <h1 class="text-2xl font-bold flex items-center gap-2">
        {{ $thread->guest_name ?? 'Sohbet #'.$thread->id }} · {{ $thread->brand }}
        @if($thread->status === 'closed')
          <span class="text-xs font-bold bg-gray-200 text-gray-700 rounded-full px-2 py-1">Kapalı</span>
        @else
          <span class="text-xs font-bold bg-green-100 text-green-700 rounded-full px-2 py-1">Açık</span>
        @endif
      </h1>
      <div class="text-sm text-gray-500 mt-1">
        {{ ['sohbet' => 'Sohbet', 'dertlesme' => 'Dertleşme', 'fikir' => 'Fikir', 'temsilci' => 'Temsilci'][$thread->intent] ?? $thread->intent }}
        @if($thread->looking_for) · Arıyor: <b>{{ \App\Models\ChatThread::ARANANLAR[$thread->looking_for] ?? $thread->looking_for }}</b>@endif
        · Şehir: {{ $thread->city_name ?? '—' }}{{ $thread->guest_age ? ' · Yaş: '.$thread->guest_age : '' }}
        · İlgilenen: {{ $thread->assignedAdmin->name ?? '—' }}
      </div>
      @if($thread->guest_phone)
        <div style="font-size:14px;margin-top:4px;">📞 <a href="tel:{{ $thread->guest_phone }}" style="font-weight:800;color:#1d4ed8;">{{ $thread->guest_phone }}</a>
          · <a href="https://wa.me/9{{ $thread->guest_phone }}" target="_blank" rel="noopener" style="font-weight:700;color:#15803d;">WhatsApp</a></div>
      @endif
    </div>
  </div>
  <div class="flex items-center gap-2" style="flex-wrap:wrap;">
    {{-- 19 Kasım 2026: kullanıcının talebi - rahatsız eden ziyaretçiyi tek tıkla engelle. --}}
    @if($engelli)
      <span style="background:#fee2e2;color:#b91c1c;font-size:13px;font-weight:800;padding:8px 12px;border-radius:10px;">🚫 Engelli</span>
      <form method="POST" action="{{ route('admin.chat.unblock', $thread) }}" onsubmit="return confirm('Bu ziyaretçinin engelini kaldırmak istediğinize emin misiniz?');">
        @csrf
        @method('DELETE')
        <button style="font-size:13px;color:#374151;border:1px solid #d1d5db;border-radius:10px;padding:8px 12px;background:#fff;">Engeli kaldır</button>
      </form>
    @else
      <form method="POST" action="{{ route('admin.chat.block', $thread) }}" onsubmit="return confirm('Bu ziyaretçi engellensin mi? Bu tarayıcıdan ve bu telefon numarasıyla bir daha sohbet açamaz.');">
        @csrf
        <button style="font-size:13px;color:#fff;background:#111827;border-radius:10px;padding:8px 12px;font-weight:700;">🚫 Engelle</button>
      </form>
    @endif
    @if($thread->status !== 'closed')
      <form method="POST" action="{{ route('admin.chat.close', $thread) }}" onsubmit="return confirm('Bu sohbeti kapatmak istediğinize emin misiniz?');">
        @csrf
        <button class="text-sm text-red-600 border border-red-200 rounded-lg px-3 py-2 hover:bg-red-50">Sohbeti Kapat</button>
      </form>
    @endif
    <form method="POST" action="{{ route('admin.chat.destroy', $thread) }}" onsubmit="return confirm('Bu sohbeti ve tüm mesajlarını KALICI OLARAK silmek istediğinize emin misiniz? Bu işlem geri alınamaz.');">
      @csrf
      @method('DELETE')
      <button class="text-sm text-white bg-red-600 rounded-lg px-3 py-2 hover:bg-red-700">Sohbeti Sil</button>
    </form>
  </div>
</div>

@php $intentLabels = ['sohbet' => '💬 Sohbet', 'dertlesme' => '🤍 Dertleşme', 'fikir' => '💡 Fikir', 'temsilci' => '🎧 Temsilci']; @endphp
@if($siblingThreads->isNotEmpty())
  <div class="mb-4">
    <div class="text-xs font-bold text-gray-500 mb-2">Bu ziyaretçinin diğer sohbetleri (aynı kişi, ayrı bölümler)</div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('admin.chat.show', $thread) }}" class="px-3 py-1.5 rounded-full text-xs font-bold bg-blue-600 text-white">
        {{ $intentLabels[$thread->intent] ?? $thread->intent }} (şu an)
      </a>
      @foreach($siblingThreads as $sibling)
        <a href="{{ route('admin.chat.show', $sibling) }}" class="px-3 py-1.5 rounded-full text-xs font-bold bg-gray-100 text-gray-700 hover:bg-gray-200">
          {{ $intentLabels[$sibling->intent] ?? $sibling->intent }}
          @if($sibling->unread_by_admin)<span class="ml-1 bg-orange-500 text-white text-[10px] px-1.5 py-0.5 rounded-full">yeni</span>@endif
        </a>
      @endforeach
    </div>
  </div>
@endif

@include('admin.chat._ilet')

<div class="bg-white rounded-xl shadow-sm flex flex-col h-[70vh]">
  <div id="js-admin-chat-messages" class="flex-1 overflow-y-auto p-4 space-y-2 bg-gray-50 rounded-t-xl">
    @foreach($thread->messages as $m)
      <div class="js-admin-bubble admin-bubble-{{ $m->sender_type }}" data-id="{{ $m->id }}">
        @if($m->body){{ $m->body }}@endif
        @if($m->attachment_path)
          @php $url = \Illuminate\Support\Facades\Storage::disk('public')->url($m->attachment_path); @endphp
          @if($m->attachment_type === 'image')<br><img src="{{ $url }}" class="max-w-xs rounded-lg mt-1">
          @elseif($m->attachment_type === 'video')<br><video src="{{ $url }}" controls class="max-w-xs rounded-lg mt-1"></video>
          @else<br><a href="{{ $url }}" target="_blank" class="underline">Ek dosyayı aç</a>@endif
        @endif
        <div class="text-[10px] mt-1"><span class="opacity-60">{{ $m->sender_type === 'admin' ? ($m->senderAdmin->name ?? 'Admin') : 'Misafir' }} · {{ $m->created_at->format('H:i') }}</span>@if($m->sender_type === 'admin') @if($m->id <= $alindi['okunan'])<span class="js-tik okundu" title="Okundu">✓✓</span>@elseif($m->id <= $alindi['iletilen'])<span class="js-tik" title="İletildi">✓✓</span>@else<span class="js-tik" title="Gönderildi">✓</span>@endif @endif</div>
        @if($m->sender_type === 'guest' && ($detected = detect_chat_section($m->body)))
          <div class="text-[10px] mt-1 inline-block bg-blue-50 text-blue-700 px-2 py-0.5 rounded-full">🏷 {{ $detected['label'] }} ilgisi olabilir</div>
        @endif
      </div>
    @endforeach
  </div>

  <form id="js-admin-reply-form" method="POST" action="{{ route('admin.chat.reply', $thread) }}" enctype="multipart/form-data" class="border-t p-3">
    @csrf
    <div id="js-admin-attach-preview" class="hidden px-1 pb-2 text-xs text-gray-500"></div>
    <div id="js-admin-mic-status" class="hidden px-1 pb-2 text-xs"></div>
    <div class="flex items-end gap-2">
      <input type="file" name="attachment" id="js-admin-file" class="hidden" accept="image/jpeg,image/png,image/webp,video/mp4,.pdf,.doc,.docx">
      <button type="button" id="js-admin-attach-btn" class="shrink-0 w-9 h-9 flex items-center justify-center rounded-full text-gray-500 hover:bg-gray-100" title="Dosya ekle">📎</button>
      <button type="button" id="js-admin-mic-btn" class="hidden shrink-0 w-9 h-9 flex items-center justify-center rounded-full text-gray-500 hover:bg-gray-100" title="Sesli yaz">🎤</button>
      <textarea name="body" id="js-admin-input" rows="2" placeholder="Yanıtınızı yazın…" class="flex-1 resize-none rounded-xl border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:border-gray-400 focus:ring-2 focus:ring-blue-500 focus:ring-offset-1"></textarea>
      <button type="submit" class="shrink-0 rounded-xl px-4 py-2 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700">Gönder</button>
    </div>
  </form>
</div>

<style>
  .js-admin-bubble { max-width: 70%; padding: .5rem .75rem; border-radius: .9rem; font-size: .85rem; line-height: 1.4; word-wrap: break-word; }
  .admin-bubble-guest { margin-right: auto; background: #fff; border: 1px solid #e5e7eb; border-bottom-left-radius: .25rem; }
  .admin-bubble-admin { margin-left: auto; background: #2563eb; color: #fff; border-bottom-right-radius: .25rem; }
  /* 17 Kasım 2026: WhatsApp tarzı tikler - ✓ gönderildi, ✓✓ iletildi (ziyaretçinin ekranına ulaştı), açık mavi ✓✓ okundu. */
  .js-tik { margin-left: .35rem; font-size: 13px; font-weight: 800; letter-spacing: -.3em; color: rgba(255,255,255,.55); }
  .js-tik.okundu { color: #4ef0ff; text-shadow: 0 0 2px rgba(0,0,0,.45); }
</style>

<script>
(function () {
  var messagesEl = document.getElementById('js-admin-chat-messages');
  var pollUrl = @json(route('admin.chat.poll', $thread));
  var lastId = @json($thread->messages->max('id') ?? 0);

  messagesEl.scrollTop = messagesEl.scrollHeight;

  function appendMessage(m) {
    if (!m || typeof m.id !== 'number') return;
    if (m.id <= lastId) return;
    lastId = Math.max(lastId, m.id);
    var div = document.createElement('div');
    div.className = 'js-admin-bubble admin-bubble-' + m.sender_type;
    div.setAttribute('data-id', m.id);
    var html = m.body ? m.body.replace(/</g, '&lt;') : '';
    if (m.attachment_url && m.attachment_type === 'image') html += '<br><img src="' + m.attachment_url + '" class="max-w-xs rounded-lg mt-1">';
    else if (m.attachment_url && m.attachment_type === 'video') html += '<br><video src="' + m.attachment_url + '" controls class="max-w-xs rounded-lg mt-1"></video>';
    else if (m.attachment_url) html += '<br><a href="' + m.attachment_url + '" target="_blank" class="underline">Ek dosyayı aç</a>';
    if (m.sender_type === 'admin') html += '<div class="text-[10px] mt-1"><span class="js-tik" title="Gönderildi">✓</span></div>';
    div.innerHTML = html;
    messagesEl.appendChild(div);
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  // 17 Kasım 2026: kendi (admin) mesajlarımızın tiklerini sunucudan gelen "bu id'ye kadar iletildi/okundu" bilgisine göre güncelle.
  function applyAlindi(alindi) {
    if (!alindi) return;
    messagesEl.querySelectorAll('.admin-bubble-admin[data-id]').forEach(function (b) {
      var id = parseInt(b.getAttribute('data-id'), 10);
      var tik = b.querySelector('.js-tik');
      if (!tik) return;
      if (id <= alindi.okunan) { tik.textContent = '✓✓'; tik.className = 'js-tik okundu'; tik.title = 'Okundu'; }
      else if (id <= alindi.iletilen) { tik.textContent = '✓✓'; tik.className = 'js-tik'; tik.title = 'İletildi'; }
    });
  }

  function pollAdmin() {
    fetch(pollUrl + '?after_id=' + lastId).then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); }).then(function (data) {
      (data.messages || []).forEach(appendMessage);
      applyAlindi(data.alindi);
    }).catch(function () {});
  }

  // 14 Agustos 2026: sekme arka plandayken gereksiz sunucu yuku onlemek icin
  // polling'i durdurup, sekme tekrar gorunur oldugunda devam ettiriyoruz.
  var pollTimer = setInterval(pollAdmin, 4000);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      pollAdmin();
      if (!pollTimer) pollTimer = setInterval(pollAdmin, 4000);
    } else if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
  });

  var attachBtn = document.getElementById('js-admin-attach-btn');
  var fileInput = document.getElementById('js-admin-file');
  var preview = document.getElementById('js-admin-attach-preview');
  attachBtn.addEventListener('click', function () { fileInput.click(); });
  fileInput.addEventListener('change', function () {
    var file = fileInput.files[0];
    if (!file) return;
    preview.textContent = '📎 ' + file.name;
    preview.classList.remove('hidden');
  });

  var micBtn = document.getElementById('js-admin-mic-btn');
  var inputEl = document.getElementById('js-admin-input');
  var micStatus = document.getElementById('js-admin-mic-status');
  function showMicStatus(text, isError) {
    if (!text) { micStatus.classList.add('hidden'); return; }
    micStatus.textContent = text;
    micStatus.className = isError ? 'px-1 pb-2 text-xs text-red-600' : 'px-1 pb-2 text-xs text-blue-600';
  }

  var SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (! window.isSecureContext) {
    // Web Speech API sadece HTTPS (veya localhost) uzerinde calisir - http
    // uzerinden acilan bir admin paneli mikrofonu hic baslatamaz.
    // Buton yine de gizli kalir (asagidaki SpeechRecognition kontrolu).
  }
  if (SpeechRecognition && window.isSecureContext) {
    micBtn.classList.remove('hidden');
    var recognition = new SpeechRecognition();
    recognition.lang = 'tr-TR';
    recognition.interimResults = false;
    var listening = false;

    micBtn.addEventListener('click', function () {
      if (listening) {
        recognition.stop();
        return;
      }
      try {
        recognition.start();
        listening = true;
        micBtn.classList.add('text-red-600');
        showMicStatus('Dinleniyor…', false);
      } catch (err) {
        // Onceki oturum tam kapanmadan tekrar start() cagrilirsa
        // InvalidStateError firlatir - kullaniciya sessizce hicbir sey
        // olmuyormus gibi gorunmemesi icin hata gosteriliyor.
        showMicStatus('Mikrofon başlatılamadı, tekrar deneyin.', true);
      }
    });
    recognition.addEventListener('result', function (e) {
      inputEl.value = (inputEl.value ? inputEl.value + ' ' : '') + e.results[0][0].transcript;
    });
    recognition.addEventListener('end', function () {
      listening = false;
      micBtn.classList.remove('text-red-600');
      showMicStatus(null);
    });
    recognition.addEventListener('error', function (e) {
      listening = false;
      micBtn.classList.remove('text-red-600');
      var messages = {
        'not-allowed': 'Mikrofon izni reddedildi. Tarayıcı ayarlarından izin verin.',
        'no-speech': 'Ses algılanamadı, tekrar deneyin.',
        'audio-capture': 'Mikrofon bulunamadı.',
        'network': 'Ses tanıma servisine ulaşılamadı (internet bağlantısını kontrol edin).',
      };
      showMicStatus(messages[e.error] || ('Mikrofon hatası: ' + e.error), true);
    });
  }

  // Formu normal POST-redirect-back ile gonderiyoruz (admin panelinin genel
  // deseniyle tutarli) - JS sadece dosya onizleme + sesli yazma icin.
})();
</script>
@endsection
