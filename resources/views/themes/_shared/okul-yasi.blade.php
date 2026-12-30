@extends('layouts.brand')
{{-- 30 Aralık 2026: Okul Yaşı Hesaplama (Elitokullar'daki aracın aynısı, çocuk bölümü için). Kurallar App\Support\OkulYasi içinde (MEB yönetmeliği md. 11).
     Satır içi stil: yeni Tailwind sınıfları FTP/scp yüklemede derlenmiyor. --}}
@php
  $egitimYili = fn ($y) => $y.'-'.($y + 1);
  $tarih = fn ($d) => $d->locale('tr')->translatedFormat('j F Y');
  $sss = [
    ['s' => 'Okul yaşı hangi tarihe göre hesaplanır?', 'c' => 'Çocuğun yaşı, kaydın yapıldığı yılın 30 Eylül tarihine göre tamamlanmış ay olarak hesaplanır. Örneğin '.$egitimYili($yil).' eğitim yılı için referans tarihi '.$tarih(\App\Support\OkulYasi::referans($yil)).' olur.'],
    ['s' => 'Kaç aylık çocuk ilkokul 1. sınıfa başlar?', 'c' => '30 Eylül itibarıyla 69 ayını dolduran çocukların ilkokul 1. sınıfa kaydı yapılır. 66, 67 ve 68 aylık çocuklar velinin yazılı isteğiyle 1. sınıfa kaydedilebilir.'],
    ['s' => 'İlkokul kaydı ertelenebilir mi?', 'c' => '69, 70 ve 71 aylık çocukların kaydı, velinin yazılı talebiyle 1 yıl ertelenebilir ya da çocuk okul öncesi eğitime yönlendirilebilir. 72 ay ve üzerindeki çocuklarda erteleme yapılmaz.'],
    ['s' => 'Kaç aylık çocuk anaokuluna başlayabilir?', 'c' => 'Anaokulu ve ana sınıfının asıl kayıt yaşı 57-68 aydır. Yer olması durumunda anaokuluna 36-56 aylık, ana sınıfına 45-56 aylık çocuklar da kaydedilebilir.'],
    ['s' => '3 yaşından küçük çocuk anaokuluna gidebilir mi?', 'c' => '36 aydan küçük çocuklar MEB\'e bağlı anaokullarına kaydedilemez. Bu yaştaki çocuklar için kreş ve gündüz bakımevleri tercih edilir.'],
  ];
  $renk = ['kres' => '#7c3aed', 'anaokulu-erken' => '#0e7490', 'anaokulu' => '#0e7490', 'anasinifi' => '#15803d', 'secimli' => '#b45309', 'ilkokul-ertelenebilir' => '#1d4ed8', 'ilkokul' => '#1d4ed8', 'buyuk' => '#475569', 'yok' => '#b91c1c'];
@endphp
@section('title', 'Okul Yaşı Hesaplama '.$egitimYili($yil).' - Anaokulu ve 1. Sınıf Kayıt Yaşı')
@section('meta_description', 'Çocuğunuzun doğum tarihini girin; '.$egitimYili($yil).' eğitim yılında anaokuluna, ana sınıfına ya da ilkokul 1. sınıfa başlayıp başlayamayacağını MEB kurallarına göre hemen öğrenin.')
{{-- Üç sitede de açılır; Google'a asıl adres olarak çocuk bölümünün sahibi (bakimevleri.com) bildirilir. --}}
@section('canonical', bolum_sahibi_url('cocuk') ?? brand_route('school-age.calculator'))
@if(request()->filled('dogum'))
  @section('robots_meta', 'noindex,follow')
@endif
@section('content')
<div style="background:#fff;border-bottom:1px solid #f3f4f6;">
  <div style="max-width:64rem;margin:0 auto;padding:16px 16px 24px;">
    <nav style="font-size:12px;color:#6b7280;display:flex;align-items:center;gap:6px;"><a href="{{ brand_route('home') }}">Anasayfa</a><span>›</span><a href="{{ brand_route('facilities.index', ['bolum' => 'cocuk']) }}">Kreş &amp; Anaokulu</a><span>›</span><span style="color:#1f2937;font-weight:600;">Okul Yaşı Hesaplama</span></nav>
    <h1 style="margin-top:8px;font-size:28px;line-height:1.2;font-weight:800;color:#111827;">Okul Yaşı Hesaplama {{ $egitimYili($yil) }}</h1>
    <p style="margin-top:4px;font-size:14px;color:#6b7280;max-width:42rem;">Çocuğunuzun doğum tarihini girin; seçtiğiniz eğitim yılında anaokuluna, ana sınıfına ya da ilkokul 1. sınıfa başlayıp başlayamayacağını MEB kurallarına göre görün.</p>
  </div>
</div>

<div style="max-width:64rem;margin:0 auto;padding:32px 16px;">
  <form method="GET" action="{{ brand_route('school-age.calculator') }}" style="background:#fff;border:1px solid #f3f4f6;border-radius:16px;box-shadow:0 1px 2px rgba(0,0,0,.05);padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;align-items:end;">
    <label style="display:block;font-size:14px;font-weight:700;color:#1f2937;">Doğum tarihi
      <input type="date" name="dogum" required value="{{ request('dogum') }}" min="2000-01-01" max="{{ now()->addYears(2)->format('Y-m-d') }}" style="margin-top:4px;width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;font-size:15px;font-weight:400;">
    </label>
    <label style="display:block;font-size:14px;font-weight:700;color:#1f2937;">Eğitim yılı
      <select name="yil" style="margin-top:4px;width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;font-size:15px;font-weight:400;background:#fff;">
        @foreach($yillar as $y)<option value="{{ $y }}" @selected($y === $yil)>{{ $egitimYili($y) }} (Eylül {{ $y }})</option>@endforeach
      </select>
    </label>
    <button type="submit" style="border:0;border-radius:8px;padding:12px 20px;font-size:15px;font-weight:900;color:#fff;background:var(--primary);cursor:pointer;">Hesapla</button>
  </form>

  @if($hata)
    <p style="margin-top:16px;border-radius:8px;background:#fef2f2;color:#b91c1c;padding:10px 12px;font-size:14px;">{{ $hata }}</p>
  @endif

  @if($sonuc)
    @php $c = $renk[$sonuc['anahtar']] ?? '#1f2937'; @endphp
    <div style="margin-top:20px;background:#fff;border:2px solid {{ $c }};border-radius:16px;padding:20px;">
      <div style="font-size:13px;color:#6b7280;">{{ $tarih($sonuc['dogum']) }} doğumlu çocuk, {{ $tarih($sonuc['ref']) }} itibarıyla</div>
      <div style="margin-top:4px;font-size:22px;font-weight:900;color:{{ $c }};">{{ $sonuc['baslik'] }}</div>
      @if($sonuc['ay'] >= 0)
        <div style="margin-top:4px;font-size:15px;font-weight:700;color:#1f2937;">{{ $sonuc['ay'] }} aylık ({{ \App\Support\OkulYasi::yazi($sonuc['ay']) }})</div>
      @endif
      <p style="margin-top:8px;font-size:15px;color:#374151;line-height:1.6;">{{ $sonuc['aciklama'] }}</p>
      @if(in_array($sonuc['anahtar'], ['kres', 'anaokulu-erken', 'anaokulu', 'anasinifi', 'secimli', 'ilkokul-ertelenebilir'], true))
        <a href="{{ brand_route('facilities.index', ['bolum' => 'cocuk']) }}" style="display:inline-block;margin-top:12px;border-radius:8px;padding:10px 16px;font-size:14px;font-weight:900;color:#fff;background:var(--primary);text-decoration:none;">Kreş ve anaokullarını inceleyin →</a>
      @endif
    </div>
  @endif

  <h2 style="margin-top:40px;font-size:20px;font-weight:800;color:#111827;">{{ $egitimYili($yil) }} doğum tarihine göre kayıt tablosu</h2>
  <p style="margin-top:4px;font-size:14px;color:#6b7280;">Yaş, {{ $tarih(\App\Support\OkulYasi::referans($yil)) }} tarihine göre hesaplanmıştır.</p>
  <div style="margin-top:12px;display:grid;gap:8px;">
    @foreach($tablo as [$anahtar, $baslik, $enEski, $enYeni])
      <div style="background:#fff;border:1px solid #f3f4f6;border-left:4px solid {{ $renk[$anahtar] ?? '#1f2937' }};border-radius:10px;padding:12px 14px;">
        <div style="font-size:15px;font-weight:800;color:#111827;">{{ $baslik }}</div>
        <div style="margin-top:2px;font-size:14px;color:#4b5563;">{{ $tarih($enEski) }} – {{ $tarih($enYeni) }} arası doğanlar</div>
      </div>
    @endforeach
  </div>

  <h2 style="margin-top:40px;font-size:20px;font-weight:800;color:#111827;">Sık sorulan sorular</h2>
  <div style="margin-top:12px;display:grid;gap:8px;">
    @foreach($sss as $q)
      <details style="background:#fff;border:1px solid #f3f4f6;border-radius:10px;padding:12px 14px;">
        <summary style="cursor:pointer;font-size:15px;font-weight:700;color:#111827;">{{ $q['s'] }}</summary>
        <p style="margin-top:8px;font-size:14px;color:#4b5563;line-height:1.6;">{{ $q['c'] }}</p>
      </details>
    @endforeach
  </div>
  <p style="margin-top:20px;font-size:12px;color:#9ca3af;">Kaynak: MEB Okul Öncesi Eğitim ve İlköğretim Kurumları Yönetmeliği, madde 11. Kesin kayıt durumu için okulunuza veya ilçe millî eğitim müdürlüğüne danışın.</p>
  <script type="application/ld+json">{!! json_encode(['@'.'context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => collect($sss)->map(fn ($q) => ['@type' => 'Question', 'name' => $q['s'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['c']]])->values()->all()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
</div>
@endsection
