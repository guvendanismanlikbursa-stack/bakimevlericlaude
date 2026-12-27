<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\SanalTurEkController;
use App\Models\Facility;
use Illuminate\Http\Request;

// 28 Aralık 2026 (kullanıcının talebi, Elitokullar'dan taşındı): turlu bütün kurumların tur istatistiği; kurum tıklanınca ayrıntı.
// Kurum paneli de aynı raporu görür (yalnız kendi turunu).
class TurIstatistikController extends Controller
{
    private const GUNLER = [7, 30, 90];

    public function index(Request $request)
    {
        $gun = $this->gun($request);
        $sluglar = Facility::sanalTurSluglari();
        $kurumlar = Facility::query()->whereIn('slug', $sluglar)->with('city')->get()->keyBy('slug');
        $satirlar = collect($sluglar)->map(fn ($s) => ['slug' => $s, 'kurum' => $kurumlar[$s] ?? null, 'r' => SanalTurEkController::rapor($s, $gun)])
            ->sortByDesc(fn ($x) => [$x['r']['kisi'], $x['r']['ziyaret']])->values();

        return view('admin.tur-istatistikleri.index', ['satirlar' => $satirlar, 'gun' => $gun, 'gunler' => self::GUNLER]);
    }

    public function show(Request $request, string $slug)
    {
        abort_unless(in_array($slug, Facility::sanalTurSluglari(), true), 404);
        $gun = $this->gun($request);

        return view('admin.tur-istatistikleri.show', ['slug' => $slug, 'kurum' => Facility::query()->where('slug', $slug)->with('city')->first(),
            'r' => SanalTurEkController::rapor($slug, $gun), 'gun' => $gun, 'gunler' => self::GUNLER]);
    }

    private function gun(Request $request): int
    {
        $g = (int) $request->query('gun', 30);

        return in_array($g, self::GUNLER, true) ? $g : 30;
    }
}
