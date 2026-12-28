<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Support\EtkilesimAkisi;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** 28 Aralık 2026 (kullanıcının talebi): kurum ve ailelerin bütün etkileşimleri tek sayfada (yalnız okuma). */
class EtkilesimTakibiController extends Controller
{
    public function index(Request $request)
    {
        $f = [
            'tur' => $request->string('tur')->toString() ?: null,
            'kurum_turu' => in_array($request->input('kurum_turu'), ['calisan', 'uye', 'deneme', 'sahipli', 'anlasmali', 'hepsi'], true) ? $request->input('kurum_turu') : 'calisan',
            'facility_id' => $request->integer('facility_id') ?: null,
            'telefon' => $request->string('telefon')->toString() ?: null,
            'family_user_id' => $request->integer('family_user_id') ?: null,
            'gun' => in_array((int) $request->input('gun', 30), [1, 7, 30, 90, 365, 0], true) ? (int) $request->input('gun', 30) : 30,
            'q' => $request->string('q')->toString() ?: null,
            'cevapsiz' => $request->boolean('cevapsiz'),
            'geciken' => $request->boolean('geciken'),
            'gonderilmedi' => $request->boolean('gonderilmedi'),
            'kanal' => array_key_exists((string) $request->input('kanal'), EtkilesimAkisi::KANALLAR) ? $request->input('kanal') : null,
        ];
        // 28 Aralık 2026: "Kurum" kartına basınca kayıtlar kurum kurum özetlenir.
        $kurumGorunumu = $request->input('gorunum') === 'kurumlar';
        // Tek kurum ya da tek kişi seçiliyken kurum türü süzgeci uygulanmaz.
        if ($f['facility_id'] || $f['telefon'] || $f['family_user_id']) {
            $f['kurum_turu'] = 'hepsi';
        }

        $sonuc = (new EtkilesimAkisi)->getir($f);
        $sayfa = max(1, $request->integer('page', 1));
        $liste = $sonuc['satirlar'];
        if ($kurumGorunumu) {
            $liste = $liste->whereNotNull('facility_id')->groupBy('facility_id')->map(fn ($g, $id) => [
                'facility_id' => (int) $id,
                'kayit' => $g->count(),
                'cevapsiz' => $g->whereStrict('cevap', false)->count(),
                'geciken' => $g->whereStrict('geciken', true)->count(),
                'son' => $g->max('tarih'),
                'turler' => $g->countBy('tur')->sortDesc()->all(),
            ])->sortBy([['geciken', 'desc'], ['cevapsiz', 'desc'], ['kayit', 'desc']])->values();
        }
        $satirlar = new LengthAwarePaginator($liste->forPage($sayfa, 50)->values(), $liste->count(), 50, $sayfa,
            ['path' => $request->url(), 'query' => $request->query()]);

        $kurum = $f['facility_id'] ? Facility::withTrashed()->with('city')->find($f['facility_id']) : null;
        $aile = null;
        if ($f['family_user_id'] && class_exists(\App\Models\FamilyUser::class)) {
            $aile = \App\Models\FamilyUser::find($f['family_user_id']);
        }

        return view('admin.etkilesim-takibi.index', [
            'f' => $f,
            'satirlar' => $satirlar,
            'sayilar' => $sonuc['sayilar'],
            'geciken' => $sonuc['geciken'],
            'cevapsiz' => $sonuc['cevapsiz'],
            'kurumlar' => $sonuc['kurumlar'],
            'kurum' => $kurum,
            'aile' => $aile,
            'toplam' => $sonuc['satirlar']->count(),
            'kurumGorunumu' => $kurumGorunumu,
            'gonderilmemis' => $sonuc['gonderilmemis'],
            'kayitSayisi' => $sonuc['kayit'],
            'kurumSayisi' => $sonuc['kurumSayisi'],
            'sinirli' => $sonuc['sinirli'],
        ]);
    }
}
