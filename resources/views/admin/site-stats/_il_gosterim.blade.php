{{--
  22 Aralık 2026: kullanıcının talebi - "Bursa'da sitemiz 24 saatte, 7 günde, ayda, 6 ayda Google'da şu kadar gösterilmiş".
  Veri: App\Support\IlGosterim (Search Console sayfa verisi, her sayfa kendi iline bağlanır).
--}}
@php
  $ig = $ilGosterim;
  $igSayi = fn ($n) => number_format((int) $n, 0, ',', '.');
  $igTh = 'padding:8px 6px;font-size:12px;font-weight:800;color:#6b7280;text-align:right;border-bottom:1.5px solid #e5e7eb;';
  $igTd = 'padding:7px 6px;font-size:13px;text-align:right;border-bottom:1px solid #f3f4f6;vertical-align:top;';
  $igHucre = function ($v) use ($igSayi) {
      if ($v === null) {
          return '<span style="color:#d1d5db;">–</span>';
      }

      return '<b style="color:#111827;">'.$igSayi($v['gos']).'</b><div style="font-size:11px;color:#6b7280;">'.$igSayi($v['tik']).' tık</div>';
  };
  $igSaat = fn (?string $k) => $k ? \Illuminate\Support\Carbon::createFromFormat('YmdH', $k)->format('d.m H:00') : null;
@endphp
<div style="background:#fff;border:1px solid #eef0f3;border-radius:14px;padding:18px 20px;margin-bottom:22px;box-shadow:0 1px 2px rgba(0,0,0,.04);" id="il-gosterim">
  <h2 style="font-size:17px;font-weight:800;color:#111827;margin:0 0 4px;">📍 Google'da İl İl Gösterim <span style="font-size:12px;font-weight:700;color:#6b7280;">(Search Console)</span></h2>
  <p style="font-size:12.5px;color:#6b7280;margin:0 0 12px;line-height:1.55;">
    Her ilin kurum, doktor ve il/ilçe sayfalarının Google aramasında kaç kez gösterildiği (büyük rakam) ve kaç kez tıklandığı.
    Google arayan kişinin ilini vermez; bu yüzden sayfa hangi ile aitse gösterim o ile yazılır.
    @if($ig['son'])Günlük dönemler <b>{{ \Illuminate\Support\Carbon::parse($ig['son'])->format('d.m.Y') }}</b> gününe kadar.@endif
    @if($ig['son24'] && $ig['son24']['bas'])"Son 24 saat": <b>{{ $igSaat($ig['son24']['bas']) }} – {{ $igSaat($ig['son24']['son']) }}</b> (Google'ın yayınladığı son saate kadar).@endif
    @if($ig['gun_sayisi'] > 0 && $ig['gun_sayisi'] < 180)<br><b style="color:#b45309;">6 aylık veri hâlâ Google'dan çekiliyor: şu an {{ $ig['gun_sayisi'] }} günlük veri var.</b>@endif
  </p>
  <form method="GET" action="{{ url()->current() }}#il-gosterim" style="display:flex;gap:6px;flex-wrap:wrap;margin:0 0 10px;">
    <input type="hidden" name="gun" value="{{ $gaGun }}">@if($gaSite !== 'hepsi')<input type="hidden" name="site" value="{{ $gaSite }}">@endif
    @if($gaBolum)<input type="hidden" name="bolum" value="{{ $gaBolum }}">@endif
    <select name="il" onchange="this.form.submit()" style="border:1px solid #d1d5db;border-radius:8px;padding:5px 8px;font-size:13px;">
      <option value="">Tüm iller</option>
      @foreach($gaIller as $il)<option value="{{ $il->id }}" @selected($gaIl === $il->id)>{{ $il->name }}</option>@endforeach
    </select>
  </form>
  @if(! $ig['son'] && ! $ig['son24'])
    <div style="font-size:13px;color:#9ca3af;">Henüz veri yok; ilk çekim tamamlanınca burada görünür.</div>
  @else
    @php $igIlk = array_slice($ig['satirlar'], 0, 15); $igKalan = array_slice($ig['satirlar'], 15); @endphp
    <table style="width:100%;border-collapse:collapse;">
      <thead><tr>
        <th style="{{ $igTh }}text-align:left;">İl</th>
        <th style="{{ $igTh }}">Son 24 saat</th>
        <th style="{{ $igTh }}">Son 7 gün</th>
        <th style="{{ $igTh }}">Son 1 ay</th>
        <th style="{{ $igTh }}">Son 6 ay</th>
      </tr></thead>
      <tbody>
        @forelse($igIlk as $r)
          <tr>
            <td style="{{ $igTd }}text-align:left;font-weight:700;">{{ $r['ad'] }}</td>
            <td style="{{ $igTd }}">{!! $igHucre($r['son24']) !!}</td>
            <td style="{{ $igTd }}">{!! $igHucre($r[7]) !!}</td>
            <td style="{{ $igTd }}">{!! $igHucre($r[30]) !!}</td>
            <td style="{{ $igTd }}">{!! $igHucre($r[180]) !!}</td>
          </tr>
        @empty
          <tr><td colspan="5" style="{{ $igTd }}text-align:left;color:#9ca3af;">Seçili il için veri yok.</td></tr>
        @endforelse
      </tbody>
      @if($igKalan)
        <tbody id="il-gosterim-kalan" style="display:none;">
          @foreach($igKalan as $r)
            <tr>
              <td style="{{ $igTd }}text-align:left;font-weight:700;">{{ $r['ad'] }}</td>
              <td style="{{ $igTd }}">{!! $igHucre($r['son24']) !!}</td>
              <td style="{{ $igTd }}">{!! $igHucre($r[7]) !!}</td>
              <td style="{{ $igTd }}">{!! $igHucre($r[30]) !!}</td>
              <td style="{{ $igTd }}">{!! $igHucre($r[180]) !!}</td>
            </tr>
          @endforeach
        </tbody>
      @endif
      <tbody>
        @if(! $gaIl)
          <tr style="background:#fafafa;">
            <td style="{{ $igTd }}text-align:left;color:#6b7280;">{{ $ig['il_disi']['ad'] }} <div style="font-size:11px;">anasayfa, rehber yazıları vb.</div></td>
            <td style="{{ $igTd }}">{!! $igHucre($ig['il_disi']['son24']) !!}</td>
            <td style="{{ $igTd }}">{!! $igHucre($ig['il_disi'][7]) !!}</td>
            <td style="{{ $igTd }}">{!! $igHucre($ig['il_disi'][30]) !!}</td>
            <td style="{{ $igTd }}">{!! $igHucre($ig['il_disi'][180]) !!}</td>
          </tr>
        @endif
        <tr style="background:#f0f9ff;">
          <td style="{{ $igTd }}text-align:left;font-weight:900;">{{ $gaIl ? 'Tüm iller toplamı' : 'Toplam' }}</td>
          <td style="{{ $igTd }}">{!! $igHucre($ig['toplam']['son24']) !!}</td>
          <td style="{{ $igTd }}">{!! $igHucre($ig['toplam'][7]) !!}</td>
          <td style="{{ $igTd }}">{!! $igHucre($ig['toplam'][30]) !!}</td>
          <td style="{{ $igTd }}">{!! $igHucre($ig['toplam'][180]) !!}</td>
        </tr>
      </tbody>
    </table>
    @if($igKalan)
      <button type="button" onclick="document.getElementById('il-gosterim-kalan').style.display='';this.remove();" style="margin-top:10px;border:1px solid #d1d5db;background:#fff;border-radius:8px;padding:6px 12px;font-size:12.5px;font-weight:800;color:#0b5d8c;cursor:pointer;">Tüm illeri göster ({{ count($igKalan) }} il daha)</button>
    @endif
    <p style="font-size:11.5px;color:#9ca3af;margin:10px 0 0;">Site: {{ $gaSite === 'hepsi' ? '3 site toplam' : $gaSite }} (sayfanın üstündeki site seçimine göre). İl seçimi aşağıdaki "En çok bakılan kurumlar" listesini de süzer.</p>
  @endif
</div>
