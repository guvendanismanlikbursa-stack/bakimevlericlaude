<!doctype html>
{{-- 27 Aralık 2026: basit 360° turun sayfası (App\Support\BasitTur üretir). Görüntüleyici dosyaları ortak klasörden gelir. --}}
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<title>{{ $facility->name }} · 360° Sanal Tur</title>
<meta name="robots" content="noindex">
<link rel="stylesheet" href="/sanal-tur-ortak/lib/pannellum.css?v={{ $surum }}">
<link rel="stylesheet" href="/sanal-tur-ortak/lib/tour-viewer.css?v={{ $surum }}">
<style>html,body{margin:0;height:100%;background:#111}.tv-map,.tv-mapb,.tv-floors{display:none!important}</style>
</head>
<body>
<div id="tur"></div>
<script src="/sanal-tur-ortak/lib/pannellum.js?v={{ $surum }}"></script>
<script src="/sanal-tur-ortak/lib/tour-viewer.js?v={{ $surum }}"></script>
<script src="tur-verisi.js?v={{ $surum }}"></script>
<script>window.TUR = TourViewer.create(document.getElementById('tur'), window.TUR_VERISI, { fullPage: true });</script>
<script src="tur-ek.js?v={{ $surum }}"></script>
<script src="/sanal-tur-ortak/lib/tur-ekleri.js?v={{ $surum }}"></script>
<script>/* Tur başka bir sitenin içinde gösteriliyorsa köşede bakimevleri.com bağlantısı. */
if(window.self!==window.top){var a=document.createElement('a');a.href='https://bakimevleri.com/';a.target='_blank';a.rel='noopener';a.textContent='bakimevleri.com';a.style.cssText='position:fixed;left:10px;top:60px;z-index:9999;padding:5px 11px;border-radius:999px;background:rgba(15,23,42,.75);color:#fff;font:700 12px system-ui,sans-serif;text-decoration:none';document.body.appendChild(a);}</script>
<script>/* tur sayacı - aynı tarayıcıda günde 1 kez (bkz. SanalTurSayacController) */(function(){try{if(navigator.webdriver)return;var s=location.pathname.split('/')[2];if(!s)return;var k='tur_sayac_'+s,d=new Date().toISOString().slice(0,10);if(localStorage.getItem(k)===d)return;localStorage.setItem(k,d);var f=new FormData();f.append('t',s);f.append('k',document.referrer||'');navigator.sendBeacon('/sanal-tur-say',f);}catch(e){}})();</script>
</body>
</html>
