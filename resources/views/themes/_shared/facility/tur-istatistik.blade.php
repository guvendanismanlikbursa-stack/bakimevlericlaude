@extends('layouts.brand')
@section('content')
@include('themes._shared.partials.facility-panel-header', ['title' => '360° Tur İstatistikleri'])

{{-- 31 Aralık 2026 (kullanıcının talebi): kurum paneli tur istatistikleri. Turu olan kurum kendi raporunu görür;
     turu olmayan kurum örnek görünümü, açıklamayı ve çekim talep düğmesini görür. Yatay kaydırma yok. --}}
<div class="max-w-5xl mx-auto px-4 py-8">
@if($turVar)
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;">
    <div style="min-width:0;">
      <div style="font-size:20px;font-weight:900;color:#0c4a6e;">📊 Turunuzun istatistiği</div>
      <div style="font-size:14px;color:#475569;margin-top:2px;">Ailelerin turunuzda en çok hangi bölümlere baktığı, ne kadar süre gezdiği ve kaç kişinin turu açtığı. <a href="/sanal-tur/{{ $facility->slug }}/" target="_blank" rel="noopener" style="color:#0369a1;font-weight:700;">Turu aç</a></div>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:6px;">
      @foreach($gunler as $g)
        <a href="{{ request()->fullUrlWithQuery(['gun' => $g]) }}" style="border-radius:10px;padding:6px 12px;font-weight:800;font-size:13px;text-decoration:none;{{ $g === $gun ? 'background:#0369a1;color:#fff;' : 'background:#fff;color:#0f172a;border:1.5px solid #d6dde0;' }}">Son {{ $g }} gün</a>
      @endforeach
    </div>
  </div>
  <div style="border-radius:16px;padding:18px;border:1.5px solid #e5e7eb;background:#fff;">
    @include('sanal-tur-rapor._ozet', ['r' => $r, 'kelime' => 'kurum', 'grafik' => true])
  </div>
@else
  @php
    // Örnek görünüm: "ÖRNEK GÖRÜNÜM" etiketli temsili rakamlar, bulanık gösterilir; gerçek veri değildir.
    $ornekSeri = [];
    foreach (range(29, 0) as $i) { $ornekSeri[now()->subDays($i)->toDateString()] = [3, 5, 4, 6, 8, 5, 7, 9, 6, 4, 7, 10, 8, 6, 9, 11, 7, 5, 8, 12, 9, 7, 10, 13, 8, 6, 11, 14, 10, 9][29 - $i]; }
    $ornek = ['gun' => 30, 'kisi' => 236, 'dis_site' => 0, 'ziyaret' => 284, 'ort_sn' => 194, 'ort_bolum' => 6.4, 'ara' => 9, 'whatsapp' => 14, 'bilgi' => 6,
      'odalar' => [['ad' => 'Bahçe', 'gorulme' => 212, 'ort_sn' => 41], ['ad' => 'Örnek oda', 'gorulme' => 187, 'ort_sn' => 36], ['ad' => 'Yemekhane', 'gorulme' => 154, 'ort_sn' => 28],
                   ['ad' => 'Ortak salon', 'gorulme' => 139, 'ort_sn' => 31], ['ad' => 'Fizik tedavi odası', 'gorulme' => 97, 'ort_sn' => 22]],
      'cikis' => [], 'cihaz' => ['mobil' => 171, 'masaustu' => 52, 'tablet' => 13], 'kaynak' => ['site' => 148, 'arama' => 61, 'dogrudan' => 27], 'seri' => $ornekSeri];
  @endphp
  <div style="padding:22px 24px;border-radius:18px;background:#f0f9ff;border:2px solid #7dd3fc;margin-bottom:16px;">
    <div style="font-size:21px;font-weight:900;color:#0c4a6e;">🌐 Kurumunuza 360° sanal tur eklediğinizde ailelerin kurumunuzu nasıl gezdiğini buradan görebilirsiniz</div>
    <div style="font-size:15px;color:#334155;margin-top:8px;line-height:1.6;">
      Aileler kurum sayfanızda "Sanal Turu Başlat" düğmesiyle odalarınızı, bahçenizi ve ortak alanlarınızı ziyarete gelmeden bölüm bölüm gezer. Bu sayfada şunları görürsünüz:
    </div>
    <ul style="list-style:disc;margin:10px 0 0;padding-left:20px;font-size:15px;color:#0f172a;line-height:1.8;">
      <li><b>Kaç kişinin</b> turunuzu açtığı ve günlere göre değişimi</li>
      <li>Ailelerin <b>en çok hangi bölümleri</b> incelediği</li>
      <li>Turda <b>ne kadar süre</b> kaldıkları ve kaç bölüm gezdikleri</li>
      <li>Turdan sizi kaç kişinin aradığı, WhatsApp'tan yazdığı veya bilgi istediği</li>
      <li>Telefondan mı bilgisayardan mı baktıkları, turu nereden açtıkları</li>
    </ul>
    @if($aileIstegi > 0)
      <div style="margin-top:12px;padding:10px 14px;border-radius:12px;background:#fffbeb;border:1px solid #fcd34d;font-size:15px;font-weight:800;color:#78350f;">🙋 Kurum sayfanızda şimdiden {{ number_format($aileIstegi, 0, ',', '.') }} aile "Bu kurumu 360° gezmek istiyorum" dedi.</div>
    @endif
    @if($talepVar)
      <div style="margin-top:16px;padding:12px 16px;border-radius:12px;background:#ecfdf5;border:1px solid #86efac;font-size:15px;font-weight:800;color:#065f46;">✓ Çekim talebiniz alındı. Ekibimiz sizi arayıp çekim gününü birlikte planlayacak.</div>
    @else
      <form method="POST" action="{{ brand_route('facility.tur-istatistik.talep') }}" style="margin-top:16px;">
        @csrf
        <button type="submit" style="padding:14px 24px;border-radius:14px;background:#0369a1;color:#fff;font-weight:900;font-size:17px;border:0;cursor:pointer;">🎥 360° Tur Çekimi Talep Et</button>
        <div style="font-size:13px;color:#475569;margin-top:6px;">Düğmeye bastığınızda sizi arayıp çekim gününü birlikte planlarız.</div>
      </form>
    @endif
    <div style="margin-top:12px;font-size:14px;"><a href="/sanal-tur/kalamis-yasli-bakim-dinlenme-evi-4/" target="_blank" rel="noopener" style="color:#0369a1;font-weight:800;">Örnek bir turu gezin ›</a></div>
  </div>
  <div style="position:relative;border-radius:16px;border:1.5px solid #e5e7eb;background:#fff;overflow:hidden;">
    <div style="position:absolute;top:12px;left:50%;transform:translateX(-50%);z-index:2;width:max-content;max-width:90%;text-align:center;padding:6px 14px;border-radius:999px;background:#0c4a6e;color:#fff;font-size:13px;font-weight:900;">ÖRNEK GÖRÜNÜM · turunuz eklenince sizin rakamlarınız görünür</div>
    <div aria-hidden="true" style="padding:52px 18px 18px;filter:blur(2.5px);opacity:.75;pointer-events:none;user-select:none;">
      @include('sanal-tur-rapor._ozet', ['r' => $ornek, 'kelime' => 'kurum', 'grafik' => true])
    </div>
  </div>
@endif
</div>
@endsection
