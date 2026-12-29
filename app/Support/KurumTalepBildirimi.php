<?php

namespace App\Support;

use App\Mail\KurumTalepDavetMail;
use App\Mail\KurumYeniTalepMail;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\FacilityTrialInvite;
use App\Models\FacilityUser;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * 6 Aralık 2026: kullanıcının planı - ücretsiz deneme + gerçek talep kilidi.
 *
 * İlk temas YÖNETİCİNİN elinden geçer (kullanıcı kararı): "İlgi ve Ücret Talepleri" listesinde
 *  - cep hatlı kurum: "WhatsApp'tan gönder" → WhatsApp'ta hazır mesaj + AYNI ANDA kurumun mailine bildirim,
 *  - sabit hatlı kurum: telefonla aradıktan sonra "İşlem yapıldı" → kurumun mailine bildirim.
 * Kurum denemeye başlamış ya da üye ise sonraki talepler kendiliğinden kurumun mailine gider (yeniTalepBildir).
 * Kurum başına günde en fazla 5 bildirim maili; "bildirim istemiyorum" diyen kuruma mail gitmez.
 * Talebin içeriği yalnız deneme/üyelikte, ailenin telefonu yalnız ücretli üyelikte görünür (Facility::talepAcikMi).
 */
class KurumTalepBildirimi
{
    public const GUNLUK_MAIL_SINIRI = 5;

    /** Sınıra takılan talep bu işaretle kalır; ertesi sabah özet mailiyle gider (bkz. KurumDenemeGorevleri). */
    public const SINIR_HATASI = 'günlük 5 mail sınırı doldu';

    public const DENEME_GUN = 7;

    /** 6 Aralık 2026 kullanıcı kararı: aile "benzer kurumlara da sor" derse en yakın 3 kuruma daha (toplam 4). */
    public const BENZER_KURUM_SAYISI = 3;

    /** Kurumun panel hesabı (aktif) var mı. */
    public static function panelHesabi(Facility $f): ?FacilityUser
    {
        return FacilityUser::where('facility_id', $f->id)->where('status', 'active')->orderBy('id')->first();
    }

    /** Talebin geldiği sitenin alan adıyla tam adres (yerelde /site/{marka} öneki brand_route ile gelir). */
    public static function adres(FacilityInterestLead $lead, string $yol): string
    {
        $alan = config('brands.brands.'.$lead->brand.'.domains')[0] ?? null;

        return $alan && ! app()->environment('local', 'testing') ? 'https://'.$alan.$yol : url($yol);
    }

    public static function davetOlustur(FacilityInterestLead $lead, string $kanal): string
    {
        $token = Str::random(40);
        FacilityTrialInvite::create([
            'facility_id' => $lead->facility_id, 'lead_id' => $lead->id, 'token_hash' => hash('sha256', $token),
            'kanal' => $kanal, 'expires_at' => now()->addDays(14),
        ]);

        return static::adres($lead, '/kurum-deneme/'.$token);
    }

    /** Kurum hesabı varsa panele, yoksa deneme bağlantısına giden adres. */
    public static function kurumBaglantisi(FacilityInterestLead $lead, string $kanal): string
    {
        return static::panelHesabi($lead->facility) ? static::adres($lead, '/kurum-panel/talepler') : static::davetOlustur($lead, $kanal);
    }

    /**
     * 9 Aralık 2026 (kullanıcı kararı): mesaj boş bir "talep var" duyurusu değil, ailenin GERÇEK talep metnini taşır.
     * Ailenin adı ve telefonu yazılmaz (talep metninin içindeki telefon numarası da gizlenir); uygunsuz metin konmaz.
     * Panel hesabı olmayan kuruma sonda "Sahiplen / Üye Ol" bağlantısı eklenir.
     */
    public static function whatsappMetni(FacilityInterestLead $lead, string $baglanti): string
    {
        // 14 Aralık 2026 (kullanıcı kararı): talebin tüm bilgileri (ad soyad, telefon, e-posta, not, tarih) - kurum aileyi hemen
        // arayıp gerçek talep olduğunu görebilsin. "Sadece talep var" demek teşvik edici değildi.
        $f = $lead->facility;
        $site = $lead->brand.'.com';
        $satir = ["Merhaba, {$f->name} yetkilisine yazıyoruz. Sitemizde ({$site}) kurumunuz için yeni bir aile talebi var:", ''];
        $satir[] = 'Ad Soyad: '.($lead->full_name ?: '-');
        $satir[] = 'Telefon: '.($lead->phone ?: '-');
        if ($lead->email) {
            $satir[] = 'E-posta: '.$lead->email;
        }
        $satir[] = 'Talep tarihi: '.$lead->created_at?->locale('tr')->translatedFormat('j F Y H:i');
        if ($not = $lead->tamNot()) {
            $satir[] = 'Notu: "'.str_replace('"', "'", preg_replace('/\s+/u', ' ', $not)).'"';
        }
        $satir[] = '';
        $satir[] = 'Aileyi hemen arayabilirsiniz. Talepleri panelinizden takip etmek ve yenilerini kaçırmamak için: '.$baglanti;
        if (! static::panelHesabi($f) && ! $f->is_claimed) {
            $satir[] = '';
            $satir[] = "Bu tür taleplerin size düzenli gelmesi için kurumunuzu bulup \"Sahiplen / Üye Ol\" diyebilirsiniz: ".static::adres($lead, '/kurumlar/'.$f->slug.'/sahiplen');
        }
        // 29 Aralık 2026 (kullanıcının talebi): maillerdeki gibi 360° sanal tur çekimine davet; turu olan, sağlık kurumu/uzman
        // olan ya da çekim talebini zaten göndermiş kuruma yazılmaz. Aile sayısı gerçektir, sıfırsa yazılmaz.
        if (\App\Http\Controllers\Public\SanalTurCekimController::davetGosterilsin($f)) {
            $aile = \App\Http\Controllers\Public\SanalTurTalepController::sayi($f->id);
            $satir[] = '';
            $satir[] = '360° sanal tur: Aileler kurumunuzu ziyarete gelmeden oda oda gezebilsin.'
                .($aile > 0 ? " Kurum sayfanızda {$aile} aile \"Bu kurumu 360° gezmek istiyorum\" dedi." : '');
            $satir[] = 'Kurumunuza tur çektirmek için: '.\App\Http\Controllers\Public\SanalTurCekimController::baglanti($f, 'whatsapp-talep');
            $satir[] = 'Örnek tur: '.url('/sanal-tur/kalamis-yasli-bakim-dinlenme-evi-4/');
        }

        return implode("\n", $satir);
    }

    /** WhatsApp'a konacak talep metni: boşsa / uygunsuzsa null; içindeki telefon numaraları gizlenir, çok uzunsa kısaltılır. */
    public static function talepMetni(FacilityInterestLead $lead): ?string
    {
        $m = trim(preg_replace('/\s+/u', ' ', (string) $lead->message));
        if ($m === '' || static::uygunsuzMesajMi($m)) {
            return null;
        }
        $m = preg_replace('/(?:\+?\d[\s().-]*){10,}/u', '[telefon gizlendi] ', $m);
        $m = trim(str_replace('"', "'", $m));

        return mb_strlen($m) > 400 ? rtrim(mb_substr($m, 0, 400)).'…' : $m;
    }

    public static function whatsappAdresi(Facility $f, string $metin): ?string
    {
        // 7 Aralık 2026: WhatsApp yalnız cep hattına gider (sabit hatlı kurum telefonla aranır, "İşlem yapıldı").
        // 22 Aralık 2026: kurumun "WhatsApp numarası" doluysa (sabit hat olsa da) oraya gider.
        $d = kayit_whatsapp_numarasi($f);
        if ($d === '') {
            return null;
        }

        return 'https://wa.me/'.$d.'?text='.rawurlencode($metin);
    }

    public static function bugunGidenMail(Facility $f): int
    {
        return FacilityInterestLead::where('facility_id', $f->id)->where('kurum_mail_at', '>=', now()->startOfDay())->count();
    }

    /** Kuruma "talep geldi" maili (deneme davetli ya da panel bağlantılı). Gönderilemezse sebebi talebe yazılır. */
    public static function kurumaMail(FacilityInterestLead $lead, string $kanal): bool
    {
        $f = $lead->facility;
        $neden = match (true) {
            ! filled($f->email) || ! filter_var($f->email, FILTER_VALIDATE_EMAIL) => 'kurumun maili yok',
            (bool) $f->talep_bildirim_iptal_at => 'kurum bildirim istemiyor',
            static::bugunGidenMail($f) >= static::GUNLUK_MAIL_SINIRI => static::SINIR_HATASI,
            default => null,
        };
        if ($neden) {
            $lead->forceFill(['kurum_mail_hata' => $neden])->save();

            return false;
        }
        $hesap = static::panelHesabi($f);
        $alici = $hesap?->email ?: $f->email;
        $iptal = static::adres($lead, '/kurum-bildirim-iptal/'.$f->id.'/'.static::iptalImzasi($f->id));
        try {
            $acik = $hesap && ($f->isTrialActive() || $f->isActiveSubscriber() || $f->is_broker_managed);
            $mail = $acik
                ? new KurumYeniTalepMail($f, $lead, static::adres($lead, '/kurum-panel/talepler'), $iptal)
                : new KurumTalepDavetMail($f, $lead, static::kurumBaglantisi($lead, $kanal), $iptal);
            Mail::to($alici)->sendNow($mail);
            $lead->forceFill(['kurum_mail_at' => now(), 'kurum_mail_hata' => null])->save();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Kurum talep maili gönderilemedi', ['lead' => $lead->id, 'hata' => $e->getMessage()]);
            $lead->forceFill(['kurum_mail_hata' => mb_substr('gönderilemedi: '.$e->getMessage(), 0, 250)])->save();

            return false;
        }
    }

    /**
     * Aile formu gönderince: kurum denemede / üye / anlaşmalı ve panel hesabı varsa talep KENDİLİĞİNDEN kuruma bildirilir
     * (yöneticinin elle iletmesi yalnız ilk temas için). Diğer kurumlar için hiçbir şey yapılmaz (yönetici listesinde bekler).
     */
    public static function yeniTalepBildir(FacilityInterestLead $lead): void
    {
        $f = $lead->facility;
        if ($f && static::panelHesabi($f) && ($f->isTrialActive() || $f->isActiveSubscriber() || $f->is_broker_managed)) {
            static::kurumaMail($lead, 'mail');
        }
    }

    /**
     * Aynı ildeki, aynı türdeki, ön kayıtlı (sahipsiz + anlaşmasız), telefonu olan en yakın kurumlar:
     * önce aynı ilçe, sonra konuma göre en yakın; konumu olmayanlar en sonda.
     */
    public static function benzerKurumlar(Facility $f, array $kategoriKapsami, int $adet = self::BENZER_KURUM_SAYISI)
    {
        $adaylar = Facility::published()->forBrand($kategoriKapsami)
            ->where('city_id', $f->city_id)->where('facility_category_id', $f->facility_category_id)
            ->where('id', '!=', $f->id)->where('is_claimed', false)->where('is_broker_managed', false)
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->get(['id', 'name', 'district', 'lat', 'lng', 'phone']);

        $ilce = mb_strtolower(trim((string) $f->district));
        $mesafe = function (Facility $x) use ($f): float {
            if (! $f->lat || ! $f->lng || ! $x->lat || ! $x->lng) {
                return 1e9;
            }
            $r = M_PI / 180;
            $a = sin(($x->lat - $f->lat) * $r / 2) ** 2 + cos($f->lat * $r) * cos($x->lat * $r) * sin(($x->lng - $f->lng) * $r / 2) ** 2;

            return 12742 * asin(min(1, sqrt($a)));
        };

        return $adaylar->sortBy(fn (Facility $x) => [
            ($ilce !== '' && mb_strtolower(trim((string) $x->district)) === $ilce) ? 0 : 1,
            $mesafe($x),
            $x->id,
        ])->take($adet)->values();
    }

    /**
     * Talebin benzer kurumlara kopyası (aile izin verdiyse). Aynı telefonla son 24 saatte o kuruma talep varsa atlanır.
     * Denemedeki / üye kuruma kopya kendiliğinden bildirilir; diğerleri yöneticinin listesinde bekler.
     */
    public static function benzerKurumlaraKopyala(FacilityInterestLead $lead, array $kategoriKapsami): \Illuminate\Support\Collection
    {
        // 7 Aralık 2026 (kullanıcı kararı): küfür / hakaret / suçlama içeren mesaj benzer kurumlara kopyalanmaz.
        if (static::uygunsuzMesajMi($lead->message)) {
            return collect();
        }
        $telefon = preg_replace('/\D+/', '', (string) $lead->phone);
        $kopyalar = collect();
        // 14 Aralık 2026 (kullanıcının talebi): aynı aileden talep almış kurum atlanınca yerine sıradaki en yakın kurum seçilir,
        // talep yine BENZER_KURUM_SAYISI kuruma ulaşır (yeterli aday varsa).
        foreach (static::benzerKurumlar($lead->facility, $kategoriKapsami, self::BENZER_KURUM_SAYISI + 10) as $k) {
            if ($kopyalar->count() >= self::BENZER_KURUM_SAYISI) {
                break;
            }
            $varMi = FacilityInterestLead::where('facility_id', $k->id)->where('created_at', '>=', now()->subDay())->get(['phone'])
                ->contains(fn ($l) => preg_replace('/\D+/', '', (string) $l->phone) === $telefon);
            if ($varMi) {
                continue;
            }
            $kopyalar->push(FacilityInterestLead::create([
                'facility_id' => $k->id, 'family_user_id' => $lead->family_user_id, 'brand' => $lead->brand, 'full_name' => $lead->full_name, 'phone' => $lead->phone,
                'email' => $lead->email, 'message' => $lead->message, 'source' => 'benzer', 'benzer_kaynak_id' => $lead->id,
            ]));
        }

        return $kopyalar;
    }

    /** Küfür / hakaret / suçlama içeren mesaj (kelime başına göre; "fiziksel" gibi kelimeler yakalanmaz). */
    public static function uygunsuzMesajMi(?string $mesaj): bool
    {
        if (! filled($mesaj)) {
            return false;
        }
        $kokler = ['amk', 'aq', 'sikt', 'siker', 'sikey', 'sikim', 'orospu', 'piç', 'şerefsiz', 'serefsiz', 'namussuz', 'kahpe',
            'yavşak', 'yavsak', 'gerizekal', 'katil', 'belanı', 'belani', 'belasın', 'dolandırıcı', 'dolandirici', 'hırsız', 'hirsiz',
            'alçak', 'alcak', 'lanet', 'rezil', 'haysiyetsiz', 'ahlaksız', 'ahlaksiz', 'pislik', 'köpek'];
        $m = mb_strtolower($mesaj, 'UTF-8');
        foreach ($kokler as $k) {
            if (preg_match('/(?<!\p{L})'.preg_quote($k, '/').'/u', $m)) {
                return true;
            }
        }

        return false;
    }

    /** "Bildirim istemiyorum" bağlantısının kuruma özel imzası (alan adından bağımsız, uygulama anahtarıyla). */
    public static function iptalImzasi(int $facilityId): string
    {
        return substr(hash_hmac('sha256', 'talep-bildirim-iptal:'.$facilityId, (string) config('app.key')), 0, 32);
    }

    /**
     * Deneme ilk gerçek taleple başlar; üye, anlaşmalı ya da sahiplenilmiş kuruma deneme açılmaz
     * (kullanıcı kararı: sahipli ve anlaşmalı kurumlar eskisi gibi devam eder).
     */
    public static function denemeyiBaslat(Facility $f): void
    {
        // 27 Aralık 2026 (mantık denetimi): daha önce üye olmuş kuruma yeniden ücretsiz deneme açılmaz.
        if ($f->trial_started_at || $f->isActiveSubscriber() || $f->is_broker_managed || $f->is_claimed
            || $f->subscription_started_at || $f->subscription_paid_until || $f->uyelikDonemleri()) {
            return;
        }
        $f->forceFill(['trial_started_at' => now(), 'trial_ends_at' => now()->addDays(static::DENEME_GUN)])->save();
    }
}
