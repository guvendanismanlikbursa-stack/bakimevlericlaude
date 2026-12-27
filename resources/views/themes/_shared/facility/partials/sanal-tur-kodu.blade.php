{{-- 16 Aralık 2026 (kullanıcının talebi): turu olan kurum, turu kendi internet sitesine eklemek için kodu buradan kopyalar. --}}
@if(is_file(public_path('sanal-tur/'.$facility->slug.'/index.html')))
  @php
    $turAdres = 'https://bakimevleri.com/sanal-tur/'.$facility->slug.'/';
    $turKod = '<iframe src="'.$turAdres.'" width="100%" height="500" style="border:0;border-radius:12px;" allow="fullscreen; accelerometer; gyroscope" allowfullscreen loading="lazy" title="360° Sanal Tur"></iframe>';
  @endphp
  <div style="margin-bottom:18px;padding:20px 22px;border-radius:18px;background:#f0f9ff;border:2px solid #7dd3fc;">
    <div style="font-size:19px;font-weight:900;color:#0c4a6e;">🌐 360° sanal turunuzu kendi sitenize ekleyin</div>
    {{-- 22 Aralık 2026: turun kaç kez açıldığı (botlar hariç, aynı kişi günde bir kez). --}}
    @php $turSayi = \App\Http\Controllers\Public\SanalTurSayacController::ozet($facility->slug); @endphp
    <div style="font-size:15px;font-weight:800;color:#0369a1;margin-top:6px;">📈 Turunuz bu ay {{ number_format($turSayi['bu_ay'], 0, ',', '.') }} kez açıldı@if($turSayi['bu_ay_dis'] > 0) ({{ number_format($turSayi['bu_ay_dis'], 0, ',', '.') }} kez kendi sitenizden)@endif · toplam {{ number_format($turSayi['toplam'], 0, ',', '.') }}</div>
    <div style="font-size:14px;color:#334155;margin-top:4px;">Aşağıdaki kodu kopyalayıp internet sitenizi yapan kişiye verin. Kod sitenize yapıştırıldığında turunuz sayfanızın içinde açılır. Turda yapılan güncellemeler sitenize kendiliğinden yansır.</div>
    <textarea id="js-tur-kodu" readonly rows="3" style="width:100%;margin-top:12px;padding:10px 12px;border-radius:10px;border:1px solid #bae6fd;background:#fff;font-family:monospace;font-size:12px;color:#0f172a;resize:none;">{{ $turKod }}</textarea>
    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:10px;">
      <button type="button" id="js-tur-kopyala" style="padding:11px 18px;border-radius:12px;background:#0369a1;color:#fff;font-weight:900;font-size:15px;border:0;cursor:pointer;">Kodu Kopyala</button>
      <a href="{{ $turAdres }}" target="_blank" rel="noopener" style="padding:11px 18px;border-radius:12px;background:#fff;color:#0369a1;font-weight:800;font-size:15px;border:1px solid #7dd3fc;text-decoration:none;">Turu Aç</a>
    </div>
  </div>
  {{-- 27 Aralık 2026 (kullanıcının talebi): turda hangi odalara bakıldı, turdan kaç kişi iletişime geçti; kurumun oda açıklamaları. --}}
  @php
    $turIst = \App\Http\Controllers\Public\SanalTurEkController::istatistik($facility->slug);
    $turNoktalar = \App\Http\Controllers\Public\SanalTurEkController::noktalar($facility->slug);
    $turNotlar = \Illuminate\Support\Facades\DB::table('sanal_tur_notlari')->where('facility_id', $facility->id)->pluck('metin', 'nokta');
  @endphp
  <div style="margin-bottom:18px;padding:20px 22px;border-radius:18px;background:#fff;border:1.5px solid #e5e7eb;">
    <div style="font-size:17px;font-weight:900;color:#0c4a6e;">📊 Turunuzda bu ay en çok bakılan yerler</div>
    <div style="font-size:14px;font-weight:800;color:#166534;margin-top:6px;">Turun içinden iletişime geçenler: 📞 {{ $turIst['ara'] }} arama · 💬 {{ $turIst['whatsapp'] }} WhatsApp · ✉️ {{ $turIst['bilgi'] }} bilgi isteği</div>
    @if(count($turIst['odalar']))
      <div style="display:grid;gap:6px;margin-top:10px;">
        @foreach($turIst['odalar'] as $oda)
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:6px;padding:8px 12px;border-radius:10px;background:#f8fafc;font-size:14px;">
            <span style="font-weight:800;color:#0f172a;overflow-wrap:anywhere;">{{ $oda['ad'] }}</span>
            <span style="color:#475569;">{{ $oda['gorulme'] }} kez · ortalama {{ $oda['ort_sn'] >= 60 ? intdiv($oda['ort_sn'], 60).' dk '.($oda['ort_sn'] % 60).' sn' : $oda['ort_sn'].' sn' }}</span>
          </div>
        @endforeach
      </div>
    @else
      <div style="font-size:14px;color:#6b7280;margin-top:8px;">Bu ay henüz oda bilgisi oluşmadı. Aileler turu gezdikçe burada görünür.</div>
    @endif
  </div>
  @if(count($turNoktalar))
    <div id="tur-notlari" style="margin-bottom:18px;padding:20px 22px;border-radius:18px;background:#fff;border:1.5px solid #e5e7eb;">
      <div style="font-size:17px;font-weight:900;color:#0c4a6e;">ℹ️ Turdaki odalar için açıklamanız</div>
      <div style="font-size:14px;color:#334155;margin-top:4px;">Aileler o odaya geldiğinde yazdığınız kısa açıklamayı "kurumun açıklaması" etiketiyle görür. Örnek: "Odalar en fazla iki kişilik, her odada banyo var." Boş bıraktığınız odada açıklama görünmez.</div>
      <form method="POST" action="{{ route('facility.sanal-tur.notlar') }}" style="margin-top:12px;">
        @csrf
        <div style="display:grid;gap:8px;">
          @foreach($turNoktalar as $n)
            <label style="display:block;">
              <span style="display:block;font-size:13px;font-weight:800;color:#0f172a;">{{ $n['ad'] }}</span>
              <input type="text" name="not[{{ $n['id'] }}]" value="{{ old('not.'.$n['id'], $turNotlar[$n['id']] ?? '') }}" maxlength="300" placeholder="Açıklama (isteğe bağlı)" style="width:100%;margin-top:3px;padding:8px 10px;border-radius:10px;border:1px solid #d1d5db;font-size:14px;">
            </label>
          @endforeach
        </div>
        <button type="submit" style="margin-top:12px;padding:10px 18px;border-radius:12px;background:#0369a1;color:#fff;font-weight:900;font-size:15px;border:0;cursor:pointer;">Açıklamaları Kaydet</button>
      </form>
    </div>
  @endif
  <script>
    document.getElementById('js-tur-kopyala').addEventListener('click', function () {
      var t = document.getElementById('js-tur-kodu'), b = this;
      var bitti = function () { b.textContent = '✓ Kopyalandı'; setTimeout(function () { b.textContent = 'Kodu Kopyala'; }, 2500); };
      if (navigator.clipboard) { navigator.clipboard.writeText(t.value).then(bitti, function () { t.select(); document.execCommand('copy'); bitti(); }); }
      else { t.select(); document.execCommand('copy'); bitti(); }
    });
  </script>
@else
  {{-- 27 Aralık 2026 (kullanıcının talebi): turu olmayan kurum, ailelerin kurum sayfasından bıraktığı 360° tur taleplerini görür (gerçek sayı). --}}
  @php $turTalep = \App\Http\Controllers\Public\SanalTurTalepController::sayi($facility->id); @endphp
  @if($turTalep > 0)
    <div style="margin-bottom:18px;padding:20px 22px;border-radius:18px;background:#fffbeb;border:2px solid #fcd34d;">
      <div style="font-size:19px;font-weight:900;color:#78350f;">🙋 Aileler kurumunuzu 360° gezmek istiyor: {{ number_format($turTalep, 0, ',', '.') }} talep</div>
      <div style="font-size:14px;color:#334155;margin-top:6px;">Kurum sayfanızda "Bu kurumu 360° gezmek istiyorum" düğmesine basan aile sayısı. Sanal tur eklendiğinde sayfanızda "Sanal Turu Başlat" düğmesi görünür; odalarınız, bahçeniz ve ortak alanlarınız ziyarete gelmeden gezilebilir. Sanal tur çekimi için bizimle iletişime geçebilirsiniz.</div>
    </div>
  @endif
@endif
