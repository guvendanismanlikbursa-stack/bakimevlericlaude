{{-- 28 Aralık 2026 (kullanıcının talebi): tur istatistiği; kurum paneli ve admin aynı görünümü kullanır. Gerçek sayılar,
     kişi bilgisi yok. $r = SanalTurEkController::rapor(), $kelime = 'okul' / 'kurum'. Yatay kaydırma yok. --}}
@php
  $sure = fn ($s) => $s >= 60 ? intdiv($s, 60).' dk '.($s % 60).' sn' : $s.' sn';
  $sayi = fn ($n) => number_format($n, 0, ',', '.');
  $kutu = 'padding:12px 14px;border-radius:14px;background:#f8fafc;border:1px solid #e2e8f0;min-width:0;';
  $iletisim = $r['ara'] + $r['whatsapp'] + $r['bilgi'];
  $cihazAd = ['mobil' => '📱 Telefon', 'tablet' => '📱 Tablet', 'masaustu' => '💻 Bilgisayar'];
  $kaynakAd = ['site' => ucfirst($kelime).' sayfasından', 'arama' => 'Arama motorundan (Google vb.)', 'gomulu' => ucfirst($kelime).'un kendi internet sitesinden',
      'dogrudan' => 'Doğrudan bağlantıyla (WhatsApp, paylaşılan bağlantı)', 'diger' => 'Başka sitelerden'];
  if ($kelime === 'kurum') { $kaynakAd['gomulu'] = 'Kurumun kendi internet sitesinden'; }
  $oranlar = function (array $d, array $adlar) { $t = array_sum($d); return $t ? collect($d)->map(fn ($c, $k) => ['ad' => $adlar[$k] ?? $k, 'adet' => $c, 'yuzde' => (int) round($c * 100 / $t)])->values()->all() : []; };
@endphp
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;">
  <div style="{{ $kutu }}"><div style="font-size:24px;font-weight:900;color:#0c4a6e;">{{ $sayi($r['kisi']) }}</div><div style="font-size:13px;color:#475569;">kişi turu açtı</div></div>
  <div style="{{ $kutu }}"><div style="font-size:24px;font-weight:900;color:#0c4a6e;">{{ $r['ort_sn'] ? $sure($r['ort_sn']) : '–' }}</div><div style="font-size:13px;color:#475569;">ortalama gezme süresi</div></div>
  <div style="{{ $kutu }}"><div style="font-size:24px;font-weight:900;color:#0c4a6e;">{{ $r['ort_bolum'] ? str_replace('.', ',', (string) $r['ort_bolum']) : '–' }}</div><div style="font-size:13px;color:#475569;">bölüm gezildi (ortalama)</div></div>
  <div style="{{ $kutu }}"><div style="font-size:24px;font-weight:900;color:#166534;">{{ $sayi($iletisim) }}</div><div style="font-size:13px;color:#475569;">turdan iletişim<br><span style="font-size:12px;">📞 Arama {{ $r['ara'] }} · 💬 WhatsApp {{ $r['whatsapp'] }} · ✉️ Bilgi isteme {{ $r['bilgi'] }}</span></div></div>
</div>
@if($r['ziyaret'] === 0)
  <div style="font-size:13px;color:#6b7280;margin-top:8px;">Gezme süresi, cihaz ve nereden gelindiği bilgisi 28 Aralık 2026'dan itibaren toplanıyor; ziyaret geldikçe burada görünür.</div>
@endif

@if(! empty($grafik) && array_sum($r['seri']) > 0)
  @php $tepe = max(1, max($r['seri'])); $tarihler = array_keys($r['seri']); @endphp
  <div style="margin-top:16px;">
    <div style="font-size:14px;font-weight:900;color:#0f172a;">Günlük turu açan kişi</div>
    <div style="display:flex;gap:8px;margin-top:8px;">
      <div style="display:flex;flex-direction:column;justify-content:space-between;font-size:11px;color:#64748b;height:120px;text-align:right;">{{ $tepe }}<span>0</span></div>
      <div role="img" aria-label="Son {{ $r['gun'] }} günde günlük turu açan kişi sayısı" style="flex:1;min-width:0;display:flex;align-items:flex-end;gap:2px;height:120px;border-bottom:1px solid #cbd5e1;">
        @foreach($r['seri'] as $t => $v)
          <div title="{{ \Illuminate\Support\Carbon::parse($t)->format('d.m.Y') }}: {{ $v }} kişi" style="flex:1;min-width:0;height:100%;display:flex;align-items:flex-end;cursor:default;">
            <div style="width:100%;height:{{ $v ? max(3, round($v * 100 / $tepe)) : 0 }}%;background:#0369a1;border-radius:4px 4px 0 0;"></div>
          </div>
        @endforeach
      </div>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:11px;color:#64748b;margin-left:22px;margin-top:3px;">
      <span>{{ \Illuminate\Support\Carbon::parse($tarihler[0])->format('d.m') }}</span><span>{{ \Illuminate\Support\Carbon::parse(end($tarihler))->format('d.m') }}</span>
    </div>
    <details style="margin-top:6px;font-size:13px;"><summary style="cursor:pointer;color:#0369a1;font-weight:700;">Tablo olarak göster</summary>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:4px;margin-top:6px;">
        @foreach(array_reverse($r['seri'], true) as $t => $v)<div style="padding:4px 8px;border-radius:8px;background:#f8fafc;">{{ \Illuminate\Support\Carbon::parse($t)->format('d.m') }}: <b>{{ $v }}</b></div>@endforeach
      </div>
    </details>
  </div>
@endif

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;margin-top:16px;">
  <div style="min-width:0;">
    <div style="font-size:14px;font-weight:900;color:#0f172a;">En çok bakılan bölümler</div>
    @forelse(array_slice($r['odalar'], 0, 10) as $oda)
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:6px;padding:7px 10px;border-radius:10px;background:#f8fafc;font-size:14px;margin-top:6px;">
        <span style="font-weight:800;color:#0f172a;overflow-wrap:anywhere;">{{ $oda['ad'] }}</span>
        <span style="color:#475569;">{{ $oda['gorulme'] }} kez · ortalama {{ $sure($oda['ort_sn']) }}</span>
      </div>
    @empty
      <div style="font-size:14px;color:#6b7280;margin-top:6px;">Henüz bölüm bilgisi oluşmadı.</div>
    @endforelse
  </div>
  <div style="min-width:0;">
    @foreach([['Hangi cihazdan baktılar', $oranlar($r['cihaz'], $cihazAd)], ['Turu nereden açtılar', $oranlar($r['kaynak'], $kaynakAd)]] as [$baslik, $liste])
      <div style="font-size:14px;font-weight:900;color:#0f172a;{{ $loop->first ? '' : 'margin-top:14px;' }}">{{ $baslik }}</div>
      @forelse($liste as $s)
        <div style="margin-top:6px;font-size:13px;">
          <div style="display:flex;justify-content:space-between;gap:6px;"><span style="color:#0f172a;overflow-wrap:anywhere;">{{ $s['ad'] }}</span><span style="color:#475569;white-space:nowrap;">%{{ $s['yuzde'] }} ({{ $s['adet'] }})</span></div>
          <div style="height:6px;border-radius:4px;background:#e2e8f0;margin-top:3px;"><div style="height:6px;border-radius:4px;background:#0369a1;width:{{ max(2, $s['yuzde']) }}%;"></div></div>
        </div>
      @empty
        <div style="font-size:13px;color:#6b7280;margin-top:6px;">Henüz bilgi yok.</div>
      @endforelse
    @endforeach
    @if(count($r['cikis']))
      <div style="font-size:14px;font-weight:900;color:#0f172a;margin-top:14px;">Turu en çok kapattıkları bölüm</div>
      @foreach($r['cikis'] as $c)
        <div style="display:flex;justify-content:space-between;gap:6px;font-size:13px;margin-top:5px;"><span style="overflow-wrap:anywhere;">{{ $c['ad'] }}</span><span style="color:#475569;white-space:nowrap;">{{ $c['adet'] }} kez</span></div>
      @endforeach
      <div style="font-size:12px;color:#6b7280;margin-top:4px;">Çok kapatılan bölüm, turun son durağı olabilir ya da o bölüm ilgi çekmiyor olabilir.</div>
    @endif
  </div>
</div>
