@extends('admin.layout')
@section('title', '360° Tur Talepleri')

@section('content')
{{-- 27 Aralık 2026 (kullanıcının talebi): kurum sayfasındaki "Bu kurumu 360° gezmek istiyorum" düğmesine basan ailelerin gerçek sayısı.
     Kart düzeni, yatay kaydırma yok; sınıflar yerine inline stil. --}}
@php
  $btn = 'display:inline-block;border:1.5px solid #d6dde0;background:#fff;border-radius:10px;padding:5px 11px;font-weight:700;font-size:13px;text-decoration:none;color:#111827;white-space:nowrap;';
  $kart = 'display:block;border-radius:14px;padding:14px 16px;border:1.5px solid #e5e7eb;background:#fff;color:#111827;';
  $sayi = 'display:block;font-size:24px;font-weight:900;line-height:1.1;';
  $etk = 'display:block;font-size:12.5px;font-weight:700;color:#6b7280;margin-top:4px;';
@endphp
<div style="margin-bottom:14px;">
  <h1 class="text-2xl font-bold">🌐 360° Tur Talepleri</h1>
  <p style="color:#6b7280;font-size:14px;margin-top:4px;">Turu olmayan kurumların sayfasında "Bu kurumu 360° gezmek istiyorum" düğmesine basan aileler. Aynı kişi aynı kurum için bir kez sayılır. Telefon bırakan aileler tur eklendiğinde aranmak istiyor; otomatik mesaj gitmez.</p>
</div>

<div style="display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:16px;">
  <div style="{{ $kart }}"><span style="{{ $sayi }}color:#0d6e6a;">{{ number_format($ozet['talep'], 0, ',', '.') }}</span><span style="{{ $etk }}">Toplam talep</span></div>
  <div style="{{ $kart }}"><span style="{{ $sayi }}">{{ number_format($ozet['okul'], 0, ',', '.') }}</span><span style="{{ $etk }}">Talep alan kurum</span></div>
  <div style="{{ $kart }}"><span style="{{ $sayi }}">{{ number_format($ozet['telefon'], 0, ',', '.') }}</span><span style="{{ $etk }}">Telefon bırakan aile</span></div>
  <div style="{{ $kart }}"><span style="{{ $sayi }}">{{ number_format($ozet['bu_ay'], 0, ',', '.') }}</span><span style="{{ $etk }}">Bu ay gelen talep</span></div>
</div>

{{-- 29 Aralık 2026 (kullanıcının talebi): kuruma giden maillerdeki "Kurumuma 360° sanal tur çektirmek istiyorum" düğmesine basan kurumlar. --}}
<div id="cekim-talepleri" style="{{ $kart }}margin-bottom:16px;border-color:#fbbf24;background:#fffbeb;">
  <div style="font-weight:900;font-size:17px;">🎥 Tur çektirmek isteyen kurumlar <span style="color:#b45309;">({{ $cekimler->count() }})</span></div>
  <div style="font-size:13px;color:#6b7280;margin-top:2px;">Kuruma giden maillerdeki "Kurumuma 360° sanal tur çektirmek istiyorum" düğmesine basan kurumlar. Kurumu arayıp çekim gününü planlayın.</div>
  @forelse($cekimler as $c)
    @php
      $ck = $cekimKurumlari[$c->facility_id] ?? null;
      $ckTur = $ck && is_file(public_path('sanal-tur/'.$ck->slug.'/index.html'));
      $kaynakAd = [
          'kurum-talep-davet' => 'Talep davet maili', 'kurum-yeni-talep' => 'Yeni talep maili', 'kurum-kilitli-talep' => 'Kilitli talep maili',
          'kurum-talep-ozet' => 'Talep özeti maili', 'kurum-aylik-ilgi' => 'Aylık ilgi maili', 'kurum-aylik-ziyaret' => 'Aylık ziyaret maili',
          'kurum-deneme-hatirlatma' => 'Deneme hatırlatma maili', 'kurum-mesaj' => 'Yönetici mesajı', 'kurum-yeni-yorum' => 'Yeni yorum maili', 'whatsapp-talep' => 'WhatsApp talep mesajı', 'davet-whatsapp' => 'Kurum daveti (WhatsApp)', 'teklif-whatsapp' => 'Teklif linki (WhatsApp)', 'panel-tur-istatistik' => 'Kurum paneli (Tur İstatistikleri)',
      ][$c->kaynak] ?? 'Mail / WhatsApp';
    @endphp
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;border-top:1px solid #fde68a;margin-top:10px;padding-top:10px;">
      <div style="min-width:0;">
        <div style="font-weight:900;font-size:15px;overflow-wrap:anywhere;">{{ $ck?->name ?? 'Silinmiş kurum #'.$c->facility_id }}</div>
        <div style="font-size:13px;color:#6b7280;">{{ $ck?->city?->name }}{{ $ck?->district ? ' / '.$ck->district : '' }} · {{ \Illuminate\Support\Carbon::parse($c->created_at)->format('d.m.Y H:i') }} · {{ $kaynakAd }}@if($c->tiklama > 1) · {{ $c->tiklama }} kez bastı@endif</div>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
        @if($ckTur)<span style="font-size:13px;font-weight:800;color:#166534;background:#dcfce7;border-radius:999px;padding:3px 10px;">Tur eklendi</span>@endif
        @if($ck?->phone)<a href="tel:{{ $ck->phone }}" style="{{ $btn }}">📞 {{ $ck->phone }}</a>@endif
        @if($ck)
          <a href="{{ brand_route('facilities.show', ['slug' => $ck->slug]) }}" target="_blank" rel="noopener" style="{{ $btn }}">Sayfa</a>
          <a href="{{ route('admin.facilities.edit', $ck) }}" style="{{ $btn }}">Düzenle</a>
          <a href="{{ route('admin.basit-tur.index', $ck) }}" style="{{ $btn }}">🌐 Tur Yükle</a>
        @endif
      </div>
    </div>
  @empty
    <div style="font-size:14px;color:#6b7280;margin-top:8px;">Henüz tur çekimi isteyen kurum yok.</div>
  @endforelse
</div>

<div style="font-weight:900;font-size:17px;margin:4px 0 10px;">🙋 Turu görmek isteyen aileler</div>
@forelse($gruplar as $g)
  @php
    $okul = $okullar[$g->facility_id] ?? null;
    $turVar = $okul && is_file(public_path('sanal-tur/'.$okul->slug.'/index.html'));
    $tels = $telefonlar[$g->facility_id] ?? collect();
  @endphp
  <div style="{{ $kart }}margin-bottom:10px;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;">
      <div style="min-width:0;">
        <div style="font-weight:900;font-size:16px;overflow-wrap:anywhere;">{{ $okul?->name ?? 'Silinmiş kurum #'.$g->facility_id }}</div>
        <div style="font-size:13px;color:#6b7280;">{{ $okul?->city?->name }}{{ $okul?->district ? ' / '.$okul->district : '' }} · son talep {{ \Illuminate\Support\Carbon::parse($g->son)->format('d.m.Y H:i') }}</div>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
        <span style="font-weight:900;font-size:18px;color:#0d6e6a;">{{ $g->toplam }} talep</span>
        @if($g->telefonlu > 0)<span style="font-size:13px;font-weight:800;color:#92400e;background:#fef3c7;border-radius:999px;padding:3px 10px;">📞 {{ $g->telefonlu }} telefon</span>@endif
        @if($turVar)<span style="font-size:13px;font-weight:800;color:#166534;background:#dcfce7;border-radius:999px;padding:3px 10px;">Tur eklendi</span>@endif
        @if($okul)
          <a href="{{ brand_route('facilities.show', ['slug' => $okul->slug]) }}" target="_blank" rel="noopener" style="{{ $btn }}">Sayfa</a>
          <a href="{{ route('admin.facilities.edit', $okul) }}" style="{{ $btn }}">Düzenle</a>
          <a href="{{ route('admin.basit-tur.index', $okul) }}" style="{{ $btn }}">🌐 Tur Yükle</a>
        @endif
      </div>
    </div>
    @if($tels->isNotEmpty())
      <details style="margin-top:8px;">
        <summary style="cursor:pointer;font-size:13px;font-weight:700;color:#374151;">Telefon bırakan aileler</summary>
        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
          @foreach($tels as $t)
            <a href="tel:{{ $t->telefon }}" style="{{ $btn }}">{{ $t->telefon }} <span style="color:#6b7280;font-weight:600;">· {{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d.m.Y') }}</span></a>
          @endforeach
        </div>
      </details>
    @endif
  </div>
@empty
  <div style="{{ $kart }}color:#6b7280;">Henüz tur talebi yok.</div>
@endforelse
@endsection
