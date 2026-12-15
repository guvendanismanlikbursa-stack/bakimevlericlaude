{{-- 6 Aralık 2026 (ücretsiz deneme planı 5. adım): deneme özeti + deneme kurumları; ödeme yapan kurum buradan üye yapılır. --}}
<div class="bg-white rounded-xl shadow-sm p-4 mb-4">
  <div class="font-bold text-gray-900 mb-3">Ücretsiz deneme özeti</div>
  <div class="grid grid-cols-2 md:grid-cols-3 gap-2 text-sm">
    @foreach([['Bağlantı giden kurum', $ozet['baglanti']], ['Denemeye başlayan', $ozet['baslayan']], ['Denemesi süren', $ozet['suren']], ['Denemesi biten', $ozet['biten']], ['Denemeden üye olan', $ozet['uye']], ['Benzer kuruma kopyalanan talep', $ozet['benzer']]] as [$ad, $sayi])
      <div class="rounded-lg bg-gray-50 p-3"><div class="text-xs text-gray-500">{{ $ad }}</div><div class="text-xl font-bold">{{ number_format($sayi, 0, ',', '.') }}</div></div>
    @endforeach
  </div>
  @if($denemeKurumlari->isNotEmpty())
    <details class="mt-3">
      <summary class="cursor-pointer text-sm font-semibold" style="color:#0b5d8c;">Deneme kurumları ({{ $denemeKurumlari->count() }}) — ödeme yapanı üye yap</summary>
      {{-- Paket fiyatları her açılışta Paketler ekranından okunur; fiyat orada güncellenince buraya kendiliğinden yansır. --}}
      <p class="text-xs text-gray-500 mt-2">Paket ücretleri <a href="{{ route('admin.packages.index') }}" class="underline" style="color:#0b5d8c;">Paketler</a> ekranından güncellenir; buradaki fiyatlar oradan gelir.</p>
      <div class="divide-y divide-gray-100 mt-2">
        @foreach($denemeKurumlari as $dk)
          <div class="py-2 flex items-center justify-between gap-2 flex-wrap text-sm">
            <div class="min-w-0">
              <a href="{{ route('admin.facilities.edit', $dk) }}" class="font-semibold hover:underline" style="color:#0b5d8c;">{{ $dk->name }}</a>
              <span class="text-xs text-gray-500">({{ $dk->city?->name }}) · deneme {{ $dk->trial_started_at->format('d.m') }}–{{ $dk->denemeIlkTalebiBekliyor() ? 'ilk talebe kadar' : $dk->trial_ends_at?->format('d.m') }}</span>
              @if($dk->isActiveSubscriber())
                <span style="font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;background:#d1fae5;color:#065f46;">★ Üye ({{ $dk->subscription_paid_until?->format('d.m.Y') }}'e kadar)</span>
              @elseif($dk->isTrialActive())
                <span style="font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;background:#fef3c7;color:#92400e;">⏳ Deneme sürüyor</span>
              @else
                <span style="font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;background:#f3f4f6;color:#374151;">Deneme bitti</span>
              @endif
            </div>
            @unless($dk->isActiveSubscriber() || $dk->is_broker_managed)
              <form method="POST" action="{{ route('admin.facility-interest-leads.uye-yap', $dk) }}" class="flex items-center gap-1 flex-wrap" onsubmit="return confirm('{{ addslashes($dk->name) }} ödeme alındı olarak üye yapılsın mı? Deneme kapanır, üyelik bugünden başlar.');">
                @csrf
                {{-- Kullanıcı kararı: yalnız güncel üyelik paketleri (Ekonomik / Standart / Premium); süre ve ücret paketten gelir. --}}
                <select name="package_id" required class="text-xs border rounded px-1 py-1">
                  <option value="">Paket seçin</option>
                  @foreach($paketler as $p)<option value="{{ $p->id }}">{{ $p->name }} — {{ number_format($p->price, 0, ',', '.') }} TL{{ $p->months ? ' / '.($p->months == 12 ? 'yıllık' : $p->months.' ay') : '' }}</option>@endforeach
                </select>
                <input type="number" name="amount" step="0.01" min="0" placeholder="Farklı ücret (TL)" title="Boş bırakılırsa paketin fiyatı yazılır" class="text-xs border rounded px-1 py-1 w-32">
                <button class="text-xs font-bold rounded-lg px-3 py-1.5 text-white" style="background:#047857;">★ Üye yap (ödeme alındı)</button>
              </form>
            @endunless
          </div>
        @endforeach
      </div>
    </details>
  @endif
</div>
