@extends('layouts.brand')

@section('content')
<div class="max-w-md mx-auto px-4 py-12">
  <h1 class="text-2xl font-bold mb-2">Hesabınızı Tamamlayın</h1>
  <p class="text-gray-500 text-sm mb-6">Google hesabınızla bağlandık, son birkaç bilgi kaldı.</p>

  <form method="POST" action="{{ brand_route('family.google-complete.store') }}" class="bg-white p-6 rounded-xl shadow-sm space-y-4">
    @csrf

    <div class="flex items-center gap-3 bg-gray-50 rounded-lg px-3 py-2.5">
      @if($pending['avatar_url'] ?? null)
        <img src="{{ $pending['avatar_url'] }}" alt="" class="w-9 h-9 rounded-full">
      @endif
      <div>
        <div class="text-sm font-semibold text-gray-800">{{ $pending['name'] }}</div>
        <div class="text-xs text-gray-500">{{ $pending['email'] }}</div>
      </div>
    </div>

    <input type="text" name="phone" value="{{ old('phone') }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2 w-full">

    @if(aile_adi_kurum_gibi_mi($pending['name'] ?? ''))
      {{-- 10 Aralık 2026: Google hesabının adı bir kurum adına benziyor (örn. "... Huzurevi"); kurum yetkilileri kurum girişine yönlendirilir. --}}
      <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm">
        <div class="font-black text-gray-900">Bu hesap bir kuruma mı ait?</div>
        <p class="mt-1 text-gray-600">Burası <strong>aile</strong> hesabı içindir. Kurum yetkilisiyseniz kurumunuzu yönetmek için kurum girişini kullanın.</p>
        <a href="{{ brand_route('facility.login') }}" class="btn-primary mt-3 block text-center rounded-lg py-2.5 text-sm font-black">Kurum Girişi</a>
        <label class="mt-3 flex items-start gap-2 text-xs text-gray-700"><input type="checkbox" name="aileyim_onay" value="1" required class="mt-0.5"><span><strong>Kurum yetkilisi değilim, aile üyesiyim.</strong> Aile hesabıyla devam etmek istiyorum.</span></label>
      </div>
    @endif
    {{-- 18 Kasım 2026: kullanıcının kararı - şehir ve yaş zorunlu. --}}
    <label for="family-reg-city" class="sr-only">Şehir</label>
    <select id="family-reg-city" name="signup_city" required class="border rounded-lg px-3 py-2 w-full bg-white">
      <option value="">Şehriniz</option>
      @foreach(\App\Models\City::cachedAll() as $sehir)<option value="{{ $sehir->name }}" @selected(old('signup_city') === $sehir->name)>{{ $sehir->name }}</option>@endforeach
    </select>
    <label for="family-reg-age" class="sr-only">Yaşınız</label>
    <input type="number" id="family-reg-age" name="age" value="{{ old('age') }}" placeholder="Yaşınız" required min="18" max="100" inputmode="numeric" class="border rounded-lg px-3 py-2 w-full">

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

    <button class="btn-primary w-full py-2 rounded-lg font-semibold">Hesabı Tamamla</button>
  </form>
</div>

<script>
(function(){
  const checkbox = document.getElementById('consent-checkbox');
  const latInput = document.getElementById('signup_lat');
  const lngInput = document.getElementById('signup_lng');

})();
</script>
@include('themes._shared.partials.konum-gonderirken', ['lat' => 'signup_lat', 'lng' => 'signup_lng', 'not' => 'Size yakın seçenekleri gösterebilmemiz için konumunuz soruluyor (isteğe bağlı)…'])
@endsection
