<?php

namespace App\Console\Commands;

use App\Services\GoogleVeriServisi;
use App\Support\IlGosterim;
use Illuminate\Console\Command;

// 22 Aralık 2026: İstatistikler sayfasındaki "Google'da il il gösterim" bölümünün verisi (bkz. App\Support\IlGosterim).
// Her sabah eksik günler (ilk kurulumda 6 ay geriye, süre sınırıyla parça parça), her saat son 24 saat yenilenir.
class GoogleIlGosterim extends Command
{
    protected $signature = 'google:il-gosterim {--son24 : Yalnız son 24 saati yenile} {--geriye=183 : Kaç gün geriye} {--sure=240 : En çok kaç saniye çalışsın}';

    protected $description = 'Search Console sayfa verisini il il toplayıp istatistik sayfası için kaydeder';

    public function handle(GoogleVeriServisi $g, IlGosterim $il): int
    {
        if (! $g->hazirMi()) {
            $this->warn('Google hizmet hesabı yok, atlandı.');

            return self::SUCCESS;
        }
        @set_time_limit(max(60, (int) $this->option('sure') + 60));

        if ($this->option('son24')) {
            $v = $il->son24Cek();
            $this->info('son 24 saat: '.($v['bas'] ?? '-').' - '.($v['son'] ?? '-'));
            foreach ($v['hata'] as $site => $mesaj) {
                $this->warn("$site: $mesaj");
            }

            return self::SUCCESS;
        }

        $sonuc = $il->eksikleriCek((int) $this->option('geriye'), (int) $this->option('sure'),
            fn ($site, $tarih) => $this->line("$site $tarih"));
        $this->info("çekilen gün: {$sonuc['cekilen']}, kalan: {$sonuc['kalan']}");
        foreach ($sonuc['hata'] as $site => $mesaj) {
            // Bir sitenin yetkisi düşerse (bkz. 20 Aralık 2026 bakimevibul.com) diğerleri yine güncellenir; hata kaydı açılır.
            report(new \RuntimeException("İl il gösterim ($site): $mesaj"));
            $this->warn("$site: $mesaj");
        }

        return self::SUCCESS;
    }
}
