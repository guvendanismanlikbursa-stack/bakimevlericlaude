<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Facility;
use App\Models\SiteSale;
use App\Support\AyriHizmet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 22 Aralık 2026 (kullanıcı kararı): satışı yapılmış sanal turların süre takibi.
 *
 * - Satış kaydı (Site Satışları: Sanal tur / Tur + video / Tur yenileme) olan kurumların turu, son satışın
 *   bitiş tarihi geçince yayından kalkar: klasör silinmez, adı ".kapali-{slug}" yapılır (noktalı klasörü
 *   site görmez). Yenileme satışı girilince aynı gece klasör eski adına döner.
 * - Satış kaydı hiç olmayan turlara (Kalamış, Simya gibi) dokunulmaz.
 * - Bitişe 30 ve 7 gün kala yalnız admin(ler)e mail gider; kuruma otomatik mail gitmez.
 */
class SanalTurSureKontrol extends Command
{
    protected $signature = 'sanal-tur:sure-kontrol {--dry : Sadece ne yapılacağını yazar, klasöre dokunmaz, mail atmaz}';

    protected $description = 'Süresi biten satılmış sanal turları yayından kaldırır, yenilenenleri açar, bitişe 30/7 gün kala admine hatırlatır';

    public function handle(): int
    {
        $bugun = now()->startOfDay();
        $kuru = (bool) $this->option('dry');
        $kapatilan = $acilan = $hatirlat = [];

        $gruplar = SiteSale::query()->where('owner_type', 'kurum')->whereIn('plan', SiteSale::TUR_PLANLARI)->get()->groupBy('owner_id');
        foreach ($gruplar as $facilityId => $satislar) {
            $facility = Facility::withTrashed()->find($facilityId);
            if (! $facility || ! $facility->slug) {
                continue;
            }
            // Başlangıcı ileride olsa da bitmemiş bir satış turu açık tutar (yenileme önceden girilebilir).
            $suresiz = $satislar->contains(fn ($s) => $s->bitis === null);
            $sonBitis = $satislar->pluck('bitis')->filter()->max();
            $acik = $suresiz || ($sonBitis && ! $sonBitis->copy()->endOfDay()->isPast());

            $klasor = public_path('sanal-tur/'.$facility->slug);
            $kapali = public_path('sanal-tur/.kapali-'.$facility->slug);

            if (! $acik && is_dir($klasor) && ! file_exists($kapali)) {
                if ($kuru || @rename($klasor, $kapali)) {
                    $kapatilan[] = "- {$facility->name} (#{$facility->id}) — bitiş {$sonBitis->format('d.m.Y')}";
                } else {
                    Log::warning('Sanal tur kapatılamadı', ['facility_id' => $facility->id]);
                }
            } elseif ($acik && ! is_dir($klasor) && is_dir($kapali)) {
                if ($kuru || @rename($kapali, $klasor)) {
                    $acilan[] = "- {$facility->name} (#{$facility->id})";
                } else {
                    Log::warning('Sanal tur yeniden açılamadı', ['facility_id' => $facility->id]);
                }
            }

            if ($acik && ! $suresiz && $sonBitis) {
                $kalan = (int) $bugun->diffInDays($sonBitis->copy()->startOfDay(), false);
                if (in_array($kalan, [30, 7], true)) {
                    $hatirlat[] = "- {$facility->name} (#{$facility->id}) — {$kalan} gün sonra, {$sonBitis->format('d.m.Y')}";
                }
            }
        }

        $satirlar = [];
        if ($hatirlat) {
            $satirlar[] = 'YAKINDA BİTECEK SANAL TURLAR:';
            array_push($satirlar, ...$hatirlat);
            $satirlar[] = 'Yenileme ücreti güncel tur fiyatının yarısıdır: küçük kurum '.AyriHizmet::tl(AyriHizmet::yenileme('kucuk'))
                .', büyük kurum '.AyriHizmet::tl(AyriHizmet::yenileme('buyuk')).' + KDV. Ödeme alınca Site Satışları\'na "Sanal Tur Yenileme" kaydı girin.';
            $satirlar[] = '';
        }
        if ($kapatilan) {
            $satirlar[] = 'SÜRESİ BİTTİĞİ İÇİN YAYINDAN KALDIRILAN TURLAR (silinmedi, yenileme girilince geri açılır):';
            array_push($satirlar, ...$kapatilan);
            $satirlar[] = '';
        }
        if ($acilan) {
            $satirlar[] = 'YENİLENDİĞİ İÇİN TEKRAR YAYINA ALINAN TURLAR:';
            array_push($satirlar, ...$acilan);
        }

        if (! $satirlar) {
            $this->info('Değişiklik yok.');

            return self::SUCCESS;
        }
        $metin = implode("\n", $satirlar);
        $this->line($metin);
        if ($kuru) {
            return self::SUCCESS;
        }

        foreach (Admin::all() as $admin) {
            try {
                Mail::raw($metin, fn ($m) => $m->to($admin->email)->subject('Sanal tur süre takibi'));
            } catch (\Throwable $e) {
                Log::warning('Sanal tur süre maili gönderilemedi: '.$e->getMessage(), ['admin_id' => $admin->id]);
            }
        }

        return self::SUCCESS;
    }
}
