{{-- 9 Aralık 2026 (kullanıcının talebi): aylık kurum mailleri raporu - her ay kaç kuruma gitti, hangi kurumlar açtı,
     "Sahiplen / Üye Ol"a tıkladı, sonra sahiplenme başvurusu yaptı. Açılma, maildeki görünmez görselle ölçülür:
     görselleri engelleyen e-posta uygulamalarında "açılmadı" görünebilir (tıklayan kurum her zaman "açtı" sayılır).
     Sınıflar yerine inline stil: Tailwind FTP'de derlenmiyor. Yatay kaydırma yok (satırlar alt alta kırılır). --}}
@php
  $aylar = \App\Models\KurumMailKaydi::query()->select('ay')->distinct()->orderByDesc('ay')->limit(6)->pluck('ay');
  $turAdi = ['aylik_ilgi' => 'Talep özeti', 'aylik_ziyaret' => 'Ziyaret özeti'];
  $kutu = 'border-radius:12px;padding:10px 12px;border:1.5px solid #e5e7eb;background:#fff;';
  $sayi = 'display:block;font-size:22px;font-weight:900;line-height:1.1;';
  $etk = 'display:block;font-size:12px;font-weight:700;color:#6b7280;margin-top:3px;';
@endphp
<div style="background:#fff;border-radius:16px;padding:18px;box-shadow:0 1px 3px rgba(0,0,0,.06);margin-bottom:22px;">
  <h2 style="font-size:18px;font-weight:900;margin:0 0 4px;color:#111827;">📧 Aylık Kurum Mailleri</h2>
  <p style="font-size:13px;color:#6b7280;margin:0 0 12px;">Her ayın 10'unda ön kayıtlı kurumlara giden "X aile sizi sordu" ve "sayfanız X kez ziyaret edildi" mailleri. Açılma ölçümü yaklaşıktır: görselleri kapalı e-posta uygulamalarında açılan mail "açılmadı" görünebilir.</p>
  @forelse($aylar as $i => $ay)
    @php
      $kayitlar = \App\Models\KurumMailKaydi::with('facility:id,name,slug,is_claimed,claimed_at,city_id', 'facility.city:id,name')->where('ay', $ay)->orderBy('tur')->orderBy('id')->get();
      $gonderilen = $kayitlar->whereNotNull('gonderildi_at');
      $basvuru = \App\Models\FacilityClaim::whereIn('facility_id', $gonderilen->pluck('facility_id'))->where('created_at', '>=', $gonderilen->min('gonderildi_at') ?? now())->get()->groupBy('facility_id');
      $basvuranSayi = $gonderilen->filter(fn ($k) => isset($basvuru[$k->facility_id]) || ($k->facility?->is_claimed && $k->facility->claimed_at && $k->facility->claimed_at->gte($k->gonderildi_at)))->pluck('facility_id')->unique()->count();
      $ayAdi = \Illuminate\Support\Carbon::parse($ay.'-01')->locale('tr')->translatedFormat('F Y');
    @endphp
    <details @if($i === 0) open @endif style="border-top:1px solid #f1f5f9;padding:10px 0;">
      <summary style="cursor:pointer;font-weight:800;color:#111827;font-size:15px;">{{ $ayAdi }} verisi · {{ $gonderilen->count() }} mail gönderildi @if($gonderilen->first()) <span style="font-weight:600;color:#6b7280;font-size:13px;">({{ $gonderilen->min('gonderildi_at')->format('d.m.Y H:i') }})</span>@endif</summary>
      <div style="display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));margin:10px 0;">
        <div style="{{ $kutu }}"><span style="{{ $sayi }}color:#0d6e6a;">{{ $gonderilen->count() }}</span><span style="{{ $etk }}">Gönderilen</span></div>
        <div style="{{ $kutu }}"><span style="{{ $sayi }}color:#1d4ed8;">{{ $gonderilen->whereNotNull('acildi_at')->count() }}</span><span style="{{ $etk }}">Açan (yaklaşık)</span></div>
        <div style="{{ $kutu }}"><span style="{{ $sayi }}color:#7c3aed;">{{ $gonderilen->whereNotNull('tiklandi_at')->count() }}</span><span style="{{ $etk }}">"Sahiplen / Üye Ol"a tıklayan</span></div>
        <div style="{{ $kutu }}"><span style="{{ $sayi }}color:#15803d;">{{ $basvuranSayi }}</span><span style="{{ $etk }}">Sonra sahiplenme başvurusu yapan</span></div>
        <div style="{{ $kutu }}{{ $kayitlar->whereNotNull('hata')->count() ? 'border-color:#fca5a5;background:#fff7f7;' : '' }}"><span style="{{ $sayi }}color:#b91c1c;">{{ $kayitlar->whereNotNull('hata')->count() }}</span><span style="{{ $etk }}">Gönderilemeyen</span></div>
      </div>
      <div style="display:flex;flex-direction:column;gap:6px;">
        @foreach($kayitlar as $k)
          @php $bas = isset($basvuru[$k->facility_id]) || ($k->facility?->is_claimed && $k->facility->claimed_at && $k->gonderildi_at && $k->facility->claimed_at->gte($k->gonderildi_at)); @endphp
          <div style="display:flex;flex-wrap:wrap;gap:4px 14px;align-items:baseline;padding:8px 10px;border-radius:10px;background:{{ $k->hata ? '#fff7f7' : '#f9fafb' }};font-size:13.5px;">
            <a href="{{ $k->facility ? route('admin.facilities.edit', $k->facility_id) : '#' }}" style="font-weight:800;color:#111827;text-decoration:none;min-width:180px;flex:1 1 220px;">{{ $k->facility->name ?? 'Silinmiş kurum' }}@if($k->facility?->city) <span style="font-weight:600;color:#6b7280;">· {{ $k->facility->city->name }}</span>@endif</a>
            <span style="color:#374151;">{{ $turAdi[$k->tur] ?? $k->tur }} ({{ $k->tur === 'aylik_ilgi' ? $k->talep_sayisi.' talep' : $k->ziyaret_sayisi.' ziyaret' }})</span>
            @if($k->hata)
              <span style="color:#b91c1c;font-weight:700;">Gönderilemedi: {{ \Illuminate\Support\Str::limit($k->hata, 80) }}</span>
            @else
              <span style="color:{{ $k->acildi_at ? '#1d4ed8' : '#9ca3af' }};font-weight:700;">{{ $k->acildi_at ? '✓ Açtı '.$k->acildi_at->format('d.m H:i') : 'Açmadı' }}</span>
              <span style="color:{{ $k->tiklandi_at ? '#7c3aed' : '#9ca3af' }};font-weight:700;">{{ $k->tiklandi_at ? '✓ Tıkladı '.$k->tiklandi_at->format('d.m H:i') : 'Tıklamadı' }}</span>
              @if($bas)<span style="color:#15803d;font-weight:800;">✓ Sahiplenme başvurusu</span>@endif
            @endif
          </div>
        @endforeach
      </div>
    </details>
  @empty
    <p style="font-size:14px;color:#6b7280;margin:0;">Henüz aylık kurum maili gönderilmedi. İlk gönderim her ayın 10'unda saat 10:00'da.</p>
  @endforelse
</div>
