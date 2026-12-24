@extends('admin.layout')
@section('title', 'Ücret ve Bilgi Talepleri')

@section('content')
<h1 class="text-2xl font-bold mb-2">Ücret ve Bilgi Talepleri</h1>
<p class="text-sm text-gray-500 mb-4">Ailelerin kurumlardan gönderdiği tüm ücret/bilgi taleplerinin tek listesi. Sahipli kurumların talepleri zaten doğrudan kurumun kendi paneline düşer — burada sadece görüntülenir, işlem yapılamaz.</p>

@include('admin.facility-interest-leads._deneme-ozeti')

{{-- 10 Aralık 2026 (kullanıcı isteği): sekmeler kısayol, altındaki filtreler birlikte çalışır; sekme sayıları filtrelere göre. --}}
<div class="flex gap-2 mb-3 flex-wrap">
  @foreach(['tumu' => 'Tümü', 'bekleyen' => 'Bekleyen', 'islem_yapildi' => 'İşlem Yapıldı', 'gercek' => '⭐ Gerçek talepler', 'benzer' => '🔁 Benzer kurum kopyaları', 'anlasmali' => 'Anlaşmalı', 'on_kayitli' => 'Ön Kayıtlı', 'sahipli' => 'Sahipli (salt görüntüleme)'] as $k => $label)
    <a href="{{ route('admin.fee-info-requests.index', array_filter($f, fn ($v) => filled($v)) + ['scope' => $k]) }}"
       class="px-4 py-2 rounded-lg text-sm font-semibold border {{ $scope === $k ? 'bg-gray-900 text-white border-gray-900' : 'bg-white text-gray-700 border-gray-200 hover:border-gray-400' }}">
      {{ $label }} <span class="opacity-70">({{ $sayilar[$k] }})</span>
    </a>
  @endforeach
</div>

@php
  $secKutu = 'w-full border border-gray-200 rounded-lg px-2 py-2 text-sm bg-white';
@endphp
<form method="GET" action="{{ route('admin.fee-info-requests.index') }}" class="bg-white rounded-xl shadow-sm p-3 mb-3" id="talep-filtre">
  <input type="hidden" name="scope" value="{{ $scope }}">
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:8px;">
    <div style="grid-column:1/-1;">
      <label class="block text-xs text-gray-500 mb-1">Ara (aile adı, telefon, e-posta, kurum adı, mesaj)</label>
      <input type="search" name="q" value="{{ $f['q'] }}" placeholder="Örn. Ayşe, 0532…, Huzur Evi" class="{{ $secKutu }}">
    </div>
    <div>
      <label class="block text-xs text-gray-500 mb-1">İl</label>
      <select name="il" class="{{ $secKutu }}">
        <option value="">Tüm iller</option>
        @foreach($iller as $il)<option value="{{ $il->id }}" @selected((int) $f['il'] === (int) $il->id)>{{ $il->name }}</option>@endforeach
      </select>
    </div>
    <div>
      <label class="block text-xs text-gray-500 mb-1">Tarih</label>
      <select name="tarih" class="{{ $secKutu }}" onchange="document.getElementById('ozel-tarih').style.display = this.value === 'ozel' ? 'grid' : 'none'">
        @foreach(['' => 'Tüm zamanlar', 'bugun' => 'Bugün', '7' => 'Son 7 gün', '30' => 'Son 30 gün', 'bu_ay' => 'Bu ay', 'gecen_ay' => 'Geçen ay', 'ozel' => 'İki tarih arası…'] as $v => $ad)
          <option value="{{ $v }}" @selected((string) $f['tarih'] === (string) $v)>{{ $ad }}</option>
        @endforeach
      </select>
    </div>
    <div id="ozel-tarih" style="grid-column:1/-1;display:{{ $f['tarih'] === 'ozel' ? 'grid' : 'none' }};grid-template-columns:1fr 1fr;gap:8px;">
      <div><label class="block text-xs text-gray-500 mb-1">Başlangıç</label><input type="date" name="bas" value="{{ $f['bas'] }}" class="{{ $secKutu }}"></div>
      <div><label class="block text-xs text-gray-500 mb-1">Bitiş</label><input type="date" name="bit" value="{{ $f['bit'] }}" class="{{ $secKutu }}"></div>
    </div>
    @php
      $secimler = [
      'islem' => ['Durum', ['' => 'Hepsi', 'bekleyen' => 'Bekleyen', 'yapildi' => 'İşlem yapıldı']],
      'kurum' => ['Kurum türü', ['' => 'Hepsi', 'anlasmali' => 'Anlaşmalı', 'on_kayitli' => 'Ön kayıtlı', 'sahipli' => 'Sahipli']],
      'talep' => ['Talep', ['' => 'Hepsi', 'gercek' => '⭐ Gerçek talep', 'benzer' => '🔁 Benzer kurum kopyası', 'teklif' => 'Teklif talebi']],
      'kaynak' => ['Nereden geldi', ['' => 'Hepsi', 'form' => 'Form', 'arama' => '📞 "Ara" düğmesi', 'whatsapp' => '💬 "WhatsApp" düğmesi', 'soru' => '❓ Soru Sor bölümü']],
      'durum' => ['Kurumun durumu', ['' => 'Hepsi', 'uye' => '★ Üye', 'deneme' => '⏳ Deneme sürüyor', 'mail_yok' => '✉ Kuruma mail gitmedi', 'tel_yok' => '📵 Cep telefonu yok / sabit hat']],
    ];
    @endphp
    @foreach($secimler as $ad => [$etiket, $secenekler])
      <div>
        <label class="block text-xs text-gray-500 mb-1">{{ $etiket }}</label>
        <select name="{{ $ad }}" class="{{ $secKutu }}">
          @foreach($secenekler as $v => $yazi)<option value="{{ $v }}" @selected((string) $f[$ad] === (string) $v)>{{ $yazi }}</option>@endforeach
        </select>
      </div>
    @endforeach
    <div class="flex items-end gap-2">
      <button class="flex-1 bg-gray-900 text-white rounded-lg px-3 py-2 text-sm font-semibold">Filtrele</button>
      @if($filtreVar)
        <a href="{{ route('admin.fee-info-requests.index', ['scope' => $scope]) }}" class="flex-1 text-center border border-gray-200 rounded-lg px-3 py-2 text-sm font-semibold text-gray-700">Temizle</a>
      @endif
    </div>
  </div>
</form>

{{-- 24 Aralık 2026 (kullanıcı isteği): illere göre talep sayıları; açılıp kapanan kutu, sayılar canlı (her açılışta hesaplanır). --}}
@php $ilT = $ilTablosu; $sayi = fn ($n) => number_format((int) $n, 0, ',', '.'); @endphp
<details class="bg-white rounded-xl shadow-sm mb-3" id="il-tablosu">
  <summary style="cursor:pointer;padding:12px 14px;font-weight:700;font-size:15px;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:8px;">
    <span>📍 İllere göre talepler <span style="font-weight:400;color:#6b7280;font-size:13px;">({{ $ilT['satirlar']->count() }} il · {{ $sayi($ilT['toplam']['gercek']) }} gerçek talep · {{ $sayi($ilT['toplam']['benzer']) }} benzer kurum kopyası)</span></span>
    <span style="color:#6b7280;font-size:13px;">Aç / Kapat ▾</span>
  </summary>
  <div style="padding:0 10px 12px;">
    <table style="width:100%;border-collapse:collapse;font-size:13px;table-layout:fixed;">
      <thead>
        <tr style="background:#f9fafb;color:#374151;text-align:right;">
          <th style="text-align:left;padding:7px 6px;width:26%;">İl</th>
          <th style="padding:7px 6px;">⭐ Gerçek</th>
          <th style="padding:7px 6px;">🔁 Benzer kurum</th>
          <th style="padding:7px 6px;">Son 30 gün</th>
          <th style="padding:7px 6px;">Son 7 gün</th>
          <th style="padding:7px 6px;">Bekleyen</th>
        </tr>
      </thead>
      <tbody>
        @forelse($ilT['satirlar'] as $r)
          <tr style="border-top:1px solid #f3f4f6;text-align:right;{{ (int) $f['il'] === (int) $r['id'] ? 'background:#eff6ff;' : '' }}">
            <td style="text-align:left;padding:6px;overflow-wrap:anywhere;">
              <a href="{{ route('admin.fee-info-requests.index', ['il' => $r['id']]) }}" style="color:#1d4ed8;font-weight:600;">{{ $r['ad'] }}</a>
            </td>
            <td style="padding:6px;font-weight:700;">{{ $sayi($r['gercek']) }}</td>
            <td style="padding:6px;">{{ $sayi($r['benzer']) }}</td>
            <td style="padding:6px;">{{ $sayi($r['g30']) }}</td>
            <td style="padding:6px;">{{ $sayi($r['g7']) }}</td>
            <td style="padding:6px;{{ $r['bekleyen'] ? 'color:#b45309;font-weight:700;' : '' }}">{{ $sayi($r['bekleyen']) }}</td>
          </tr>
        @empty
          <tr><td colspan="6" style="padding:10px;color:#6b7280;">Henüz talep yok.</td></tr>
        @endforelse
      </tbody>
      @if($ilT['satirlar']->isNotEmpty())
        <tfoot>
          <tr style="border-top:2px solid #e5e7eb;text-align:right;font-weight:700;background:#f9fafb;">
            <td style="text-align:left;padding:7px 6px;">Türkiye toplamı</td>
            <td style="padding:7px 6px;">{{ $sayi($ilT['toplam']['gercek']) }}</td>
            <td style="padding:7px 6px;">{{ $sayi($ilT['toplam']['benzer']) }}</td>
            <td style="padding:7px 6px;">{{ $sayi($ilT['toplam']['g30']) }}</td>
            <td style="padding:7px 6px;">{{ $sayi($ilT['toplam']['g7']) }}</td>
            <td style="padding:7px 6px;">{{ $sayi($ilT['toplam']['bekleyen']) }}</td>
          </tr>
        </tfoot>
      @endif
    </table>
    <p style="font-size:12px;color:#6b7280;margin-top:8px;">Gerçek: ailenin seçtiği kuruma gelen talep + teklif talebi. Benzer kurum: aynı talebin otomatik iletildiği benzer kurumlar. Son 30/7 gün gerçek talepleri sayar. Bekleyen: kuruma henüz iletilmemiş talepler (gerçek + benzer). İl adına tıklayınca liste o ile göre süzülür.</p>
  </div>
</details>
<p class="text-sm text-gray-600 mb-2"><strong>{{ number_format($items->total(), 0, ',', '.') }}</strong> talep bulundu{{ $filtreVar ? ' (filtreli)' : '' }}.</p>

{{-- 11 Ekim 2026: kullanicinin talebi - genis <table> yerine flex-wrap
     kart (bkz. admin/facilities/_results.blade.php ayni desen). --}}
<div class="bg-white rounded-xl shadow-sm divide-y divide-gray-100">
  @forelse($items as $r)
    @php
      $rozet = ['anlasmali' => ['🤝 Anlaşmalı', 'text-amber-700'], 'on_kayitli' => ['Ön Kayıtlı', 'text-gray-400'], 'sahipli' => ['✓ Sahipli', 'text-green-700']][$r['kurum_durumu']];
    @endphp
    <div class="p-4 flex flex-col gap-2" id="talep-{{ $r['tur'] }}-{{ $r['id'] }}">
      <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
          <div class="font-bold text-gray-900">@if($r['aile_uyesi'] ?? false)<span title="Giriş yapmış aile üyesi - öncelikli dönüş" style="background:#fef3c7;color:#92400e;border-radius:999px;padding:1px 8px;font-size:11px;font-weight:800;margin-right:4px;">⭐ Aile üyesi</span>@endif{{ $r['full_name'] }} <span class="font-normal text-gray-500">· {{ $r['phone'] }}@if($r['email']) · {{ $r['email'] }}@endif</span></div>
          <div class="text-xs text-gray-500 mt-0.5">
            {{ $r['kurum']->name }} ({{ $r['kurum']->city?->name }}) ·
            <span class="font-semibold {{ $rozet[1] }}">{{ $rozet[0] }}</span> ·
            {{ $r['tur'] === 'teklif' ? 'Teklif Talebi' : 'Kurum İlgi Talebi' }} ·
            {{ $r['created_at']->format('d.m.Y H:i') }}
            @if($r['tur'] === 'teklif' && ! empty($r['yazisma_var']))
              · <a href="{{ route('admin.offer-requests.messages', $r['id']) }}" class="font-semibold text-red-600 hover:underline">Yazışmayı İncele</a>
            @endif
          </div>
          @if($r['message'])<div class="text-xs text-gray-600 mt-1" title="{{ $r['message'] }}">{{ $r['message'] }}</div>@endif
          {{-- 7 Aralık 2026: gerçek talep / benzer kurum kopyası + ücretsiz deneme durumu (bkz. KurumTalepBildirimi). --}}
          @if($r['tur'] === 'ilgi')
            @php
              $l = $r['lead']; $f = $r['kurum'];
              $cip = 'font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;';
            @endphp
            <div class="flex flex-wrap items-center gap-1.5 mt-2">
              @if($l->source === 'arama')<span style="{{ $cip }}background:#dbeafe;color:#1e40af;">📞 "Ara" düğmesinden</span>
              @elseif($l->source === 'whatsapp')<span style="{{ $cip }}background:#dcfce7;color:#166534;">💬 "WhatsApp" düğmesinden</span>
              @elseif($l->source === 'soru')<span style="{{ $cip }}background:#fef3c7;color:#92400e;">❓ "Soru Sor" bölümünden</span>@endif
              @if($r['benzer'])
                <span style="{{ $cip }}background:#ede9fe;color:#5b21b6;" title="Aile asıl kuruma yazarken benzer kurumlara da sorulmasını istedi">🔁 Benzer kurum kopyası{{ $r['asil_kurum'] ? ' — asıl talep: '.$r['asil_kurum'] : '' }}</span>
              @else
                <span style="{{ $cip }}background:#dcfce7;color:#166534;">⭐ Gerçek talep — ailenin seçtiği kurum</span>
                @if($r['kopya_kurumlar'])
                  <span style="{{ $cip }}background:#f3f4f6;color:#374151;">+ {{ count($r['kopya_kurumlar']) }} benzer kuruma iletildi: {{ implode(', ', $r['kopya_kurumlar']) }}</span>
                {{-- 17 Aralık 2026: kopya yoksa sebebi (ailenin formdaki seçimi kaydediliyor). --}}
                @elseif($l->benzer_izni === false)
                  <span style="{{ $cip }}background:#fee2e2;color:#991b1b;">🚫 Aile benzer kurumlara iletilmesini istemedi</span>
                @elseif($l->benzer_izni === true)
                  <span style="{{ $cip }}background:#f3f4f6;color:#374151;">Aile benzer kurumlara iletilmesini istedi; uygun benzer kurum bulunamadı</span>
                @endif
              @endif
              @if($l->admin_whatsapp_at)<span style="{{ $cip }}background:#dcfce7;color:#166534;">💬 Deneme bağlantısı WhatsApp'tan {{ $l->admin_whatsapp_at->format('d.m H:i') }}</span>@endif
              @if($l->kurum_mail_at)<span style="{{ $cip }}background:#dbeafe;color:#1e40af;">✉ Kuruma mail gitti {{ $l->kurum_mail_at->format('d.m H:i') }}</span>
              @elseif($l->kurum_ozet_at)<span style="{{ $cip }}background:#dbeafe;color:#1e40af;">✉ Özet mailiyle gitti {{ $l->kurum_ozet_at->format('d.m H:i') }}</span>
              @elseif($l->kurum_mail_hata)<span style="{{ $cip }}background:#fee2e2;color:#991b1b;">✉ Mail gitmedi: {{ $l->kurum_mail_hata }}</span>
              @elseif($r['kurum_durumu'] === 'on_kayitli')<span style="{{ $cip }}background:#f3f4f6;color:#6b7280;">✉ Kuruma mail gitmedi{{ filled($f->email) ? '' : ' (kurumun maili yok)' }}</span>@endif
              @if($f->isActiveSubscriber())<span style="{{ $cip }}background:#d1fae5;color:#065f46;">★ Üye</span>
              @elseif($f->trial_started_at)<span style="{{ $cip }}background:#fef3c7;color:#92400e;">⏳ Deneme {{ $f->denemeIlkTalebiBekliyor() ? 'sürüyor (ilk talebe kadar uzatıldı)' : ($f->isTrialActive() ? 'sürüyor ('.$f->trial_ends_at->format('d.m').' bitiyor)' : 'bitti') }}</span>@endif
              @if($l->kurum_goruldu_at)<span style="{{ $cip }}background:#f3f4f6;color:#374151;">👁 Kurum panelde gördü</span>@endif
            </div>
          @endif
        </div>
        <div class="flex items-center gap-2 flex-wrap justify-end">
          @if($r['kurum_durumu'] === 'sahipli')
            <span class="text-xs text-gray-400 whitespace-nowrap">Kurumun kendi paneline gitti</span>
          @else
            @if($r['sent_to_facility_at'])
              <span class="text-xs font-semibold text-green-700 whitespace-nowrap">✓ İşlem yapıldı ({{ $r['sent_to_facility_at']->format('d.m.Y H:i') }})</span>
            @else
              <span class="text-xs font-semibold text-amber-600 whitespace-nowrap">Beklemede</span>
            @endif
            @php($kurumTelefonTuru = kayit_whatsapp_numarasi($r['kurum']) !== '' ? 'mobile' : classify_phone_type($r['kurum']->phone))
            @if($kurumTelefonTuru !== 'mobile')
              <span class="text-xs font-semibold text-red-600 whitespace-nowrap">
                @if($kurumTelefonTuru === 'landline') ☎️ Sabit hat, WhatsApp gönderilemez @else 📵 Geçerli telefon yok @endif
              </span>
            @else
              @php($denemeAkisi = $r['tur'] === 'ilgi' && $r['kurum_durumu'] === 'on_kayitli')
              <form method="POST" action="{{ route('admin.fee-info-requests.whatsapp', ['type' => $r['tur'], 'id' => $r['id']]) }}" class="inline" @if($denemeAkisi) target="_blank" @endif>
                @csrf
                <button class="text-green-700 text-sm font-semibold whitespace-nowrap" @if($denemeAkisi) title="Kuruma özel ücretsiz deneme bağlantısı gider (ailenin bilgisi yazılmaz); kurumun maili varsa aynı anda mail de gider" @endif>WhatsApp'tan Gönder{{ $denemeAkisi && filled($r['kurum']->email) ? ' + mail' : '' }}</button>
              </form>
            @endif
            @php($ilgiOnKayitli = $r['tur'] === 'ilgi' && $r['kurum_durumu'] === 'on_kayitli')
            @if(! $r['sent_to_facility_at'] || ($ilgiOnKayitli && filled($r['kurum']->email) && ! $r['lead']->kurum_mail_at && ! $r['lead']->kurum_ozet_at))
              <form method="POST" action="{{ route('admin.fee-info-requests.mark-handled', ['type' => $r['tur'], 'id' => $r['id']]) }}" class="inline" data-yer-koru>
                @csrf
                <button class="text-blue-700 text-sm font-semibold whitespace-nowrap">{{ $r['sent_to_facility_at'] ? '✉ Kuruma mail gönder' : 'İşlem Yapıldı' }}{{ ! $r['sent_to_facility_at'] && $ilgiOnKayitli && filled($r['kurum']->email) ? ' (mail gönder)' : '' }}</button>
              </form>
            @endif
            <form method="POST" action="{{ route('admin.fee-info-requests.destroy', ['type' => $r['tur'], 'id' => $r['id']]) }}" class="inline" data-yer-koru onsubmit="return confirm('Bu talep silinsin mi?');">
              @csrf @method('DELETE')
              <button class="text-red-600 text-sm font-semibold whitespace-nowrap">Sil</button>
            </form>
          @endif
        </div>
      </div>
    </div>
  @empty
    <div class="p-4 text-gray-400 text-sm">Kayıt yok.</div>
  @endforelse
</div>
<div class="mt-6">{{ $items->links() }}</div>

{{-- 10 Aralık 2026 (kullanıcı isteği): aşağıdaki bir talepte işlem yapınca sayfa yenilenince en üste atmasın.
     Gönderimden hemen önce kaydırma yeri saklanır, sayfa geri gelince aynı yere dönülür (1 dakika geçerli). --}}
<script>
(function () {
  var ANAHTAR = 'ucretBilgiTalepYeri';
  try {
    var kayit = JSON.parse(sessionStorage.getItem(ANAHTAR) || 'null');
    sessionStorage.removeItem(ANAHTAR);
    if (kayit && kayit.yol === location.pathname && Date.now() - kayit.zaman < 60000) {
      if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
      var don = function () { window.scrollTo(0, kayit.y); };
      don();
      window.addEventListener('load', don);
    }
  } catch (e) {}
  document.addEventListener('submit', function (e) {
    if (!e.target.hasAttribute('data-yer-koru') || e.defaultPrevented) return;
    try { sessionStorage.setItem(ANAHTAR, JSON.stringify({ yol: location.pathname, y: window.scrollY, zaman: Date.now() })); } catch (err) {}
  });
})();
</script>
@endsection
