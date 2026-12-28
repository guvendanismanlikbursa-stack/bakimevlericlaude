@extends('admin.layout')
@section('title', 'Başvuru İncele')

@section('content')
<a href="{{ route('admin.claims.index') }}" class="text-sm text-gray-500">← Listeye dön</a>
<h1 class="text-2xl font-bold mt-2 mb-6">{{ $claim->facility?->name ?? 'Kurum kaydı bulunamadı' }} — Sahiplenme Başvurusu @if($claim->facility?->trashed()) <span style="font-size:11px;font-weight:600;color:#fff;background:#6b7280;border-radius:6px;padding:1px 6px;">Kurum silinmiş</span>@endif</h1>

<div class="grid md:grid-cols-2 gap-6">
  <div class="bg-white rounded-xl shadow-sm p-6">
    <h2 class="font-bold mb-3">Başvuran Bilgileri</h2>
    <p class="text-sm"><strong>Ad Soyad:</strong> {{ $claim->applicant_name }}</p>
    <p class="text-sm"><strong>E-posta:</strong> {{ $claim->applicant_email }}</p>
    <p class="text-sm"><strong>Telefon:</strong> {{ $claim->applicant_phone }}</p>
    <p class="text-sm mt-2"><strong>Not:</strong> {{ $claim->note ?: '-' }}</p>
    <p class="text-sm mt-2"><strong>Durum:</strong> {{ ['pending' => 'Bekliyor', 'approved' => 'Onaylandı', 'rejected' => 'Reddedildi'][$claim->status] ?? $claim->status }}</p>

    @if($claim->status === 'rejected')
      <div class="mt-3 p-3 rounded-lg bg-red-50 border border-red-100">
        <p class="text-xs font-semibold text-red-700 mb-1">Daha önce reddedildi{{ $claim->reviewed_at ? ' — '.$claim->reviewed_at->format('d.m.Y H:i') : '' }}</p>
        <p class="text-sm text-red-800">{{ $claim->admin_note ?: 'Red sebebi girilmemiş.' }}</p>
      </div>
    @endif

    <div class="mt-3 p-3 rounded-lg {{ $claim->distance_km !== null && $claim->distance_km > 50 ? 'bg-amber-50 border border-amber-200' : 'bg-gray-50' }}">
      <p class="text-xs font-semibold text-gray-500 mb-1">Konum (sahtecilik kontrolü)</p>
      @if($claim->applicant_city_name)
        <p class="text-sm">Başvuru anında yaklaşık konum: <strong>{{ $claim->applicant_city_name }}</strong></p>
        @if($claim->distance_km !== null)
          <p class="text-sm">Kurum adresine mesafe: <strong>{{ number_format($claim->distance_km, 1) }} km</strong>
            @if($claim->distance_km > 50) <span class="text-amber-700">— uzak, dikkatli inceleyin</span>@endif
          </p>
        @else
          <p class="text-xs text-gray-400">Kurumun kayıtlı koordinatı olmadığı için mesafe hesaplanamadı.</p>
        @endif
      @else
        <p class="text-xs text-gray-400">Başvuran konum izni vermemiş, veri yok.</p>
      @endif
    </div>

    @if($claim->status === 'pending' || $claim->status === 'rejected')
      <div class="flex gap-3 mt-6">
        <form method="POST" action="{{ route('admin.claims.approve', $claim) }}" onsubmit="return confirm('{{ $claim->status === 'rejected' ? 'Bu başvuru daha önce reddedilmişti. Şimdi onaylanırsa kurum hesabı otomatik oluşturulup e-posta gönderilecek. Emin misiniz?' : 'Onaylanırsa kurum hesabı otomatik oluşturulup e-posta gönderilecek. Emin misiniz?' }}');">
          @csrf
          <button class="bg-green-600 text-white px-5 py-2 rounded-lg font-semibold text-sm" @if(! $claim->document_path) disabled title="Önce evrak eklenmeli" @endif>{{ $claim->status === 'rejected' ? 'Yeniden Onayla' : 'Onayla' }}</button>
        </form>
        @if($claim->status === 'pending')
          <form method="POST" action="{{ route('admin.claims.reject', $claim) }}">
            @csrf
            <input type="text" name="admin_note" placeholder="Red sebebi (opsiyonel)" class="border rounded-lg px-3 py-2 text-sm">
            <button class="bg-red-600 text-white px-5 py-2 rounded-lg font-semibold text-sm">Reddet</button>
          </form>
        @endif
      </div>
    @endif
  </div>

  <div class="bg-white rounded-xl shadow-sm p-6">
    <h2 class="font-bold mb-3">Yüklenen Evrak</h2>
    @if($claim->document_path)
      <img src="{{ route('admin.documents.show', ['type' => 'claim', 'id' => $claim->id]) }}" class="rounded-lg w-full">
    @else
      {{-- 13 Agustos 2026: kullanicinin talebi - belge basvuru aninda
           zorunlu degil artik; henuz yoksa admin WhatsApp/e-posta ile
           gelen belgeyi buradan kurum adina yukleyebilir. 24 saat icinde
           hic eklenmezse basvuru otomatik silinir (bkz.
           App\Console\Commands\ExpireUndocumentedClaims). --}}
      <div class="rounded-lg bg-amber-50 border border-amber-200 p-4 text-sm text-amber-800 mb-4">
        Bu başvuruda henüz evrak yok. Başvuru sahibi belgeyi WhatsApp/e-posta ile gönderdiyse aşağıdan siz ekleyebilirsiniz.
        <strong>24 saat içinde evrak eklenmezse başvuru otomatik olarak silinir.</strong>
      </div>
      <form method="POST" action="{{ route('admin.claims.upload-document', $claim) }}" enctype="multipart/form-data" class="flex gap-2">
        @csrf
        <input type="file" name="document" accept="image/*" required class="border rounded-lg px-3 py-2 text-sm flex-1">
        <button class="bg-gray-900 text-white px-4 py-2 rounded-lg text-sm font-semibold">Evrak Ekle</button>
      </form>
    @endif
  </div>
</div>
@endsection
