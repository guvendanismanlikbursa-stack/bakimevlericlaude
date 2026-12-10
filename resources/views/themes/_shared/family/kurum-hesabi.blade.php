{{-- 10 Aralık 2026: aile kaydında girilen telefon/e-posta bir kuruma ait çıkınca gösterilir; kurum aile hesabı açmak yerine kurumunu sahiplenir. --}}
@extends('layouts.brand')
@section('title', 'Kurum Hesabı Gerekli')
@section('robots_meta', 'noindex,nofollow')

@section('content')
<div class="max-w-md mx-auto px-4 py-12">
  <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
    <div class="text-3xl mb-2" aria-hidden="true">🏢</div>
    <h1 class="text-xl font-black mb-2 text-gray-900">Bu bilgiler bir kuruma ait</h1>
    <p class="text-sm text-gray-600 leading-relaxed">
      Girdiğiniz telefon numarası ya da e-posta sitemizde kayıtlı
      <strong>{{ $kurum->name }}</strong>@if($kurum->city) ({{ $kurum->city->name }})@endif kurumuna ait görünüyor.
      Kurumlar aile hesabı açamaz; kurumunuzun bilgilerini düzenlemek ve ailelerden gelen talepleri görmek için <strong>kurum hesabı</strong> gerekir.
    </p>

    @if(! $kurum->is_claimed)
      <a href="{{ brand_route('facility-claim.create', ['slug' => $kurum->slug]) }}" class="btn-primary mt-5 block text-center rounded-xl py-3 text-sm font-black">Bu kurumu sahiplen</a>
      <p class="mt-2 text-xs text-gray-500 text-center">Bilgileriniz sahiplenme formuna hazır olarak aktarıldı.</p>
    @else
      <a href="{{ brand_route('facility.login') }}" class="btn-primary mt-5 block text-center rounded-xl py-3 text-sm font-black">Kurum Girişi</a>
      <p class="mt-2 text-xs text-gray-500 text-center">Bu kurumun zaten bir hesabı var. Şifrenizi bilmiyorsanız <a href="{{ brand_route('facility.password.request') }}" class="underline">şifremi unuttum</a> ile yenileyebilirsiniz.</p>
    @endif

    <div class="mt-6 pt-4 border-t border-gray-100 text-xs text-gray-500">
      Kurum yetkilisi değil, aile üyesi misiniz? Numaranız ya da e-postanız yanlışlıkla bir kurum kaydında görünüyor olabilir.
      <a href="{{ brand_route('contact.create') }}" class="underline font-semibold">Bize yazın</a>, hemen düzeltelim.
    </div>
  </div>
</div>
@endsection
