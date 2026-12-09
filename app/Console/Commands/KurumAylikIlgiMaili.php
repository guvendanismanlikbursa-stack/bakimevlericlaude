<?php

namespace App\Console\Commands;

use App\Mail\KurumAylikIlgiMail;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Support\KurumTalepBildirimi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 9 Aralık 2026 (kullanıcı kararı - üyelik satış planı B "talep kancası"): her ayın 1'inde, geçen ay aile talebi gelen
 * ön kayıtlı kuruma (sahiplenilmemiş, anlaşmasız, panel hesabı yok) "geçen ay X aile kurumunuzu sordu" maili.
 * Yalnız: e-postası geçerli ve "bildirim istemiyorum" demeyen kurum. Tek şart o ay en az 1 GERÇEK talep gelmiş olması
 * (kullanıcı kararı 9 Aralık 2026: "önceden temas" şartı kaldırıldı). Talebi olmayan kuruma mail gitmez; talep
 * uydurulmaz. Aynı ay ikinci kez gitmez. --dene: göndermeden kime gideceğini listeler.
 */
class KurumAylikIlgiMaili extends Command
{
    protected $signature = 'kurum:aylik-ilgi-maili {--dene : Göndermeden listeler}';

    protected $description = 'Ön kayıtlı kurumlara geçen ayın aile talebi özeti (talep kancası)';

    public function handle(): int
    {
        $bas = now()->subMonthNoOverflow()->startOfMonth();
        $son = $bas->copy()->endOfMonth();
        $ayAdi = $bas->locale('tr')->translatedFormat('F');
        $gonderilen = $uygun = 0;

        FacilityInterestLead::whereBetween('created_at', [$bas, $son])->get()->groupBy('facility_id')
            ->each(function ($talepler, $id) use ($ayAdi, $bas, &$gonderilen, &$uygun) {
                $f = Facility::find($id);
                if (! $f || $f->is_claimed || $f->is_broker_managed || $f->isActiveSubscriber() || $f->talep_bildirim_iptal_at
                    || ! filled($f->email) || ! filter_var($f->email, FILTER_VALIDATE_EMAIL) || KurumTalepBildirimi::panelHesabi($f)) {
                    return;
                }
                $uygun++;
                $talepler = $talepler->sortByDesc('created_at')->values();
                if ($this->option('dene')) {
                    $this->line("{$f->id} {$f->name} <{$f->email}> - {$talepler->count()} talep");

                    return;
                }
                if (! Cache::add('aylik-ilgi-maili:'.$f->id.':'.$bas->format('Y-m'), 1, now()->addDays(40))) {
                    return;
                }
                $ilk = $talepler->first();
                try {
                    Mail::to($f->email)->sendNow(new KurumAylikIlgiMail($f, $talepler, $ayAdi, $ilk->brand.'.com',
                        KurumTalepBildirimi::adres($ilk, '/kurumlar/'.$f->slug.'/sahiplen'),
                        KurumTalepBildirimi::adres($ilk, '/kurum-bildirim-iptal/'.$f->id.'/'.KurumTalepBildirimi::iptalImzasi($f->id))));
                    $gonderilen++;
                } catch (\Throwable $e) {
                    Cache::forget('aylik-ilgi-maili:'.$f->id.':'.$bas->format('Y-m'));
                    Log::warning('Kurum aylık ilgi maili gönderilemedi', ['facility' => $f->id, 'hata' => $e->getMessage()]);
                }
            });

        $this->info("{$ayAdi}: uygun kurum {$uygun}, gönderilen {$gonderilen}".($this->option('dene') ? ' (deneme, gönderilmedi)' : ''));

        return self::SUCCESS;
    }
}
