{{-- 10 Aralık 2026 (kullanıcının talebi, Elitokullar okul panelindeki düzenin aynısı): kurum paneli açılınca en sık yapılan işler
     ilk bakışta görünsün; kurum yetkilisi "kurumumu nereden düzenlerim" diye aramasın. Büyük, simgeli, tek tıklık kutular. --}}
@php
  $ana = [
    ['✏️', 'Kurum Bilgileri', 'Ad, adres, telefon, açıklama', brand_route('facility.profile.edit').'#bilgiler'],
    ['💰', 'Ücretler', 'Aylık ücret aralığı', brand_route('facility.profile.edit').'#ucretler'],
    ['📷', 'Fotoğraflar ve Video', 'Galeri, kapak fotoğrafı, tanıtım videosu', brand_route('facility.profile.edit').'#fotograflar'],
    ['📩', 'Aile Talepleri', 'Size ulaşmak isteyen aileler', brand_route('facility.talepler.index')],
    ['❓', 'Aile Soruları', 'Ailelerin sorduğu sorular ve cevaplarınız', brand_route('facility.questions.index')],
    ['⭐', 'Yorumlar', 'Ailelerin yorumları ve cevaplarınız', brand_route('facility.reviews.index')],
  ];
  // 31 Aralık 2026: 360° Tur İstatistikleri; sağlık kurumu / uzman hesaplarında gösterilmez.
  if (! $facility->isHealthProvider()) {
    $ana[] = ['📊', '360° Tur İstatistikleri', 'Ailelerin turunuzda en çok baktığı bölümler', brand_route('facility.tur-istatistik')];
  }
  $diger = array_filter([
    ['💳', $facility->isActiveSubscriber() ? 'Üyeliğim' : 'Üye Ol', brand_route('facility.packages.index')],
    ['🌐', 'Web Sitem', brand_route('facility.website.index')],
    ['🎯', 'Fırsat Havuzu', brand_route('facility.care-advisor-leads.index')],
    ['🛏️', 'Boş Yer Durumu', brand_route('facility.profile.edit').'#bos-yer'],
    $user->role === 'owner' ? ['👥', 'Ekip', brand_route('facility.team.index')] : null,
    ['🔔', 'Bildirimler', brand_route('facility.notifications.index')],
    ['🔑', 'Şifre Değiştir', brand_route('facility.password.change')],
  ]);
@endphp
<section style="margin-bottom:28px;">
  <h2 style="font-size:20px;font-weight:900;color:#111827;margin:0 0 12px;">Kurumunuzu Yönetin</h2>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr));gap:12px;">
    @foreach($ana as [$simge, $baslik, $aciklama, $adres])
      <a href="{{ $adres }}" style="display:flex;align-items:center;gap:14px;padding:16px 18px;border-radius:16px;background:#fff;border:2px solid {{ $loop->first ? 'var(--primary)' : '#e5e7eb' }};text-decoration:none;box-shadow:0 1px 2px rgba(0,0,0,.04);" onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='{{ $loop->first ? 'var(--primary)' : '#e5e7eb' }}'">
        <span aria-hidden="true" style="font-size:28px;line-height:1;flex-shrink:0;">{{ $simge }}</span>
        <span style="min-width:0;flex:1;">
          <span style="display:block;font-size:16px;font-weight:900;color:#111827;">{{ $baslik }}</span>
          <span style="display:block;font-size:13px;color:#6b7280;margin-top:2px;">{{ $aciklama }}</span>
        </span>
        <span aria-hidden="true" style="font-size:20px;font-weight:900;color:var(--primary);flex-shrink:0;">›</span>
      </a>
    @endforeach
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;">
    @foreach($diger as [$simge, $baslik, $adres])
      <a href="{{ $adres }}" style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:999px;background:#fff;border:1px solid #e5e7eb;font-size:13px;font-weight:700;color:#374151;text-decoration:none;"><span aria-hidden="true">{{ $simge }}</span>{{ $baslik }}</a>
    @endforeach
  </div>
</section>
