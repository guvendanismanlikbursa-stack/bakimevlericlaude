@extends('admin.layout')
@section('title', 'Tur İstatistiği · '.($kurum?->name ?? $slug))

@section('content')
{{-- 28 Aralık 2026 (kullanıcının talebi): bir kurumun tur istatistiği; kurum paneliyle aynı rapor görünümü. --}}
<div style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:12px;">
  <div style="min-width:0;">
    <a href="{{ route('admin.tur-istatistikleri.index', ['gun' => $gun]) }}" style="font-size:13px;color:#0369a1;font-weight:700;text-decoration:none;">← Tüm turlar</a>
    <h1 class="text-2xl font-bold" style="overflow-wrap:anywhere;">{{ $kurum?->name ?? $slug }}</h1>
    <div style="font-size:13px;color:#6b7280;">{{ $kurum?->city?->name }}{{ $kurum?->district ? ' / '.$kurum->district : '' }} · <a href="/sanal-tur/{{ $slug }}/" target="_blank" rel="noopener" style="color:#0369a1;">Turu aç</a></div>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:6px;">
    @foreach($gunler as $g)
      <a href="{{ request()->fullUrlWithQuery(['gun' => $g]) }}" style="border-radius:10px;padding:6px 12px;font-weight:800;font-size:13px;text-decoration:none;{{ $g === $gun ? 'background:#0369a1;color:#fff;' : 'background:#fff;color:#0f172a;border:1.5px solid #d6dde0;' }}">Son {{ $g }} gün</a>
    @endforeach
  </div>
</div>
<div style="border-radius:14px;padding:16px;border:1.5px solid #e5e7eb;background:#fff;">
  @include('sanal-tur-rapor._ozet', ['r' => $r, 'kelime' => 'kurum', 'grafik' => true])
</div>
@endsection
