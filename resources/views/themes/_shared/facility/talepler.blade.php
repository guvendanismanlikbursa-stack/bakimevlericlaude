@extends('layouts.brand')
@section('content')
@php $primary = current_brand()['primary_color']; @endphp
@include('themes._shared.partials.facility-panel-header', ['title' => 'Aile Talepleri'])

{{-- 6 Aralık 2026 (ücretsiz deneme planı): bkz. Facility\TalepController. --}}
<div class="max-w-3xl mx-auto px-4 py-8">
  @if(session('success'))<div class="mb-4 rounded-lg bg-green-50 text-green-800 text-sm p-3">{{ session('success') }}</div>@endif

  @php $uye = $facility->is_broker_managed || $facility->isActiveSubscriber(); @endphp
  @if($facility->denemeIlkTalebiBekliyor() && !$uye)
    {{-- 15 Aralık 2026: denemede talep gelmedi, deneme ilk aile talebi / sorusu / yorumuna kadar uzatıldı. --}}
    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
      Ücretsiz denemeniz <strong>ilk aile talebi gelene kadar</strong> uzatıldı. İlk talep, soru ya da yorum geldiğinde denemeniz 5 gün daha sürer.
      <a href="{{ brand_route('facility.packages.index') }}" class="font-black underline">Üyelik paketleri</a>
    </div>
  @elseif($facility->isTrialActive() && !$uye)
    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
      Ücretsiz denemeniz <strong>{{ $facility->trial_ends_at->locale('tr')->translatedFormat('j F Y') }}</strong> tarihinde bitiyor
      ({{ max(1, (int) ceil(now()->diffInHours($facility->trial_ends_at) / 24)) }} gün kaldı). Üye olursanız yeni aile talepleri açık gelmeye devam eder.
      <a href="{{ brand_route('facility.packages.index') }}" class="font-black underline">Üyelik paketleri</a>
    </div>
  @elseif($kilit = $facility->talepKilidi())
    {{-- 9 Aralık 2026 (kullanıcı kararı - kilitli talep sayacı): kurum kaçırdığı aileleri sayıyla görür. --}}
    @php $kilitliSayi = $facility->kilitliTalepler()->count(); @endphp
    <div class="mb-5 rounded-xl border-2 p-4 text-sm text-gray-800" style="border-color: {{ $primary }}55; background: {{ $primary }}0d;">
      <div class="font-black text-base">🔒 {{ $kilit['sebep'] === 'uyelik' ? 'Üyeliğiniz' : 'Ücretsiz denemeniz' }} {{ $kilit['tarih']->locale('tr')->translatedFormat('j F Y') }} tarihinde bitti.</div>
      @if($kilitliSayi > 0)
        <p class="mt-1">O günden beri <strong>{{ $kilitliSayi }} aile</strong> size ulaşmak istedi. Ailelerin adını ve telefonunu görmek için üyeliğinizi {{ $kilit['sebep'] === 'uyelik' ? 'yenileyin' : 'başlatın' }}; üye olduğunuzda son 7 günde gelen talepler de açılır.</p>
      @else
        <p class="mt-1">Yeni gelen aile talepleri üyelikte açılır; üye olduğunuzda son 7 günde gelenler de açılır.</p>
      @endif
      <a href="{{ brand_route('facility.packages.index') }}" class="inline-block mt-3 rounded-lg px-4 py-2 text-xs font-black text-white" style="background: {{ $primary }};">{{ $kilit['sebep'] === 'uyelik' ? 'Üyeliği Yenile' : 'Üye Ol' }}</a>
    </div>
  @endif

  <div class="bg-white rounded-xl shadow-sm divide-y">
    @forelse($talepler as $t)
      @php $acik = $facility->talepAcikMi($t); @endphp
      <div class="p-5">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-1">
          <div class="font-black text-gray-900">{{ $acik ? $t->full_name : 'Bir aile' }}@if($t->benzer_kaynak_id) <span class="text-xs font-semibold text-gray-500">· bölgenizdeki kurumlara sordu</span>@endif</div>
          <span class="text-xs text-gray-400">{{ $t->created_at->format('d.m.Y H:i') }}</span>
        </div>
        @if($acik)
          @if(filled($t->message))
            <p class="text-sm text-gray-700 mt-1">{{ $t->message }}</p>
          @else
            <p class="text-sm text-gray-500 mt-1">Kurumunuz için bilgi ve fiyat talebinde bulundu.</p>
          @endif
          @php $tel = preg_replace('/\D+/', '', (string) $t->phone); $wa = strlen($tel) >= 10 ? '90'.substr($tel, -10) : null; @endphp
            <div class="flex gap-2 flex-wrap mt-3">
              <a href="tel:{{ $t->phone }}" class="rounded-lg px-4 py-2 text-xs font-black text-white" style="background: {{ $primary }};">📞 {{ $t->phone }}</a>
              @if($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="rounded-lg px-4 py-2 text-xs font-black text-white" style="background:#16a34a;">💬 WhatsApp</a>@endif
              @if($t->email)<a href="mailto:{{ $t->email }}" class="rounded-lg px-4 py-2 text-xs font-black border border-gray-200 text-gray-700">✉ {{ $t->email }}</a>@endif
            </div>
        @else
          {{-- 9 Aralık 2026: talebin konusu görünür (içindeki telefon gizli), ailenin adı ve telefonu üyelikte açılır. --}}
          @php $konu = \App\Support\KurumTalepBildirimi::talepMetni($t); @endphp
          @if($konu)<p class="text-sm text-gray-700 mt-1">"{{ $konu }}"</p>@endif
          <p class="text-sm text-gray-500 mt-1">🔒 Ailenin adı ve telefonu üyelikte açılır.</p>
        @endif
      </div>
    @empty
      <div class="p-6 text-sm text-gray-500">Henüz aile talebi yok.</div>
    @endforelse
  </div>
</div>
@endsection
