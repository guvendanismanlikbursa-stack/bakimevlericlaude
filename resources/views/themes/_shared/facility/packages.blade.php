@extends('layouts.brand')

@section('content')
@php
  $topupStatusLabels = ['pending' => 'Onay bekliyor', 'approved' => 'Onaylandı', 'rejected' => 'Reddedildi'];
@endphp
@include('themes._shared.partials.facility-panel-header', ['title' => 'Paketler', 'subtitle' => 'Üyelik paketinizi seçip dekont yükleyin; onaylanınca üyeliğiniz başlar.'])

<div class="{{ $membershipPackages->isNotEmpty() ? 'max-w-6xl' : 'max-w-4xl' }} mx-auto px-4 py-10">
  @if($membershipPackages->isNotEmpty())
    @include('themes._shared.facility._membership-packages')
  @endif
  {{-- 9 Aralık 2026 (kullanıcı kararı): talep başına bakiye paketleri kaldırıldı; banka bilgisi burada. --}}
  <div class="bg-white rounded-xl shadow-sm p-6 mb-10">
    <h2 class="font-bold mb-3">Banka Hesap Bilgileri</h2>
    <p class="text-sm text-gray-600">{{ $bankInfo['bank_name'] }} — {{ $bankInfo['account_holder'] }}</p>
    <p class="text-sm font-mono mt-1">{{ $bankInfo['iban'] }}</p>
    <p class="text-xs text-gray-400 mt-2">Ödeme havale/EFT ile yapılır. Seçtiğiniz paketin altındaki alana dekontu yükleyin; onaylanınca üyeliğiniz başlar.</p>
  </div>

  <h2 class="font-bold mb-3">Paket Taleplerim</h2>
  <div class="bg-white rounded-xl shadow-sm overflow-hidden">
    <table class="w-full text-sm">
      <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="p-3">Paket</th><th class="p-3">Tutar</th><th class="p-3">Durum</th><th class="p-3">Tarih</th></tr></thead>
      <tbody class="divide-y">
        @forelse($myTopups as $t)
          <tr>
            <td class="p-3">{{ $t->package_name_snapshot ?? $t->subscriptionPackage?->name ?? '—' }}</td>
            <td class="p-3">{{ number_format($t->amount,2,',','.') }}₺</td>
            <td class="p-3">{{ $topupStatusLabels[$t->status] ?? $t->status }}</td>
            <td class="p-3 text-gray-400">{{ $t->created_at->format('d.m.Y H:i') }}</td>
          </tr>
        @empty
          <tr><td class="p-3 text-gray-400" colspan="4">Henüz paket talebiniz yok.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
