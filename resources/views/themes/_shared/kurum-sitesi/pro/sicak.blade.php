{{-- 15 Aralık 2026: kullanıcının talebi - "Sıcak Yuva" kurum sitesi tasarımı.
     Örnek alınan tarz: İngiltere'deki üst düzey bakımevi siteleri (koyu menü,
     tam genişlik açılış fotoğrafı, üstüne taşan desenli bant, büyük "Hoş geldiniz"
     başlığı, fotoğraf/yazı dönüşümlü bölümler, kartlık şerit, aile yorumu bandı,
     koyu 4 sütunlu alt bilgi). İki renk takımı: lacivert-altın / yeşil-kiremit.
     Sahte içerik yok: kurumun verisi olmayan bölüm hiç çıkmaz; fotoğrafı 3'ten az
     (ya da yalnızca temsili görseli) olan kurumda tasarım kendiliğinden sadeleşir.
     Stiller satır içi: canlıda Tailwind yeniden derlenmiyor. --}}
@php
  $f = $facility;
  $ad = $f->name;
  $renkTakimi = isset(\App\Models\FacilityWebsite::SICAK_RENKLER[$sicakRenk ?? '']) ? $sicakRenk : 'lacivert';
  $r = \App\Models\FacilityWebsite::SICAK_RENKLER[$renkTakimi];
  $r['yaprak'] = '%23'.ltrim($renkTakimi === 'yesil' ? '#ffffff' : $r['vurgu'], '#');
  $fotolar = $temsili ? collect() : $gallery->values();
  $kapak = $temsili ? null : $hero;
  // Açılış fotoğrafı admin seçmediyse: logo gibi çok geniş ya da dik görsel yerine yatay bir
  // fotoğraf tercih edilir (ölçüler sunucudaki dosyadan okunur, 30 gün önbellekte tutulur).
  $olcu = fn ($img) => \Illuminate\Support\Facades\Cache::remember('kurum-foto-olcu:'.$img->id, 2592000,
      fn () => ($o = @getimagesize(\Illuminate\Support\Facades\Storage::disk('public')->path($img->path))) ? [$o[0], $o[1]] : false);
  $oran = function ($img) use ($olcu) { $o = $olcu($img); return $o ? $o[0] / max(1, $o[1]) : null; };
  if ($kapak && ! $site->hero_image_id && ($ko = $oran($kapak)) !== null && ($ko < 1.2 || $ko > 1.9)) {
      $kapak = $fotolar->first(fn ($g) => ($o = $oran($g)) !== null && $o >= 1.2 && $o <= 1.9)
          ?? $fotolar->first(fn ($g) => ($o = $oran($g)) !== null && $o >= 0.65 && $o <= 1.9)
          ?? $kapak;
  }
  // Bölüm fotoğrafları: açılıştakini ve logo gibi çok geniş görselleri tekrar kullanma (onlar galeride kalır).
  $digerFotolar = $fotolar->reject(fn ($g) => ($kapak && $g->id === $kapak->id) || (($o = $oran($g)) !== null && $o > 1.9))->values();
  $fotoSec = function (int $i) use ($digerFotolar, $kapak) {
      if ($digerFotolar->isEmpty()) {
          return $kapak;
      }

      return $digerFotolar[$i % $digerFotolar->count()];
  };
  $azFoto = $fotolar->count() < 3;
  $foto = fn ($img) => facility_asset($img->path);
  // Tanıtım yazısı yalnızca kurumun ya da adminin yazdığı metin; yorumlardan üretilen profil yazısı kullanılmaz.
  $hakkimizda = trim((string) $site->about_text);
  $yaziOrnegi = $hakkimizda === '' && ($isPreview || $demoPro);
  $kisaHakkimizda = \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $hakkimizda), 460, '…', preserveWords: true);
  $telefon = $f->phone;
  $telLink = $telefon ? 'tel:'.preg_replace('/[^0-9+]/', '', $telefon) : null;
  $waLink = $whatsapp ? 'https://wa.me/'.$whatsapp.'?text='.rawurlencode('Merhaba, '.$ad.' hakkında bilgi almak istiyorum.') : null;
  $eposta = filter_var((string) $f->email, FILTER_VALIDATE_EMAIL) ? $f->email : null;
  $yer = trim(($f->district ? $f->district.', ' : '').($f->city->name ?? ''), ', ');
  $adres = trim(($f->address ?: '').($f->district && ! str_contains((string) $f->address, (string) $f->district) ? ', '.$f->district : '').($f->city ? ' / '.$f->city->name : ''), ' ,/');
  $haritaLink = $f->google_maps_url ?: ($f->lat && $f->lng ? 'https://www.google.com/maps?q='.$f->lat.','.$f->lng : null);
  $haritaVar = $site->sectionEnabled('konum') && $f->lat && $f->lng;
  $hizmetler = $site->sectionEnabled('hizmetler') ? collect($f->services ?? [])->filter()->values() : collect();
  $bosYer = $site->sectionEnabled('bos_yer') ? \App\Models\FacilityWebsite::vacancyText($f) : null;
  $rakamlar = $site->listOf('stats');
  $degerler = $site->listOf('values_list');
  $ekip = $site->listOf('team');
  $sss = $site->listOf('faqs');
  $duyurular = $site->listOf('announcements');
  $video = $site->videoEmbedUrl();
  $kendiVideo = (! $video && $f->video_path) ? facility_asset($f->video_path) : null;
  $logo = $site->logo_path ? facility_asset($site->logo_path) : null;
  $harf = mb_strtoupper(mb_substr($ad, 0, 1, 'UTF-8'), 'UTF-8');
  $yorumlar = $site->sectionEnabled('yorumlar') ? $reviews : collect();
  $puan = $f->hidesPatientReviews() ? 0.0 : (float) ($f->rating ?: 0);
  $menuGorsel = $site->sectionEnabled('menu') && $f->menu_image_path ? facility_asset($f->menu_image_path) : null;
  // Çalışma saatleri: her gün aynıysa tek satır.
  $saatler = collect((array) ($f->opening_hours ?? []))->filter(fn ($v) => is_string($v) && trim($v) !== '');
  $saatOzet = $saatler->isNotEmpty() && $saatler->unique()->count() === 1 ? 'Her gün: '.$saatler->first() : null;
  $saatMetni = $saatOzet ?? $saatler->map(fn ($v, $g) => $g.': '.$v)->implode(' · ');
  $yasli = in_array($f->category->brand_scope ?? 'yasli-bakim', ['yasli-bakim'], true);
  $slogan = $site->hero_title ?: ($yasli ? 'Sevdikleriniz için huzurlu ve güvenli bir yuva' : 'Sevdikleriniz emin ellerde');
  $altSlogan = $site->hero_subtitle ?: ($yasli ? 'Evinizdeki sıcaklıkta, uzman ellerde bakım' : 'Size ve sevdiklerinize özenle hizmet veriyoruz');
  $sayfaAdi = $sayfa !== '' ? ($sayfalar[$sayfa] ?? '') : '';
  $sayfaBasligi = match ($sayfa) {
      'hakkimizda' => 'Hakkımızda', 'hizmetler' => 'Hizmetlerimiz', 'galeri' => 'Galeri', 'ekibimiz' => 'Ekibimiz',
      'duyurular' => 'Duyurular', 'sss' => 'Sık Sorulan Sorular', 'iletisim' => 'İletişim ve Ziyaret', default => $ad,
  };
  $metaAciklama = $site->seoAciklama();
  $kanonik = rtrim($site->publicUrl(), '/').($sayfa !== '' ? '/'.$sayfa : '');
  $anaSite = 'https://bakimevleri.com';
  $yaprakDeseni = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120' viewBox='0 0 120 120'%3E%3Cg fill='{$r['yaprak']}' fill-opacity='.14'%3E%3Cpath d='M20 60c0-18 12-30 30-34-4 18-14 30-30 34z'/%3E%3Cpath d='M70 100c2-16 14-26 30-28-4 16-14 26-30 28z'/%3E%3Cpath d='M78 30c10-12 24-14 34-10-8 10-20 14-34 10z'/%3E%3Cpath d='M8 104c8-10 20-12 28-8-6 8-16 12-28 8z'/%3E%3C/g%3E%3C/svg%3E\")";
  // Kartlık şerit: içeriği olan iç sayfalara giden fotoğraflı kartlar (gerçek veriden).
  $kartlar = collect([
      isset($sayfalar['hakkimizda']) ? ['b' => 'Hakkımızda', 'm' => \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $hakkimizda), 120, '…', preserveWords: true), 'l' => $link('hakkimizda')] : null,
      isset($sayfalar['hizmetler']) ? ['b' => 'Bakım hizmetleri', 'm' => $hizmetler->take(3)->implode(' · '), 'l' => $link('hizmetler')] : null,
      isset($sayfalar['galeri']) ? ['b' => 'Kurumumuzdan kareler', 'm' => $fotolar->count().' fotoğrafla kurumumuzu yakından görün.', 'l' => $link('galeri')] : null,
      isset($sayfalar['ekibimiz']) ? ['b' => 'Ekibimiz', 'm' => count($ekip).' kişilik ekibimizle tanışın.', 'l' => $link('ekibimiz')] : null,
      ['b' => 'Ziyaret ve iletişim', 'm' => $adres ?: 'Bize ulaşın, ziyaret gününüzü planlayalım.', 'l' => $link('iletisim')],
  ])->filter()->take(4)->values();
@endphp
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $site->seoBaslik($sayfa !== '' ? $sayfaBasligi : '') }}</title>
<meta name="description" content="{{ $metaAciklama }}">
<meta name="robots" content="{{ $isPreview || $demoPro ? 'noindex,nofollow' : 'index,follow' }}">
<meta name="theme-color" content="{{ $r['koyu'] }}">
<link rel="canonical" href="{{ $kanonik }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $site->seoBaslik($sayfa !== '' ? $sayfaBasligi : '') }}">
<meta property="og:url" content="{{ $kanonik }}">
<meta property="og:locale" content="tr_TR">
<meta property="og:description" content="{{ $metaAciklama }}">
@if($kapak)<meta property="og:image" content="{{ $foto($kapak) }}">@endif
@if($logo)<link rel="icon" href="{{ $logo }}">@endif
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600&family=Nunito+Sans:opsz,wght@6..12,400;6..12,600;6..12,700;6..12,800&display=swap">
@if($kapak && $sayfa === '')<link rel="preload" as="image" href="{{ $foto($kapak) }}">@endif
@if($sayfa === '')
<script type="application/ld+json">{!! json_encode(array_filter([
    '@'.'context' => 'https://schema.org', '@type' => $site->schemaTuru(), 'name' => $ad, 'url' => $site->publicUrl(),
    'areaServed' => $yer ?: null, 'telephone' => $telefon ?: null, 'email' => $eposta, 'image' => $kapak ? $foto($kapak) : null, 'logo' => $logo, 'description' => $metaAciklama ?: null,
    'address' => $adres ? ['@type' => 'PostalAddress', 'streetAddress' => $f->address, 'addressLocality' => $f->district, 'addressRegion' => $f->city->name ?? null, 'addressCountry' => 'TR'] : null,
    'geo' => ($f->lat && $f->lng) ? ['@type' => 'GeoCoordinates', 'latitude' => $f->lat, 'longitude' => $f->lng] : null,
]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endif
@if($sayfa === 'sss' && $sss)
<script type="application/ld+json">{!! json_encode(['@'.'context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => collect($sss)->map(fn ($s) => ['@type' => 'Question', 'name' => $s['soru'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $s['cevap']]])->all()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endif
<style>
  :root{
    --koyu:{{ $r['koyu'] }};--koyu2:{{ $r['koyu2'] }};--vurgu:{{ $r['vurgu'] }};--vurgu2:{{ $r['vurgu2'] }};--bant:{{ $r['bant'] }};--krem:{{ $r['krem'] }};--bant-yazi:{{ $r['bantYazi'] }};
    --ink:#1d1f2b;--govde:#454a56;--soluk:#6f7480;--cizgi:#e6e0d4;
    --baslik:"Jost","Segoe UI",system-ui,sans-serif;--metin:"Nunito Sans","Segoe UI",system-ui,sans-serif;
    --golge:0 2px 4px rgba(20,20,40,.05),0 22px 48px -22px rgba(20,20,40,.35);
    --desen:{!! $yaprakDeseni !!};
  }
  *,*::before,*::after{box-sizing:border-box}
  html{scroll-behavior:smooth;-webkit-text-size-adjust:100%;scroll-padding-top:100px}
  body{margin:0;font-family:var(--metin);color:var(--govde);background:#fff;font-size:17px;line-height:1.75;-webkit-font-smoothing:antialiased}
  img{max-width:100%;display:block}
  a{color:inherit}
  h1,h2,h3,h4{font-family:var(--baslik);font-weight:500;color:var(--koyu);line-height:1.15;margin:0;text-wrap:balance}
  h2{font-size:clamp(28px,3.6vw,42px)}
  h3{font-size:clamp(20px,1.9vw,24px)}
  p{margin:0}
  .kap{width:100%;max-width:1220px;margin:0 auto;padding-left:max(20px,env(safe-area-inset-left,0px));padding-right:max(20px,env(safe-area-inset-right,0px))}
  @media(min-width:900px){.kap{padding-left:40px;padding-right:40px}}
  .bolum{padding:76px 0}
  @media(min-width:900px){.bolum{padding:104px 0}}
  .krem{background:var(--krem)}
  .ust-yazi{display:block;font-family:var(--baslik);font-size:14px;font-weight:500;letter-spacing:.22em;text-transform:uppercase;color:var(--vurgu);margin-bottom:14px}
  .vurgu-baslik{color:var(--vurgu);font-size:clamp(24px,2.6vw,32px);line-height:1.25}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:10px;font-family:var(--metin);font-weight:800;font-size:15.5px;border-radius:6px;padding:15px 26px;text-decoration:none;border:0;cursor:pointer;transition:transform .2s ease,background .2s ease,color .2s ease;white-space:nowrap;line-height:1.2}
  .btn:hover{transform:translateY(-2px)}
  .btn-vurgu{background:var(--vurgu);color:#fff}
  .btn-vurgu:hover{background:var(--vurgu2)}
  .btn-koyu{background:var(--koyu);color:#fff}
  .btn-koyu:hover{background:var(--koyu2)}
  .btn-beyaz{background:#fff;color:var(--koyu)}
  .btn-cizgi{background:transparent;color:#fff;border:1.5px solid rgba(255,255,255,.6)}
  .btn-cizgi:hover{background:rgba(255,255,255,.12)}
  .btn-wa{background:#1f9d55;color:#fff}
  .btn-wa:hover{background:#178246}
  .ok-link{display:inline-flex;align-items:center;gap:10px;font-weight:800;color:var(--koyu);text-decoration:none;border-bottom:2px solid var(--vurgu);padding-bottom:3px}
  .ok-link span{transition:transform .2s ease}
  .ok-link:hover span{transform:translateX(4px)}
  .ikon{width:21px;height:21px;flex:none}

  /* İnce bilgi çubuğu + üst menü */
  .bilgi-cubugu{background:var(--koyu2);color:rgba(255,255,255,.82);font-size:14px}
  .bilgi-cubugu .kap{display:flex;justify-content:space-between;gap:20px;height:40px;align-items:center}
  .bilgi-cubugu a{text-decoration:none;color:#fff}
  .bilgi-cubugu .ikon{width:16px;height:16px}
  .bilgi-cubugu span,.bilgi-cubugu a{display:inline-flex;align-items:center;gap:8px}
  @media(max-width:899px){.bilgi-cubugu{display:none}}
  .ust{position:sticky;top:0;z-index:50;background:var(--koyu);color:#fff;box-shadow:0 10px 30px -22px rgba(0,0,0,.6)}
  .ust .ic{display:flex;align-items:center;justify-content:space-between;gap:24px;height:88px}
  @media(max-width:899px){.ust .ic{height:72px}}
  .marka{display:flex;align-items:center;gap:14px;text-decoration:none;min-width:0}
  .marka img{max-height:56px;max-width:190px;width:auto;object-fit:contain;background:#fff;border-radius:8px;padding:4px 8px}
  .monogram{width:48px;height:48px;border:1.5px solid var(--vurgu);color:var(--vurgu);display:flex;align-items:center;justify-content:center;font-family:var(--baslik);font-size:24px;flex:none;border-radius:4px}
  .marka-ad{display:flex;flex-direction:column;line-height:1.25;min-width:0}
  .marka-ad b{font-family:var(--baslik);font-weight:500;font-size:16px;letter-spacing:.06em;text-transform:uppercase;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;max-width:300px}
  .marka-ad small{font-size:11px;letter-spacing:.22em;text-transform:uppercase;color:var(--vurgu);margin-top:4px}
  @media(max-width:600px){.marka-ad b{font-size:14px;max-width:220px}.monogram{width:40px;height:40px;font-size:20px}}
  .menu{display:none;gap:28px}
  .menu a{text-decoration:none;font-weight:700;font-size:15.5px;opacity:.9;padding:6px 0;border-bottom:2px solid transparent}
  .menu a:hover,.menu a.aktif{opacity:1;border-bottom-color:var(--vurgu)}
  .ust-cta{display:none}
  @media(min-width:1120px){.menu{display:flex}.ust-cta{display:inline-flex}}
  .hamburger{display:inline-flex;align-items:center;justify-content:center;width:46px;height:46px;border-radius:6px;border:1.5px solid rgba(255,255,255,.35);background:transparent;color:#fff;cursor:pointer;flex:none}
  @media(min-width:1120px){.hamburger{display:none}}
  .cekmece{position:fixed;inset:0;z-index:60;background:var(--koyu);color:#fff;padding:96px 28px 28px;display:flex;flex-direction:column;gap:6px;transform:translateX(100%);transition:transform .3s ease;visibility:hidden;overflow:auto}
  .cekmece.acik{transform:none;visibility:visible}
  .cekmece nav a{display:block;font-family:var(--baslik);font-size:26px;text-decoration:none;padding:12px 0;border-bottom:1px solid rgba(255,255,255,.14)}
  .cekmece .kapat{position:absolute;top:22px;right:22px;width:46px;height:46px;border-radius:6px;border:1.5px solid rgba(255,255,255,.35);background:transparent;color:#fff;font-size:22px;cursor:pointer}
  .cekmece .alt-btn{margin-top:auto;padding-top:24px;display:grid;gap:12px}

  /* Açılış */
  .acilis{position:relative;height:clamp(420px,72vh,740px);overflow:hidden;background:var(--koyu)}
  .acilis .foto,.acilis video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
  .acilis .foto{animation:yakin 16s ease-out both}
  @keyframes yakin{from{transform:scale(1.1)}to{transform:scale(1)}}
  .acilis::after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.1) 0%,rgba(0,0,0,0) 35%,rgba(0,0,0,.3) 100%)}
  .rozet{position:absolute;z-index:2;right:max(20px,4vw);top:28px;width:132px;height:132px;border-radius:50%;background:#fff;color:var(--koyu);display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;box-shadow:var(--golge);outline:3px solid var(--vurgu);outline-offset:-9px}
  .rozet b{font-family:var(--baslik);font-size:34px;font-weight:600;line-height:1}
  .rozet span{font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;margin-top:3px;line-height:1.3}
  .rozet .y{color:#e0a800;font-size:13px;letter-spacing:1px}
  @media(max-width:700px){.rozet{width:98px;height:98px;top:16px;outline-offset:-7px}.rozet b{font-size:25px}.rozet span{font-size:8.5px}.rozet .y{font-size:10px}}
  .bant{position:relative;z-index:3;margin:-120px auto 0;max-width:1000px;background-color:var(--bant);background-image:var(--desen);color:#fff;border-radius:14px;padding:44px clamp(22px,4vw,56px);text-align:center;box-shadow:var(--golge)}
  .bant.tam{margin-top:0;max-width:none;border-radius:0;padding:110px clamp(22px,6vw,80px) 120px}
  @media(max-width:700px){.bant{margin-top:-70px;padding:34px 20px}}
  .bant .ust-yazi{color:var(--bant-yazi);margin-bottom:12px}
  .bant h2{color:#fff;font-size:clamp(26px,3.7vw,44px);text-transform:uppercase;letter-spacing:.04em;font-weight:500}
  .bant .btnler{display:flex;flex-wrap:wrap;justify-content:center;gap:12px;margin-top:28px}
  @media(max-width:520px){.bant .btnler .btn{flex:1 1 100%}}
  .guven{display:flex;flex-wrap:wrap;justify-content:center;gap:10px 26px;margin-top:24px;font-size:14.5px;color:rgba(255,255,255,.9)}
  .guven span{display:inline-flex;align-items:center;gap:8px}
  .guven .ikon{width:17px;height:17px}
  .yildiz{color:#ffc94a;letter-spacing:1px}

  /* Hoş geldiniz */
  .hosgeldin{text-align:center;padding-top:84px}
  .hosgeldin .kucuk{font-family:var(--baslik);font-size:clamp(20px,2vw,26px);color:var(--koyu);font-weight:400}
  .hosgeldin h1{font-size:clamp(28px,4.4vw,54px);text-transform:uppercase;letter-spacing:.06em;margin-top:6px}
  .cizgi-sus{width:70px;height:2px;background:var(--vurgu);margin:22px auto 0}
  .ikili{display:grid;gap:44px;align-items:center}
  @media(min-width:900px){.ikili{grid-template-columns:5fr 7fr;gap:64px}.ikili.ters{grid-template-columns:7fr 5fr}}
  .ikili .yazi .ok-link{margin-top:26px}
  .foto-kutu{position:relative;margin-bottom:24px}
  .foto-kutu img{width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:6px;box-shadow:var(--golge)}
  .foto-kutu .kucuk-foto{position:absolute;width:40%;right:-18px;bottom:-40px;aspect-ratio:1;border:6px solid #fff;border-radius:6px}
  @media(max-width:899px){.foto-kutu .kucuk-foto{right:10px;bottom:-26px}}
  .sade{max-width:820px;margin:0 auto;text-align:center}
  .yazi-ornegi{max-width:760px;margin:52px auto 0;border:2px dashed var(--vurgu);border-radius:10px;padding:30px clamp(20px,4vw,40px);background:var(--krem)}
  .yazi-ornegi p{margin-top:14px;color:var(--soluk)}
  .yazi-ornegi b{color:var(--koyu)}
  .renk-secici{position:fixed;z-index:65;left:16px;bottom:16px;background:#fff;border-radius:12px;box-shadow:0 14px 34px -12px rgba(0,0,0,.45);padding:12px 14px;max-width:290px}
  .renk-secici b{display:block;font-size:13px;color:var(--ink);margin-bottom:8px}
  .renk-secici .liste{display:flex;flex-wrap:wrap;gap:8px}
  .renk-secici a{width:30px;height:30px;border-radius:50%;display:block;position:relative;box-shadow:0 0 0 2px #fff,0 0 0 3px #d5d5d5;overflow:hidden}
  .renk-secici a i{position:absolute;right:0;bottom:0;width:50%;height:50%}
  .renk-secici a.secili{box-shadow:0 0 0 2px #fff,0 0 0 4px var(--ink)}
  .renk-secici small{display:block;margin-top:8px;font-size:12px;color:var(--soluk)}
  @media(max-width:899px){.renk-secici{bottom:84px;left:10px;right:10px;max-width:none;padding:10px 12px}.renk-secici .liste{flex-wrap:nowrap;justify-content:space-between}}
  .kontrol-listesi{list-style:none;padding:0;margin:24px 0 0;display:grid;gap:14px 28px}
  @media(min-width:600px){.kontrol-listesi{grid-template-columns:1fr 1fr}}
  .kontrol-listesi li{display:flex;gap:12px;align-items:flex-start;font-weight:700;color:var(--ink);line-height:1.5}
  .kontrol-listesi .tik{width:26px;height:26px;border-radius:50%;background:#fff;color:var(--vurgu);display:flex;align-items:center;justify-content:center;flex:none;box-shadow:0 3px 10px -6px rgba(0,0,0,.4)}
  .kontrol-listesi .tik .ikon{width:15px;height:15px}
  .sade .kontrol-listesi{text-align:left;max-width:640px;margin-left:auto;margin-right:auto}
  .yer-rozeti{display:inline-flex;align-items:center;gap:10px;margin-top:26px;background:#fff;color:var(--koyu);font-weight:800;border-radius:6px;padding:12px 18px;border-left:4px solid var(--vurgu)}

  /* Kartlık şerit */
  .kartlar{display:grid;gap:22px}
  @media(min-width:640px){.kartlar{grid-template-columns:repeat(2,1fr)}.kart .resim{aspect-ratio:4/3}}
  @media(min-width:1000px){.kartlar{grid-template-columns:repeat(var(--adet,4),1fr)}}
  .kart{display:flex;flex-direction:column;background:#fff;text-decoration:none;box-shadow:var(--golge);border-radius:6px;overflow:hidden;transition:transform .25s ease}
  .kart:hover{transform:translateY(-6px)}
  .kart .resim{aspect-ratio:16/9;overflow:hidden;background-color:var(--koyu);background-image:var(--desen);border-bottom:6px solid var(--vurgu)}
  .kart .resim img{width:100%;height:100%;object-fit:cover;transition:transform .5s ease}
  .kart:hover .resim img{transform:scale(1.06)}
  .kart .ic{padding:22px 22px 26px;display:flex;flex-direction:column;gap:10px;flex:1}
  .kart h3{font-size:22px}
  .kart p{font-size:15.5px;color:var(--soluk);line-height:1.6}
  .kart .ok-link{margin-top:auto;align-self:flex-start;font-size:14.5px}

  /* Yorum bandı */
  .yorum-bandi{background-color:var(--koyu);background-image:var(--desen);color:#fff;text-align:center}
  .yorum-bandi .ust-yazi{color:var(--bant-yazi)}
  .yorum-alani{position:relative;max-width:900px;margin:0 auto}
  .yorum-tek{display:none;margin:0}
  .yorum-tek.aktif{display:block;animation:belir .6s ease both}
  @keyframes belir{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
  .yorum-tek blockquote{margin:0;font-family:var(--baslik);font-size:clamp(20px,2.3vw,28px);line-height:1.5;font-weight:400;color:#fff}
  .yorum-tek figcaption{margin-top:22px;font-weight:800;letter-spacing:.04em}
  .yorum-tek figcaption small{display:block;font-weight:600;color:rgba(255,255,255,.7);margin-top:2px;letter-spacing:0}
  .tirnak{font-family:Georgia,serif;font-size:90px;line-height:.6;color:var(--vurgu);display:block;margin-bottom:8px}
  .noktalar{display:flex;justify-content:center;gap:10px;margin-top:30px}
  .noktalar button{width:11px;height:11px;border-radius:50%;border:0;background:rgba(255,255,255,.35);cursor:pointer;padding:0}
  .noktalar button.aktif{background:var(--vurgu);transform:scale(1.25)}

  /* Galeri */
  .galeri{display:grid;gap:12px;grid-template-columns:repeat(2,1fr)}
  @media(min-width:800px){.galeri{grid-template-columns:repeat(4,1fr);grid-auto-rows:220px}.galeri .buyuk{grid-column:span 2;grid-row:span 2}}
  .galeri a{display:block;overflow:hidden;border-radius:6px;background:var(--krem)}
  .galeri img{width:100%;height:100%;object-fit:cover;aspect-ratio:4/3;transition:transform .5s ease}
  @media(min-width:800px){.galeri img{aspect-ratio:auto}}
  .galeri a:hover img{transform:scale(1.05)}
  .bolum-bas{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:18px 40px;margin-bottom:40px}
  .ortala{text-align:center;margin-bottom:44px}
  .video-kutu{position:relative;aspect-ratio:16/9;border-radius:6px;overflow:hidden;box-shadow:var(--golge);background:#000}
  .video-kutu iframe{position:absolute;inset:0;width:100%;height:100%;border:0}

  /* Ekip / duyuru / SSS */
  .izgara{display:grid;gap:22px}
  @media(min-width:700px){.izgara{grid-template-columns:repeat(auto-fill,minmax(250px,1fr))}}
  .uye{text-align:center}
  .uye .resim{width:150px;height:150px;border-radius:50%;overflow:hidden;margin:0 auto 16px;background:var(--krem);display:flex;align-items:center;justify-content:center;font-family:var(--baslik);font-size:48px;color:var(--vurgu);border:4px solid #fff;box-shadow:var(--golge)}
  .uye .resim img{width:100%;height:100%;object-fit:cover}
  .uye .unvan{color:var(--vurgu);font-weight:700;font-size:14.5px}
  .uye .ac{font-size:15px;color:var(--soluk);margin-top:8px}
  .duyuru{background:#fff;border-radius:6px;padding:26px;box-shadow:var(--golge);border-top:4px solid var(--vurgu)}
  .duyuru time{display:block;font-size:13px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--vurgu);margin-bottom:8px}
  .duyuru p{margin-top:10px;font-size:15.5px}
  .sss details{border-bottom:1px solid var(--cizgi);padding:20px 0}
  .sss summary{cursor:pointer;list-style:none;display:flex;justify-content:space-between;gap:16px;font-family:var(--baslik);font-size:20px;color:var(--koyu)}
  .sss summary::-webkit-details-marker{display:none}
  .sss summary .arti{color:var(--vurgu);font-size:26px;line-height:1;transition:transform .2s ease}
  .sss details[open] .arti{transform:rotate(45deg)}
  .sss .cevap{margin-top:12px}
  .yazi-blok{white-space:pre-line}

  /* Ziyaret + iletişim */
  .ziyaret{display:grid;gap:30px}
  @media(min-width:960px){.ziyaret{grid-template-columns:5fr 6fr;gap:44px;align-items:start}}
  .kanal{display:flex;gap:16px;align-items:flex-start;padding:16px 0;border-bottom:1px solid var(--cizgi);text-decoration:none}
  .kanal .yuvar{width:46px;height:46px;border-radius:50%;background:#fff;color:var(--vurgu);display:flex;align-items:center;justify-content:center;flex:none;box-shadow:0 4px 14px -8px rgba(0,0,0,.3)}
  .kanal b{display:block;color:var(--koyu);font-family:var(--baslik);font-weight:500;font-size:18px}
  .kanal span span{color:var(--govde);font-size:15.5px;overflow-wrap:anywhere}
  .harita{width:100%;height:260px;border:0;border-radius:6px;margin-top:24px;box-shadow:var(--golge)}
  .form-kart{background:#fff;border-radius:10px;padding:clamp(24px,3vw,40px);box-shadow:var(--golge);border-top:6px solid var(--vurgu)}
  .form-kart h3{font-size:clamp(24px,2.4vw,30px)}
  .form-kart .alt{color:var(--soluk);font-size:15.5px;margin-top:6px}
  .form-kart form{display:grid;gap:16px;margin-top:22px}
  .form-kart .iki{display:grid;gap:16px}
  @media(min-width:560px){.form-kart .iki{grid-template-columns:1fr 1fr}}
  .form-kart label{display:block;font-weight:800;font-size:14px;color:var(--ink);margin-bottom:6px}
  .form-kart input,.form-kart select,.form-kart textarea{width:100%;font:inherit;font-size:16px;padding:13px 14px;border:1.5px solid var(--cizgi);border-radius:6px;background:#fff;color:var(--ink)}
  .form-kart input:focus,.form-kart select:focus,.form-kart textarea:focus{outline:none;border-color:var(--vurgu)}
  .form-kart .not{font-size:13.5px;color:var(--soluk)}
  .basari{background:#e8f6ee;color:#14532d;border-radius:6px;padding:14px 16px;font-weight:700}
  .hata{color:#b42318;font-size:13.5px;margin-top:4px}

  /* İç sayfa başlığı */
  .sayfa-basi{position:relative;background-color:var(--koyu);background-image:var(--desen);color:#fff;padding:96px 0 84px;overflow:hidden}
  .sayfa-basi .arka{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.3}
  .sayfa-basi .kap{position:relative}
  .sayfa-basi h1{color:#fff;font-size:clamp(30px,4.6vw,54px);text-transform:uppercase;letter-spacing:.05em}
  .sayfa-basi .yol{font-size:14.5px;color:rgba(255,255,255,.82);margin-bottom:12px}
  .sayfa-basi .yol a{text-decoration:none}

  /* Alt bilgi */
  .altbilgi{background:var(--koyu2);color:rgba(255,255,255,.78);padding:72px 0 0;font-size:15.5px}
  .alt-izgara{display:grid;gap:38px}
  @media(min-width:700px){.alt-izgara{grid-template-columns:1fr 1fr}}
  @media(min-width:1040px){.alt-izgara{grid-template-columns:1.5fr .9fr 1.4fr 1.1fr}}
  .altbilgi h4{color:#fff;font-size:14.5px;font-weight:500;letter-spacing:.2em;text-transform:uppercase;margin-bottom:18px;padding-bottom:12px;border-bottom:2px solid var(--vurgu);display:inline-block}
  .altbilgi ul{list-style:none;padding:0;margin:0;display:grid;gap:11px}
  .altbilgi a{text-decoration:none;color:rgba(255,255,255,.88)}
  .altbilgi a:hover{color:#fff;text-decoration:underline}
  .altbilgi .marka-ad b{color:#fff}
  .altbilgi .tanitim{margin-top:18px;line-height:1.7}
  .altbilgi .iletisim-satir{display:flex;gap:10px;align-items:flex-start;overflow-wrap:anywhere}
  .altbilgi .iletisim-satir .ikon{width:18px;height:18px;color:var(--vurgu);margin-top:4px}
  .altbilgi .btn:hover{text-decoration:none}
  .alt-alt{margin-top:56px;border-top:1px solid rgba(255,255,255,.12);padding:22px 0 26px;display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px 24px;font-size:13.5px;color:rgba(255,255,255,.6)}
  .alt-alt nav{display:flex;flex-wrap:wrap;gap:8px 20px}
  @media(max-width:899px){.altbilgi{padding-bottom:76px}}

  /* Mobil alt çubuk */
  .mobil-cubuk{position:fixed;left:0;right:0;bottom:0;z-index:55;display:grid;grid-template-columns:repeat(var(--adet,3),1fr);gap:8px;padding:10px max(10px,env(safe-area-inset-left,0px)) calc(10px + env(safe-area-inset-bottom,0px));background:#fff;box-shadow:0 -8px 24px -12px rgba(0,0,0,.3)}
  .mobil-cubuk .btn{padding:13px 8px;font-size:14.5px}
  @media(min-width:900px){.mobil-cubuk{display:none}}
  .onizleme{background:#ffe27a;color:#3d2e00;font-weight:800;font-size:13.5px;padding:7px 16px;text-align:center}

  /* Beliren bölümler (yalnızca JS açıksa) */
  .js .gorun{opacity:0;transform:translateY(22px);transition:opacity .8s ease,transform .8s ease}
  .js .gorun.acik{opacity:1;transform:none}
  @media(prefers-reduced-motion:reduce){.js .gorun{opacity:1;transform:none;transition:none}.acilis .foto{animation:none}}

  /* Işık kutusu */
  .isik{position:fixed;inset:0;z-index:90;background:rgba(10,10,20,.92);display:none;align-items:center;justify-content:center;padding:20px}
  .isik.acik{display:flex}
  .isik img{max-width:min(1100px,92vw);max-height:84vh;border-radius:6px}
  .isik button{position:absolute;background:rgba(255,255,255,.12);color:#fff;border:0;width:52px;height:52px;border-radius:50%;font-size:26px;cursor:pointer}
  .isik .kapat{top:18px;right:18px}
  .isik .onceki{left:18px;top:50%;transform:translateY(-50%)}
  .isik .sonraki{right:18px;top:50%;transform:translateY(-50%)}
</style>
<script>document.documentElement.classList.add('js')</script>
</head>
<body>
@if($facility->isHealthProvider())<div style="position:relative;z-index:80;padding:8px 12px;">@include('themes._shared.partials.hekim-uyari', ['boyut' => 'inherit'])</div>@endif
@php
  $ikonTel = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8.1 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.8 2z"/></svg>';
  $ikonWa = '<svg class="ikon" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.4.1-.2 0-.3 0-.5l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2l-.5-.3z"/></svg>';
  $ikonKonum = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s7-6.1 7-12a7 7 0 1 0-14 0c0 5.9 7 12 7 12z"/><circle cx="12" cy="10" r="2.6"/></svg>';
  $ikonPosta = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>';
  $ikonSaat = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
  $ikonYatak = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v12M21 19v-6a3 3 0 0 0-3-3H3M7 10V8a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>';
  $ikonTik = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
  $ikonTakvim = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>';
  $ok = '<span aria-hidden="true">→</span>';
  $ziyaretLink = '#iletisim';
  $acilisVar = $kapak || $kendiVideo;
@endphp

@if($demoPro)
  <div class="onizleme">🏡 Sıcak Yuva tasarım önizlemesi</div>
@elseif($isPreview)
  <div class="onizleme">Önizleme: bu site henüz yayında değil. Yalnızca siz görüyorsunuz.</div>
@endif
<div class="bilgi-cubugu">
  <div class="kap">
    <span>@if($yer){!! $ikonKonum !!} {{ $yer }}@endif @if($saatOzet)&nbsp;·&nbsp; {{ $saatOzet }}@endif</span>
    <span style="gap:22px;">
      @if($eposta)<a href="mailto:{{ $eposta }}">{!! $ikonPosta !!} {{ $eposta }}</a>@endif
      @if($telLink)<a href="{{ $telLink }}" data-olay="arama">{!! $ikonTel !!} {{ $telefon }}</a>@endif
    </span>
  </div>
</div>

<header class="ust" id="ust">
  <div class="kap ic">
    <a href="{{ $link() }}" class="marka" aria-label="{{ $ad }} ana sayfa">
      @if($logo)
        <img src="{{ $logo }}" alt="{{ $ad }}">
      @else
        <span class="monogram" aria-hidden="true">{{ $harf }}</span>
        <span class="marka-ad"><b>{{ $ad }}</b>@if($f->category)<small>{{ $f->category->name }}</small>@endif</span>
      @endif
    </a>
    <nav class="menu" aria-label="Ana menü">
      <a href="{{ $link() }}" class="{{ $sayfa === '' ? 'aktif' : '' }}">Ana Sayfa</a>
      @foreach($sayfalar as $k => $etiket)
        <a href="{{ $link($k) }}" class="{{ $sayfa === $k ? 'aktif' : '' }}">{{ $etiket }}</a>
      @endforeach
    </nav>
    <a href="{{ $ziyaretLink }}" class="btn btn-vurgu ust-cta">{!! $ikonTakvim !!} Ziyaret Planlayın</a>
    <button type="button" class="hamburger" id="menuAc" aria-label="Menüyü aç" aria-controls="cekmece" aria-expanded="false">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
    </button>
  </div>
</header>

<div class="cekmece" id="cekmece" aria-hidden="true">
  <button type="button" class="kapat" id="menuKapat" aria-label="Menüyü kapat">✕</button>
  <nav aria-label="Mobil menü">
    <a href="{{ $link() }}">Ana Sayfa</a>
    @foreach($sayfalar as $k => $etiket)<a href="{{ $link($k) }}">{{ $etiket }}</a>@endforeach
  </nav>
  <div class="alt-btn">
    <a href="{{ $ziyaretLink }}" class="btn btn-vurgu">{!! $ikonTakvim !!} Ziyaret Planlayın</a>
    @if($waLink)<a href="{{ $waLink }}" class="btn btn-wa" data-olay="whatsapp" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp'tan Yazın</a>@endif
    @if($telLink)<a href="{{ $telLink }}" class="btn btn-beyaz" data-olay="arama">{!! $ikonTel !!} {{ $telefon }}</a>@endif
  </div>
</div>

@if($sayfa === '')
  {{-- Açılış: tam genişlik fotoğraf / video + üstüne taşan desenli bant --}}
  @if($acilisVar)
    <section class="acilis" aria-label="{{ $ad }}">
      @if($kendiVideo)
        <video src="{{ $kendiVideo }}" autoplay muted loop playsinline preload="metadata" @if($kapak) poster="{{ $foto($kapak) }}" @endif></video>
      @else
        <img class="foto" src="{{ $foto($kapak) }}" alt="{{ $ad }}" fetchpriority="high">
      @endif
      @if($puan >= 4.5)
        <div class="rozet"><b>{{ number_format($puan, 1, ',', '') }}</b><span class="y" aria-hidden="true">★★★★★</span><span>Google<br>puanı</span></div>
      @endif
    </section>
  @endif
  <div class="{{ $acilisVar ? 'kap' : '' }}">
    <div class="bant {{ $acilisVar ? '' : 'tam' }}">
      <span class="ust-yazi">{{ $f->category->name ?? 'Hoş geldiniz' }}@if($yer) · {{ $yer }}@endif</span>
      <h2>{{ $slogan }}</h2>
      <div class="btnler">
        <a href="#iletisim" class="btn btn-beyaz">{!! $ikonTakvim !!} Ziyaret Planlayın</a>
        @if($waLink)<a href="{{ $waLink }}" class="btn btn-wa" data-olay="whatsapp" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp</a>@endif
        @if($telLink)<a href="{{ $telLink }}" class="btn btn-cizgi" data-olay="arama">{!! $ikonTel !!} {{ $telefon }}</a>@endif
      </div>
      @php $puanBantta = $puan >= 4 && ! ($acilisVar && $puan >= 4.5); @endphp
      @if($puanBantta || $bosYer)
        <div class="guven">
          @if($puanBantta)<span><span class="yildiz" aria-hidden="true">★★★★★</span> Google'da {{ number_format($puan, 1, ',', '') }} puan</span>@endif
          @if($bosYer)<span>{!! $ikonYatak !!} {{ $bosYer }}</span>@endif
        </div>
      @endif
    </div>
  </div>

  {{-- Hoş geldiniz --}}
  <section class="bolum hosgeldin">
    <div class="kap">
      <div class="gorun">
        <span class="kucuk">Hoş geldiniz</span>
        <h1>{{ $ad }}</h1>
        <div class="cizgi-sus"></div>
      </div>
      @if($yaziOrnegi)
        <div class="gorun yazi-ornegi">
          <h2 class="vurgu-baslik">{{ $altSlogan }}</h2>
          <p><b>Kurumunuzun hikâyesi burada yer alacak.</b> Tanıtım yazınızı bizim ekibimiz sizin için hazırlayabilir ya da panelinizden kendiniz yazabilirsiniz: kuruluş hikâyeniz, bakım anlayışınız, bir gününüz nasıl geçer, ekibiniz…</p>
        </div>
      @endif
      @if($kisaHakkimizda !== '')
        @php $hgFoto = $azFoto ? null : $fotoSec(0); @endphp
        <div class="{{ $hgFoto ? 'ikili' : 'sade' }}" style="margin-top:56px;{{ $hgFoto ? 'text-align:left;' : '' }}">
          <div class="yazi gorun">
            <h2 class="vurgu-baslik">{{ $altSlogan }}</h2>
            <p style="margin-top:18px;">{{ $kisaHakkimizda }}</p>
            @if(isset($sayfalar['hakkimizda']))<a href="{{ $link('hakkimizda') }}" class="ok-link">Bizi daha yakından tanıyın {!! $ok !!}</a>@endif
          </div>
          @if($hgFoto)
            <div class="foto-kutu gorun"><img src="{{ $foto($hgFoto) }}" alt="{{ $ad }}" loading="lazy"></div>
          @endif
        </div>
      @endif
    </div>
  </section>

  {{-- Rakamlar (kurum girdiyse) --}}
  @if($rakamlar)
    <div class="kap" style="margin-bottom:20px;">
      <div class="gorun" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:2px;background:var(--cizgi);border-radius:6px;overflow:hidden;">
        @foreach($rakamlar as $rk)<div style="background:#fff;padding:28px 18px;text-align:center;"><b style="display:block;font-family:var(--baslik);font-size:40px;font-weight:500;color:var(--vurgu);line-height:1.1;">{{ $rk['deger'] }}</b><span style="font-weight:700;color:var(--koyu);">{{ $rk['etiket'] }}</span></div>@endforeach
      </div>
    </div>
  @endif

  {{-- Hizmetler: fotoğraf + liste (dönüşümlü) --}}
  @if($hizmetler->isNotEmpty())
    @php $hzFoto = $azFoto ? null : $fotoSec(1); $kucuk = $azFoto ? null : $fotoSec(2); @endphp
    <section class="bolum krem">
      <div class="kap {{ $hzFoto ? 'ikili ters' : 'sade' }}">
        @if($hzFoto)
          <div class="foto-kutu gorun">
            <img src="{{ $foto($hzFoto) }}" alt="{{ $ad }}" loading="lazy">
            @if($kucuk && $kucuk->id !== $hzFoto->id)<img class="kucuk-foto" src="{{ $foto($kucuk) }}" alt="" loading="lazy">@endif
          </div>
        @endif
        <div class="yazi gorun">
          <span class="ust-yazi">Bakım hizmetlerimiz</span>
          <h2>Sevdiklerinize sunduğumuz hizmetler</h2>
          <ul class="kontrol-listesi">
            @foreach($hizmetler->take(10) as $h)<li><span class="tik">{!! $ikonTik !!}</span>{{ $h }}</li>@endforeach
          </ul>
          @if($bosYer)<div class="yer-rozeti">{!! $ikonYatak !!} Kontenjan durumu: {{ $bosYer }}</div>@endif
          <div style="margin-top:30px;display:flex;flex-wrap:wrap;gap:12px;{{ $hzFoto ? '' : 'justify-content:center;' }}">
            <a href="#iletisim" class="btn btn-koyu">{!! $ikonTakvim !!} Ziyaret Planlayın</a>
            @if($hizmetler->count() > 10 || $menuGorsel)<a href="{{ $link('hizmetler') }}" class="btn btn-beyaz">Tüm hizmetler</a>@endif
          </div>
        </div>
      </div>
    </section>
  @endif

  {{-- Değerler (kurum girdiyse) --}}
  @if($degerler)
    <section class="bolum">
      <div class="kap">
        <div class="ortala gorun"><span class="ust-yazi">Bakım anlayışımız</span><h2>Bizi farklı kılan değerler</h2></div>
        <div class="izgara">
          @foreach($degerler as $d)
            <div class="duyuru gorun"><time>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</time><h3>{{ $d['baslik'] }}</h3>@if($d['metin'])<p>{{ $d['metin'] }}</p>@endif</div>
          @endforeach
        </div>
      </div>
    </section>
  @endif

  {{-- Kartlık şerit --}}
  @if($kartlar->count() >= 2)
    <section class="bolum {{ $degerler ? 'krem' : '' }}">
      <div class="kap">
        <div class="ortala gorun"><span class="ust-yazi">Kurumumuzu tanıyın</span><h2>Sizi aramızda görmekten mutluluk duyarız</h2></div>
        <div class="kartlar" style="--adet:{{ $kartlar->count() }};">
          @foreach($kartlar as $k)
            @php $kFoto = $azFoto ? null : $fotoSec($loop->index + 3); @endphp
            <a href="{{ $k['l'] }}" class="kart gorun">
              @if($kFoto)<div class="resim"><img src="{{ $foto($kFoto) }}" alt="" loading="lazy"></div>@else<div style="height:6px;background:var(--vurgu);"></div>@endif
              <div class="ic"><h3>{{ $k['b'] }}</h3>@if($k['m'] !== '')<p>{{ $k['m'] }}</p>@endif<span class="ok-link">İncele {!! $ok !!}</span></div>
            </a>
          @endforeach
        </div>
      </div>
    </section>
  @endif

  {{-- Aile yorumu bandı --}}
  @if($yorumlar->isNotEmpty())
    <section class="bolum yorum-bandi">
      <div class="kap">
        <span class="ust-yazi">Aileler ne diyor?</span>
        <div class="yorum-alani" id="yorumlar">
          @foreach($yorumlar as $y)
            <figure class="yorum-tek {{ $loop->first ? 'aktif' : '' }}">
              <span class="tirnak" aria-hidden="true">“</span>
              <blockquote>{{ \Illuminate\Support\Str::limit(trim($y['metin'], " \t\n\r\0\x0B\"“”"), 340, '…', preserveWords: true) }}</blockquote>
              <figcaption><span class="yildiz" aria-label="{{ $y['puan'] }} yıldız">{{ str_repeat('★', max(1, min(5, $y['puan']))) }}</span><br>{{ $y['ad'] }}</figcaption>
            </figure>
          @endforeach
        </div>
        @if($yorumlar->count() > 1)
          <div class="noktalar" id="yorumNokta">@foreach($yorumlar as $y)<button type="button" class="{{ $loop->first ? 'aktif' : '' }}" aria-label="{{ $loop->iteration }}. yorum"></button>@endforeach</div>
        @endif
      </div>
    </section>
  @endif

  {{-- Galeri --}}
  @if($site->sectionEnabled('galeri') && $fotolar->isNotEmpty())
    <section class="bolum">
      <div class="kap">
        <div class="bolum-bas gorun">
          <div><span class="ust-yazi">Galeri</span><h2>Kurumumuzdan kareler</h2></div>
          @if($fotolar->count() > 5)<a href="{{ $link('galeri') }}" class="ok-link">Tüm fotoğraflar {!! $ok !!}</a>@endif
        </div>
        <div class="galeri" data-galeri>
          @foreach($fotolar->take(5) as $g)
            <a href="{{ $foto($g) }}" class="gorun {{ $loop->first && $fotolar->count() >= 3 ? 'buyuk' : '' }}" data-isik><img src="{{ $foto($g) }}" alt="{{ $ad }} fotoğraf {{ $loop->iteration }}" loading="lazy"></a>
          @endforeach
        </div>
      </div>
    </section>
  @endif

  @include('themes._shared.kurum-sitesi._sanal_tur', ['f' => $facility, 'vurgu' => 'var(--vurgu)'])

  {{-- Tanıtım filmi --}}
  @if($video)
    <section class="bolum krem">
      <div class="kap">
        <div class="ortala gorun"><span class="ust-yazi">Tanıtım filmi</span><h2>Kurumumuzu yakından görün</h2></div>
        <div class="video-kutu gorun"><iframe src="{{ $video }}" title="{{ $ad }} tanıtım videosu" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
      </div>
    </section>
  @endif

  {{-- Ekibimiz --}}
  @if($ekip)
    <section class="bolum">
      <div class="kap">
        <div class="ortala gorun"><span class="ust-yazi">Ekibimiz</span><h2>Sevdiklerinize emanet ettiğiniz ekip</h2></div>
        <div class="izgara">
          @foreach(array_slice($ekip, 0, 4) as $u)
            <div class="uye gorun"><div class="resim">@if(! empty($u['foto']))<img src="{{ facility_asset($u['foto']) }}" alt="{{ $u['ad'] }}" loading="lazy">@else{{ mb_substr($u['ad'], 0, 1, 'UTF-8') }}@endif</div><h3>{{ $u['ad'] }}</h3>@if(! empty($u['unvan']))<div class="unvan">{{ $u['unvan'] }}</div>@endif</div>
          @endforeach
        </div>
      </div>
    </section>
  @endif

  {{-- Duyurular --}}
  @if($duyurular)
    <section class="bolum krem">
      <div class="kap">
        <div class="bolum-bas gorun"><div><span class="ust-yazi">Duyurular</span><h2>Kurumumuzdan haberler</h2></div>@if(count($duyurular) > 3)<a href="{{ $link('duyurular') }}" class="ok-link">Tüm duyurular {!! $ok !!}</a>@endif</div>
        <div class="izgara">
          @foreach(array_slice($duyurular, 0, 3) as $d)
            <article class="duyuru gorun">@if(! empty($d['tarih']))<time datetime="{{ $d['tarih'] }}">{{ \Illuminate\Support\Carbon::parse($d['tarih'])->locale('tr')->translatedFormat('j F Y') }}</time>@endif<h3>{{ $d['baslik'] }}</h3>@if(! empty($d['metin']))<p>{{ \Illuminate\Support\Str::limit($d['metin'], 200) }}</p>@endif</article>
          @endforeach
        </div>
      </div>
    </section>
  @endif

  {{-- SSS --}}
  @if($sss)
    <section class="bolum">
      <div class="kap" style="max-width:920px;">
        <div class="ortala gorun"><span class="ust-yazi">Sık sorulan sorular</span><h2>Merak ettikleriniz</h2></div>
        <div class="sss gorun">@foreach(array_slice($sss, 0, 5) as $s)<details @if($loop->first) open @endif><summary>{{ $s['soru'] }}<span class="arti" aria-hidden="true">+</span></summary><div class="cevap">{{ $s['cevap'] }}</div></details>@endforeach</div>
      </div>
    </section>
  @endif
@else
  {{-- İç sayfa başlığı --}}
  @php $basFoto = $azFoto ? null : $fotoSec((int) array_search($sayfa, array_keys($sayfalar), true)); @endphp
  <section class="sayfa-basi">
    @if($basFoto)<img class="arka" src="{{ $foto($basFoto) }}" alt="">@endif
    <div class="kap">
      <div class="yol"><a href="{{ $link() }}">Ana Sayfa</a> &nbsp;/&nbsp; {{ $sayfaAdi }}</div>
      <h1>{{ $sayfaBasligi }}</h1>
    </div>
  </section>

  @if($sayfa === 'hakkimizda')
    @php $hkFoto = $azFoto ? null : $fotoSec(0); $k2 = $azFoto ? null : $fotoSec(1); @endphp
    <section class="bolum">
      <div class="kap {{ $hkFoto ? 'ikili' : 'sade' }}" style="align-items:start;text-align:left;">
        <div class="yazi gorun">
          <span class="ust-yazi">{{ $ad }}</span>
          <h2 class="vurgu-baslik">{{ $altSlogan }}</h2>
          <div class="yazi-blok" style="margin-top:20px;">{{ $hakkimizda }}</div>
        </div>
        @if($hkFoto)<div class="foto-kutu gorun"><img src="{{ $foto($hkFoto) }}" alt="{{ $ad }}" loading="lazy">@if($k2 && $k2->id !== $hkFoto->id)<img class="kucuk-foto" src="{{ $foto($k2) }}" alt="" loading="lazy">@endif</div>@endif
      </div>
    </section>
    @if($degerler)
      <section class="bolum krem"><div class="kap"><div class="ortala gorun"><span class="ust-yazi">Bakım anlayışımız</span><h2>Bizi farklı kılan değerler</h2></div><div class="izgara">@foreach($degerler as $d)<div class="duyuru gorun"><time>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</time><h3>{{ $d['baslik'] }}</h3>@if($d['metin'])<p>{{ $d['metin'] }}</p>@endif</div>@endforeach</div></div></section>
    @endif
    @if($video)
      <section class="bolum"><div class="kap"><div class="video-kutu gorun"><iframe src="{{ $video }}" title="{{ $ad }} tanıtım videosu" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div></div></section>
    @endif
  @elseif($sayfa === 'hizmetler')
    <section class="bolum">
      <div class="kap sade" style="max-width:960px;">
        <span class="ust-yazi gorun">{{ $f->category->name ?? 'Hizmetlerimiz' }}</span>
        <h2 class="gorun">Sevdiklerinize sunduğumuz hizmetler</h2>
        <ul class="kontrol-listesi gorun" style="margin-top:34px;">@foreach($hizmetler as $h)<li><span class="tik">{!! $ikonTik !!}</span>{{ $h }}</li>@endforeach</ul>
        @if($bosYer)<div class="yer-rozeti gorun">{!! $ikonYatak !!} Kontenjan durumu: {{ $bosYer }}</div>@endif
      </div>
    </section>
    @if($menuGorsel)
      <section class="bolum krem"><div class="kap" style="max-width:900px;"><div class="ortala gorun"><span class="ust-yazi">Beslenme</span><h2>Yemek menümüz</h2></div><a href="{{ $menuGorsel }}" target="_blank" rel="noopener" class="gorun"><img src="{{ $menuGorsel }}" alt="{{ $ad }} yemek menüsü" loading="lazy" style="border-radius:6px;box-shadow:var(--golge);"></a></div></section>
    @endif
  @elseif($sayfa === 'galeri')
    <section class="bolum">
      <div class="kap">
        <div class="galeri" data-galeri>@foreach($fotolar as $g)<a href="{{ $foto($g) }}" class="gorun {{ $loop->first && $fotolar->count() >= 3 ? 'buyuk' : '' }}" data-isik><img src="{{ $foto($g) }}" alt="{{ $ad }} fotoğraf {{ $loop->iteration }}" loading="lazy"></a>@endforeach</div>
      </div>
    </section>
  @elseif($sayfa === 'ekibimiz')
    <section class="bolum"><div class="kap"><div class="izgara">@foreach($ekip as $u)<div class="uye gorun"><div class="resim">@if(! empty($u['foto']))<img src="{{ facility_asset($u['foto']) }}" alt="{{ $u['ad'] }}" loading="lazy">@else{{ mb_substr($u['ad'], 0, 1, 'UTF-8') }}@endif</div><h3>{{ $u['ad'] }}</h3>@if(! empty($u['unvan']))<div class="unvan">{{ $u['unvan'] }}</div>@endif @if(! empty($u['aciklama']))<p class="ac">{{ $u['aciklama'] }}</p>@endif</div>@endforeach</div></div></section>
  @elseif($sayfa === 'duyurular')
    <section class="bolum"><div class="kap" style="max-width:920px;display:grid;gap:22px;">@foreach($duyurular as $d)<article class="duyuru gorun">@if(! empty($d['tarih']))<time datetime="{{ $d['tarih'] }}">{{ \Illuminate\Support\Carbon::parse($d['tarih'])->locale('tr')->translatedFormat('j F Y') }}</time>@endif<h3>{{ $d['baslik'] }}</h3>@if(! empty($d['metin']))<p>{{ $d['metin'] }}</p>@endif</article>@endforeach</div></section>
  @elseif($sayfa === 'sss')
    <section class="bolum"><div class="kap" style="max-width:920px;"><div class="sss gorun">@foreach($sss as $s)<details @if($loop->first) open @endif><summary>{{ $s['soru'] }}<span class="arti" aria-hidden="true">+</span></summary><div class="cevap">{{ $s['cevap'] }}</div></details>@endforeach</div></div></section>
  @endif
@endif

{{-- Ziyaret planlama + iletişim (her sayfanın sonunda) --}}
<section class="bolum krem" id="iletisim">
  <div class="kap">
    <div class="ortala gorun"><span class="ust-yazi">Ziyaret ve iletişim</span><h2>Kurumumuzu yerinde görün</h2><p style="margin:14px auto 0;max-width:620px;color:var(--soluk);">Size uygun günü seçin, ziyaretinizi birlikte planlayalım. Sorularınız için bize her zaman ulaşabilirsiniz.</p></div>
    <div class="ziyaret">
      <div class="gorun">
        @if($telLink)<a href="{{ $telLink }}" class="kanal" data-olay="arama"><span class="yuvar">{!! $ikonTel !!}</span><span><b>Telefon</b><span>{{ $telefon }}</span></span></a>@endif
        @if($waLink)<a href="{{ $waLink }}" class="kanal" data-olay="whatsapp" target="_blank" rel="noopener"><span class="yuvar" style="color:#1f9d55;">{!! $ikonWa !!}</span><span><b>WhatsApp</b><span>Mesaj gönderin, hızlıca dönelim</span></span></a>@endif
        @if($eposta)<a href="mailto:{{ $eposta }}" class="kanal"><span class="yuvar">{!! $ikonPosta !!}</span><span><b>E-posta</b><span>{{ $eposta }}</span></span></a>@endif
        @if($adres)<a href="{{ $haritaLink ?: '#iletisim' }}" class="kanal" @if($haritaLink) target="_blank" rel="noopener" @endif><span class="yuvar">{!! $ikonKonum !!}</span><span><b>Adres</b><span>{{ $adres }}</span></span></a>@endif
        @if($saatMetni !== '')<div class="kanal"><span class="yuvar">{!! $ikonSaat !!}</span><span><b>Çalışma saatleri</b><span>{{ $saatMetni }}</span></span></div>@endif
        @if($haritaVar)<iframe class="harita" title="{{ $ad }} harita" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q={{ $f->lat }},{{ $f->lng }}&z=15&output=embed"></iframe>@endif
      </div>
      <div class="form-kart gorun">
        <h3>Ziyaret planlayın</h3>
        <p class="alt">Bilgilerinizi bırakın, sizi arayıp ziyaret gününüzü netleştirelim.</p>
        <form method="POST" action="{{ $formAction }}">
          @csrf
          @include('themes._shared.partials.honeypot')
          @if($sayfa === 'iletisim')<input type="hidden" name="kaynak" value="iletisim">@endif
          @if(session('kurum_sitesi_basarili'))<div class="basari" role="status">{{ session('kurum_sitesi_basarili') }}</div>@endif
          <div class="iki">
            <div>
              <label for="sy-ad">Adınız soyadınız</label>
              <input id="sy-ad" name="full_name" value="{{ old('full_name') }}" required maxlength="120" autocomplete="name">
              @error('full_name')<div class="hata">{{ $message }}</div>@enderror
            </div>
            <div>
              <label for="sy-tel">Telefonunuz</label>
              <input id="sy-tel" name="phone" value="{{ old('phone') }}" required maxlength="30" inputmode="tel" autocomplete="tel">
              @error('phone')<div class="hata">{{ $message }}</div>@enderror
            </div>
          </div>
          <div class="iki">
            <div>
              <label for="sy-gun">Ziyaret günü (isteğe bağlı)</label>
              <input id="sy-gun" type="date" name="ziyaret_gunu" value="{{ old('ziyaret_gunu') }}" min="{{ now()->toDateString() }}" max="{{ now()->addMonths(3)->toDateString() }}">
              @error('ziyaret_gunu')<div class="hata">{{ $message }}</div>@enderror
            </div>
            <div>
              <label for="sy-saat">Uygun saat</label>
              <select id="sy-saat" name="ziyaret_saati">
                <option value="">Fark etmez</option>
                @foreach(\App\Http\Controllers\Public\KurumSitesiController::ZIYARET_SAATLERI as $s)<option value="{{ $s }}" @selected(old('ziyaret_saati') === $s)>{{ $s }}</option>@endforeach
              </select>
            </div>
          </div>
          <div>
            <label for="sy-mesaj">Mesajınız (isteğe bağlı)</label>
            <textarea id="sy-mesaj" name="message" rows="3" maxlength="2000" placeholder="Yakınınızın durumu, merak ettikleriniz…">{{ old('message') }}</textarea>
          </div>
          @if($whatsapp)
            <button type="submit" class="btn btn-wa" style="width:100%;">{!! $ikonWa !!} WhatsApp ile Gönder</button>
            <p class="not">Gönder'e basınca WhatsApp açılır, mesajınız hazır yazılı gelir; göndermeniz yeterli.</p>
          @else
            <button type="submit" class="btn btn-koyu" style="width:100%;">{!! $ikonTakvim !!} Ziyaret Talebi Gönder</button>
            <p class="not">Bilgileriniz yalnızca size dönüş yapılması için kullanılır.</p>
          @endif
        </form>
      </div>
    </div>
  </div>
</section>

<footer class="altbilgi">
  <div class="kap">
    <div class="alt-izgara">
      <div>
        <a href="{{ $link() }}" class="marka">
          @if($logo)<img src="{{ $logo }}" alt="{{ $ad }}">@else<span class="monogram" aria-hidden="true">{{ $harf }}</span><span class="marka-ad"><b>{{ $ad }}</b>@if($f->category)<small>{{ $f->category->name }}</small>@endif</span>@endif
        </a>
        @if($kisaHakkimizda !== '')<p class="tanitim">{{ \Illuminate\Support\Str::limit($kisaHakkimizda, 190, '…', preserveWords: true) }}</p>@endif
      </div>
      <div>
        <h4>Sayfalar</h4>
        <ul>
          <li><a href="{{ $link() }}">Ana Sayfa</a></li>
          @foreach($sayfalar as $k => $etiket)<li><a href="{{ $link($k) }}">{{ $etiket }}</a></li>@endforeach
        </ul>
      </div>
      <div>
        <h4>İletişim</h4>
        <ul>
          @if($adres)<li class="iletisim-satir">{!! $ikonKonum !!}<span>{{ $adres }}@if($haritaLink)<br><a href="{{ $haritaLink }}" target="_blank" rel="noopener" style="color:var(--vurgu);font-weight:800;">Yol tarifi al →</a>@endif</span></li>@endif
          @if($telLink)<li class="iletisim-satir">{!! $ikonTel !!}<a href="{{ $telLink }}" data-olay="arama">{{ $telefon }}</a></li>@endif
          @if($waLink)<li class="iletisim-satir">{!! $ikonWa !!}<a href="{{ $waLink }}" data-olay="whatsapp" target="_blank" rel="noopener">WhatsApp'tan yazın</a></li>@endif
          @if($eposta)<li class="iletisim-satir">{!! $ikonPosta !!}<a href="mailto:{{ $eposta }}">{{ $eposta }}</a></li>@endif
        </ul>
      </div>
      <div>
        <h4>Ziyaret</h4>
        <ul>
          @if($saatMetni !== '')<li class="iletisim-satir">{!! $ikonSaat !!}<span>{{ $saatMetni }}</span></li>@endif
          @if($bosYer)<li class="iletisim-satir">{!! $ikonYatak !!}<span>{{ $bosYer }}</span></li>@endif
          <li><a href="{{ $ziyaretLink }}" class="btn btn-vurgu" style="margin-top:8px;color:#fff;">{!! $ikonTakvim !!} Ziyaret Planlayın</a></li>
        </ul>
      </div>
    </div>
    <div class="alt-alt">
      <span>© {{ now()->year }} {{ $ad }}. Tüm hakları saklıdır.</span>
      <nav aria-label="Yasal bağlantılar">
        <a href="{{ $anaSite }}/sayfa/kvkk" target="_blank" rel="noopener">KVKK Aydınlatma Metni</a>
        <a href="{{ $anaSite }}/sayfa/gizlilik-politikasi" target="_blank" rel="noopener">Gizlilik</a>
        <span>Altyapı: <a href="{{ $anaSite }}" target="_blank" rel="noopener">bakimevleri.com</a></span>
      </nav>
    </div>
  </div>
</footer>

@php $cubukAdet = 1 + ($telLink ? 1 : 0) + ($waLink ? 1 : 0); @endphp
<div class="mobil-cubuk" style="--adet:{{ $cubukAdet }};">
  @if($telLink)<a href="{{ $telLink }}" class="btn btn-koyu" data-olay="arama">{!! $ikonTel !!} Ara</a>@endif
  @if($waLink)<a href="{{ $waLink }}" class="btn btn-wa" data-olay="whatsapp" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp</a>@endif
  <a href="{{ $ziyaretLink }}" class="btn btn-vurgu">{!! $ikonTakvim !!} Ziyaret</a>
</div>


@if($demoPro)
  {{-- Demo: kurum rengini kendisi deneyebilsin. --}}
  <div class="renk-secici" role="group" aria-label="Renk seçin">
    <b>🎨 Renk seçin</b>
    <div class="liste">
      @foreach(\App\Models\FacilityWebsite::SICAK_RENKLER as $rk => $rv)
        <a href="{{ request()->fullUrlWithQuery(['tasarim' => 'sicak', 'renk' => $rk]) }}" class="{{ $rk === $renkTakimi ? 'secili' : '' }}" style="background:{{ $rv['koyu'] }};" title="{{ $rv['ad'] }}" aria-label="{{ $rv['ad'] }}"><i style="background:{{ $rv['vurgu'] }};"></i></a>
      @endforeach
    </div>
    <small>{{ \App\Models\FacilityWebsite::SICAK_RENKLER[$renkTakimi]['ad'] }}</small>
  </div>
@endif

<div class="isik" id="isik" role="dialog" aria-modal="true" aria-label="Fotoğraf">
  <button type="button" class="kapat" aria-label="Kapat">✕</button>
  <button type="button" class="onceki" aria-label="Önceki">‹</button>
  <img alt="">
  <button type="button" class="sonraki" aria-label="Sonraki">›</button>
</div>

<script>
(function () {
  var cekmece = document.getElementById('cekmece'), ac = document.getElementById('menuAc'), kapat = document.getElementById('menuKapat');
  function menu(acik) { cekmece.classList.toggle('acik', acik); cekmece.setAttribute('aria-hidden', acik ? 'false' : 'true'); ac.setAttribute('aria-expanded', acik ? 'true' : 'false'); document.body.style.overflow = acik ? 'hidden' : ''; }
  ac.addEventListener('click', function () { menu(true); });
  kapat.addEventListener('click', function () { menu(false); });
  cekmece.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { menu(false); }); });

  var ogeler = document.querySelectorAll('.gorun');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (g) { g.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('acik'); io.unobserve(x.target); } }); }, { rootMargin: '0px 0px -6% 0px', threshold: 0.06 });
    ogeler.forEach(function (o) { io.observe(o); });
  } else { ogeler.forEach(function (o) { o.classList.add('acik'); }); }

  // Aile yorumları: 8 saniyede bir sıradaki; noktaya basınca o yorum.
  var yorumlar = document.querySelectorAll('#yorumlar .yorum-tek'), noktalar = document.querySelectorAll('#yorumNokta button'), ys = 0, yz;
  function yorum(i) { ys = (i + yorumlar.length) % yorumlar.length; yorumlar.forEach(function (y, k) { y.classList.toggle('aktif', k === ys); }); noktalar.forEach(function (n, k) { n.classList.toggle('aktif', k === ys); }); }
  function yorumSaat() { clearInterval(yz); if (yorumlar.length > 1) yz = setInterval(function () { yorum(ys + 1); }, 8000); }
  noktalar.forEach(function (n, k) { n.addEventListener('click', function () { yorum(k); yorumSaat(); }); });
  yorumSaat();

  var isik = document.getElementById('isik'), resim = isik.querySelector('img'), liste = [], sira = 0;
  function goster(i) { sira = (i + liste.length) % liste.length; resim.src = liste[sira].href; resim.alt = liste[sira].querySelector('img').alt; }
  document.querySelectorAll('[data-galeri]').forEach(function (g) {
    var bag = Array.prototype.slice.call(g.querySelectorAll('[data-isik]'));
    bag.forEach(function (a, i) { a.addEventListener('click', function (e) { e.preventDefault(); liste = bag; goster(i); isik.classList.add('acik'); document.body.style.overflow = 'hidden'; }); });
  });
  function isikKapat() { isik.classList.remove('acik'); document.body.style.overflow = ''; }
  isik.querySelector('.kapat').addEventListener('click', isikKapat);
  isik.querySelector('.onceki').addEventListener('click', function () { goster(sira - 1); });
  isik.querySelector('.sonraki').addEventListener('click', function () { goster(sira + 1); });
  isik.addEventListener('click', function (e) { if (e.target === isik) isikKapat(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { isikKapat(); menu(false); }
    if (isik.classList.contains('acik') && e.key === 'ArrowLeft') goster(sira - 1);
    if (isik.classList.contains('acik') && e.key === 'ArrowRight') goster(sira + 1);
  });

  var token = document.querySelector('meta[name=csrf-token]').content;
  document.querySelectorAll('[data-olay]').forEach(function (a) {
    a.addEventListener('click', function () { try { var v = new FormData(); v.append('_token', token); v.append('tur', a.getAttribute('data-olay')); navigator.sendBeacon(@json($olayAdresi), v); } catch (e) {} });
  });
})();
</script>
</body>
</html>
