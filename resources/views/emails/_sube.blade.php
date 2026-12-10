{{-- 10 Aralık 2026 (kullanıcının talebi): zincir kurumların şubeleri aynı merkez e-postasını paylaşıyor;
     merkez, e-postanın hangi şube için geldiğini ilk bakışta görsün. --}}
@if(($subeYazisi = $facility->subeEtiketi()) !== '')
<p style="margin:0 0 14px;padding:10px 14px;background:#ecfdf5;border-left:4px solid #1e6f5c;border-radius:6px;font-size:14px;">📍 <strong>Şube:</strong> {{ $facility->name }} — {{ $subeYazisi }}</p>
@endif
