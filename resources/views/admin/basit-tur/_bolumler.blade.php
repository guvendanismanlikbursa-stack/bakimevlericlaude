{{-- 27 Aralık 2026: basit turda bir şablona yüklenmiş bölümler (küçük resim, ad, sıra, sil). --}}
@foreach($liste as $b)
  <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:10px;padding-top:10px;border-top:1px dashed #e5e7eb;">
    @php $kucuk = '/sanal-tur/'.$facility->slug.'/img/k-b'.$b->id.'.jpg'; @endphp
    <a href="/sanal-tur/{{ $facility->slug }}/#b{{ $b->id }}" target="_blank" rel="noopener"><img src="{{ $kucuk }}?v={{ strtotime($b->updated_at) }}" alt="" width="96" height="60" style="border-radius:8px;object-fit:cover;background:#e5e7eb;display:block;"></a>
    <form method="POST" action="{{ route('admin.basit-tur.guncelle', [$facility, $b->id]) }}" style="display:flex;gap:6px;flex:1 1 180px;min-width:0;">
      @csrf
      <input type="text" name="ad" value="{{ $b->ad }}" maxlength="80" style="border:1px solid #d1d5db;border-radius:10px;padding:6px 9px;font-size:14px;flex:1 1 auto;min-width:0;">
      <button type="submit" style="border:1.5px solid #d6dde0;background:#fff;border-radius:10px;padding:5px 10px;font-weight:700;font-size:13px;cursor:pointer;">Kaydet</button>
    </form>
    @if($liste->count() > 1)
      <form method="POST" action="{{ route('admin.basit-tur.sira', [$facility, $b->id]) }}" style="display:flex;gap:4px;">
        @csrf
        <button name="yon" value="yukari" title="Yukarı" style="border:1.5px solid #d6dde0;background:#fff;border-radius:10px;padding:5px 9px;cursor:pointer;">↑</button>
        <button name="yon" value="asagi" title="Aşağı" style="border:1.5px solid #d6dde0;background:#fff;border-radius:10px;padding:5px 9px;cursor:pointer;">↓</button>
      </form>
    @endif
    <form method="POST" action="{{ route('admin.basit-tur.sil', [$facility, $b->id]) }}" onsubmit="return confirm('{{ addslashes($b->ad) }} turdan çıkarılsın mı?')">
      @csrf
      <button type="submit" style="border:1.5px solid #fecaca;background:#fff;color:#b91c1c;border-radius:10px;padding:5px 10px;font-weight:700;font-size:13px;cursor:pointer;">Sil</button>
    </form>
  </div>
@endforeach
