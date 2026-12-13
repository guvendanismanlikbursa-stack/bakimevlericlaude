{{-- 15 Aralık 2026 (kullanıcının talebi): canlı sohbetten gelen talebi o bölgedeki kurumlara iletmek.
     İl / ilçe / tür sohbetten gelir, değiştirilebilir. İlk 5 uygun kurum işaretli gelir. "İlet" ile her kuruma ailenin talebi
     normal talep olarak kaydedilir: deneme/üye kuruma kendiliğinden bildirim, diğerlerine (seçiliyse) davet maili; WhatsApp
     için iletilenler listesindeki düğme. Satır içi stil (Tailwind FTP'de derlenmiyor), yatay kaydırma yok. --}}
@php
  $T = \App\Http\Controllers\Admin\ChatController::ILET_TURLERI;
  $acik = request()->hasAny(['il', 'ilce', 'tur']) || session('success') || $errors->any();
  $ilAdi = optional($ilet['iller']->firstWhere('id', $ilet['ilId']))->name;
  $secili = 0;
@endphp
<details @if($acik) open @endif style="margin-bottom:16px;border:2px solid #0d6e6a;border-radius:14px;background:#fff;">
  <summary style="cursor:pointer;padding:12px 14px;font-size:16px;font-weight:900;color:#0d6e6a;list-style:none;">
    📨 Bu talebi kurumlara ilet
    <span style="font-weight:600;color:#6b7280;font-size:13px;">· {{ $ilAdi ?: 'il seçin' }}{{ $ilet['ilce'] ? ' / '.$ilet['ilce'] : '' }} · {{ $T[$ilet['tur']][0] }}
      @if($ilet['iletilenler']->isNotEmpty()) · <b style="color:#15803d;">{{ $ilet['iletilenler']->count() }} kuruma iletildi</b>@endif</span>
  </summary>
  <div style="padding:0 14px 14px;">
    @if(! $thread->guest_phone)
      <div style="background:#fef3c7;color:#92400e;border-radius:10px;padding:10px 12px;font-size:14px;margin-bottom:10px;">Ailenin telefonu yok. Kurumların aileye ulaşabilmesi için önce sohbette telefon numarasını isteyin.</div>
    @endif

    <form method="GET" action="{{ route('admin.chat.show', $thread) }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px;">
      <select name="il" onchange="this.form.ilce.value='';this.form.submit()" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;background:#fff;flex:1 1 140px;min-width:0;">
        <option value="">İl seçin</option>
        @foreach($ilet['iller'] as $c)<option value="{{ $c->id }}" @selected($c->id === $ilet['ilId'])>{{ $c->name }}</option>@endforeach
      </select>
      <select name="ilce" onchange="this.form.submit()" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;background:#fff;flex:1 1 140px;min-width:0;">
        <option value="">Tüm ilçeler</option>
        @foreach($ilet['ilceler'] as $d)<option value="{{ $d }}" @selected(mb_strtolower($d) === mb_strtolower($ilet['ilce']))>{{ $d }}</option>@endforeach
      </select>
      <select name="tur" onchange="this.form.submit()" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;background:#fff;flex:1 1 180px;min-width:0;">
        @foreach($T as $k => $t)<option value="{{ $k }}" @selected($k === $ilet['tur'])>{{ $t[0] }}</option>@endforeach
      </select>
    </form>

    @if($ilet['ilId'] && $ilet['adaylar']->isEmpty())
      <div style="color:#6b7280;font-size:14px;padding:8px 0;">Bu seçimde maili, cep telefonu ya da üyeliği olan kurum yok. İlçe ya da türü değiştirin.</div>
    @elseif($ilet['adaylar']->isNotEmpty())
      <form method="POST" action="{{ route('admin.chat.ilet', $thread) }}" onsubmit="if(this.dataset.gonderildi){return false;} var n=this.querySelectorAll('input[name=&quot;facility_ids[]&quot;]:checked').length; if(n<{{ \App\Http\Controllers\Admin\ChatController::ILET_EN_AZ }} && !confirm(n+' kurum seçtiniz. En az {{ \App\Http\Controllers\Admin\ChatController::ILET_EN_AZ }} önerilir. Yine de iletilsin mi?')){return false;} this.dataset.gonderildi=1;">
        @csrf
        <div style="font-size:12px;color:#6b7280;margin-bottom:6px;">✉ = maili var · 📱 = cep telefonu var (WhatsApp) · ⭐ = deneme/üye (talep kendiliğinden bildirilir). Önce seçili ilçe, sonra üyeler gelir.</div>
        <div style="display:flex;flex-direction:column;gap:4px;max-height:340px;overflow-y:auto;border:1px solid #e5e7eb;border-radius:10px;padding:6px;">
          @foreach($ilet['adaylar'] as $f)
            @php $isaret = ! $f->ilet_iletildi && $secili < \App\Http\Controllers\Admin\ChatController::ILET_EN_AZ; if ($isaret) { $secili++; } @endphp
            <label style="display:flex;gap:8px;align-items:flex-start;padding:6px 8px;border-radius:8px;font-size:14px;cursor:pointer;background:{{ $f->ilet_iletildi ? '#f0fdf4' : ($f->ilet_ilcede ? '#f0f9ff' : '#fff') }};">
              <input type="checkbox" name="facility_ids[]" value="{{ $f->id }}" @checked($isaret) @disabled($f->ilet_iletildi) style="margin-top:3px;flex-shrink:0;">
              <span style="flex:1;min-width:0;">
                <b>{{ $f->name }}</b> <span style="color:#6b7280;">· {{ $f->district ?: '—' }}</span>
                <span style="white-space:nowrap;">{{ $f->ilet_mailli ? '✉' : '' }} {{ $f->ilet_cepli ? '📱' : '' }} {{ $f->ilet_uye ? '⭐' : '' }}</span>
                @if($f->ilet_iletildi)<span style="color:#15803d;font-weight:700;font-size:12px;"> iletildi</span>@endif
              </span>
            </label>
          @endforeach
        </div>
        <label style="display:block;font-size:13px;font-weight:700;color:#374151;margin:10px 0 4px;">Kuruma gidecek talep metni (ailenin yazdıkları)</label>
        <textarea name="mesaj" rows="3" required maxlength="2000" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;box-sizing:border-box;">{{ old('mesaj', $ilet['mesaj']) }}</textarea>
        <label style="display:flex;gap:8px;align-items:center;font-size:14px;margin:8px 0;"><input type="checkbox" name="mail_gonder" value="1" checked> Maili olan kurumlara mail de gönder</label>
        <button @disabled(! $thread->guest_phone) style="border:0;border-radius:10px;padding:10px 18px;font-size:15px;font-weight:900;background:#0d6e6a;color:#fff;cursor:pointer;">Seçili kurumlara ilet</button>
      </form>
    @endif

    @if($ilet['iletilenler']->isNotEmpty())
      <div style="margin-top:14px;font-size:14px;font-weight:900;color:#111827;">İletilen kurumlar ({{ $ilet['iletilenler']->count() }})</div>
      <div style="display:flex;flex-direction:column;gap:6px;margin-top:6px;">
        @foreach($ilet['iletilenler'] as $l)
          @php $kf = $l->facility; @endphp
          <div style="display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;padding:8px 10px;border:1px solid #e5e7eb;border-radius:10px;font-size:13.5px;">
            <span style="flex:1 1 220px;min-width:0;">
              @if($kf)<a href="{{ route('admin.facilities.edit', $kf) }}" target="_blank" style="font-weight:800;color:#111827;text-decoration:none;">{{ $kf->name }}</a>
                <span style="color:#6b7280;">· {{ trim(($kf->district ?: '').' / '.($kf->city->name ?? ''), ' /') }}</span>@else<span style="color:#9ca3af;">Silinmiş kurum</span>@endif
              <span style="color:#6b7280;"> · {{ $l->created_at->format('d.m H:i') }}</span>
            </span>
            @if($l->kurum_mail_at)<span style="color:#15803d;font-weight:700;">✉ Mail gitti</span>
            @elseif($l->kurum_mail_hata)<span style="color:#b45309;">✉ {{ $l->kurum_mail_hata }}</span>@endif
            @if($l->admin_whatsapp_at)<span style="color:#15803d;font-weight:700;">📱 WhatsApp açıldı</span>@endif
            @if($kf && classify_phone_type($kf->phone) === 'mobile')
              <form method="POST" action="{{ route('admin.facility-interest-leads.whatsapp', $l) }}" target="_blank" style="margin:0;">
                @csrf
                <button style="border:0;border-radius:8px;padding:6px 12px;font-size:13px;font-weight:800;background:#25D366;color:#fff;cursor:pointer;">WhatsApp'tan gönder</button>
              </form>
            @elseif($kf)
              <span style="color:#9ca3af;">cep yok{{ $kf->phone ? ' · ☎ '.$kf->phone : '' }}</span>
            @endif
          </div>
        @endforeach
      </div>
    @endif
  </div>
</details>
