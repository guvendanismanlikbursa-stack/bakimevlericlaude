@extends('admin.layout')
@section('title', 'Tur İstatistikleri')

@section('content')
{{-- 28 Aralık 2026 (kullanıcının talebi): turlu kurumların tur istatistiği. Kart düzeni, yatay kaydırma yok. --}}
<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;">
  <div>
    <h1 class="text-2xl font-bold">📊 Tur İstatistikleri</h1>
    <div style="font-size:13px;color:#6b7280;">Gerçek sayılar; botlar sayılmaz, kişi bilgisi tutulmaz. Kurumlar kendi turlarının rakamlarını panelde görür.</div>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:6px;">
    @foreach($gunler as $g)
      <a href="{{ request()->fullUrlWithQuery(['gun' => $g]) }}" style="border-radius:10px;padding:6px 12px;font-weight:800;font-size:13px;text-decoration:none;{{ $g === $gun ? 'background:#0369a1;color:#fff;' : 'background:#fff;color:#0f172a;border:1.5px solid #d6dde0;' }}">Son {{ $g }} gün</a>
    @endforeach
  </div>
</div>
@forelse($satirlar as $x)
  @php $r = $x['r']; $okul = $x['kurum']; @endphp
  <a href="{{ route('admin.tur-istatistikleri.show', ['slug' => $x['slug'], 'gun' => $gun]) }}" style="display:block;border-radius:14px;padding:14px 16px;border:1.5px solid #e5e7eb;background:#fff;color:#111827;text-decoration:none;margin-bottom:10px;">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;">
      <div style="min-width:0;">
        <div style="font-weight:900;font-size:16px;overflow-wrap:anywhere;">{{ $okul?->name ?? $x['slug'] }}</div>
        <div style="font-size:13px;color:#6b7280;">{{ $okul?->city?->name }}{{ $okul?->district ? ' / '.$okul->district : '' }}</div>
      </div>
      <div style="font-size:14px;color:#0f172a;display:flex;flex-wrap:wrap;gap:12px;">
        <span><b>{{ number_format($r['kisi'], 0, ',', '.') }}</b> kişi</span>
        <span>⏱ ort. gezme <b>{{ $r['ort_sn'] ? ($r['ort_sn'] >= 60 ? intdiv($r['ort_sn'], 60).' dk '.($r['ort_sn'] % 60).' sn' : $r['ort_sn'].' sn') : '–' }}</b></span>
        <span><b>{{ $r['ara'] + $r['whatsapp'] + $r['bilgi'] }}</b> turdan iletişim (📞 arama {{ $r['ara'] }} · 💬 WhatsApp {{ $r['whatsapp'] }} · ✉️ bilgi isteme {{ $r['bilgi'] }})</span>
      </div>
    </div>
    @if(count($r['odalar']))<div style="font-size:13px;color:#475569;margin-top:6px;overflow-wrap:anywhere;">En çok bakılan: {{ collect($r['odalar'])->take(3)->pluck('ad')->implode(', ') }}</div>@endif
  </a>
@empty
  <div style="color:#6b7280;">Henüz yayında tur yok.</div>
@endforelse
@endsection
