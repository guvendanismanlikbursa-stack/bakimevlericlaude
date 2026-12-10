@extends('layouts.brand')
{{-- 9 Kasım 2026 (SEO denetimi): giriş/kayıt/şifre sayfaları arama sonucunda çıkmaz. --}}
@section('robots_meta', 'noindex,follow')

@section('content')
<div class="max-w-md mx-auto px-4 py-12">
  <h1 class="text-2xl font-bold mb-2">Aile Hesabı Oluştur</h1>
  <p class="text-gray-500 text-sm mb-6">Ücretsizdir. Hesabınızla 3 sitemizde de giriş yapabilir, kurumlardan ücret bilgisi isteyebilirsiniz.</p>

  <a href="{{ brand_route('family.google-redirect') }}" class="w-full flex items-center justify-center gap-2 rounded-lg border border-gray-200 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 bg-white shadow-sm mb-4">
    <svg viewBox="0 0 24 24" class="w-4 h-4" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1Z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.99.66-2.26 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.85A10.99 10.99 0 0 0 12 23Z"/><path fill="#FBBC05" d="M5.84 14.1a6.6 6.6 0 0 1 0-4.2V7.05H2.18a11 11 0 0 0 0 9.9l3.66-2.85Z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1a10.99 10.99 0 0 0-9.82 6.05l3.66 2.85C6.71 7.3 9.14 5.38 12 5.38Z"/></svg>
    Google ile devam et
  </a>
  <div class="text-center text-[10px] text-gray-400 uppercase tracking-wider mb-4">veya e-posta ile</div>

  {{-- 10 Aralık 2026: kurum yetkilileri aile hesabı açmasın diye en üstte kurum girişine yönlendirilir. --}}
  <a href="{{ brand_route('facility.login') }}" class="mb-5 flex items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm">
    <span class="text-gray-700">🏢 <strong>Kurum yetkilisi misiniz?</strong></span><span class="font-black text-primary shrink-0">Kurum Girişi →</span>
  </a>
  <form method="POST" action="{{ brand_route('family.register.attempt') }}" id="family-register-form" class="bg-white p-6 rounded-xl shadow-sm space-y-4">
    @csrf
    @include('themes._shared.partials.honeypot')
    <label for="family-reg-name" class="sr-only">Ad Soyad</label>
    <input type="text" id="family-reg-name" name="name" value="{{ old('name') }}" placeholder="Ad Soyad" required class="border rounded-lg px-3 py-2 w-full">
    <label for="family-reg-email" class="sr-only">E-posta</label>
    <input type="email" id="family-reg-email" name="email" value="{{ old('email') }}" placeholder="E-posta" required class="border rounded-lg px-3 py-2 w-full">
    <label for="family-reg-phone" class="sr-only">Telefon</label>
    <input type="text" id="family-reg-phone" name="phone" value="{{ old('phone') }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-full">
    {{-- 18 Kasım 2026: kullanıcının kararı - şehir ve yaş zorunlu. --}}
    <label for="family-reg-city" class="sr-only">Şehir</label>
    @if(session('kurum_adi_uyarisi'))
      {{-- 10 Aralık 2026: ad bir kurum adına benziyorsa aile üyesi olduğunu onaylaması istenir (bkz. aile_adi_kurum_gibi_mi). --}}
      <label class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-gray-700"><input type="checkbox" name="aileyim_onay" value="1" required class="mt-0.5"><span><strong>Kurum yetkilisi değilim, aile üyesiyim.</strong> Kurum yetkilisiyseniz <a href="{{ brand_route('facility.login') }}" class="underline font-semibold">Kurum Girişi</a>'ni kullanın.</span></label>
    @endif
    <select id="family-reg-city" name="signup_city" required class="border rounded-lg px-3 py-2 w-full bg-white">
      <option value="">Şehriniz</option>
      @foreach(\App\Models\City::cachedAll() as $sehir)<option value="{{ $sehir->name }}" @selected(old('signup_city') === $sehir->name)>{{ $sehir->name }}</option>@endforeach
    </select>
    <label for="family-reg-age" class="sr-only">Yaşınız</label>
    <input type="number" id="family-reg-age" name="age" value="{{ old('age') }}" placeholder="Yaşınız" required min="18" max="100" inputmode="numeric" class="border rounded-lg px-3 py-2 w-full">
    <label for="family-reg-password" class="sr-only">Şifre</label>
    <input type="password" id="family-reg-password" name="password" placeholder="Şifre" required class="border rounded-lg px-3 py-2 w-full">
    <label for="family-reg-password-confirmation" class="sr-only">Şifre (tekrar)</label>
    <input type="password" id="family-reg-password-confirmation" name="password_confirmation" placeholder="Şifre (tekrar)" required class="border rounded-lg px-3 py-2 w-full">

    <input type="hidden" name="signup_lat" id="signup_lat">
    <input type="hidden" name="signup_lng" id="signup_lng">

    <label class="flex items-start gap-2 text-xs text-gray-600 leading-relaxed">
      <input type="checkbox" name="consent" id="consent-checkbox" required value="1" class="mt-0.5">
      <span>
        <a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" target="_blank" class="text-primary underline font-semibold">Açık Rıza Metni ve Kişisel Verilerin Korunması Aydınlatma Metni</a>'ni
        okudum, kişisel verilerimin (konum bilgim dahil) belirtilen amaçlarla işlenmesine
        açıkça rıza gösteriyorum. <span class="font-semibold">Bu kutuyu işaretlemek zorunludur.</span>
      </span>
    </label>

    <button class="btn-primary w-full py-2 rounded-lg font-semibold">Hesap Oluştur</button>
    <p id="location-note" class="text-xs text-gray-400 hidden">Konum izniniz alınıyor…</p>
  </form>
  <p class="text-sm text-gray-500 mt-4 text-center">Zaten hesabınız var mı? <a href="{{ brand_route('family.login') }}" class="text-primary font-semibold">Giriş yapın</a></p>
</div>

<script>
(function(){
  const checkbox = document.getElementById('consent-checkbox');
  const latInput = document.getElementById('signup_lat');
  const lngInput = document.getElementById('signup_lng');
  const note = document.getElementById('location-note');

})();
</script>
@include('themes._shared.partials.konum-gonderirken', ['lat' => 'signup_lat', 'lng' => 'signup_lng', 'bilgiId' => 'location-note', 'not' => 'Size yakın seçenekleri gösterebilmemiz için konumunuz soruluyor (isteğe bağlı)…'])
@endsection
