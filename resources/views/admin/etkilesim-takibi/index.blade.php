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
    <div style="font-size:13px;color:#374151;margin-top:4px;">Bu kişinin {{ $kurumSayisi }} kurumla toplam {{ $toplam }} kaydı var.</div>
    <div style="margin-top:8px;"><a href="{{ $link(['telefon' => null, 'family_user_id' => null]) }}" style="{{ $btn }}">✕ Kişi süzgecini kaldır</a></div>
  </div>
@endif

{{-- 28 Aralık 2026 (kullanıcının talebi): kartlara basınca ilgili kayıtlar / kurumlar açılır. --}}
@php
  $secili = fn (bool $a, string $renk) => $a ? "border-color:{$renk};box-shadow:0 0 0 2px {$renk}33;" : '';
  $hepsiSecili = ! $f['cevapsiz'] && ! $f['geciken'] && ! $f['gonderilmedi'] && ! $kurumGorunumu;
@endphp
<div style="display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));margin-bottom:12px;">
  <a href="{{ $link(['cevapsiz' => null, 'geciken' => null, 'gonderilmedi' => null, 'gorunum' => null]) }}" style="{{ $kart }}text-decoration:none;{{ $secili($hepsiSecili, '#0d6e6a') }}"><span style="display:block;font-size:24px;font-weight:900;">{{ number_format($kayitSayisi, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">Kayıt</span></a>
  <a href="{{ $link(['cevapsiz' => 1, 'geciken' => null, 'gonderilmedi' => null, 'gorunum' => null]) }}" style="{{ $kart }}text-decoration:none;{{ $secili($f['cevapsiz'] && ! $kurumGorunumu, '#b45309') }}"><span style="display:block;font-size:24px;font-weight:900;color:#b45309;">{{ number_format($cevapsiz, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">Cevap bekleyen</span>
    <span style="display:block;font-size:11.5px;color:#6b7280;margin-top:3px;">Üye, deneme ve sahipli kurumlar</span></a>
  <a href="{{ $link(['geciken' => 1, 'cevapsiz' => null, 'gonderilmedi' => null, 'gorunum' => null]) }}" style="{{ $kart }}text-decoration:none;{{ $geciken ? 'background:#fef2f2;' : '' }}{{ $secili($f['geciken'] && ! $kurumGorunumu, '#dc2626') }}"><span style="display:block;font-size:24px;font-weight:900;color:#dc2626;">{{ number_format($geciken, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">{{ \App\Support\EtkilesimAkisi::GECIKME_SAAT }} saati geçen cevapsız</span></a>
  <a href="{{ $link(['gonderilmedi' => 1, 'cevapsiz' => null, 'geciken' => null, 'gorunum' => null]) }}" style="{{ $kart }}text-decoration:none;{{ $secili($f['gonderilmedi'] && ! $kurumGorunumu, '#7c2d12') }}"><span style="display:block;font-size:24px;font-weight:900;color:#7c2d12;">{{ number_format($gonderilmemis, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">Kuruma gönderilmemiş</span>
    <span style="display:block;font-size:11.5px;color:#6b7280;margin-top:3px;">Anlaşmalı ve ön kayıtlı kurumlar</span></a>
  <a href="{{ $link(['gorunum' => $kurumGorunumu ? null : 'kurumlar']) }}" style="{{ $kart }}text-decoration:none;{{ $secili($kurumGorunumu, '#1d4ed8') }}"><span style="display:block;font-size:24px;font-weight:900;color:#1d4ed8;">{{ number_format($kurumSayisi, 0, ',', '.') }}</span><span style="font-size:12.5px;font-weight:700;color:#6b7280;">Kurum {{ $kurumGorunumu ? '(liste açık)' : '' }}</span></a>
</div>
@if($f['cevapsiz'] || $f['geciken'] || $f['gonderilmedi'] || $kurumGorunumu)
  <p style="font-size:13px;color:#374151;margin:-4px 0 10px;">
    {{ $kurumGorunumu ? 'Kurumlar listeleniyor' : '' }}{{ $kurumGorunumu && ($f['cevapsiz'] || $f['geciken'] || $f['gonderilmedi']) ? ' · ' : '' }}{{ $f['geciken'] ? '48 saati geçen cevapsızlar' : ($f['cevapsiz'] ? 'Yalnız cevap bekleyenler' : ($f['gonderilmedi'] ? 'Kuruma henüz gönderilmemiş talepler' : '')) }}
    <a href="{{ $link(['cevapsiz' => null, 'geciken' => null, 'gonderilmedi' => null, 'gorunum' => null]) }}" style="font-weight:800;color:#0d6e6a;text-decoration:underline;margin-left:6px;">Tümünü göster</a>
  </p>
@endif

{{-- 28 Aralık 2026 (kullanıcının talebi): seçim yapılınca / yazmayı bırakınca liste kendiliğinden süzülür, "Süz" tuşu yok. --}}
<form method="GET" action="{{ route('admin.etkilesim-takibi.index') }}" id="js-etk-suzgec" style="{{ $kart }}margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
  @foreach(['tur', 'facility_id', 'telefon', 'family_user_id', 'cevapsiz', 'geciken', 'gonderilmedi'] as $gizli)
    @if(filled($f[$gizli]) && $f[$gizli] !== false)<input type="hidden" name="{{ $gizli }}" value="{{ $f[$gizli] === true ? 1 : $f[$gizli] }}">@endif
  @endforeach
  @if($kurumGorunumu)<input type="hidden" name="gorunum" value="kurumlar">@endif
  <input type="text" name="q" value="{{ $f['q'] }}" placeholder="Kurum adı, kişi adı veya telefon yazın" autocomplete="off" data-otomatik-ara style="{{ $giris }}flex:1 1 220px;">
  @unless($f['facility_id'] || $f['telefon'] || $f['family_user_id'])
    <select name="kurum_turu" onchange="this.form.submit()" style="{{ $giris }}">
      @foreach($kurumTurleri as $k => $e)<option value="{{ $k }}" @selected($f['kurum_turu'] === $k)>{{ $e }}</option>@endforeach
    </select>
  @endunless
  <select name="kanal" onchange="this.form.submit()" style="{{ $giris }}" title="Bilgi taleplerinin kuruma hangi yolla gönderildiği">
    <option value="">Gönderim kanalı: hepsi</option>
    @foreach(\App\Support\EtkilesimAkisi::KANALLAR as $k => $e)<option value="{{ $k }}" @selected($f['kanal'] === $k)>{{ $e }}</option>@endforeach
  </select>
  <select name="gun" onchange="this.form.submit()" style="{{ $giris }}">
    @foreach($gunler as $k => $e)<option value="{{ $k }}" @selected($f['gun'] === $k)>{{ $e }}</option>@endforeach
  </select>
  <p style="flex-basis:100%;margin:0;font-size:12px;color:#6b7280;">💬 WhatsApp: yöneticinin "WhatsApp'tan gönder" düğmesine bastığı kaydedilir; mesajın kuruma ulaştığı WhatsApp'tan doğrulanamaz. ✉️ Mail: gerçekten gönderilip gönderilmediği ve gitmediyse sebebi kaydedilir.</p>
</form>
<script>
(function () {
  var kutu = document.querySelector('#js-etk-suzgec [data-otomatik-ara]');
  if (!kutu) return;
  var ilk = kutu.value, zaman = null;
  kutu.addEventListener('input', function () {
    clearTimeout(zaman);
    var d = kutu.value.trim();
    if (d === ilk.trim() || (d.length > 0 && d.length < 2)) return;
    zaman = setTimeout(function () { kutu.form.submit(); }, 700);
  });
  // Sayfa yenilenince imleç yazının sonunda kalsın, yazmaya devam edilebilsin.
  if (ilk) { kutu.focus(); kutu.setSelectionRange(ilk.length, ilk.length); }
})();
</script>

<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;">
  <a href="{{ $link(['tur' => null]) }}" style="{{ $f['tur'] ? $btn : $btnAktif }}">Hepsi</a>
  @foreach($turler as $k => $e)
    @if($sayilar[$k] > 0 || $f['tur'] === $k)
      <a href="{{ $link(['tur' => $k]) }}" style="{{ $f['tur'] === $k ? $btnAktif : $btn }}">{{ $e }} <span style="opacity:.75;">{{ $sayilar[$k] }}</span></a>
    @endif
  @endforeach
</div>

@if($kurumGorunumu)
  @forelse($satirlar as $o)
    @php $k = $kurumlar[$o['facility_id']] ?? null; $d = \App\Support\EtkilesimAkisi::kurumDurumu($k); @endphp
    <div style="{{ $kart }}margin-bottom:8px;border-left:5px solid {{ $o['geciken'] ? '#dc2626' : ($o['cevapsiz'] ? '#f59e0b' : '#10b981') }};">
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <a href="{{ $link(['facility_id' => $o['facility_id'], 'gorunum' => null, 'cevapsiz' => null, 'geciken' => null, 'q' => null]) }}" style="font-weight:800;font-size:15px;color:#0d6e6a;text-decoration:underline;">🏫 {{ $k->name ?? ('#'.$o['facility_id']) }}</a>
        <span style="background:{{ $d['renk'] }};color:#fff;border-radius:999px;padding:0 7px;font-size:11px;font-weight:800;">{{ $d['etiket'] }}</span>
        <span style="color:#6b7280;font-size:13px;">Son: {{ $o['son']->format('d.m.Y H:i') }}</span>
      </div>
      <div style="display:flex;gap:6px 14px;flex-wrap:wrap;margin-top:6px;font-size:13.5px;">
        <span><strong>{{ $o['kayit'] }}</strong> kayıt</span>
        @if($o['cevapsiz'])<span style="color:#b45309;font-weight:800;">{{ $o['cevapsiz'] }} cevap bekliyor</span>@endif
        @if($o['geciken'])<span style="color:#dc2626;font-weight:800;">{{ $o['geciken'] }} tanesi 48 saati geçti</span>@endif
        <span style="color:#374151;">{{ collect($o['turler'])->map(fn ($n, $t) => trim(preg_replace('/^\S+\s/u', '', $turler[$t])).' '.$n)->implode(' · ') }}</span>
      </div>
    </div>
  @empty
    <div style="{{ $kart }}color:#6b7280;">Bu süzgeçlerle kurum bulunamadı.</div>
  @endforelse
@else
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
    {{-- 28 Aralık 2026 (kullanıcının talebi): aile ile kurum arasındaki akış baştan sona sırasıyla. --}}
    @if(count($s['akis'] ?? []) > 1 || collect($s['akis'] ?? [])->contains(fn ($a) => $a['kim'] !== 'Aile'))
      @php $kimRenk = ['Aile' => '#7c3aed', 'Kurum' => '#0d6e6a', 'Yönetici' => '#6b7280', 'Sonuç' => '#047857']; @endphp
      <div style="margin-top:8px;border-left:2px solid #e5e7eb;padding-left:10px;display:flex;flex-direction:column;gap:5px;">
        @foreach($s['akis'] as $a)
          <div style="font-size:13px;overflow-wrap:anywhere;">
            <span style="font-weight:800;color:{{ $kimRenk[$a['kim']] ?? '#374151' }};">{{ $a['kim'] }}</span>
            @if($a['zaman'])<span style="color:#6b7280;">· {{ $a['zaman']->format('d.m.Y H:i') }}</span>@endif
            <div style="color:#1f2937;white-space:pre-line;">{{ $a['metin'] }}</div>
          </div>
        @endforeach
      </div>
    @endif
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:6px;font-size:13px;">
      {{-- 28 Aralık 2026: kurum statüsüne göre - paneli olan kurumdan cevap beklenir, anlaşmalı / ön kayıtlıda gönderim durumu yazar. --}}
      @if($s['bekleyen'] === 'kurum')
        <span style="font-weight:800;color:#b45309;">⏳ Kurumun cevabı bekleniyor</span><span style="color:#374151;">({{ $s['durum'] }})</span>
      @elseif($s['gonderilmedi'])
        <span style="font-weight:800;color:#7c2d12;">{{ $s['kanal'] === 'basarisiz' ? $s['gonderim'] : '⚠️ Kuruma henüz gönderilmedi' }}</span><span style="color:#6b7280;">({{ $s['statu'] }} kurum; talebi yönetici gönderir, kurumdan cevap beklenmez)</span>
      @elseif($s['statu'] === 'Silinmiş')
        <span style="font-weight:800;color:#6b7280;">{{ $s['durum'] }}</span>
      @elseif($s['gonderim'] !== null && in_array($s['statu'], ['Anlaşmalı', 'Ön kayıtlı'], true))
        <span style="font-weight:800;color:{{ $s['kanal'] === 'eski' ? '#374151' : '#047857' }};">{{ $s['kanal'] ? '' : '📤 ' }}{{ $s['durum'] }}</span><span style="color:#6b7280;">({{ $s['statu'] }} kurum; cevap beklenmez)</span>
      @else
        <span style="font-weight:800;color:{{ $s['cevap'] === true ? '#047857' : '#374151' }};">{{ $s['durum'] }}</span>
      @endif
      @if($s['cevap_tarihi'])<span style="color:#6b7280;">· {{ $s['cevap_tarihi']->format('d.m.Y H:i') }} ({{ $s['tarih']->diffForHumans($s['cevap_tarihi'], ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }} sonra)</span>@endif
      @if($s['baglanti'])<a href="{{ $s['baglanti'] }}" style="{{ $btn }}padding:3px 9px;font-size:12px;">Ayrıntı →</a>@endif
    </div>
  </div>
@empty
  <div style="{{ $kart }}color:#6b7280;">Bu süzgeçlerle kayıt bulunamadı. Süreyi uzatmayı veya "Tüm kurumlar"ı seçmeyi deneyin.</div>
@endforelse
@endif

<div style="margin-top:12px;">{{ $satirlar->links() }}</div>
@endsection
