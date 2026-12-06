@extends('admin.layout')
@section('title', 'Kurum İlgi Talepleri')

@section('content')
<h1 class="text-2xl font-bold mb-2">Kurum İlgi Talepleri</h1>
<p class="text-sm text-gray-500 mb-4">Sahiplenilmemiş (henüz anlaşmalı olmayan) kurumların sayfasındaki "Bilgi ve Fiyat Talep Et" formundan gelen talepler. Bu veriyi kurumu anlaşmalı olmaya ikna ederken kullanabilirsiniz.</p>

{{-- 6 Aralık 2026 (ücretsiz deneme planı 5. adım): deneme özeti + deneme kurumları; ödeme yapan kurum buradan üye yapılır. --}}
<div class="bg-white rounded-xl shadow-sm p-4 mb-4">
  <div class="font-bold text-gray-900 mb-3">Ücretsiz deneme özeti</div>
  <div class="grid grid-cols-2 md:grid-cols-3 gap-2 text-sm">
    @foreach([['Bağlantı giden kurum', $ozet['baglanti']], ['Denemeye başlayan', $ozet['baslayan']], ['Denemesi süren', $ozet['suren']], ['Denemesi biten', $ozet['biten']], ['Denemeden üye olan', $ozet['uye']], ['Benzer kuruma kopyalanan talep', $ozet['benzer']]] as [$ad, $sayi])
      <div class="rounded-lg bg-gray-50 p-3"><div class="text-xs text-gray-500">{{ $ad }}</div><div class="text-xl font-bold">{{ number_format($sayi, 0, ',', '.') }}</div></div>
    @endforeach
  </div>
  @if($denemeKurumlari->isNotEmpty())
    <details class="mt-3">
      <summary class="cursor-pointer text-sm font-semibold" style="color:#0b5d8c;">Deneme kurumları ({{ $denemeKurumlari->count() }}) — ödeme yapanı üye yap</summary>
      {{-- Paket fiyatları her açılışta Paketler ekranından okunur; fiyat orada güncellenince buraya kendiliğinden yansır. --}}
      <p class="text-xs text-gray-500 mt-2">Paket ücretleri <a href="{{ route('admin.packages.index') }}" class="underline" style="color:#0b5d8c;">Paketler</a> ekranından güncellenir; buradaki fiyatlar oradan gelir.</p>
      <div class="divide-y divide-gray-100 mt-2">
        @foreach($denemeKurumlari as $dk)
          <div class="py-2 flex items-center justify-between gap-2 flex-wrap text-sm">
            <div class="min-w-0">
              <a href="{{ route('admin.facilities.edit', $dk) }}" class="font-semibold hover:underline" style="color:#0b5d8c;">{{ $dk->name }}</a>
              <span class="text-xs text-gray-500">({{ $dk->city?->name }}) · deneme {{ $dk->trial_started_at->format('d.m') }}–{{ $dk->trial_ends_at?->format('d.m') }}</span>
              @if($dk->isActiveSubscriber())
                <span style="font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;background:#d1fae5;color:#065f46;">★ Üye ({{ $dk->subscription_paid_until?->format('d.m.Y') }}'e kadar)</span>
              @elseif($dk->isTrialActive())
                <span style="font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;background:#fef3c7;color:#92400e;">⏳ Deneme sürüyor</span>
              @else
                <span style="font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;background:#f3f4f6;color:#374151;">Deneme bitti</span>
              @endif
            </div>
            @unless($dk->isActiveSubscriber() || $dk->is_broker_managed)
              <form method="POST" action="{{ route('admin.facility-interest-leads.uye-yap', $dk) }}" class="flex items-center gap-1 flex-wrap" onsubmit="return confirm('{{ addslashes($dk->name) }} ödeme alındı olarak üye yapılsın mı? Deneme kapanır, üyelik bugünden başlar.');">
                @csrf
                {{-- Kullanıcı kararı: yalnız güncel üyelik paketleri (Ekonomik / Standart / Premium); süre ve ücret paketten gelir. --}}
                <select name="package_id" required class="text-xs border rounded px-1 py-1">
                  <option value="">Paket seçin</option>
                  @foreach($paketler as $p)<option value="{{ $p->id }}">{{ $p->name }} — {{ number_format($p->price, 0, ',', '.') }} TL{{ $p->months ? ' / '.($p->months == 12 ? 'yıllık' : $p->months.' ay') : '' }}</option>@endforeach
                </select>
                <input type="number" name="amount" step="0.01" min="0" placeholder="Farklı ücret (TL)" title="Boş bırakılırsa paketin fiyatı yazılır" class="text-xs border rounded px-1 py-1 w-32">
                <button class="text-xs font-bold rounded-lg px-3 py-1.5 text-white" style="background:#047857;">★ Üye yap (ödeme alındı)</button>
              </form>
            @endunless
          </div>
        @endforeach
      </div>
    </details>
  @endif
</div>

<form method="GET" class="flex gap-3 mb-4 flex-wrap items-center">
  <select name="status" onchange="this.form.submit()" class="border rounded-lg px-3 py-2 text-sm">
    <option value="">Tüm Durumlar</option>
    @foreach(['yeni'=>'Yeni','iletisime_gecildi'=>'İletişime Geçildi','anlasmali_oldu'=>'Anlaşmalı Oldu','ilgilenmiyor'=>'İlgilenmiyor'] as $k=>$v)
      <option value="{{ $k }}" @selected(request('status')===$k)>{{ $v }}</option>
    @endforeach
  </select>
</form>

{{-- 11 Ekim 2026: kullanicinin talebi - genis <table> yerine flex-wrap
     kart (bkz. admin/facilities/_results.blade.php ayni desen). --}}
<div class="bg-white rounded-xl shadow-sm divide-y divide-gray-100">
  @forelse($leads as $lead)
    <div class="p-4 flex items-start justify-between gap-3 flex-wrap">
      <div class="min-w-0">
        <div class="font-bold text-gray-900">{{ $lead->full_name }}@if($lead->source === 'arama') <span style="font-size:11px;font-weight:800;background:#dbeafe;color:#1e40af;border-radius:999px;padding:2px 8px;">📞 "Ara" düğmesinden</span>@elseif($lead->source === 'whatsapp') <span style="font-size:11px;font-weight:800;background:#dcfce7;color:#166534;border-radius:999px;padding:2px 8px;">💬 "WhatsApp" düğmesinden</span>@elseif($lead->benzer_kaynak_id) <span style="font-size:11px;font-weight:800;background:#ede9fe;color:#5b21b6;border-radius:999px;padding:2px 8px;" title="Aile asıl kuruma yazarken benzer kurumlara da sorulmasını istedi">🔁 Benzer kurum{{ $lead->benzerKaynak?->facility ? ' (asıl: '.$lead->benzerKaynak->facility->name.')' : '' }}</span>@endif</div>
        <div class="text-xs text-gray-500 mt-0.5">
          📞 {{ $lead->phone }}@if($lead->email) · {{ $lead->email }}@endif ·
          @if($lead->facility)
            <a href="{{ route('admin.facilities.edit', $lead->facility) }}" class="text-primary hover:underline">{{ $lead->facility->name }}</a> ({{ $lead->facility->city?->name }})
          @else
            (kurum silinmiş)
          @endif
          · {{ $lead->created_at->format('d.m.Y H:i') }}
        </div>
        @if($lead->message)<div class="text-xs text-gray-600 mt-1" title="{{ $lead->message }}">{{ $lead->message }}</div>@endif
        {{-- 6 Aralık 2026 (ücretsiz deneme planı): kuruma ilk temas durumu + düğmeler (cep → WhatsApp+mail, sabit → aradıktan sonra İşlem yapıldı+mail). --}}
        @if($lead->facility)
          @php
            $f = $lead->facility;
            $hat = classify_phone_type($f->phone);
            $cip = 'font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;';
          @endphp
          <div class="flex flex-wrap items-center gap-1.5 mt-2">
            @if($lead->admin_whatsapp_at)<span style="{{ $cip }}background:#dcfce7;color:#166534;">💬 WhatsApp gönderildi {{ $lead->admin_whatsapp_at->format('d.m H:i') }}</span>@endif
            @if($lead->admin_islem_at)<span style="{{ $cip }}background:#e0e7ff;color:#3730a3;">✔ İşlem yapıldı {{ $lead->admin_islem_at->format('d.m H:i') }}</span>@endif
            @if($lead->kurum_mail_at)<span style="{{ $cip }}background:#dbeafe;color:#1e40af;">✉ Mail gitti {{ $lead->kurum_mail_at->format('d.m H:i') }}</span>
            @elseif($lead->kurum_ozet_at)<span style="{{ $cip }}background:#dbeafe;color:#1e40af;">✉ Özet mailiyle gitti {{ $lead->kurum_ozet_at->format('d.m H:i') }}</span>
            @elseif($lead->kurum_mail_hata)<span style="{{ $cip }}background:#fee2e2;color:#991b1b;">✉ Mail gitmedi: {{ $lead->kurum_mail_hata }}</span>@endif
            @if($f->trial_started_at)<span style="{{ $cip }}background:#fef3c7;color:#92400e;">⏳ Deneme {{ $f->isTrialActive() ? 'sürüyor ('.$f->trial_ends_at->format('d.m').' bitiyor)' : 'bitti' }}</span>@endif
            @if($f->isActiveSubscriber())<span style="{{ $cip }}background:#d1fae5;color:#065f46;">★ Üye</span>@endif
            @if($lead->kurum_goruldu_at)<span style="{{ $cip }}background:#f3f4f6;color:#374151;">👁 Kurum gördü</span>@endif
          </div>
          @unless($f->is_broker_managed || $f->isActiveSubscriber())
            <div class="flex flex-wrap items-center gap-2 mt-2">
              @if($hat === 'mobile')
                <form method="POST" action="{{ route('admin.facility-interest-leads.whatsapp', $lead) }}" target="_blank">@csrf
                  <button class="text-xs font-bold rounded-lg px-3 py-1.5 text-white" style="background:#16a34a;">💬 WhatsApp'tan gönder{{ filled($f->email) ? ' + mail' : '' }}</button>
                </form>
              @endif
              @if($hat !== 'mobile' || ! $lead->admin_whatsapp_at)
                <form method="POST" action="{{ route('admin.facility-interest-leads.islem', $lead) }}">@csrf
                  <button class="text-xs font-bold rounded-lg px-3 py-1.5 border border-gray-300 text-gray-700" title="{{ $hat === 'mobile' ? 'WhatsApp yerine telefonla görüştüyseniz' : 'Sabit hat: telefonla aradıktan sonra basın' }}">✔ İşlem yapıldı{{ filled($f->email) ? ' (mail gönder)' : '' }}</button>
                </form>
              @endif
              @if(! filled($f->email))<span class="text-[11px] text-gray-400">Kurumun maili yok — yalnız telefon/WhatsApp.</span>@endif
            </div>
          @endunless
        @endif
      </div>
      <form method="POST" action="{{ route('admin.facility-interest-leads.update', $lead) }}">
        @csrf @method('PUT')
        <select name="status" onchange="this.form.submit()" class="border rounded px-2 py-1 text-xs">
          @foreach(['yeni'=>'Yeni','iletisime_gecildi'=>'İletişime Geçildi','anlasmali_oldu'=>'Anlaşmalı Oldu','ilgilenmiyor'=>'İlgilenmiyor'] as $k=>$v)
            <option value="{{ $k }}" @selected($lead->status===$k)>{{ $v }}</option>
          @endforeach
        </select>
      </form>
    </div>
  @empty
    <div class="p-4 text-gray-400 text-sm">Kayıt yok.</div>
  @endforelse
</div>
<div class="mt-6">{{ $leads->links() }}</div>
@endsection
