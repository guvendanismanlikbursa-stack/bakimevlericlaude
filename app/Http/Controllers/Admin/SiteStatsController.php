<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RedirectsOutOfRangePagination;
use App\Http\Controllers\Controller;
use App\Models\FamilyUser;
use App\Models\SiteVisit;
use Illuminate\Http\Request;

// "Sitelere giris sayilari" ve "kayit olan ailelerin konumlari" - tek ekran.
class SiteStatsController extends Controller
{
    use RedirectsOutOfRangePagination;

    /** 7 Aralık 2026: sitede şu an kaç kişi var (GA4 gerçek zamanlı), JSON. */
    public function anlik()
    {
        try {
            return response()->json(app(\App\Services\GoogleVeriServisi::class)->anlik());
        } catch (\Throwable $e) {
            return response()->json(['hata' => 'Google şu an cevap vermedi, birazdan tekrar denenecek.'], 200);
        }
    }

    public function index(Request $request)
    {
        // 15 Kasım 2026: kullanıcının kararı - ziyaret rakamları Google Analytics'ten (bkz. App\Support\AnalitikPanelVerisi).
        $ga = $this->analitik($request);
        $brands = config('brands.brands');
        $today = now()->toDateString();
        $last7 = now()->subDays(6)->toDateString();
        $last30 = now()->subDays(29)->toDateString();
        $last90 = now()->subDays(89)->toDateString();
        // 26 Ekim 2026: kullanıcının talebi - 3 ay / 6 ay / 1 yıl dönemleri de.
        $last180 = now()->subDays(179)->toDateString();
        $last365 = now()->subDays(364)->toDateString();

        $visitStats = [];
        foreach ($brands as $slug => $brand) {
            $visitStats[$slug] = [
                'name' => $brand['name'],
                'today' => (int) SiteVisit::where('brand', $slug)->where('visit_date', $today)->value('count'),
                'last_7_days' => (int) SiteVisit::where('brand', $slug)->where('visit_date', '>=', $last7)->sum('count'),
                'last_30_days' => (int) SiteVisit::where('brand', $slug)->where('visit_date', '>=', $last30)->sum('count'),
                'last_90_days' => (int) SiteVisit::where('brand', $slug)->where('visit_date', '>=', $last90)->sum('count'),
                'last_180_days' => (int) SiteVisit::where('brand', $slug)->where('visit_date', '>=', $last180)->sum('count'),
                'last_365_days' => (int) SiteVisit::where('brand', $slug)->where('visit_date', '>=', $last365)->sum('count'),
                'all_time' => (int) SiteVisit::where('brand', $slug)->sum('count'),
            ];
            // 1 Kasım 2026: gerçek ziyaretçi (betiği çalıştıran tarayıcı) sayıları; bot dahil sayılar yukarıda korunur.
            foreach (['today' => $today, 'last_7_days' => $last7, 'last_30_days' => $last30, 'last_90_days' => $last90, 'last_180_days' => $last180, 'last_365_days' => $last365, 'all_time' => null] as $k => $bas) {
                $q = SiteVisit::where('brand', $slug);
                if ($bas) {
                    $q->where('visit_date', '>=', $bas);
                }
                $visitStats[$slug]['real'][$k] = (int) $q->sum('real_count');
            }
            // Olağan dışı bot yoğunluğu: bugünkü bot dahil giriş, önceki 7 günün ortalamasının 2 katını geçerse.
            $onceki = SiteVisit::where('brand', $slug)->whereBetween('visit_date', [now()->subDays(7)->toDateString(), now()->subDay()->toDateString()])->pluck('count');
            $ort = $onceki->count() ? $onceki->avg() : 0;
            $visitStats[$slug]['kat'] = $ort > 0 ? round($visitStats[$slug]['today'] / $ort, 1) : null;
            $visitStats[$slug]['engel_bugun'] = \Illuminate\Support\Facades\Schema::hasTable('bot_engel_kayitlari')
                ? (int) \Illuminate\Support\Facades\DB::table('bot_engel_kayitlari')->where('tarih', $today)->where('marka', $slug)->sum('sayi') : 0;
        }
        $gercekBaslangic = SiteVisit::where('real_count', '>', 0)->min('visit_date');
        // 1 Kasım 2026: saatlik bot gözcüsünün bugünkü şüpheli ağları (firma bazında) ve engel listesi.
        $supheliFirmalar = collect();
        $engelliListe = collect();
        $gozcuSon = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('supheli_aglar')) {
            $satirlar = \Illuminate\Support\Facades\DB::table('supheli_aglar')->where('tarih', $today)->get();
            $gozcuSon = $satirlar->max('updated_at');
            $engelliAsn = \Illuminate\Support\Facades\DB::table('engelli_aglar')->where('aktif', true)->whereNotNull('asn')->pluck('asn')->map(fn ($a) => (int) $a)->all();
            $kalici = collect((array) config('bot_kalkani.engelli_aglar', []))->pluck('ad')->implode(' ');
            $supheliFirmalar = $satirlar->groupBy(fn ($r) => $r->asn ? 'AS'.$r->asn : 'ag:'.$r->ag)->map(function ($g, $k) use ($engelliAsn, $kalici) {
                $asn = $g->first()->asn ? (int) $g->first()->asn : null;

                return (object) [
                    'anahtar' => $k, 'asn' => $asn, 'firma' => $g->first()->firma, 'ag' => $g->first()->ag, 'ag_sayisi' => $g->count(),
                    'supheli' => $g->sum('supheli'), 'bot' => $g->sum('bot'), 'insan' => $g->sum('insan'), 'engellenen' => $g->sum('engellenen'),
                    'ip' => $g->sum('ip_sayisi'), 'markalar' => $g->pluck('markalar')->implode(','), 'ua' => $g->sortByDesc('istek')->first()->ornek_ua,
                    'korumali' => $asn ? (\App\Support\BotGozcu::KORUMALI[$asn] ?? null) : null,
                    'engelli' => $asn && (in_array($asn, $engelliAsn, true) || str_contains($kalici, '(AS'.$asn.')')),
                ];
            })->sortByDesc(fn ($f) => $f->supheli + $f->bot)->values()->take(25);
            $engelliListe = \Illuminate\Support\Facades\DB::table('engelli_aglar')->where('aktif', true)->orderByDesc('id')->get();
        }
        // 1 Kasım 2026: engellenen botlar (son 7 gün) - saldırılar görünür kalsın.
        $botEngel = \Illuminate\Support\Facades\Schema::hasTable('bot_engel_kayitlari')
            ? self::botEngelSayfasi($last7)
            : collect();
        $botEngelGunluk = \Illuminate\Support\Facades\Schema::hasTable('bot_engel_kayitlari')
            // 17 Aralık 2026: 5 dakika saklanır (bkz. botEngelSayfasi).
            ? \Illuminate\Support\Facades\Cache::remember('admin:site-istatistik:bot-gunluk:'.$last7, 300, fn () => \Illuminate\Support\Facades\DB::table('bot_engel_kayitlari')->where('tarih', '>=', $last7)->selectRaw('tarih, sum(sayi) as sayi')->groupBy('tarih')->orderBy('tarih')->pluck('sayi', 'tarih'))
            : collect();

        // 5 Ekim 2026: kullanicinin talebi - trend grafiginde 90 gunluk secenek
        // de olsun, bu yuzden sorgu artik 90 gune cikti (30/7/1 gorunumler
        // JS tarafinda bu ayni veriden dilimlenir, ekstra sorgu gerekmez).
        $dailySeries = SiteVisit::where('visit_date', '>=', $last365)
            ->orderBy('visit_date')
            ->get()
            ->groupBy(fn ($row) => $row->visit_date->toDateString());

        // 18 Kasım 2026: kayıtlı aile listesi ve şehir dağılımı Kullanıcılar > Aileler sayfasına taşındı (kullanıcının talebi).

        // 26 Ekim 2026: ziyaretçi türleri (sunucu erişim kayıtlarından günlük özet - bkz. TrafikOzet).
        $donemler = ['1' => 'Bugün', 'dun' => 'Dün', '7' => 'Son 7 gün', '30' => 'Son 30 gün', '90' => 'Son 3 ay', '180' => 'Son 6 ay', '365' => 'Son 1 yıl'];
        $donem = array_key_exists((string) $request->query('donem'), $donemler) ? (string) $request->query('donem') : '7';
        [$donemBas, $donemSon] = $donem === 'dun'
            ? [now()->subDay()->toDateString(), now()->subDay()->toDateString()]
            : [now()->subDays((int) $donem - 1)->toDateString(), $today];
        $trafikSatir = \Illuminate\Support\Facades\Schema::hasTable('trafik_gunluk')
            ? \Illuminate\Support\Facades\DB::table('trafik_gunluk')->whereBetween('tarih', [$donemBas, $donemSon])
                ->selectRaw('marka, tur, sum(istek) as istek, sum(ip) as ip')->groupBy('marka', 'tur')->get()
            : collect();
        $trafik = [];
        foreach ($trafikSatir as $r) {
            $trafik[$r->marka][$r->tur] = ['istek' => (int) $r->istek, 'ip' => (int) $r->ip];
        }
        // 5 Kasım 2026: tablodaki kişi sayısı, kartlar ve grafikle aynı sayaçtan (gerçek ziyaretçi) gelir.
        $gercekDonem = SiteVisit::whereDate('visit_date', '>=', $donemBas)->whereDate('visit_date', '<=', $donemSon)
            ->selectRaw('brand, sum(real_count) as toplam')->groupBy('brand')->pluck('toplam', 'brand')->map(fn ($v) => (int) $v)->all();
        $gercekGunluk = SiteVisit::whereDate('visit_date', '>=', $donemBas)->whereDate('visit_date', '<=', $donemSon)->get(['visit_date', 'real_count'])
            ->groupBy(fn ($r) => $r->visit_date->toDateString())->map(fn ($g) => (int) $g->sum('real_count'))->all();
        $trafikBaslangic = \Illuminate\Support\Facades\Schema::hasTable('trafik_gunluk') ? \Illuminate\Support\Facades\DB::table('trafik_gunluk')->min('tarih') : null;
        $trafikGunluk = \Illuminate\Support\Facades\Schema::hasTable('trafik_gunluk')
            ? \Illuminate\Support\Facades\DB::table('trafik_gunluk')->whereBetween('tarih', [$donemBas, $donemSon])
                ->selectRaw('tarih, tur, sum(istek) as istek')->groupBy('tarih', 'tur')->orderBy('tarih')->get()->groupBy('tarih')
            : collect();

        return view('admin.site-stats.index', compact(
            'brands', 'visitStats', 'dailySeries',
            'donemler', 'donem', 'trafik', 'trafikBaslangic', 'trafikGunluk', 'donemBas', 'donemSon', 'gercekDonem', 'gercekGunluk',
            'gercekBaslangic', 'botEngel', 'botEngelGunluk', 'supheliFirmalar', 'engelliListe', 'gozcuSon'
        ) + $ga);
    }

    private function analitik(Request $request): array
    {
        $donemler = \App\Support\AnalitikPanelVerisi::DONEMLER;
        $gun = array_key_exists((int) $request->query('gun'), $donemler) ? (int) $request->query('gun') : 30;
        $site = in_array($request->query('site'), \App\Services\GoogleVeriServisi::SITELER, true) ? $request->query('site') : 'hepsi';
        $ilId = $request->filled('il') ? (int) $request->query('il') : null;
        $bolum = $request->filled('bolum') ? (string) $request->query('bolum') : null;
        $v = app(\App\Support\AnalitikPanelVerisi::class);
        $sonuc = ['gaDonemler' => $donemler, 'gaGun' => $gun, 'gaSite' => $site, 'gaIl' => $ilId, 'gaBolum' => $bolum,
            'ga' => null, 'gaHam' => null, 'gaHata' => null, 'son24' => null, 'durum' => null, 'seo' => null, 'gaHazir' => app(\App\Services\GoogleVeriServisi::class)->hazirMi(),
            'gaIller' => \App\Models\City::orderBy('name')->get(['id', 'name'])];
        // 22 Aralık 2026: Google'da il il gösterim (veritabanından; sayfa açılışında Google'a gidilmez).
        $sonuc['ilGosterim'] = null;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('google_il_gosterim')) {
                $sonuc['ilGosterim'] = app(\App\Support\IlGosterim::class)->tablo($site, $ilId);
            }
        } catch (\Throwable $e) {
            report($e);
        }
        if (! $sonuc['gaHazir']) {
            return $sonuc;
        }
        try {
            if ($request->boolean('yenile')) {
                @set_time_limit(180);
                $v->cek($gun);
            }
            $ham = $v->ham($gun);
            if (! $ham) {
                @set_time_limit(180);
                $ham = $v->cek($gun);
            }
            $sonuc['gaHam'] = ['tarih' => $ham['tarih'], 'bas' => $ham['bas'], 'son' => $ham['son'], 'sc_bas' => $ham['sc_bas'], 'sc_son' => $ham['sc_son']];
            $sonuc['ga'] = $v->hazirla($ham, $site, $ilId, $bolum);
            $sonuc['son24'] = $v->son24();
            $sonuc['durum'] = $v->durumGrafigi($sonuc['son24']);
            $sonuc['seo'] = app(\App\Support\SeoFirsatlari::class)->veri();
        } catch (\Throwable $e) {
            report($e);
            $sonuc['gaHata'] = $e->getMessage();
        }

        return $sonuc;
    }

    public function showFamily(FamilyUser $familyUser)
    {
        $familyUser->loadMissing(['offerRequests' => fn ($q) => $q->latest()->with('facility')]);

        return view('admin.site-stats.family-show', ['family' => $familyUser]);
    }

    /**
     * 2 Kasım 2026: en son engellenen en üstte, sayfa başına 10 kayıt (ayrı sayfa adı:
     * aile listesinin sayfalamasını etkilemez).
     * 17 Aralık 2026: kullanıcının bildirdiği yavaşlık - bu gruplama her açılışta iki kez
     * (sayım + sayfa) yapılıyordu. Gruplanmış liste 5 dakika saklanır, admin:panel-onbellek
     * görevi 5 dakikada bir yeniler; sayfalama bellekteki listeden yapılır.
     */
    public static function botEngelSayfasi(?string $last7 = null, bool $yenile = false): \Illuminate\Pagination\LengthAwarePaginator
    {
        $last7 ??= now()->subDays(6)->toDateString();
        $hesapla = fn () => \Illuminate\Support\Facades\DB::table('bot_engel_kayitlari')->where('tarih', '>=', $last7)
            ->selectRaw('anahtar, neden, sum(sayi) as sayi, max(son_gorulme) as son, min(tarih) as ilk, group_concat(distinct marka) as markalar')
            ->groupBy('anahtar', 'neden')->orderByDesc('son')->get();
        $anahtar = 'admin:site-istatistik:bot-engel:'.$last7;
        if ($yenile) {
            \Illuminate\Support\Facades\Cache::put($anahtar, $liste = $hesapla(), 600);
        } else {
            $liste = \Illuminate\Support\Facades\Cache::remember($anahtar, 600, $hesapla);
        }

        $sayfa = \Illuminate\Pagination\Paginator::resolveCurrentPage('bot_sayfa');

        return (new \Illuminate\Pagination\LengthAwarePaginator(
            $liste->forPage($sayfa, 10)->values(), $liste->count(), 10, $sayfa,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'pageName' => 'bot_sayfa']
        ))->withQueryString()->fragment('engellenen-botlar');
    }
}
