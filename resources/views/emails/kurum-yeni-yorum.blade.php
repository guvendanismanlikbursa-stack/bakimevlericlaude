<!DOCTYPE html>
<html lang="tr">
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.5;">
  {{-- 15 Aralık 2026 (kullanıcı kararı): ön kayıtlı kuruma, sayfasında yayınlanan aile yorumu bildirimi. --}}
  <h2 style="margin-bottom:6px;">Sayfanıza bir veli değerlendirmesi eklendi</h2>
  @include('emails._sube')
  <p>Merhaba,</p>
  <p><strong>{{ $site }}</strong> üzerindeki <strong>{{ $facility->name }}</strong> sayfanıza bir aile değerlendirme yazdı ve yayınlandı:</p>
  <div style="margin:14px 0;padding:14px 16px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;">
    <div style="font-weight:bold;">{{ $review->reviewer_name }} <span style="color:#b45309;">{{ str_repeat('★', (int) $review->rating) }}{{ str_repeat('☆', 5 - (int) $review->rating) }}</span></div>
    @if(filled($review->body))
      <p style="margin:8px 0 0;color:#374151;">{{ $review->body }}</p>
    @endif
  </div>
  <p>Değerlendirmeye <strong>kurum olarak cevap verebilir</strong>, sayfanızdaki bilgileri ve fotoğrafları kendiniz güncelleyebilirsiniz. Bunun için kurumunuzu ücretsiz olarak sahiplenmeniz yeterli.</p>
  <p style="margin:22px 0;"><a href="{{ $baglanti }}" style="background:#1e6f5c;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Kurumumu Sahiplen ve Cevap Ver</a></p>
  @include('emails._sanal-tur-davet', ['turKaynak' => 'kurum-yeni-yorum'])
  <p style="color:#6b7280;font-size:12px;margin-top:28px;">Bu e-posta {{ $site }} sayfanıza yeni bir değerlendirme eklendiği için gönderilmiştir. Bu tür bildirimleri almak istemiyorsanız <a href="{{ $iptalBaglantisi }}" style="color:#6b7280;">buraya tıklayın</a>.</p>
  <img src="{{ $piksel }}" width="1" height="1" alt="" style="display:block;border:0;">
</body>
</html>
