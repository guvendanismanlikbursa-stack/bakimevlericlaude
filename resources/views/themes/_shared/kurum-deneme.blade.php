@extends('layouts.brand')
@section('title', 'Kurum Paneli - Ücretsiz Deneme')
@push('head')<meta name="robots" content="noindex, nofollow">@endpush

@section('content')
@php $primary = current_brand()['primary_color']; @endphp
{{-- 6 Aralık 2026 (ücretsiz deneme planı): kuruma özel bağlantının açtığı sayfa, bkz. Public\KurumDenemeController. --}}
<div class="max-w-xl mx-auto px-4 py-12">
  @if(!empty($iptal))
    <div class="bg-white rounded-xl shadow-sm p-8 text-center">
      <h1 class="text-xl font-black text-gray-950 mb-2">Bildirimler kapatıldı</h1>
      <p class="text-sm text-gray-600">{{ $facility->name }} için aile talebi e-postaları artık gönderilmeyecek.</p>
    </div>
  @elseif($gecersiz)
    <div class="bg-white rounded-xl shadow-sm p-8 text-center">
      <h1 class="text-xl font-black text-gray-950 mb-2">Bu bağlantı geçersiz ya da süresi dolmuş</h1>
      <p class="text-sm text-gray-600 mb-6">Bağlantı daha önce kullanılmış olabilir. Hesabınız açıldıysa kurum panelinden giriş yapabilirsiniz.</p>
      <a href="{{ brand_route('facility.login') }}" class="inline-block rounded-lg px-6 py-3 text-sm font-black text-white" style="background: {{ $primary }};">Kurum Paneline Giriş</a>
    </div>
  @else
    <div class="rounded-xl p-6 text-white mb-6" style="background: linear-gradient(135deg, {{ $primary }}, {{ $primary }}cc);">
      <div class="text-sm text-white/80">{{ $facility->name }}</div>
      <h1 class="text-2xl font-black mt-1">{{ $bekleyen }} aile kurumunuzdan bilgi istedi</h1>
      <p class="text-sm text-white/90 mt-2">{{ trim(($facility->district ? $facility->district.', ' : '').($facility->city->name ?? ''), ', ') }} bölgesinden gelen talepleri görmek için 7 günlük ücretsiz denemeyi başlatın. Ödeme bilgisi istenmez.</p>
    </div>

    @if($hesap)
      <div class="bg-white rounded-xl shadow-sm p-6 text-center">
        <p class="text-sm text-gray-700 mb-5">Kurumunuzun panel hesabı zaten açık. Giriş yaptıktan sonra <strong>Aile Talepleri</strong> sayfasından talepleri görebilirsiniz.</p>
        <a href="{{ brand_route('facility.login') }}" class="inline-block rounded-lg px-6 py-3 text-sm font-black text-white" style="background: {{ $primary }};">Kurum Paneline Giriş</a>
      </div>
    @else
      <form method="POST" action="{{ brand_route('kurum-deneme.store', $token) }}" class="bg-white rounded-xl shadow-sm p-6 space-y-3">
        @csrf
        <h2 class="font-black text-gray-950">Panel hesabınızı oluşturun</h2>
        @if($errors->any())
          <div class="rounded-lg bg-red-50 text-red-700 text-sm p-3">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif
        <input type="text" name="name" value="{{ old('name') }}" placeholder="Adınız soyadınız (kurum yetkilisi)" required class="border rounded-lg px-3 py-2 w-full">
        <input type="tel" name="phone" value="{{ old('phone') }}" placeholder="Cep telefonunuz" required class="border rounded-lg px-3 py-2 w-full">
        <input type="email" name="email" value="{{ old('email', $davet->kanal === 'mail' ? $facility->email : '') }}" placeholder="E-posta adresiniz" required class="border rounded-lg px-3 py-2 w-full">
        <input type="password" name="password" placeholder="Şifre (en az 8 karakter)" required minlength="8" class="border rounded-lg px-3 py-2 w-full">
        <input type="password" name="password_confirmation" placeholder="Şifre tekrar" required minlength="8" class="border rounded-lg px-3 py-2 w-full">
        <label class="flex items-start gap-2 text-xs text-gray-600">
          <input type="checkbox" name="kvkk" value="1" required class="mt-0.5" @checked(old('kvkk'))>
          <span><a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" target="_blank" class="underline">KVKK aydınlatma metnini</a> okudum; kurumum adına panel hesabı açmaya yetkiliyim.</span>
        </label>
        <button class="w-full rounded-lg px-6 py-3 text-sm font-black text-white" style="background: {{ $primary }};">Ücretsiz Denemeyi Başlat</button>
        <p class="text-xs text-gray-500">Deneme süresinde talepleri ailenin adı ve telefonuyla birlikte görür, aileye doğrudan ulaşırsınız.</p>
      </form>
    @endif
  @endif
</div>
@endsection
