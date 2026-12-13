{{-- 15 Aralık 2026 (kullanıcının talebi): kuruma talepten bağımsız mesaj - WhatsApp (wa.me, yöneticinin kendi WhatsApp'ı açılır)
     ve/veya mail (sunucudan gider). Ana düzenleme formunun DIŞINDA (iç içe form olmasın). Satır içi stil. --}}
@php
  $msjCep = classify_phone_type($facility->phone) === 'mobile' ? normalize_whatsapp_number($facility->phone) : null;
  $msjMail = filled($facility->email) && filter_var($facility->email, FILTER_VALIDATE_EMAIL) ? $facility->email : null;
@endphp
<details style="margin:-6px 0 18px;max-width:56rem;border:2px solid #25D366;border-radius:14px;background:#fff;" @if($errors->has('mesaj') || $errors->has('konu')) open @endif>
  <summary style="cursor:pointer;padding:10px 14px;font-size:15px;font-weight:900;color:#166534;list-style:none;">💬 Kuruma mesaj gönder
    <span style="font-weight:600;color:#6b7280;font-size:13px;">· {{ $msjCep ? '📱 '.$facility->phone : 'cep yok' }} · {{ $msjMail ? '✉ '.$msjMail : 'mail yok' }}</span></summary>
  <form method="POST" action="{{ route('admin.facilities.mesaj.mail', $facility) }}" style="padding:0 14px 14px;margin:0;"
        onsubmit="if(this.dataset.gonderildi){return false;} if(!confirm('Mail {{ $msjMail }} adresine gönderilsin mi?')){return false;} this.dataset.gonderildi=1;">
    @csrf
    <input name="konu" value="{{ old('konu', $facility->name.' hakkında') }}" maxlength="150" placeholder="Mail konusu" style="width:100%;box-sizing:border-box;border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;margin-bottom:8px;">
    <textarea id="kurum-mesaj-metni" name="mesaj" rows="5" maxlength="5000" placeholder="Mesajınız (WhatsApp ve mail için aynı metin)" style="width:100%;box-sizing:border-box;border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;">{{ old('mesaj', 'Merhaba, ') }}</textarea>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:8px;">
      <select name="brand" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;background:#fff;">
        @foreach(config('brands.brands') as $k => $b)<option value="{{ $k }}" @selected($k === 'bakimevleri')>{{ $b['name'] ?? $k }} imzasıyla</option>@endforeach
      </select>
      @if($msjCep)
        <button type="button" onclick="var t=document.getElementById('kurum-mesaj-metni').value.trim(); if(!t){alert('Mesaj yazın.');return;} window.open('https://wa.me/{{ $msjCep }}?text='+encodeURIComponent(t),'_blank');"
                style="border:0;border-radius:10px;padding:9px 16px;font-size:14px;font-weight:900;background:#25D366;color:#fff;cursor:pointer;">WhatsApp'ta aç</button>
      @endif
      @if($msjMail)
        <button style="border:0;border-radius:10px;padding:9px 16px;font-size:14px;font-weight:900;background:#0b5d8c;color:#fff;cursor:pointer;">Mail gönder</button>
      @endif
      @if(! $msjCep && ! $msjMail)<span style="color:#b45309;font-size:13px;">Kurumun cep telefonu ve maili yok; önce aşağıdaki formdan ekleyin.</span>@endif
    </div>
  </form>
</details>
