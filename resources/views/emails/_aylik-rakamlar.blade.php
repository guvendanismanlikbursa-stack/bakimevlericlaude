{{-- 9 Aralık 2026 (kullanıcı kararı): aylık kurum maillerinde sitenin sayaçlarından rakamlar. İfade "görüntülendi / arama yapıldı";
     "aile aradı" denmez. Parametreler: $rakamlar, $ayAdi, $siteAdi, $sahiplenBaglantisi --}}
@php $sayi = fn ($n) => number_format((int) $n, 0, ',', '.'); @endphp
<ul style="padding-left:18px;margin:12px 0;">
  <li style="margin-bottom:6px;">
    @if($rakamlar['goruntulenme_gecen_ay'] ?? false)
      Kurum sayfanız {{ $ayAdi }} ayında <a href="{{ $sahiplenBaglantisi }}" style="color:#1e6f5c;text-decoration:underline;"><strong>{{ $sayi($rakamlar['goruntulenme']) }} kez</strong></a> görüntülendi.
    @else
      Kurum sayfanız sitemizde bugüne kadar <a href="{{ $sahiplenBaglantisi }}" style="color:#1e6f5c;text-decoration:underline;"><strong>{{ $sayi($rakamlar['goruntulenme'] ?? 0) }} kez</strong></a> görüntülendi.
    @endif
  </li>
  @if(($rakamlar['liste_gosterim'] ?? 0) >= \App\Models\Facility::LISTE_GOSTERIM_ESIGI)
    <li style="margin-bottom:6px;">{{ $ayAdi }} ayında kurumunuz arama sonuçlarında ve listelerde <strong>{{ $sayi($rakamlar['liste_gosterim']) }} kez</strong> gösterildi. Üye kurumlar listelerde üst sıralarda yer alır.</li>
  @endif
  @if(($rakamlar['il_arama'] ?? 0) > 0 && ! empty($rakamlar['il_adi']))
    <li style="margin-bottom:6px;">{{ $ayAdi }} ayında sitemizde {{ $rakamlar['il_adi'] }} ilinde{{ ! empty($rakamlar['bolum_adi']) ? ' '.mb_strtolower($rakamlar['bolum_adi']).' için' : '' }} <strong>{{ $sayi($rakamlar['il_arama']) }} arama</strong> yapıldı.</li>
  @endif
  @if(($rakamlar['site_arama'] ?? 0) > 0)
    <li style="margin-bottom:6px;">{{ $ayAdi }} ayında {{ $siteAdi }} üzerinde toplam <strong>{{ $sayi($rakamlar['site_arama']) }} arama</strong> yapıldı.</li>
  @endif
</ul>
@if(($rakamlar['tiklama'] ?? 0) > 0)
  <p>{{ $ayAdi }} ayında {{ $rakamlar['tiklama'] }} ziyaretçi sizi aramak ya da size yazmak için sayfanızdaki "Ara / WhatsApp" düğmesine bastı. Kurumunuz sahiplenilmediği için telefon numaranız ziyaretçilere gösterilmiyor; bu kişiler size doğrudan ulaşamadı.</p>
@endif
