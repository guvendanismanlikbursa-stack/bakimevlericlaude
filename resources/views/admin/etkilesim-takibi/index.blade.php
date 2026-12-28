@extends('admin.layout')
@section('title', 'Etkileşim Takibi')

@section('content')
{{-- 28 Aralık 2026 (kullanıcının talebi): kurumlara gelen talep, randevu, soru, mesaj, yorum ve benzeri her kayıt tek akışta.
     Yalnız okuma; kart düzeni, yatay kaydırma yok. Kurum adına basınca o kurumun, telefona basınca o kişinin bütün geçmişi açılır. --}}
@php
  $turler = \App\Support\EtkilesimAkisi::TURLER;
  $btn = 'display:inline-block;border:1.5px solid #d6dde0;background:#fff;border-radius:10px;padding:5px 11px;font-weight:700;font-size:13px;text-decoration:none;color:#111827;white-space:nowrap;';
  $btnAktif = 'display:inline-block;border:1.5px solid #0d6e6a;background:#0d6e6a;border-radius:10px;padding:5px 11px;font-weight:700;font-size:13px;text-decoration:none;color:#fff;white-space:nowrap;';
  $kart = 'display:block;border-radius:14px;padding:12px 14px;border:1.5px solid #e5e7eb;background:#fff;color:#111827;';
  $giris = 'border:1.5px solid #d6dde0;border-radius:10px;padding:6px 10px;font-size:14px;max-width:100%;';
  $link = fn (array $degis) => route('admin.etkilesim-takibi.index', array_filter(array_merge(request()->except('page'), $degis), fn ($v) => $v !== null && $v !== ''));
  $kurumTurleri = ['calisan' => 'Birlikte çalıştıklarımız', 'uye' => 'Yalnız üyeler', 'deneme' => 'Denemede', 'sahipli' => 'Sahipli', 'anlasmali' => 'Anlaşmalı', 'hepsi' => 'Tüm kurumlar'];
  $gunler = [1 => 'Bugün', 7 => '7 gün', 30 => '30 gün', 90 => '90 gün', 365 => '1 yıl', 0 => 'Tümü'];
@endphp

<div style="margin-bottom:12px;">
  <h1 class="text-2xl font-bold">🔎 Etkileşim Takibi</h1>
  <p style="color:#6b7280;font-size:14px;margin-top:4px;">Kurumlara gelen bütün talepler, randevular, sorular, mesajlar, yorumlar ve başvurular tek listede, yeniden eskiye. Kurum adına basınca o kurumun, telefona basınca o kişinin bütün geçmişi açılır. Bu sayfa hiçbir kaydı değiştirmez.</p>
</div>

@if($kurum)
  @php $d = \App\Support\EtkilesimAkisi::kurumDurumu($kurumlar[$kurum->id] ?? (object) $kurum->getAttributes()); @endphp
  <div style="{{ $kart }}margin-bottom:12px;border-color:#0d6e6a;">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <strong style="font-size:17px;">{{ $kurum->name }}</strong>
      <span style="background:{{ $d['renk'] }};color:#fff;border-radius:999px;padding:2px 9px;font-size:12px;font-weight:800;">{{ $d['etiket'] }}</span>
      <span style="color:#6b7280;font-size:13px;">{{ $kurum->city->name ?? '' }}</span>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
      @if(Route::has('admin.facilities.edit'))<a href="{{ route('admin.facilities.edit', $kurum) }}" style="{{ $btn }}">✏️ Kurumu düzenle</a>@endif
      <a href="{{ $link(['facility_id' => null]) }}" style="{{ $btn }}">✕ Kurum süzgecini kaldır</a>
    </div>
  </div>
@endif
@if($f['telefon'] || $aile)
  <div style="{{ $kart }}margin-bottom:12px;border-color:#7c3aed;">
    <strong style="font-size:17px;">👤 {{ $aile->name ?? 'Kişi' }}</strong>
    <span style="color:#6b7280;font-size:14px;margin-left:6px;">{{ $f['telefon'] ?? ($aile->phone ?? '') }}</span>
    <div style="font-size:13px;color:#374151;margin-top:4px;">Bu kişinin {{ $kurumlar->count() }} kurumla toplam {{ $toplam }} kaydı var.</div>
    <div style="margin-top:8px;"><a href="{{ $link(['telefon' => null, 'family_user_id' => null]) }}" style="{{ $btn }}">✕ Kişi süzgecini kaldır</a></div>
  </div>
@endif

<div style="display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));margin-bottom:12px;">
  <div style="{{ $kart }}"><span style="display:block;font-size:24px;font-weight:900;">{{ number_format($toplam, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">Kayıt</span></div>
  <a href="{{ $link(['cevapsiz' => $f['cevapsiz'] ? null : 1]) }}" style="{{ $kart }}text-decoration:none;{{ $f['cevapsiz'] ? 'border-color:#b45309;' : '' }}"><span style="display:block;font-size:24px;font-weight:900;color:#b45309;">{{ number_format($cevapsiz, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">Cevap bekleyen {{ $f['cevapsiz'] ? '(süzülüyor)' : '' }}</span></a>
  <div style="{{ $kart }}{{ $geciken ? 'border-color:#dc2626;background:#fef2f2;' : '' }}"><span style="display:block;font-size:24px;font-weight:900;color:#dc2626;">{{ number_format($geciken, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">{{ \App\Support\EtkilesimAkisi::GECIKME_SAAT }} saati geçen cevapsız</span></div>
  <div style="{{ $kart }}"><span style="display:block;font-size:24px;font-weight:900;">{{ number_format($kurumlar->count(), 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">Kurum</span></div>
</div>

<form method="GET" action="{{ route('admin.etkilesim-takibi.index') }}" style="{{ $kart }}margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
  @foreach(['tur', 'facility_id', 'telefon', 'family_user_id', 'cevapsiz'] as $gizli)
    @if(filled($f[$gizli]))<input type="hidden" name="{{ $gizli }}" value="{{ $f[$gizli] }}">@endif
  @endforeach
  <input type="text" name="q" value="{{ $f['q'] }}" placeholder="Kurum adı, kişi adı veya telefon" style="{{ $giris }}flex:1 1 220px;">
  @unless($f['facility_id'] || $f['telefon'] || $f['family_user_id'])
    <select name="kurum_turu" style="{{ $giris }}">
      @foreach($kurumTurleri as $k => $e)<option value="{{ $k }}" @selected($f['kurum_turu'] === $k)>{{ $e }}</option>@endforeach
    </select>
  @endunless
  <select name="gun" style="{{ $giris }}">
    @foreach($gunler as $k => $e)<option value="{{ $k }}" @selected($f['gun'] === $k)>{{ $e }}</option>@endforeach
  </select>
  <button style="{{ $btnAktif }}border:0;cursor:pointer;">Süz</button>
</form>

<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;">
  <a href="{{ $link(['tur' => null]) }}" style="{{ $f['tur'] ? $btn : $btnAktif }}">Hepsi</a>
  @foreach($turler as $k => $e)
    @if($sayilar[$k] > 0 || $f['tur'] === $k)
      <a href="{{ $link(['tur' => $k]) }}" style="{{ $f['tur'] === $k ? $btnAktif : $btn }}">{{ $e }} <span style="opacity:.75;">{{ $sayilar[$k] }}</span></a>
    @endif
  @endforeach
  @if(! $f['facility_id'] && $f['tur'] !== 'kurum')
    <a href="{{ $link(['tur' => 'kurum']) }}" style="{{ $btn }}" title="Kurumların ve yöneticinin kurum kayıtlarında yaptığı değişiklikler">{{ $turler['kurum'] }}</a>
  @endif
</div>

@forelse($satirlar as $s)
  @php
    $k = $s['facility_id'] ? ($kurumlar[$s['facility_id']] ?? null) : null;
    $d = $s['facility_id'] ? \App\Support\EtkilesimAkisi::kurumDurumu($k) : null;
    $renk = $s['geciken'] ? '#dc2626' : ($s['cevap'] === false ? '#f59e0b' : ($s['cevap'] === true ? '#10b981' : '#d1d5db'));
  @endphp
  <div style="{{ $kart }}margin-bottom:8px;border-left:5px solid {{ $renk }};{{ $s['geciken'] ? 'background:#fff7f7;' : '' }}">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:13px;">
      <strong style="font-size:14px;">{{ $turler[$s['tur']] }}</strong>
      <span style="color:#6b7280;">{{ $s['tarih']->format('d.m.Y H:i') }} · {{ $s['tarih']->diffForHumans() }}</span>
      @if($s['geciken'])<span style="background:#dc2626;color:#fff;border-radius:999px;padding:1px 8px;font-weight:800;font-size:12px;">{{ \App\Support\EtkilesimAkisi::GECIKME_SAAT }} saati geçti</span>@endif
    </div>
    <div style="display:flex;gap:6px 14px;flex-wrap:wrap;margin-top:5px;font-size:14px;">
      @if($s['facility_id'])
        <span>🏫 <a href="{{ $link(['facility_id' => $s['facility_id'], 'telefon' => null, 'family_user_id' => null, 'page' => null]) }}" style="font-weight:800;color:#0d6e6a;text-decoration:underline;">{{ $k->name ?? ('#'.$s['facility_id']) }}</a>
          <span style="background:{{ $d['renk'] }};color:#fff;border-radius:999px;padding:0 7px;font-size:11px;font-weight:800;">{{ $d['etiket'] }}</span></span>
      @endif
      @if($s['kisi'] || $s['telefon'])
        <span>👤 {{ $s['kisi'] ?? '' }}
          @if($s['telefon'])<a href="{{ $link(['telefon' => $s['telefon'], 'facility_id' => null, 'family_user_id' => null, 'page' => null]) }}" style="font-weight:700;color:#7c3aed;text-decoration:underline;">{{ $s['telefon'] }}</a>@endif
        </span>
      @endif
    </div>
    @if($s['icerik'] !== '')
      <div style="margin-top:6px;font-size:14px;color:#1f2937;white-space:pre-line;overflow-wrap:anywhere;">{{ $s['icerik'] }}</div>
    @endif
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:6px;font-size:13px;">
      <span style="font-weight:800;color:{{ $s['cevap'] === false ? '#b45309' : ($s['cevap'] === true ? '#047857' : '#374151') }};">{{ $s['durum'] }}</span>
      @if($s['cevap_tarihi'])<span style="color:#6b7280;">· {{ $s['cevap_tarihi']->format('d.m.Y H:i') }} ({{ $s['tarih']->diffForHumans($s['cevap_tarihi'], ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }} sonra)</span>@endif
      @if($s['baglanti'])<a href="{{ $s['baglanti'] }}" style="{{ $btn }}padding:3px 9px;font-size:12px;">Ayrıntı →</a>@endif
    </div>
  </div>
@empty
  <div style="{{ $kart }}color:#6b7280;">Bu süzgeçlerle kayıt bulunamadı. Süreyi uzatmayı veya "Tüm kurumlar"ı seçmeyi deneyin.</div>
@endforelse

<div style="margin-top:12px;">{{ $satirlar->links() }}</div>
@endsection
