{{-- 14 Aralık 2026 (kullanıcının talebi): aylık kurum mailleri ayrıntı listesi - kartın kutularından filtreli gelinir, 25'li sayfa.
     Satır içi stil (Tailwind FTP'de derlenmiyor); yatay kaydırma yok, satırlar dar ekranda alt alta kırılır. --}}
@extends('admin.layout')
@section('title', 'Kurum Mailleri')

@section('content')
@php
  $turAdi = ['aylik_ilgi' => 'Talep özeti', 'aylik_ziyaret' => 'Ziyaret özeti'];
  $renk = ['gonderilen' => '#0d6e6a', 'acan' => '#1d4ed8', 'tiklayan' => '#7c3aed', 'basvuran' => '#15803d', 'hata' => '#b91c1c'];
  $durumAdi = ['pending' => 'bekliyor', 'approved' => 'onaylandı', 'rejected' => 'reddedildi'];
@endphp
<div style="max-width:1100px;">
  <a href="{{ route('admin.dashboard') }}" style="font-size:13px;color:#0b5d8c;text-decoration:none;">← Genel Bakış</a>
  <h1 style="font-size:24px;font-weight:900;margin:6px 0 4px;color:#111827;">📧 Kurum Mailleri</h1>
  <p style="font-size:13px;color:#6b7280;margin:0 0 14px;">Her ayın 10'unda ön kayıtlı kurumlara giden aylık mailler. Açılma ölçümü yaklaşıktır; bazı kurumsal e-posta sistemleri (ör. Microsoft 365) bağlantıları güvenlik için kendiliğinden açar, bu da "tıkladı" görünebilir.</p>

  <form method="GET" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px;">
    <input type="hidden" name="filtre" value="{{ $filtre }}">
    <select name="ay" onchange="this.form.submit()" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;background:#fff;">
      @foreach($aylar as $a)
        <option value="{{ $a }}" @selected($a === $ay)>{{ \Illuminate\Support\Carbon::parse($a.'-01')->locale('tr')->translatedFormat('F Y') }} verisi</option>
      @endforeach
    </select>
    <input type="search" name="q" value="{{ $q }}" placeholder="Kurum adıyla ara" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;font-size:14px;flex:1 1 200px;min-width:0;">
    <button style="border:0;border-radius:10px;padding:9px 16px;font-size:14px;font-weight:800;background:#0b5d8c;color:#fff;cursor:pointer;">Ara</button>
  </form>

  <div style="display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:14px;">
    @foreach(\App\Http\Controllers\Admin\KurumMailController::FILTRELER as $f => $ad)
      <a href="{{ route('admin.kurum-mailleri.index', array_filter(['ay' => $ay, 'filtre' => $f, 'q' => $q])) }}"
         style="display:block;text-decoration:none;border-radius:12px;padding:10px 12px;background:#fff;border:2px solid {{ $filtre === $f ? $renk[$f] : '#e5e7eb' }};">
        <span style="display:block;font-size:22px;font-weight:900;line-height:1.1;color:{{ $renk[$f] }};">{{ number_format($sayilar[$f], 0, ',', '.') }}</span>
        <span style="display:block;font-size:12px;font-weight:700;color:#6b7280;margin-top:3px;">{{ $ad }}</span>
      </a>
    @endforeach
  </div>

  <div style="font-size:14px;font-weight:800;color:#111827;margin-bottom:8px;">
    {{ \App\Http\Controllers\Admin\KurumMailController::FILTRELER[$filtre] }}: {{ number_format($liste->total(), 0, ',', '.') }} kurum
    @if($liste->total() > 0)<span style="font-weight:600;color:#6b7280;">· {{ $liste->firstItem() }}–{{ $liste->lastItem() }} arası gösteriliyor</span>@endif
  </div>

  <div style="display:flex;flex-direction:column;gap:6px;">
    @forelse($liste as $k)
      @php
        $f = $k->facility;
        $bas = ($basvurular[$k->facility_id] ?? collect())->first();
        $sahiplendi = in_array($k->facility_id, $basvuranIdleri, true);
      @endphp
      <div style="padding:10px 12px;border-radius:12px;background:{{ $k->hata ? '#fff7f7' : '#fff' }};border:1px solid #e5e7eb;font-size:13.5px;">
        <div style="display:flex;flex-wrap:wrap;gap:4px 12px;align-items:baseline;">
          @if($f)
            <a href="{{ route('admin.facilities.edit', $k->facility_id) }}" style="font-weight:900;color:#111827;text-decoration:none;flex:1 1 260px;min-width:0;">{{ $f->name }}
              <span style="font-weight:600;color:#6b7280;">· {{ trim(($f->district ? $f->district.' / ' : '').($f->city->name ?? ''), ' /') }}</span></a>
          @else
            <span style="font-weight:900;color:#9ca3af;flex:1 1 260px;">Silinmiş kurum</span>
          @endif
          @if($f?->is_claimed)<span style="font-size:12px;font-weight:800;border-radius:999px;padding:2px 9px;background:#d1fae5;color:#065f46;">Sahiplenildi</span>@endif
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:4px 14px;margin-top:5px;color:#374151;">
          <span>{{ $turAdi[$k->tur] ?? $k->tur }} ({{ $k->tur === 'aylik_ilgi' ? $k->talep_sayisi.' talep' : $k->ziyaret_sayisi.' ziyaret' }})</span>
          <span style="color:#6b7280;">✉ {{ $k->email }}</span>
          @if($f?->phone)<span style="color:#6b7280;">☎ {{ $f->phone }}</span>@endif
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:4px 14px;margin-top:5px;font-weight:700;">
          @if($k->hata)
            <span style="color:#b91c1c;">Gönderilemedi: {{ \Illuminate\Support\Str::limit($k->hata, 120) }}</span>
          @else
            <span style="color:#0d6e6a;">Gönderildi {{ $k->gonderildi_at?->format('d.m H:i') }}</span>
            <span style="color:{{ $k->acildi_at ? '#1d4ed8' : '#9ca3af' }};">{{ $k->acildi_at ? '✓ Açtı '.$k->acildi_at->format('d.m H:i').($k->acilma_sayisi > 1 ? ' ('.$k->acilma_sayisi.' kez)' : '') : 'Açmadı' }}</span>
            <span style="color:{{ $k->tiklandi_at ? '#7c3aed' : '#9ca3af' }};">{{ $k->tiklandi_at ? '✓ Tıkladı '.$k->tiklandi_at->format('d.m H:i').($k->tiklama_sayisi > 1 ? ' ('.$k->tiklama_sayisi.' kez)' : '') : 'Tıklamadı' }}</span>
            @if($bas)
              <span style="color:#15803d;">✓ Sahiplenme başvurusu {{ $bas->created_at->format('d.m H:i') }} ({{ $durumAdi[$bas->status] ?? $bas->status }})</span>
            @elseif($sahiplendi)
              <span style="color:#15803d;">✓ Sahiplendi {{ $f?->claimed_at?->format('d.m H:i') }}</span>
            @endif
          @endif
        </div>
      </div>
    @empty
      <div style="padding:16px;border-radius:12px;background:#f9fafb;color:#6b7280;font-size:14px;">Bu filtrede kurum yok.</div>
    @endforelse
  </div>

  <div style="margin-top:16px;">{{ $liste->links() }}</div>
</div>
@endsection
