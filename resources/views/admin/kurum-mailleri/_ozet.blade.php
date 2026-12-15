{{-- 9 Aralık 2026 (kullanıcının talebi): aylık kurum mailleri raporu - her ay kaç kuruma gitti, hangi kurumlar açtı,
     "Sahiplen / Üye Ol"a tıkladı, sonra sahiplenme başvurusu yaptı. Açılma, maildeki görünmez görselle ölçülür:
     görselleri engelleyen e-posta uygulamalarında "açılmadı" görünebilir (tıklayan kurum her zaman "açtı" sayılır).
     Sınıflar yerine inline stil: Tailwind FTP'de derlenmiyor. Yatay kaydırma yok (satırlar alt alta kırılır). --}}
@php
  $aylar = \App\Models\KurumMailKaydi::aylik()->select('ay')->distinct()->orderByDesc('ay')->limit(6)->pluck('ay');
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
      // 14 Aralık 2026 (kullanıcının talebi): kutular tıklanınca o kurumların ayrıntılı listesi açılır (25'li sayfa); uzun liste ana sayfadan kaldırıldı.
      $kayitlar = \App\Models\KurumMailKaydi::aylik()->where('ay', $ay)->get(['id', 'facility_id', 'gonderildi_at', 'acildi_at', 'tiklandi_at', 'hata']);
      $gonderilen = $kayitlar->whereNotNull('gonderildi_at');
      $kutular = [
        'gonderilen' => [$gonderilen->count(), '#0d6e6a'],
        'acan' => [$gonderilen->whereNotNull('acildi_at')->count(), '#1d4ed8'],
        'tiklayan' => [$gonderilen->whereNotNull('tiklandi_at')->count(), '#7c3aed'],
        'basvuran' => [count(\App\Http\Controllers\Admin\KurumMailController::basvuranKurumlar($ay)), '#15803d'],
        'hata' => [$kayitlar->whereNotNull('hata')->count(), '#b91c1c'],
      ];
      $ayAdi = \Illuminate\Support\Carbon::parse($ay.'-01')->locale('tr')->translatedFormat('F Y');
    @endphp
    <div style="border-top:1px solid #f1f5f9;padding:10px 0;">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:6px;align-items:baseline;">
        <span style="font-weight:800;color:#111827;font-size:15px;">{{ $ayAdi }} verisi · {{ $gonderilen->count() }} mail gönderildi @if($gonderilen->first()) <span style="font-weight:600;color:#6b7280;font-size:13px;">({{ $gonderilen->min('gonderildi_at')->format('d.m.Y H:i') }})</span>@endif</span>
        <a href="{{ route('admin.kurum-mailleri.index', ['ay' => $ay]) }}" style="font-size:13px;font-weight:800;color:#0b5d8c;text-decoration:none;">Tüm listeyi gör →</a>
      </div>
      <div style="display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));margin:10px 0 0;">
        @foreach(\App\Http\Controllers\Admin\KurumMailController::FILTRELER as $f => $ad)
          <a href="{{ route('admin.kurum-mailleri.index', ['ay' => $ay, 'filtre' => $f]) }}" title="Bu kurumların listesini aç"
             style="{{ $kutu }}display:block;text-decoration:none;{{ $f === 'hata' && $kutular[$f][0] ? 'border-color:#fca5a5;background:#fff7f7;' : '' }}">
            <span style="{{ $sayi }}color:{{ $kutular[$f][1] }};">{{ number_format($kutular[$f][0], 0, ',', '.') }}</span><span style="{{ $etk }}">{{ $ad }} ›</span>
          </a>
        @endforeach
      </div>
    </div>
  @empty
    <p style="font-size:14px;color:#6b7280;margin:0;">Henüz aylık kurum maili gönderilmedi. İlk gönderim her ayın 10'unda saat 10:00'da.</p>
  @endforelse
</div>
