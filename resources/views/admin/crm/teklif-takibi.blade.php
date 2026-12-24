@extends('admin.layout')
@section('title', 'CRM - Teklif takibi')

@section('content')
{{-- 25 Aralık 2026: kullanıcının talebi - satıştan önceki pazarlama aşaması: hangi kuruma hangi
     hizmet teklif edildi, ne zaman, cevabı ne oldu. Kayıtlar CRM görüşme notlarından gelir.
     Inline stil: yeni Tailwind sınıfları FTP deploy'da derlenmiyor; geniş tablo yok (kart listesi). --}}
@php
  $H = \App\Models\FacilityMarketingNote::TEKLIF_HIZMETLERI;
  $C = \App\Models\FacilityMarketingNote::TEKLIF_CEVAPLARI;
  $renk = ['ilgilendi' => '#2563eb', 'dusunecek' => '#d97706', 'ilgilenmedi' => '#6b7280', 'satis' => '#16a34a'];
  $sekme = 'display:inline-flex;align-items:center;gap:6px;border:1.5px solid #e5e7eb;border-radius:12px;padding:7px 14px;font-size:14px;font-weight:700;text-decoration:none;background:#fff;color:#374151';
  $aktif = 'background:#111827;border-color:#111827;color:#fff';
@endphp

<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
  <div>
    <h1 class="text-2xl font-bold">CRM — Teklif takibi</h1>
    <div style="color:#6b7280;font-size:14px;">Görüşme notlarında "Teklif edilen hizmet" ya da "Kurumun cevabı" işaretlenen kayıtlar.</div>
  </div>
  <div style="display:flex;gap:6px;flex-wrap:wrap;">
    <a href="{{ route('admin.crm.index') }}" style="{{ $sekme }}">🏠 Kurumlar</a>
    <a href="{{ route('admin.crm.doctors') }}" style="{{ $sekme }}">🩺 Doktorlar</a>
    <a href="{{ route('admin.crm.offers') }}" style="{{ $sekme }};{{ $aktif }}">📋 Teklif takibi</a>
  </div>
</div>

<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
  @foreach($C as $ck => $cl)
    <div style="background:#fff;border-radius:14px;padding:10px 16px;box-shadow:0 1px 3px rgba(0,0,0,.06);min-width:130px;">
      <b style="display:block;font-size:22px;color:{{ $renk[$ck] }};">{{ number_format($sayilar[$ck] ?? 0, 0, ',', '.') }}</b>
      <span style="font-size:12.5px;color:#6b7280;font-weight:700;">{{ $cl }}</span>
    </div>
  @endforeach
</div>

<form method="GET" action="{{ route('admin.crm.offers') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:14px;">
  <select name="hizmet" style="border:1.5px solid #d6dde0;border-radius:10px;padding:7px 10px;font-size:14px;background:#fff;">
    <option value="">Tüm hizmetler</option>
    @foreach($H as $hk => $hl)<option value="{{ $hk }}" @selected($hizmet === $hk)>{{ $hl }}</option>@endforeach
  </select>
  <select name="cevap" style="border:1.5px solid #d6dde0;border-radius:10px;padding:7px 10px;font-size:14px;background:#fff;">
    <option value="">Tüm cevaplar</option>
    @foreach($C as $ck => $cl)<option value="{{ $ck }}" @selected($cevap === $ck)>{{ $cl }}</option>@endforeach
  </select>
  <button type="submit" style="border-radius:10px;padding:7px 14px;font-size:14px;font-weight:800;background:#111827;color:#fff;border:0;">Süz</button>
  @if($hizmet || $cevap)<a href="{{ route('admin.crm.offers') }}" style="font-size:13px;color:#6b7280;">Temizle</a>@endif
</form>

@forelse($notlar as $n)
  @php
    $f = $n->facility;
    $hizmetler = collect($n->teklif_hizmetleri ?? []);
    $yazar = $n->marketer?->name ? '🧑‍💼 '.$n->marketer->name : ($n->admin_id ? '🛡️ '.($n->admin?->name ?? 'Admin') : '—');
  @endphp
  <div style="background:#fff;border-radius:14px;box-shadow:0 1px 3px rgba(0,0,0,.07);padding:14px 16px;margin-bottom:10px;border-left:5px solid {{ $renk[$n->teklif_cevabi] ?? '#e5e7eb' }};">
    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;">
      <div style="min-width:0;">
        <div style="font-weight:800;font-size:15.5px;color:#111827;overflow-wrap:anywhere;">
          @if($f)<a href="{{ route('admin.crm.index', ['ara' => $f->name]) }}#k{{ $f->id }}" style="color:#111827;text-decoration:none;">{{ $f->name }}</a>@else Silinmiş kurum #{{ $n->facility_id }} @endif
          @if($f?->trashed())<span style="font-size:12px;color:#b91c1c;font-weight:700;"> (silinmiş)</span>@endif
        </div>
        <div style="font-size:12.5px;color:#6b7280;">{{ $f?->city?->name }} · {{ $n->created_at?->format('d.m.Y H:i') }} · {{ $yazar }}</div>
      </div>
      @if($n->teklif_cevabi)
        <span style="align-self:flex-start;font-size:12.5px;font-weight:800;border-radius:999px;padding:3px 11px;color:#fff;background:{{ $renk[$n->teklif_cevabi] ?? '#6b7280' }};">{{ $C[$n->teklif_cevabi] ?? $n->teklif_cevabi }}</span>
      @endif
    </div>
    <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;">
      @forelse($hizmetler as $h)<span style="font-size:12.5px;font-weight:700;border-radius:999px;padding:2px 9px;background:#f3f4f6;color:#374151;">{{ $H[$h] ?? $h }}</span>@empty<span style="font-size:12.5px;color:#9ca3af;">Hizmet seçilmemiş</span>@endforelse
    </div>
    @if($n->note)<div style="margin-top:6px;font-size:13.5px;color:#374151;overflow-wrap:anywhere;">{{ \Illuminate\Support\Str::limit($n->note, 300) }}</div>@endif
    @if($n->teklif_cevabi === 'satis' && $f && ! $f->trashed())
      <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap;">
        @foreach($hizmetler->filter(fn ($h) => isset(\App\Models\FacilityMarketingNote::SATIS_PLANI[$h])) as $h)
          <a href="{{ route('admin.site-sales.create', ['tur' => 'kurum', 'id' => $f->id, 'plan' => \App\Models\FacilityMarketingNote::SATIS_PLANI[$h]]) }}" style="font-size:12.5px;font-weight:800;border-radius:9px;padding:4px 10px;background:#16a34a;color:#fff;text-decoration:none;">➕ {{ $H[$h] }} satışını kaydet</a>
        @endforeach
        @if($hizmetler->contains('uyelik'))<span style="font-size:12.5px;color:#6b7280;align-self:center;">Üyelik satışı kurumun üyelik ekranından işlenir.</span>@endif
      </div>
    @endif
  </div>
@empty
  <div style="background:#fff;border-radius:14px;padding:20px;color:#6b7280;">Henüz teklif kaydı yok. CRM'de görüşme notu yazarken "Teklif edilen hizmet" ve "Kurumun cevabı" alanlarını işaretleyin.</div>
@endforelse

<div style="margin-top:12px;">{{ $notlar->links() }}</div>
@endsection
