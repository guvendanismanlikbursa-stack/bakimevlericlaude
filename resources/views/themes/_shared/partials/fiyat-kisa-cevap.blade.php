{{-- 16 Aralık 2026 (SEO + yapay zekâ görünürlüğü): fiyat sayfasının en üstünde tek paragraflık, alıntılanabilir
     "kısa cevap". Yalnız sayfada zaten gösterilen gerçek rakamlar kullanılır (resmi tarife, ilan edilmiş ücretler,
     kurumların girdiği ücretler); tahmini rakam yazılmaz. $metin boşsa hiçbir şey basılmaz. --}}
@if(! empty($metin))
  <div style="border-left:4px solid currentColor;background:#f8fafc;border-radius:10px;padding:12px 14px;margin:0 0 18px;" class="text-primary">
    <p class="text-sm text-gray-800" style="margin:0;"><b>Kısa cevap:</b> {{ $metin }}</p>
  </div>
@endif
