{{-- 15 Aralık 2026: kullanıcının talebi - kurum sitelerindeki "Sıcak Yuva" tasarımının doktor /
     fizyoterapist sürümü (aynı görsel dil, 8 renk, tek sayfa). Hukuki nedenlerle: hasta yorumu, puan,
     "en iyi" gibi ifadeler yok; iletişim formu yok (TTB md. 13), yalnızca doğrudan telefon / WhatsApp.
     Tanıtım yazısı yalnızca doktorun/adminin yazdığı metin; boşsa önizlemede yer tutucu, yayında gizli. --}}
@php
  $e = $expert;
  $renkTakimi = isset(\App\Models\FacilityWebsite::SICAK_RENKLER[$sicakRenk ?? '']) ? $sicakRenk : 'lacivert';
  $r = \App\Models\FacilityWebsite::SICAK_RENKLER[$renkTakimi];
  $r['yaprak'] = '%23'.ltrim($renkTakimi === 'yesil' ? '#ffffff' : $r['vurgu'], '#');
  $yaprakDeseni = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120' viewBox='0 0 120 120'%3E%3Cg fill='{$r['yaprak']}' fill-opacity='.14'%3E%3Cpath d='M20 60c0-18 12-30 30-34-4 18-14 30-30 34z'/%3E%3Cpath d='M70 100c2-16 14-26 30-28-4 16-14 26-30 28z'/%3E%3Cpath d='M78 30c10-12 24-14 34-10-8 10-20 14-34 10z'/%3E%3Cpath d='M8 104c8-10 20-12 28-8-6 8-16 12-28 8z'/%3E%3C/g%3E%3C/svg%3E\")";
  $ad = $site->fullName();
  $baslik = $site->heroTitle();
  $altBaslik = $site->heroSubtitle();
  $hakkimda = trim((string) $site->about_text);
  $yaziOrnegi = $hakkimda === '' && ($isPreview || $demoPro);
  $ilgi = $site->ilgiAlanlariListesi();
  $saatler = trim((string) $site->calisma_saatleri);
  $brans = $e->branch_label ?: $e->branch;
  $telefon = $e->phone;
  $telLink = $telefon ? 'tel:'.preg_replace('/[^0-9+]/', '', $telefon) : null;
  $waLink = $whatsapp ? 'https://wa.me/'.$whatsapp.'?text='.rawurlencode('Merhaba, randevu almak istiyorum.') : null;
  $yer = trim(($e->district ? $e->district.', ' : '').($e->city->name ?? ''), ', ');
  $adres = trim(($e->address ?: '').($e->district && ! str_contains((string) $e->address, (string) $e->district) ? ', '.$e->district : '').($e->city ? ' / '.$e->city->name : ''), ' ,/');
  $haritaLink = $e->google_maps_url ?: ($e->lat && $e->lng ? 'https://www.google.com/maps?q='.$e->lat.','.$e->lng : null);
  $foto = $site->photo_path ? facility_asset($site->photo_path) : null;
  $logo = $site->logo_path ? facility_asset($site->logo_path) : null;
  $harf = mb_strtoupper(mb_substr((string) $e->name, 0, 1, 'UTF-8'), 'UTF-8');
  $rakamlar = $site->listOf('stats');
  $sss = $site->listOf('faqs');
  $icerikTur = \App\Support\DoktorIcerik::tur($e->branch, $e->branch_label);
  $bransGiris = \App\Support\DoktorIcerik::gorsel($icerikTur, 'giris');
  $bransYan = \App\Support\DoktorIcerik::gorsel($icerikTur, 'yan');
  $bransBant = \App\Support\DoktorIcerik::gorsel($icerikTur, 'bant');
  $durumlar = \App\Support\DoktorIcerik::durumlar($icerikTur);
  $hazirlik = \App\Support\DoktorIcerik::hazirlik($icerikTur);
  $surec = \App\Support\DoktorIcerik::surec((bool) $whatsapp);
  $sssVarsayilan = ! $sss;
  if ($sssVarsayilan) {
      $sss = \App\Support\DoktorIcerik::varsayilanSss((bool) $whatsapp);
  }
  $duyurular = $site->listOf('announcements');
  $video = $site->videoEmbedUrl();
  $bolum = fn ($k) => $site->sectionEnabled($k);
  $saatGoster = $bolum('calisma_saatleri') && $saatler !== '';
  $saatOzet = $saatGoster ? \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $saatler), 60) : '';
  $ilgiGoster = $bolum('ilgi_alanlari') && $ilgi;
  $menu = array_filter([
      'hakkimda' => 'Hakkımda',
      'ilgi' => $ilgiGoster && count($ilgi) > 6 ? 'Uzmanlık Alanları' : null,
      'durumlar' => 'Başvuru Konuları',
      'surec' => 'Muayene Süreci',
      'duyurular' => $duyurular ? 'Duyurular' : null,
      'sss' => $sss ? 'S.S.S.' : null,
      'iletisim' => 'İletişim',
  ]);
  $metaAciklama = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $hakkimda ?: $altBaslik)), 155);
@endphp
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $site->seoBaslik() }}</title>
<meta name="description" content="{{ $site->seoAciklama() }}">
<meta name="robots" content="{{ $isPreview || $demoPro ? 'noindex,nofollow' : 'index,follow' }}">
<meta name="theme-color" content="{{ $r['koyu'] }}">
<link rel="canonical" href="{{ $site->publicUrl() }}">
<meta property="og:title" content="{{ $baslik }}">
<meta property="og:description" content="{{ $metaAciklama }}">
@if($foto)<meta property="og:image" content="{{ $foto }}">@endif
@if($logo)<link rel="icon" href="{{ $logo }}">@endif
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600&family=Nunito+Sans:opsz,wght@6..12,400;6..12,600;6..12,700;6..12,800&display=swap">
<link rel="preload" as="image" href="{{ $bransGiris }}">
<script type="application/ld+json">{!! json_encode(array_filter([
    '@'.'context' => 'https://schema.org', '@type' => 'Physician', 'name' => $ad, 'url' => $site->publicUrl(),
    'areaServed' => $yer ?: null, 'medicalSpecialty' => $brans ?: null, 'telephone' => $telefon ?: null, 'image' => $foto, 'description' => $metaAciklama ?: null,
    'address' => $adres ? ['@type' => 'PostalAddress', 'streetAddress' => $e->address, 'addressLocality' => $e->district, 'addressRegion' => $e->city->name ?? null, 'addressCountry' => 'TR'] : null,
]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@if($sss && ! $sssVarsayilan)
<script type="application/ld+json">{!! json_encode(['@'.'context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => collect($sss)->map(fn ($s) => ['@type' => 'Question', 'name' => $s['soru'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $s['cevap']]])->values()->all()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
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
<style>
  /* Doktor sürümüne özel */
  .acilis .temsili-not{position:absolute;z-index:2;left:16px;top:14px;background:rgba(0,0,0,.45);color:#fff;font-size:12px;font-weight:700;border-radius:4px;padding:4px 10px}
  .portre{position:relative}
  .portre img{width:100%;aspect-ratio:4/5;object-fit:cover;border-radius:6px;box-shadow:var(--golge)}
  .portre .unvan{position:absolute;left:18px;right:18px;bottom:-26px;background:var(--koyu);color:#fff;border-radius:6px;padding:14px 18px;border-left:5px solid var(--vurgu);box-shadow:var(--golge)}
  .portre .unvan b{display:block;font-family:var(--baslik);font-weight:500;font-size:19px;line-height:1.3}
  .portre .unvan span{font-size:13.5px;color:var(--bant-yazi)}
  .portre .temsili-not{position:absolute;left:10px;top:10px;background:rgba(0,0,0,.45);color:#fff;font-size:12px;font-weight:700;border-radius:4px;padding:3px 9px}
  @media(min-width:900px){.ikili.portreli{grid-template-columns:4fr 7fr}}
  .rakam-serit{display:grid;gap:18px;grid-template-columns:repeat(2,1fr);text-align:center}
  @media(min-width:800px){.rakam-serit{grid-template-columns:repeat(var(--adet,4),1fr)}}
  .rakam-serit b{display:block;font-family:var(--baslik);font-weight:500;font-size:clamp(34px,4vw,48px);color:var(--vurgu);line-height:1.1}
  .rakam-serit span{font-size:14.5px;font-weight:700;color:var(--koyu)}
  .durum{background:#fff;border-radius:6px;padding:26px;box-shadow:var(--golge);border-top:4px solid var(--vurgu)}
  .durum .no{display:block;font-family:var(--baslik);font-size:30px;color:var(--vurgu);line-height:1;margin-bottom:12px}
  .durum p{margin-top:10px;font-size:15.5px;color:var(--soluk)}
  .bant-foto{border-radius:6px;overflow:hidden;position:relative;margin-bottom:34px;box-shadow:var(--golge)}
  .bant-foto img{width:100%;aspect-ratio:21/7;object-fit:cover}
  @media(max-width:700px){.bant-foto img{aspect-ratio:16/9}}
  .bant-foto figcaption{position:absolute;left:12px;top:10px;background:rgba(0,0,0,.45);color:#fff;font-size:12px;font-weight:700;border-radius:4px;padding:3px 9px}
  .surec-bandi{background-color:var(--koyu);background-image:var(--desen);color:rgba(255,255,255,.86)}
  .surec-bandi h2,.surec-bandi h3{color:#fff}
  .surec-bandi .ust-yazi{color:var(--bant-yazi)}
  .adimlar{display:grid;gap:22px;counter-reset:adim}
  @media(min-width:800px){.adimlar{grid-template-columns:repeat(var(--adet,4),1fr)}}
  .adim{border-top:2px solid rgba(255,255,255,.22);padding-top:20px}
  .adim .no{display:inline-flex;width:44px;height:44px;border-radius:50%;background:var(--vurgu);color:#fff;align-items:center;justify-content:center;font-family:var(--baslik);font-size:20px;margin-bottom:14px}
  .adim p{margin-top:8px;font-size:15.5px}
  .hazirlik{margin-top:48px;background:rgba(255,255,255,.07);border-radius:10px;padding:26px clamp(18px,3vw,34px)}
  .hazirlik .kontrol-listesi li{color:#fff}
  .randevu-kart{background-color:var(--bant);background-image:var(--desen);color:#fff;border-radius:10px;padding:clamp(26px,3vw,42px);box-shadow:var(--golge);text-align:center}
  .randevu-kart h3{color:#fff;font-size:clamp(24px,2.6vw,32px);text-transform:uppercase;letter-spacing:.04em}
  .randevu-kart p{margin-top:12px;color:rgba(255,255,255,.88)}
  .randevu-kart .btnler{display:grid;gap:12px;margin-top:24px}
  .randevu-kart .saat{margin-top:22px;border-top:1px solid rgba(255,255,255,.22);padding-top:18px;white-space:pre-line;font-size:15px;color:rgba(255,255,255,.9)}
  @media(min-width:900px){#durumlar .izgara{grid-template-columns:repeat(3,1fr)}}
  .tibbi-not{font-size:14px;color:var(--soluk);background:var(--krem);border-radius:6px;padding:12px 16px}
  .hekim-uyari-kutu{position:relative;z-index:80;padding:8px 12px 0;background:#fff}
</style>
<script>document.documentElement.classList.add('js')</script>
</head>
<body>
<div class="hekim-uyari-kutu">@include('themes._shared.partials.hekim-uyari', ['boyut' => 'inherit'])</div>
@php
  $ikonTel = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8.1 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.8 2z"/></svg>';
  $ikonWa = '<svg class="ikon" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.4.1-.2 0-.3 0-.5l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2l-.5-.3z"/></svg>';
  $ikonKonum = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s7-6.1 7-12a7 7 0 1 0-14 0c0 5.9 7 12 7 12z"/><circle cx="12" cy="10" r="2.6"/></svg>';
  $ikonSaat = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
  $ikonTik = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
  $ikonTakvim = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>';
  $cubukAdet = ($telLink ? 1 : 0) + ($waLink ? 1 : 0);
@endphp

@if($demoPro)
  <div class="onizleme">🏡 Sıcak Yuva tasarım önizlemesi @if(! $site->isLive() && $site->demo_token)<a href="{{ $site->paketSayfasiUrl() }}" style="color:inherit;font-weight:900;text-decoration:underline;margin-left:8px;white-space:nowrap;">Paketleri incele →</a>@endif</div>
@elseif($isPreview)
  <div class="onizleme">Önizleme: bu site henüz yayında değil.</div>
@endif
<div class="bilgi-cubugu">
  <div class="kap">
    <span>@if($yer){!! $ikonKonum !!} {{ $yer }}@endif @if($saatOzet)&nbsp;·&nbsp; {{ $saatOzet }}@endif</span>
    <span>@if($telLink)<a href="{{ $telLink }}">{!! $ikonTel !!} {{ $telefon }}</a>@endif</span>
  </div>
</div>

<header class="ust" id="ust">
  <div class="kap ic">
    <a href="#" class="marka" aria-label="{{ $ad }}">
      @if($logo)
        <img src="{{ $logo }}" alt="{{ $ad }}">
      @else
        <span class="monogram" aria-hidden="true">{{ $harf }}</span>
        <span class="marka-ad"><b>{{ $ad }}</b>@if($brans)<small>{{ $brans }}</small>@endif</span>
      @endif
    </a>
    <nav class="menu" aria-label="Ana menü">
      @foreach($menu as $k => $etiket)<a href="#{{ $k }}">{{ $etiket }}</a>@endforeach
    </nav>
    <a href="#iletisim" class="btn btn-vurgu ust-cta">{!! $ikonTakvim !!} Randevu Alın</a>
    <button type="button" class="hamburger" id="menuAc" aria-label="Menüyü aç" aria-controls="cekmece" aria-expanded="false">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
    </button>
  </div>
</header>

<div class="cekmece" id="cekmece" aria-hidden="true">
  <button type="button" class="kapat" id="menuKapat" aria-label="Menüyü kapat">✕</button>
  <nav aria-label="Mobil menü">@foreach($menu as $k => $etiket)<a href="#{{ $k }}">{{ $etiket }}</a>@endforeach</nav>
  <div class="alt-btn">
    @if($waLink)<a href="{{ $waLink }}" class="btn btn-wa" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp'tan Yazın</a>@endif
    @if($telLink)<a href="{{ $telLink }}" class="btn btn-beyaz">{!! $ikonTel !!} {{ $telefon }}</a>@endif
  </div>
</div>

{{-- Açılış: branşa ait temsili fotoğraf + üstüne taşan desenli bant --}}
<section class="acilis" aria-label="{{ $ad }}">
  <img class="foto" src="{{ $bransGiris }}" alt="" fetchpriority="high">
  <span class="temsili-not">Temsili görsel</span>
</section>
<div class="kap">
  <div class="bant gorun">
    <span class="ust-yazi">{{ $brans ?: 'Muayenehane' }}@if($yer) · {{ $yer }}@endif</span>
    <h2>{{ $baslik }}</h2>
    @if($site->hero_subtitle && $altBaslik !== $baslik)<p style="margin-top:12px;color:rgba(255,255,255,.88);">{{ $altBaslik }}</p>@endif
    <div class="btnler">
      @if($telLink)<a href="{{ $telLink }}" class="btn btn-beyaz">{!! $ikonTel !!} Randevu için arayın</a>@endif
      @if($waLink)<a href="{{ $waLink }}" class="btn btn-cizgi" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp'tan yazın</a>@endif
    </div>
    <div class="guven">
      @if($e->clinic_name)<span>🏥 {{ $e->clinic_name }}</span>@endif
      @if($saatOzet)<span>{!! $ikonSaat !!} {{ $saatOzet }}</span>@endif
    </div>
  </div>
</div>

{{-- Hoş geldiniz: portre + doktorun kendi tanıtım yazısı --}}
<section class="bolum hosgeldin" id="hakkimda">
  <div class="kap">
    <p class="kucuk">Hoş geldiniz</p>
    <h1>{{ $ad }}</h1>
    <div class="cizgi-sus"></div>
    <div class="ikili portreli" style="margin-top:56px;text-align:left;">
      <div class="portre gorun">
        @if($foto)
          <img src="{{ $foto }}" alt="{{ $ad }}">
        @else
          <img src="{{ $bransYan }}" alt="{{ $brans ?: 'Muayenehane' }} - temsili görsel" loading="lazy"><span class="temsili-not">Temsili görsel</span>
        @endif
        <div class="unvan"><b>{{ $ad }}</b>@if($brans)<span>{{ $brans }}</span>@endif</div>
      </div>
      <div class="yazi gorun" style="padding-top:20px;">
        @if($hakkimda !== '')
          <span class="ust-yazi">Hakkımda</span>
          <div class="yazi-blok">{{ $hakkimda }}</div>
        @elseif($yaziOrnegi)
          <div class="yazi-ornegi" style="margin:0;">
            <h2 class="vurgu-baslik">Hakkımda</h2>
            <p><b>Tanıtım yazınız burada yer alacak.</b> Yazınızı bizim ekibimiz sizin için hazırlayabilir ya da siz bize iletebilirsiniz: eğitiminiz ve uzmanlık geçmişiniz, çalışma yaklaşımınız, muayenehanenizde hastalarınızı neler bekliyor…</p>
          </div>
        @else
          <span class="ust-yazi">{{ $brans ?: 'Muayenehane' }}</span>
          <h2 class="vurgu-baslik">{{ $altBaslik ?: $ad }}</h2>
        @endif
        @if($ilgiGoster)
          <ul class="kontrol-listesi">
            @foreach(array_slice($ilgi, 0, 6) as $alan)<li><span class="tik">{!! $ikonTik !!}</span>{{ $alan }}</li>@endforeach
          </ul>
        @endif
        <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:30px;">
          @if($telLink)<a href="{{ $telLink }}" class="btn btn-koyu">{!! $ikonTel !!} {{ $telefon }}</a>@endif
          @if($waLink)<a href="{{ $waLink }}" class="btn btn-wa" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp</a>@endif
        </div>
      </div>
    </div>
  </div>
</section>

@if($rakamlar)
  <section class="bolum krem" style="padding:56px 0;">
    <div class="kap"><div class="rakam-serit gorun" style="--adet:{{ count($rakamlar) }};">@foreach($rakamlar as $rk)<div><b>{{ $rk['deger'] }}</b><span>{{ $rk['etiket'] }}</span></div>@endforeach</div></div>
  </section>
@endif

@if($ilgiGoster && count($ilgi) > 6)
  <section class="bolum krem" id="ilgi">
    <div class="kap">
      <div class="ortala gorun"><span class="ust-yazi">Uzmanlık alanları</span><h2>Hangi konularda yardımcı oluyorum?</h2></div>
      <ul class="kontrol-listesi gorun" style="max-width:900px;margin:0 auto;">
        @foreach($ilgi as $alan)<li><span class="tik">{!! $ikonTik !!}</span>{{ $alan }}</li>@endforeach
      </ul>
    </div>
  </section>
@endif

{{-- Branşa göre bilgilendirme - başvuru durumları --}}
<section class="bolum" id="durumlar" style="padding-top:24px;">
  <div class="kap">
    <figure class="bant-foto gorun" style="margin-top:0;margin-left:0;margin-right:0;"><img src="{{ $bransBant }}" alt="{{ $brans ?: 'Muayenehane' }} - temsili görsel" loading="lazy"><figcaption>Temsili görsel</figcaption></figure>
    <div class="ortala gorun"><span class="ust-yazi">Bilgilendirme</span><h2>Hangi durumlarda başvurabilirsiniz?</h2><p style="margin-top:14px;">{{ $brans ? $brans.' alanında' : 'Muayenehanede' }} sık karşılaşılan başvuru nedenlerinden bazıları.</p></div>
    <div class="izgara">
      @foreach($durumlar as [$durumBaslik, $durumMetin])
        <div class="durum gorun"><span class="no">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><h3>{{ $durumBaslik }}</h3><p>{{ $durumMetin }}</p></div>
      @endforeach
    </div>
  </div>
</section>

{{-- Muayene süreci + hazırlık listesi (koyu desenli bant) --}}
<section class="bolum surec-bandi" id="surec">
  <div class="kap">
    <div class="ortala gorun"><span class="ust-yazi">Muayene süreci</span><h2>Randevudan takibe adım adım</h2></div>
    <div class="adimlar" style="--adet:{{ count($surec) }};">
      @foreach($surec as [$adimBaslik, $adimMetin])
        <div class="adim gorun"><span class="no">{{ $loop->iteration }}</span><h3>{{ $adimBaslik }}</h3><p>{{ $adimMetin }}</p></div>
      @endforeach
    </div>
    <div class="hazirlik gorun">
      <h3>Muayeneye gelirken yanınızda bulunsun</h3>
      <ul class="kontrol-listesi">@foreach($hazirlik as $hazir)<li><span class="tik">{!! $ikonTik !!}</span>{{ $hazir }}</li>@endforeach</ul>
    </div>
  </div>
</section>

@if($video)
  <section class="bolum">
    <div class="kap" style="max-width:1000px;">
      <div class="ortala gorun"><span class="ust-yazi">Tanıtım</span><h2>Muayenehanemizi tanıyın</h2></div>
      <div class="video-kutu gorun"><iframe src="{{ $video }}" title="{{ $ad }} tanıtım videosu" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
    </div>
  </section>
@endif

@if($duyurular)
  <section class="bolum krem" id="duyurular">
    <div class="kap">
      <div class="ortala gorun"><span class="ust-yazi">Duyurular</span><h2>Muayenehaneden haberler</h2></div>
      <div class="izgara">
        @foreach($duyurular as $d)
          <article class="duyuru gorun">@if(! empty($d['tarih']))<time datetime="{{ $d['tarih'] }}">{{ \Illuminate\Support\Carbon::parse($d['tarih'])->locale('tr')->translatedFormat('j F Y') }}</time>@endif<h3>{{ $d['baslik'] }}</h3>@if(! empty($d['metin']))<p>{{ $d['metin'] }}</p>@endif</article>
        @endforeach
      </div>
    </div>
  </section>
@endif

@if($sss)
  <section class="bolum" id="sss">
    <div class="kap ikili" style="align-items:start;">
      <div class="gorun"><span class="ust-yazi">Sık sorulan sorular</span><h2>Merak ettikleriniz</h2><p style="margin-top:18px;">Aklınıza takılan başka bir soru varsa muayenehaneye doğrudan ulaşabilirsiniz.</p></div>
      <div class="sss gorun">@foreach($sss as $s)<details @if($loop->first) open @endif><summary>{{ $s['soru'] }}<span class="arti" aria-hidden="true">+</span></summary><div class="cevap">{{ $s['cevap'] }}</div></details>@endforeach</div>
    </div>
  </section>
@endif

{{-- İletişim: form yok (TTB md. 13), yalnızca doğrudan telefon / WhatsApp. --}}
<section class="bolum krem" id="iletisim">
  <div class="kap ziyaret">
    <div class="gorun">
      <span class="ust-yazi">İletişim</span>
      <h2>Randevu almak ister misiniz?</h2>
      <p style="margin-top:14px;">Randevu için muayenehaneyi doğrudan arayabilir ya da WhatsApp’tan yazabilirsiniz.</p>
      <div style="margin-top:20px;border-top:1px solid var(--cizgi);">
        @if($telLink)<a href="{{ $telLink }}" class="kanal"><span class="yuvar">{!! $ikonTel !!}</span><span><b>Telefon</b><span>{{ $telefon }}</span></span></a>@endif
        @if($waLink)<a href="{{ $waLink }}" class="kanal" target="_blank" rel="noopener"><span class="yuvar" style="color:#1f9d55;">{!! $ikonWa !!}</span><span><b>WhatsApp</b><span>Mesaj gönderin</span></span></a>@endif
        @if($adres)<a href="{{ $haritaLink ?: '#' }}" class="kanal" target="_blank" rel="noopener"><span class="yuvar">{!! $ikonKonum !!}</span><span><b>{{ $e->clinic_name ?: 'Adres' }}</b><span>{{ $adres }}</span></span></a>@endif
      </div>
      @if($bolum('konum') && $e->lat && $e->lng)
        <iframe class="harita" title="{{ $ad }} harita" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q={{ $e->lat }},{{ $e->lng }}&z=15&output=embed"></iframe>
      @endif
    </div>
    <div class="randevu-kart gorun">
      <span class="ust-yazi">{{ $e->clinic_name ?: ($brans ?: 'Muayenehane') }}</span>
      <h3>Randevu için arayın</h3>
      <p>{{ $ad }}</p>
      <div class="btnler">
        @if($telLink)<a href="{{ $telLink }}" class="btn btn-beyaz">{!! $ikonTel !!} {{ $telefon }}</a>@endif
        @if($waLink)<a href="{{ $waLink }}" class="btn btn-wa" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp'tan yazın</a>@endif
      </div>
      @if($saatGoster)<div class="saat"><b>Muayene saatleri</b><br>{{ $saatler }}</div>@endif
    </div>
  </div>
</section>

<div class="kap" style="padding-top:28px;padding-bottom:32px;"><p class="tibbi-not">ℹ️ Bu sitedeki bilgiler genel bilgilendirme amaçlıdır; muayene, tanı ve tedavinin yerine geçmez. Acil durumlarda 112’yi arayın.</p></div>

<footer class="altbilgi">
  <div class="kap">
    <div class="alt-izgara">
      <div>
        <a href="#" class="marka" aria-label="{{ $ad }}">
          @if($logo)<img src="{{ $logo }}" alt="{{ $ad }}">@else<span class="monogram" aria-hidden="true">{{ $harf }}</span><span class="marka-ad"><b>{{ $ad }}</b>@if($brans)<small>{{ $brans }}</small>@endif</span>@endif
        </a>
        @if($hakkimda !== '')<p class="tanitim">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $hakkimda), 190, '…', preserveWords: true) }}</p>@endif
        @if($e->clinic_name)<p class="tanitim">🏥 {{ $e->clinic_name }}</p>@endif
      </div>
      <div>
        <h4>Sayfa</h4>
        <ul>@foreach($menu as $k => $etiket)<li><a href="#{{ $k }}">{{ $etiket }}</a></li>@endforeach</ul>
      </div>
      <div>
        <h4>İletişim</h4>
        <ul>
          @if($telLink)<li class="iletisim-satir">{!! $ikonTel !!}<a href="{{ $telLink }}">{{ $telefon }}</a></li>@endif
          @if($waLink)<li class="iletisim-satir">{!! $ikonWa !!}<a href="{{ $waLink }}" target="_blank" rel="noopener">WhatsApp'tan yazın</a></li>@endif
          @if($adres)<li class="iletisim-satir">{!! $ikonKonum !!}<span>{{ $adres }}</span></li>@endif
          @if($haritaLink)<li><a href="{{ $haritaLink }}" target="_blank" rel="noopener" style="color:var(--bant-yazi);font-weight:800;">Yol tarifi al →</a></li>@endif
        </ul>
      </div>
      <div>
        <h4>Muayene saatleri</h4>
        @if($saatGoster)<p style="white-space:pre-line;">{{ $saatler }}</p>@else<p>Randevu için muayenehaneyi arayın.</p>@endif
        @if($telLink)<a href="{{ $telLink }}" class="btn btn-vurgu" style="margin-top:18px;">{!! $ikonTel !!} Randevu Alın</a>@endif
      </div>
    </div>
    <div class="alt-alt">
      <span>© {{ now()->year }} {{ $ad }}. Tüm hakları saklıdır.</span>
      <nav>
        <a href="https://bakimevleri.com/sayfa/kvkk" target="_blank" rel="noopener">KVKK</a>
        <a href="https://bakimevleri.com/sayfa/gizlilik-politikasi" target="_blank" rel="noopener">Gizlilik</a>
        <span>Altyapı: <a href="https://bakimevleri.com" target="_blank" rel="noopener">bakimevleri.com</a></span>
      </nav>
    </div>
  </div>
</footer>

@if($cubukAdet)
  <div class="mobil-cubuk" style="--adet:{{ $cubukAdet }};">
    @if($telLink)<a href="{{ $telLink }}" class="btn btn-koyu">{!! $ikonTel !!} Ara</a>@endif
    @if($waLink)<a href="{{ $waLink }}" class="btn btn-wa" target="_blank" rel="noopener">{!! $ikonWa !!} WhatsApp</a>@endif
  </div>
@endif

@if($demoPro)
  {{-- Demo: doktor rengini kendisi deneyebilsin. --}}
  <div class="renk-secici" role="group" aria-label="Renk seçin">
    <b>🎨 Renk seçin</b>
    <div class="liste">
      @foreach(\App\Models\FacilityWebsite::SICAK_RENKLER as $rk => $rv)
        <a href="{{ request()->fullUrlWithQuery(['tasarim' => 'sicak', 'renk' => $rk]) }}" class="{{ $rk === $renkTakimi ? 'secili' : '' }}" style="background:{{ $rv['koyu'] }};" title="{{ $rv['ad'] }}" aria-label="{{ $rv['ad'] }}"><i style="background:{{ $rv['vurgu'] }};"></i></a>
      @endforeach
    </div>
    <small>{{ $r['ad'] }}</small>
  </div>
@endif

<script>
(function () {
  var cekmece = document.getElementById('cekmece'), ac = document.getElementById('menuAc'), kapat = document.getElementById('menuKapat');
  function menu(acik) { cekmece.classList.toggle('acik', acik); cekmece.setAttribute('aria-hidden', acik ? 'false' : 'true'); ac.setAttribute('aria-expanded', acik ? 'true' : 'false'); document.body.style.overflow = acik ? 'hidden' : ''; }
  ac.addEventListener('click', function () { menu(true); });
  kapat.addEventListener('click', function () { menu(false); });
  cekmece.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { menu(false); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') menu(false); });
  var ogeler = document.querySelectorAll('.gorun');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (g) { g.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('acik'); io.unobserve(x.target); } }); }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    ogeler.forEach(function (o) { io.observe(o); });
  } else { ogeler.forEach(function (o) { o.classList.add('acik'); }); }
})();
// WhatsApp / telefon tıklama sayacı (raporda görünür).
document.addEventListener('click', function (e) {
  var a = e.target.closest ? e.target.closest('a') : null;
  if (!a) return;
  var h = a.getAttribute('href') || '';
  var tur = h.indexOf('tel:') === 0 ? 'arama' : (h.indexOf('wa.me') !== -1 ? 'whatsapp' : '');
  if (!tur || !navigator.sendBeacon) return;
  var v = new FormData(); v.append('_token', @json(csrf_token())); v.append('tur', tur);
  navigator.sendBeacon(@json($olayAdresi ?? ''), v);
});
</script>
</body>
</html>
