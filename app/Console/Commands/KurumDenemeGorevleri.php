<?php

namespace App\Console\Commands;

use App\Mail\KurumDenemeHatirlatmaMail;
use App\Mail\KurumKilitliTalepMail;
use App\Mail\KurumTalepOzetMail;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Support\KurumTalepBildirimi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 6 Aralık 2026 (ücretsiz deneme planı 5. adım, kullanıcı kararı) - her sabah:
 *  1) denemenin bitmesine 2 gün kalan kuruma bir kez "2 gün kaldı" maili,
 *  2) denemesi biten (üye olmayan) kuruma bir kez "denemeniz bitti" maili,
 *  3) dün günlük 5 mail sınırına takılan talepleri kuruma tek özet mailiyle gönderir,
 *  4) 9 Aralık 2026: pazartesi sabahı, üyeliği / denemesi biten ve son 7 günde talep kaçıran kuruma "bu hafta X aile" maili.
 * Üye / anlaşmalı kuruma hatırlatma gitmez; "bildirim istemiyorum" diyen kuruma hiçbir mail gitmez.
 */
class KurumDenemeGorevleri extends Command
{
    protected $signature = 'kurum:deneme-gorevleri';

    protected $description = 'Ücretsiz deneme hatırlatma / bitti mailleri ve günlük sınıra takılan taleplerin özet maili';

    public function handle(): int
    {
        $kaldi = $bitti = $ozet = $uzatilan = 0;

        // 0) 15 Aralık 2026: denemesi 2,5 gün içinde bitecek (ya da bitmiş) ve denemede hiç aile talebi / sorusu / yorumu
        //    almamış kurumun denemesi ilk talebe kadar uzar (bkz. App\Support\DenemeUzatma). "2 gün kaldı" maili bunlara gitmez.
        Facility::whereNotNull('trial_started_at')->whereNull('deneme_uzatma_at')
            ->where('trial_ends_at', '<=', now()->addHours(60))
            ->each(function (Facility $f) use (&$uzatilan) {
                if (\App\Support\DenemeUzatma::uzat($f)) {
                    $uzatilan++;
                }
            });

        // 1) 2 gün kaldı (bitişe 36-60 saat; komut günde bir kez çalışır)
        Facility::whereNotNull('trial_started_at')->whereNull('deneme_hatirlatma_at')->whereNull('talep_bildirim_iptal_at')
            ->whereBetween('trial_ends_at', [now()->addHours(36), now()->addHours(60)])
            ->each(function (Facility $f) use (&$kaldi) {
                if ($this->hatirlat($f, 'kaldi')) {
                    $f->forceFill(['deneme_hatirlatma_at' => now()])->save();
                    $kaldi++;
                }
            });

        // 2) Deneme bitti (son 3 gün içinde bitenler)
        Facility::whereNotNull('trial_started_at')->whereNull('deneme_bitti_mail_at')->whereNull('talep_bildirim_iptal_at')
            ->whereBetween('trial_ends_at', [now()->subDays(3), now()])
            ->each(function (Facility $f) use (&$bitti) {
                if ($this->hatirlat($f, 'bitti')) {
                    $f->forceFill(['deneme_bitti_mail_at' => now()])->save();
                    $bitti++;
                }
            });

        // 3) Dünkü sınır taşması → özet maili (yalnız panel hesabı olan denemedeki / üye / anlaşmalı kuruma)
        FacilityInterestLead::where('kurum_mail_hata', KurumTalepBildirimi::SINIR_HATASI)->whereNull('kurum_mail_at')
            ->whereNull('kurum_ozet_at')->where('created_at', '>=', now()->subDays(2)->startOfDay())->where('created_at', '<', now()->startOfDay())
            ->with('facility')->get()->groupBy('facility_id')
            ->each(function ($talepler) use (&$ozet) {
                $f = $talepler->first()->facility;
                $hesap = $f ? KurumTalepBildirimi::panelHesabi($f) : null;
                if (! $f || ! $hesap || $f->talep_bildirim_iptal_at || ! ($f->isTrialActive() || $f->isActiveSubscriber() || $f->is_broker_managed)) {
                    return;
                }
                $ilk = $talepler->first();
                try {
                    Mail::to($hesap->email)->sendNow(new KurumTalepOzetMail($f, $talepler,
                        KurumTalepBildirimi::adres($ilk, '/kurum-panel/talepler'),
                        KurumTalepBildirimi::adres($ilk, '/kurum-bildirim-iptal/'.$f->id.'/'.KurumTalepBildirimi::iptalImzasi($f->id))));
                    FacilityInterestLead::whereIn('id', $talepler->pluck('id'))->update(['kurum_ozet_at' => now()]);
                    $ozet++;
                } catch (\Throwable $e) {
                    Log::warning('Kurum talep özet maili gönderilemedi', ['facility' => $f->id, 'hata' => $e->getMessage()]);
                }
            });

        // 4) Haftalık kilitli talep maili (yalnız pazartesi; aynı hafta ikinci kez gitmez)
        $kilitli = 0;
        if (now()->isMonday()) {
            FacilityInterestLead::where('created_at', '>=', now()->subDays(7))->distinct()->pluck('facility_id')
                ->each(function ($id) use (&$kilitli) {
                    $f = Facility::find($id);
                    $hesap = $f ? KurumTalepBildirimi::panelHesabi($f) : null;
                    $kilit = $f?->talepKilidi();
                    if (! $f || ! $hesap || ! $kilit || $f->talep_bildirim_iptal_at) {
                        return;
                    }
                    $talepler = $f->kilitliTalepler(now()->subDays(7));
                    if ($talepler->isEmpty() || ! \Illuminate\Support\Facades\Cache::add('kilitli-talep-maili:'.$f->id.':'.now()->format('o-W'), 1, now()->addDays(8))) {
                        return;
                    }
                    $ilk = $talepler->first();
                    try {
                        Mail::to($hesap->email)->sendNow(new KurumKilitliTalepMail($f, $talepler, $kilit['sebep'],
                            KurumTalepBildirimi::adres($ilk, '/kurum-panel/talepler'), KurumTalepBildirimi::adres($ilk, '/kurum-panel/paketler'),
                            KurumTalepBildirimi::adres($ilk, '/kurum-bildirim-iptal/'.$f->id.'/'.KurumTalepBildirimi::iptalImzasi($f->id))));
                        $kilitli++;
                    } catch (\Throwable $e) {
                        Log::warning('Kurum kilitli talep maili gönderilemedi', ['facility' => $f->id, 'hata' => $e->getMessage()]);
                    }
                });
        }

        $this->info("ilk talebe kadar uzatılan: {$uzatilan}, 2 gün kaldı: {$kaldi}, deneme bitti: {$bitti}, özet: {$ozet}, kilitli talep: {$kilitli}");

        return self::SUCCESS;
    }

    private function hatirlat(Facility $f, string $tur): bool
    {
        if ($f->isActiveSubscriber() || $f->is_broker_managed) {
            return false;
        }
        $hesap = KurumTalepBildirimi::panelHesabi($f);
        $lead = FacilityInterestLead::where('facility_id', $f->id)->latest()->first();
        if (! $hesap || (! $lead && ! $f->deneme_ilk_talep_at)) {
            return false;
        }
        $acik = FacilityInterestLead::where('facility_id', $f->id)->latest()->limit(200)->get()->filter(fn ($l) => $f->talepAcikMi($l))->count();
        try {
            Mail::to($hesap->email)->sendNow(new KurumDenemeHatirlatmaMail($f, $tur,
                $lead ? KurumTalepBildirimi::adres($lead, '/kurum-panel/talepler') : \App\Support\DenemeUzatma::adres($f, '/kurum-panel/talepler'),
                $lead ? KurumTalepBildirimi::adres($lead, '/kurum-panel/paketler') : \App\Support\DenemeUzatma::adres($f, '/kurum-panel/paketler'), $acik));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Kurum deneme hatırlatma maili gönderilemedi', ['facility' => $f->id, 'tur' => $tur, 'hata' => $e->getMessage()]);

            return false;
        }
    }
}
