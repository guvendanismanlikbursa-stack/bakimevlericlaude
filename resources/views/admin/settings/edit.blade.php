@extends('admin.layout')
@section('title', 'Ayarlar')

@section('content')
<h1 class="text-2xl font-bold mb-6">Platform Ayarları</h1>
<p class="text-sm text-gray-500 mb-4">Bu ayarları 3 site ortak kullanır; banka hesapları site bazında ayrı ayrı tanımlanır.</p>

<form method="POST" action="{{ route('admin.settings.update') }}" class="bg-white rounded-xl shadow-sm p-6 grid md:grid-cols-2 gap-4 max-w-2xl">
  @csrf @method('PUT')

  <div class="md:col-span-2">
    <h2 class="text-lg font-bold mb-1">Banka Hesap Bilgileri (site bazında)</h2>
    <p class="text-sm text-gray-500 mb-4">Kurum panelindeki "Paketler" sayfasında (üyelik dekontu yüklenen yer), kurum sahibi hangi siteden erişiyorsa o sitenin banka hesabı gösterilir.</p>
  </div>
  @foreach($bankAccounts as $slug => $account)
    <div class="md:col-span-2 grid md:grid-cols-2 gap-4 border border-gray-100 rounded-lg p-4">
      <div class="md:col-span-2 font-semibold text-sm">{{ $account['label'] }}</div>
      <div class="md:col-span-2">
        <label class="text-sm font-medium">Banka Adı</label>
        <input type="text" name="bank_name_{{ $slug }}" value="{{ old('bank_name_'.$slug, $account['bank_name']) }}" required class="border rounded-lg px-3 py-2 w-full mt-1">
      </div>
      <div class="md:col-span-2">
        <label class="text-sm font-medium">Hesap Sahibi</label>
        <input type="text" name="bank_account_holder_{{ $slug }}" value="{{ old('bank_account_holder_'.$slug, $account['bank_account_holder']) }}" required class="border rounded-lg px-3 py-2 w-full mt-1">
      </div>
      <div class="md:col-span-2">
        <label class="text-sm font-medium">IBAN</label>
        <input type="text" name="bank_iban_{{ $slug }}" value="{{ old('bank_iban_'.$slug, $account['bank_iban']) }}" required class="border rounded-lg px-3 py-2 w-full mt-1">
      </div>
    </div>
  @endforeach

  {{-- 9 Aralık 2026 (kullanıcı kararı): talep başına bakiye ile ödeme kaldırıldı - "teklif başına ücret" alanı da kaldırıldı.
       Teklif artık üyeye, 7 günlük denemedeki kuruma ve eski hediye hakkı olan kuruma açık (bkz. Facility::canSendQuote). --}}
  <div class="md:col-span-2 border-t border-gray-100 pt-4 mt-2 text-sm text-gray-600">
    <h2 class="text-lg font-bold mb-1 text-gray-900">Kurumların talep alma kuralı</h2>
    Aile talepleri ve teklif verme yalnız <strong>üye</strong> kurumlara ve <strong>7 günlük ücretsiz denemedeki</strong> kurumlara açıktır. Sahiplenme, yerinde sahiplendirme ve yeni kurum kaydı onayında deneme kendiliğinden başlar. Talep başına bakiye ile ödeme yoktur. Üyelik paketleri ve fiyatları <a href="{{ route('admin.packages.index') }}" class="text-primary font-semibold underline">Paketler</a> sayfasından yönetilir.
  </div>

  <div class="md:col-span-2 border-t border-gray-100 pt-4 mt-2">
    <h2 class="text-lg font-bold mb-1">Ücretlendirme Segmentleri</h2>
    <p class="text-sm text-gray-500 mb-4">
      16 Temmuz 2026'dan itibaren segment eşikleri artık burada değil,
      <strong>kurum türüne (kategoriye) göre ayrı ayrı</strong> ayarlanıyor —
      çünkü farklı kurum türlerinin fiyat ölçekleri çok farklı.
      <a href="{{ route('admin.categories.index') }}" class="text-primary font-semibold underline">Kategoriler sayfasından</a>
      her tür için eşikleri düzenleyin.
    </p>
  </div>

  <div class="md:col-span-2 border-t border-gray-100 pt-4 mt-2">
    <h2 class="text-lg font-bold mb-1">WhatsApp Butonu</h2>
    <p class="text-sm text-gray-500 mb-4">3 sitede de sağ altta görünen WhatsApp butonunun numarası ve tıklayınca açılan hazır mesaj. {marka} yazan yer otomatik olarak sitenin adıyla değişir.</p>
  </div>
  <div class="md:col-span-2">
    <label class="text-sm font-medium">WhatsApp Numarası (ülke kodu + numara, boşluksuz, başında + olmadan)</label>
    <input type="text" name="whatsapp_number" value="{{ old('whatsapp_number', $settings['whatsapp_number']) }}" placeholder="908503087991" required class="border rounded-lg px-3 py-2 w-full mt-1">
  </div>
  <div class="md:col-span-2">
    <label class="text-sm font-medium">Hazır Mesaj</label>
    <textarea name="whatsapp_message" rows="2" required class="border rounded-lg px-3 py-2 w-full mt-1">{{ old('whatsapp_message', $settings['whatsapp_message']) }}</textarea>
  </div>

  <div class="md:col-span-2 border-t border-gray-100 pt-4 mt-2">
    <h2 class="text-lg font-bold mb-1">Kurum Davet Mesajı (WhatsApp)</h2>
    <p class="text-sm text-gray-500 mb-4">Kurum Davetleri ekranındaki "WhatsApp Aç" ve "Hızlı Gönderim" ile sahiplenilmemiş kurumlara gönderilen hazır mesaj. <strong>{kurum_adi}</strong> yazan yer otomatik olarak o kurumun adıyla değişir. Gönderim WhatsApp'ın kendi politikası gereği elle yapılır — bu ayar sadece hazır mesajın metnini belirler, otomatik gönderim yapmaz.</p>
    <textarea name="facility_invitation_message" rows="5" required class="border rounded-lg px-3 py-2 w-full">{{ old('facility_invitation_message', $settings['facility_invitation_message']) }}</textarea>
  </div>

  <div class="md:col-span-2">
    <button class="bg-gray-900 text-white px-6 py-2 rounded-lg font-semibold">Kaydet</button>
  </div>
</form>

{{-- 14 Ekim 2026: kullanıcının talebi - "admin tarafındaki mantık
     çatışmalarının hepsini düzelt". Aile/kurum panelinde zaten var olan
     bildirim açma/kapama ekranı admin için hiç yoktu - admin HİÇBİR
     bildirim türünü kapatamıyordu. Bu, giriş yapmış adminin KENDİ
     tercihidir, diğer adminleri etkilemez. --}}
@include('themes._shared.partials.notification-preferences-form', [
    'notificationGroups' => $notificationGroups,
    'preferences' => $notificationPreferences,
    'notificationFormAction' => route('admin.settings.notifications.update'),
])
@endsection
