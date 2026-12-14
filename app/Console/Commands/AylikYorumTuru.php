<?php

namespace App\Console\Commands;

use App\Models\Facility;
use App\Models\FacilityGoogleReview;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 14 Aralık 2026 (kullanıcı kararı): aylık Google yorum turu. Bilgisayardaki VeriCekici (AYLIK_YORUM_TURU.py) her ayın
 * 1'inde bu komutla kurum listesini alır, Google'dan son yorumları okur, sonucu bu komutla içeri verir.
 *  - hedefler: yayındaki tüm kurumlar, en çok görüntülenen önce (id|ad|adres|il|ilçe|google_maps_url).
 *  - icer-al --dosya=...: yeni yorumu olmayan kuruma HİÇ dokunulmaz (açıklama da değişmez). Yeni yorum varsa yalnız olumlular
 *    eklenir (yazısız yalnız-yıldız yorumlar hariç): 4-5 yıldız; kurumun Google'da gösterilen yorumlarında hiç 4-5 yıldız yoksa 3 yıldız. 1-2 yıldız asla.
 *    Eski olumlu (3+) yorumlar korunur, yeniler başa gelir, en fazla 5. Açıklama gece platform:generate-descriptions-from-reviews
 *    ile (en iyi yorum değiştiyse) kendiliğinden güncellenir.
 */
class AylikYorumTuru extends Command
{
    protected $signature = 'yorum:turu {islem : hedefler | icer-al} {--dosya= : icer-al için sunucudaki JSON dosyası}';

    protected $description = 'Aylık Google yorum turu: hedef kurum listesi / yorum sonuçlarını içeri alma';

    public const EN_FAZLA = 5;

    public function handle(): int
    {
        return match ($this->argument('islem')) {
            'hedefler' => $this->hedefler(),
            'icer-al' => $this->icerAl((string) $this->option('dosya')),
            default => $this->hata('islem "hedefler" ya da "icer-al" olmalı'),
        };
    }

    private function hata(string $m): int
    {
        $this->error($m);

        return self::FAILURE;
    }

    private function hedefler(): int
    {
        $temiz = fn ($s) => trim(str_replace(['|', "\r", "\n"], [' ', ' ', ' '], (string) $s));
        Facility::published()->with('city:id,name')->orderByDesc('views_count')->orderBy('id')
            ->select(['id', 'name', 'address', 'city_id', 'district', 'google_maps_url'])
            ->chunk(500, function ($kurumlar) use ($temiz) {
                foreach ($kurumlar as $f) {
                    $this->line(implode('|', [$f->id, $temiz($f->name), $temiz($f->address), $temiz($f->city?->name), $temiz($f->district), $temiz($f->google_maps_url)]));
                }
            });

        return self::SUCCESS;
    }

    /** Aynı yorumu tanımak için: yazar + metnin başı (boşluk/büyük-küçük harf farkı yok sayılır). */
    public static function imza(?string $yazar, ?string $metin): string
    {
        $n = fn ($s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)), 'UTF-8');

        return $n($yazar).'|'.mb_substr($n($metin), 0, 80);
    }

    /**
     * Yorumun gerçek bir yazısı var mı? Yazısız yorumlarda çekici bazen Google'ın etiket satırını alıyor
     * ("11 ay önce düzenlendi", "Okul öncesi (3-5 yaş)") - bunlar yorum sayılmaz.
     */
    public static function gercekMetin(?string $metin): bool
    {
        $m = trim((string) $metin);
        if (mb_strlen($m) < 5) {
            return false;
        }
        if (mb_strlen($m) <= 40 && (preg_match('/düzenlendi$/u', $m) || preg_match('/\(\d+\s*-\s*\d+\s*yaş\)$/u', $m))) {
            return false;
        }

        return true;
    }

    private function icerAl(string $dosya): int
    {
        if (! $dosya || ! is_file($dosya)) {
            return $this->hata('--dosya ile sunucudaki JSON dosyası verilmeli');
        }
        $veri = json_decode((string) file_get_contents($dosya), true);
        if (! is_array($veri)) {
            return $this->hata('dosya geçerli bir JSON dizisi değil');
        }

        $s = ['incelenen' => 0, 'yeni_yok' => 0, 'eklenen_kurum' => 0, 'eklenen_yorum' => 0, 'yeni_ama_olumsuz' => 0, 'bulunamadi' => 0];
        foreach ($veri as $kayit) {
            $f = Facility::find((int) ($kayit['facility_id'] ?? 0));
            if (! $f) {
                $s['bulunamadi']++;

                continue;
            }
            $s['incelenen']++;
            // Yazısız (yalnız yıldız) yorumlar alınmaz: sitede boş kart olur, yazılı bir yorumu listeden düşürür (14 Aralık deneme bulgusu).
            $gelen = collect(array_slice($kayit['reviews'] ?? [], 0, self::EN_FAZLA))
                ->filter(fn ($r) => self::gercekMetin($r['body'] ?? null))
                ->map(fn ($r) => ['author_name' => (string) ($r['author_name'] ?? 'Google Kullanıcısı'), 'rating' => max(1, min(5, (int) ($r['rating'] ?? 0))),
                    'body' => filled($r['body'] ?? null) ? (string) $r['body'] : null, 'relative_time_text' => $r['relative_time_text'] ?? null]);
            // Haritalar bağlantısı yoksa doldurulur (gelecek ay doğrudan açılır). Model olayı/alan günlüğü tetiklenmesin diye doğrudan tablo.
            if (blank($f->google_maps_url) && filled($kayit['maps_url'] ?? null)) {
                DB::table('facilities')->where('id', $f->id)->update(['google_maps_url' => mb_substr((string) $kayit['maps_url'], 0, 2000)]);
            }

            $mevcut = FacilityGoogleReview::where('facility_id', $f->id)->orderBy('position')->get();
            $bilinen = $mevcut->map(fn ($r) => self::imza($r->author_name, $r->body))->flip();
            $yeni = $gelen->reject(fn ($r) => isset($bilinen[self::imza($r['author_name'], $r['body'])]));
            if ($yeni->isEmpty()) {
                $s['yeni_yok']++;

                continue;
            }
            $altSinir = $gelen->contains(fn ($r) => $r['rating'] >= 4) ? 4 : 3;
            $olumlu = $yeni->filter(fn ($r) => $r['rating'] >= $altSinir)->values();
            if ($olumlu->isEmpty()) {
                $s['yeni_ama_olumsuz']++;

                continue;
            }

            $liste = $olumlu->concat($mevcut->filter(fn ($r) => $r->rating >= 3)
                ->map(fn ($r) => ['author_name' => $r->author_name, 'rating' => $r->rating, 'body' => $r->body, 'relative_time_text' => $r->relative_time_text]))
                ->take(self::EN_FAZLA)->values();
            DB::transaction(function () use ($f, $liste) {
                FacilityGoogleReview::where('facility_id', $f->id)->delete();
                foreach ($liste as $i => $r) {
                    FacilityGoogleReview::create($r + ['facility_id' => $f->id, 'position' => $i, 'fetched_at' => now()]);
                }
                DB::table('facilities')->where('id', $f->id)->update(['google_reviews_fetched_at' => now()]);
            });
            $s['eklenen_kurum']++;
            $s['eklenen_yorum'] += $olumlu->count();
        }

        $this->line('incelenen='.$s['incelenen'].' yeni_yorum_yok(atlandi)='.$s['yeni_yok'].' yeni_olumlu_eklenen_kurum='.$s['eklenen_kurum']
            .' eklenen_yorum='.$s['eklenen_yorum'].' yeni_ama_olumsuz(dokunulmadi)='.$s['yeni_ama_olumsuz'].' bulunamadi='.$s['bulunamadi']);

        return self::SUCCESS;
    }
}
