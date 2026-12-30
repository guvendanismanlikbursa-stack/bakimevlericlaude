@if(request()->filled('q') && ! empty($sectionBreakdown ?? []))
  <div class="mb-6 flex flex-wrap items-center gap-2 text-sm bg-gray-50 border border-gray-100 rounded-xl px-4 py-3">
    <span class="font-black text-gray-500">Tüm bölümlerde "{{ request('q') }}" için bulunanlar:</span>
    @foreach($sectionBreakdown as $item)
      <span class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-white px-3 py-1 font-black text-gray-700">
        {{ $item['title'] }} <span class="text-gray-400">·</span> {{ $item['total'] }}
      </span>
    @endforeach
  </div>
@endif

{{-- 30 Aralık 2026: kullanıcının talebi - Okul Yaşı Hesaplama kartı YALNIZ çocuk bölümü seçiliyken görünür.
     Filtre değişince bu dosya yeniden çizildiği için başka bölüme geçince kart kendiliğinden kaybolur.
     Satır içi stil: yeni Tailwind sınıfları FTP/scp yüklemede derlenmiyor. --}}
@if(($activeSection['slug'] ?? null) === 'cocuk')
  <a href="{{ brand_route('school-age.calculator') }}" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;border-radius:16px;padding:14px 18px;background:#faf5ff;border:1px solid #e9d5ff;text-decoration:none;">
    <span><span style="display:block;font-size:16px;font-weight:800;color:#111827;">Çocuğunuz bu yıl hangi sınıfa başlar?</span><span style="display:block;font-size:13px;color:#4b5563;margin-top:2px;">Doğum tarihini girin, kreş, anaokulu, ana sınıfı ya da 1. sınıf durumunu MEB kurallarına göre görün.</span></span>
    <span style="flex-shrink:0;border-radius:8px;padding:9px 14px;font-size:14px;font-weight:900;color:#fff;background:var(--primary);">Okul Yaşı Hesapla</span>
  </a>
@endif

@if($facilities->isEmpty())
  <div class="text-center py-16 text-gray-500 bg-white rounded-xl border border-dashed">
    <div class="text-4xl font-black mb-4">0</div>
    @if(request()->filled('budget'))
      <p>Aramış olduğunuz {{ number_format((float) request('budget'), 0, ',', '.') }} TL bütçede kurum bulunamadı.</p>
    @else
      <p>Kriterlere uygun kurum bulunamadı.</p>
    @endif
    <a href="{{ brand_route('facilities.index', ['bolum' => $activeSection['slug']]) }}" class="text-primary underline mt-2 inline-block">Filtreleri temizle</a>
  </div>
@endif

{{-- 22 Eylul 2026: kullanicinin talebi - mobilde buyuk kurum kartlari
     tek sutun halinde alt alta diziliyordu (grid'in mobil karsiligi
     tanimlanmamisti, sadece md: ve uzeri vardi) - artik mobilde de
     yan yana 2'li grid. --}}
<div class="grid grid-cols-2 gap-3 md:gap-6 md:grid-cols-4 kart-izgara">
  @foreach($facilities as $facility)
    @include('themes._shared.partials.facility-card', ['facility' => $facility])
  @endforeach
</div>

<div class="mt-8">
  @include('partials.pagination-info', ['paginator' => $facilities])
  {{ $facilities->links() }}
</div>
