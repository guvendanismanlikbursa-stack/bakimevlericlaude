{{-- 16 Aralık 2026 (kullanıcının talebi): sanal tur olduğu ilk bakışta anlaşılsın diye ortada yarı saydam daire;
     içinde iki ucu oklu yay (360° dönüş) ve sağa sola kayan el. $boyut piksel cinsinden (varsayılan 64). --}}
@php $boyut = $boyut ?? 64; @endphp
@once
<style>
  @keyframes turElKay{0%,100%{transform:translateX(-7px) rotate(-8deg)}50%{transform:translateX(7px) rotate(8deg)}}
  @keyframes turYayDon{0%,100%{transform:translateX(-2px)}50%{transform:translateX(2px)}}
  .tur-el-ikon{position:absolute;left:50%;top:50%;z-index:4;transform:translate(-50%,-50%);border-radius:50%;background:rgba(15,23,42,.45);border:2px solid rgba(255,255,255,.85);display:flex;align-items:center;justify-content:center;pointer-events:none;box-shadow:0 4px 14px rgba(0,0,0,.25)}
  .tur-el-ikon .tur-el{animation:turElKay 2.4s ease-in-out infinite;transform-box:fill-box;transform-origin:50% 100%}
  .tur-el-ikon .tur-yay{animation:turYayDon 2.4s ease-in-out infinite}
  @media (prefers-reduced-motion:reduce){.tur-el-ikon .tur-el,.tur-el-ikon .tur-yay{animation:none}}
</style>
@endonce
<span class="tur-el-ikon" style="width:{{ $boyut }}px;height:{{ $boyut }}px;@isset($ust)top:{{ $ust }};@endisset" aria-hidden="true">
  <svg viewBox="0 0 48 48" width="{{ round($boyut * 0.78) }}" height="{{ round($boyut * 0.78) }}" fill="none">
    <g class="tur-yay" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
      <path d="M8 15 A17 7 0 0 1 40 15"/>
      <path d="M35.5 10.5 L40 15 L34.5 17.5"/>
      <path d="M12.5 10.5 L8 15 L13.5 17.5"/>
    </g>
    <g class="tur-el"><g transform="translate(11 17) scale(1.1)">
      <path fill="#fff" d="M9 11.24V7.5C9 6.12 10.12 5 11.5 5S14 6.12 14 7.5v3.74c1.21-.81 2-2.18 2-3.74C16 5.01 13.99 3 11.5 3S7 5.01 7 7.5c0 1.56.79 2.93 2 3.74zm9.84 4.63l-4.54-2.26c-.17-.07-.35-.11-.54-.11H13v-6c0-.83-.67-1.5-1.5-1.5S10 6.67 10 7.5v10.74l-3.43-.72c-.08-.01-.15-.03-.24-.03-.31 0-.59.13-.79.33l-.79.8 4.94 4.94c.27.27.65.44 1.06.44h6.79c.75 0 1.33-.55 1.44-1.28l.75-5.27c.01-.07.02-.14.02-.2 0-.62-.38-1.16-.91-1.38z"/>
    </g></g>
  </svg>
</span>
