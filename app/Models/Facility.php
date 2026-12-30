<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Facility extends Model
{
    use SoftDeletes;
    use \App\Models\Concerns\CalismaSaatleri;
    protected $fillable = [
        'name', 'slug', 'old_slug', 'city_id', 'district_id', 'facility_category_id', 'ownership_type', 'district', 'neighborhood',
        'address', 'lat', 'lng', 'phone', 'whatsapp_phone', 'whatsapp_sorgu', 'whatsapp_sorgu_at', 'phone_type', 'email', 'source', 'source_payload', 'description', 'capacity', 'price_min',
        'price_max', 'services', 'cover_image', 'is_published',
        'is_featured', 'rating', 'is_claimed', 'claimed_at', 'ministry_verification',
        'free_quote_credits', 'balance', 'quote_price_override', 'views_count', 'boosted_views_count', 'boosted_views_total', 'boosted_views_count_weekly',
        'views_count_at_week_start', 'views_count_at_month_start', 'views_count_at_quarter_start', 'favorites_count',
        'invitation_status', 'invitation_status_at', 'menu_image_path', 'menu_image_updated_at',
        'is_broker_managed', 'vacant_beds_male', 'vacant_beds_female', 'vacant_beds_updated_at',
        'allows_visit_service', 'video_path', 'video_updated_at',
        'vacancy_male', 'vacancy_female', 'vacancy_general', 'vacancy_updated_at',
        'site_visited_at', 'google_maps_url', 'google_reviews_fetched_at',
        'is_subscribed', 'subscription_plan', 'subscription_started_at', 'subscription_paid_until', 'subscription_amount',
        'trial_started_at', 'trial_ends_at', 'talep_bildirim_iptal_at', 'deneme_hatirlatma_at', 'deneme_bitti_mail_at', 'deneme_uzatma_at', 'deneme_ilk_talep_at',
        'subscription_package_id', 'offer_token', 'offer_link_opened_at', 'offer_link_open_count',
        'marketing_status', 'marketing_status_at', 'marketing_brochure_requested', 'marketing_callback_at',
        'website_status', 'website_url', 'website_source', 'website_checked_at',
        'opening_hours', 'opening_hours_fetched_at',
    ];

    // 19 Ekim 2026: kurumun kendi internet sitesi var mı (bkz. ilgili migration).
    // null = henüz kontrol edilmedi.
    public const WEBSITE_STATUSES = [
        'yok' => 'İnternet sitesi yok',
        'sosyal' => 'Sadece Instagram / Facebook',
        'rehber' => 'Sadece rehber sitesinde sayfası var',
        // 11 Aralık 2026 (kullanıcının talebi): kayıtlı adres taramada açılmadı (404 / sunucu hatası / zaman aşımı).
        'acilmiyor' => 'İnternet sitesi açılmıyor',
        'var' => 'İnternet sitesi var',
    ];

    // Kendi sitesi OLMAYAN durumlar (site teklifi için hedef kitle).
    public const WEBSITE_MISSING_STATUSES = ['yok', 'sosyal', 'rehber', 'acilmiyor'];

    protected function casts(): array
    {
        return [
            'menu_image_updated_at' => 'datetime',
            'whatsapp_sorgu_at' => 'datetime',
            'website_checked_at' => 'datetime',
            'opening_hours' => 'array',
            'sahip_profili' => 'array',
            'opening_hours_fetched_at' => 'datetime',
            // 28 Temmuz 2026: OfferRequest::city_id/facility_category_id
            // ZATEN integer'a cast'li (bkz. o model), Facility tarafinda
            // bu alanlar cast'siz olunca "yayin talebi" (broadcast) uygunluk
            // kontrolundeki === kiyaslamalari (Facility\QuoteController)
            // ayni turden bir string/int uyumsuzlugu riski tasiyordu - bkz.
            // facility_id icin FacilityUser'da bulunan ve duzeltilen ayni sinif hata.
            'city_id' => 'integer',
            'district_id' => 'integer',
            'facility_category_id' => 'integer',
            'services' => 'array',
            'source_payload' => 'array',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'is_claimed' => 'boolean',
            'is_broker_managed' => 'boolean',
            'allows_visit_service' => 'boolean',
            'video_updated_at' => 'datetime',
            'vacant_beds_male' => 'integer',
            'vacant_beds_female' => 'integer',
            'vacant_beds_updated_at' => 'datetime',
            'vacancy_male' => 'boolean',
            'vacancy_female' => 'boolean',
            'vacancy_general' => 'boolean',
            'vacancy_updated_at' => 'datetime',
            'site_visited_at' => 'datetime',
            'claimed_at' => 'datetime',
            'price_min' => 'float',
            'price_max' => 'float',
            'lat' => 'float',
            'lng' => 'float',
            'rating' => 'float',
            'avg_response_minutes' => 'integer',
            'response_sample_count' => 'integer',
            'balance' => 'float',
            'quote_price_override' => 'float',
            'invitation_status_at' => 'datetime',
            'is_subscribed' => 'boolean',
            'subscription_started_at' => 'datetime',
            'trial_started_at' => 'datetime',
            'deneme_hatirlatma_at' => 'datetime',
            'deneme_bitti_mail_at' => 'datetime',
            'deneme_uzatma_at' => 'datetime',
            'deneme_ilk_talep_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'uyelik_donemleri' => 'array',
            'teklif_hakki_bitti_at' => 'datetime',
            'talep_bildirim_iptal_at' => 'datetime',
            'subscription_paid_until' => 'date',
            'offer_link_opened_at' => 'datetime',
            'subscription_amount' => 'float',
            'marketing_status_at' => 'datetime',
            'marketing_brochure_requested' => 'boolean',
            'marketing_callback_at' => 'datetime',
        ];
    }

    // 6 Ekim 2026: kullanicinin bulgusu - telefon numarasi herhangi bir
    // yoldan (admin duzenleme formu, Veri Cekici importu, ops/phone-fix,
    // vb.) degistiginde invitation_status ("Telefon yok"/"Sabit Hatli"/
    // "Gonderilecek" etiketleri) ESKI DEGERDE KALIYORDU - bu senkronizasyon
    // SADECE DataQualityService::phoneFix()/phoneTypeFix() GIBI belirli
    // tek-seferlik araclarin icinde elle yapiliyordu, baska HICBIR
    // yoldan telefon degisince calismiyordu. Ayni hata tekrar tekrar
    // (farkli kurumlarda) rapor edildi. Artik TEK, MERKEZI bir yerde -
    // model olay dinleyicisinde - telefon her ne sekilde degisirse degissin
    // otomatik calisir, ayrica hicbir yerde elle cagirmaya gerek kalmaz.
    // Davet sureci ilerlemis (opened/sent/claimed/onaylanmis/istemiyor/
    // ulasilamadi/yanlis-numara/haric-tutulmus) kurumlara DOKUNMAZ.
    protected static function booted(): void
    {
        static::saving(function (Facility $facility) {
            if (! $facility->isDirty('phone') && ! $facility->isDirty('whatsapp_phone')) {
                return;
            }

            $autoStatuses = ['not_started', 'landline_only', 'contact_missing'];
            if (! in_array($facility->invitation_status, $autoStatuses, true)) {
                return;
            }

            // 22 Aralık 2026: WhatsApp'lı sabit hat (whatsapp_phone) da WhatsApp ile ulaşılabilir sayılır.
            $computed = kayit_whatsapp_numarasi($facility) !== '' ? 'mobile' : classify_phone_type($facility->phone);
            $desired = match ($computed) {
                'mobile' => 'not_started',
                'landline' => 'landline_only',
                default => 'contact_missing',
            };

            if ($facility->invitation_status !== $desired) {
                $facility->invitation_status = $desired;
                $facility->invitation_status_at = now();
            }
        });
    }

    // 22 Eylul 2026: kullanicinin talebi - "abonelik" ozelligi. Kasitli
    // olarak ayri bir "aktif" alani TUTULMUYOR - abonelik durumu HER ZAMAN
    // subscription_paid_until tarihine canli bakilarak hesaplanir, boylece
    // odeme suresi dolunca telefon/WhatsApp butonlari otomatik (bir sonraki
    // sayfa yuklemesinde, ek bir gece gorevi beklemeden) gizlenir - ayri bir
    // "aktif" bayragi olsaydi bunu ayrica senkronlamak gerekirdi.
    /**
     * 6 Aralık 2026 (ücretsiz deneme planı): 7 günlük deneme ilk gerçek taleple başlar (bkz. App\Support\KurumTalepBildirimi).
     */
    /**
     * 7 Aralık 2026: adres yalnız silinmiş kurumlara aitse (silinmemiş hiçbir kurum bu adresi kullanmıyorsa) true.
     * Kurum sayfası ve sahiplenme sayfası bu durumda 410 döner.
     */
    public static function silinmisAdresMi(string $slug): bool
    {
        return $slug !== '' && ! static::where('slug', $slug)->exists() && static::onlyTrashed()->where('slug', $slug)->exists();
    }

    /**
     * 25 Aralık 2026 (kullanıcının talebi): kurum detay sayfasındaki performans kutusunda telefon / WhatsApp / yol tarifi
     * sayıları "?" görünür (görüntülenme açık kalır). Yalnız ücretli üye kurumda gerçek sayı görünür; sahipli, anlaşmalı
     * ve denemedeki kurumlar da "?" görür. Gerçek sayılar yönetici için CRM arama kartında durur.
     */
    public function iletisimSayilariKilitli(): bool
    {
        return ! $this->isActiveSubscriber();
    }

    public function isTrialActive(): bool
    {
        return $this->trial_started_at && $this->trial_ends_at && $this->trial_ends_at->isFuture();
    }

    /** 15 Aralık 2026: deneme, ilk aile talebi / sorusu / yorumu gelene kadar uzatılmış durumda mı (bkz. App\Support\DenemeUzatma). */
    public function denemeIlkTalebiBekliyor(): bool
    {
        return $this->deneme_uzatma_at && ! $this->deneme_ilk_talep_at && $this->isTrialActive();
    }

    /** Talebin içeriğini görebilir mi: denemeden önceki 7 gün + deneme süresinde gelenler, üyeyse üyelikten 7 gün öncesinden beri gelenler; anlaşmalı hepsi. */
    public function talepAcikMi(FacilityInterestLead $lead): bool
    {
        return $this->kayitAcikMi($lead);
    }

    /**
     * 27 Aralık 2026 (mantık denetimi): aile kaydının (ilgi talebi, ziyaret/kontenjan talebi)
     * adı ve telefonu kurum panelinde açık mı. Ücretli üyelik dönemlerinde gelen kayıtlar üyelik bittikten sonra da
     * açık kalır (deneme döneminde gelenler gibi); eskiden üyelik bitince bu kayıtlar yeniden kilitleniyordu.
     */
    public function kayitAcikMi(\Illuminate\Database\Eloquent\Model $lead): bool
    {
        if ($this->is_broker_managed) {
            return true;
        }
        // 14 Aralık 2026 (kullanıcı kararı "B"): yöneticinin WhatsApp / mail ile kuruma (adı ve telefonuyla) gönderdiği talep
        // panelde de açıktır - mailde açık, panelde kilitli çelişkisi olmasın. Gönderilmeyenler eski kurala göre kilitli kalır.
        if ($lead->kurum_mail_at || $lead->admin_whatsapp_at || $lead->sent_to_facility_at) {
            return true;
        }
        $t = $lead->created_at;
        if ($this->trial_started_at && $this->trial_ends_at && $t >= $this->trial_started_at->copy()->subDays(7) && $t <= $this->trial_ends_at) {
            return true;
        }
        if (! $t) {
            return false;
        }
        foreach ($this->uyelikDonemleri() as [$bas, $bit]) {
            if ($t >= $bas->copy()->subDays(7) && $t <= $bit) {
                return true;
            }
        }
        if ($this->isActiveSubscriber()) {
            $bas = ($this->subscription_started_at ?? now())->copy()->subDays(7);

            return $t >= $bas;
        }

        return false;
    }

    /**
     * 27 Aralık 2026: ücretli üyelik dönemleri [[başlangıç, bitiş], ...] (bitiş gün sonu). Kayıt yoksa eski alanlardan
     * (subscription_started_at → subscription_paid_until) tek dönem üretilir.
     *
     * @return array<int, array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon}>
     */
    public function uyelikDonemleri(): array
    {
        $liste = [];
        foreach ((array) ($this->uyelik_donemleri ?? []) as $d) {
            if (! empty($d[0]) && ! empty($d[1])) {
                $liste[] = [\Illuminate\Support\Carbon::parse($d[0]), \Illuminate\Support\Carbon::parse($d[1])->endOfDay()];
            }
        }
        if (! $liste && $this->subscription_started_at && $this->subscription_paid_until) {
            $liste[] = [$this->subscription_started_at->copy(), $this->subscription_paid_until->copy()->endOfDay()];
        }

        return $liste;
    }

    /**
     * 27 Aralık 2026: ödeme alınınca üyelik dönemini kaydeder. Önceki dönemle kesintisiz devam ediyorsa (bitişi bugünden
     * en çok 1 gün önceyse) o dönem uzatılır, aksi halde yeni dönem açılır.
     */
    public function uyelikDoneminiKaydet(\Carbon\CarbonInterface $bas, \Carbon\CarbonInterface $bit): void
    {
        $liste = array_values(array_filter((array) ($this->uyelik_donemleri ?? []), fn ($d) => ! empty($d[0]) && ! empty($d[1])));
        $son = $liste ? count($liste) - 1 : null;
        if ($son !== null && \Illuminate\Support\Carbon::parse($liste[$son][1])->gte($bas->copy()->startOfDay()->subDay())) {
            if (\Illuminate\Support\Carbon::parse($liste[$son][1])->lt($bit)) {
                $liste[$son][1] = $bit->toDateString();
            }
        } else {
            $liste[] = [$bas->toDateTimeString(), $bit->toDateString()];
        }
        $this->forceFill(['uyelik_donemleri' => $liste])->save();
    }

    /** 27 Aralık 2026: üyelik iptal edilince süren dönem bugün kapanır (iptalden sonra gelen kayıtlar açılmaz). */
    public function uyelikDoneminiKapat(): void
    {
        $liste = array_values((array) ($this->uyelik_donemleri ?? []));
        if (! $liste && $this->subscription_started_at && $this->subscription_paid_until) {
            $liste[] = [$this->subscription_started_at->toDateTimeString(), $this->subscription_paid_until->toDateString()];
        }
        if ($liste) {
            $son = count($liste) - 1;
            if (\Illuminate\Support\Carbon::parse($liste[$son][1])->gt(now())) {
                $liste[$son][1] = now()->toDateString();
            }
            $this->forceFill(['uyelik_donemleri' => $liste])->save();
        }
    }

    /** 27 Aralık 2026: şu an gelen yeni bir aile kaydı kuruma açık mı (bildirimlere telefon yazılsın mı). */
    public function yeniKayitAcikMi(): bool
    {
        return $this->is_broker_managed || $this->isActiveSubscriber() || $this->isTrialActive();
    }

    /**
     * 27 Aralık 2026 (mantık denetimi): "sahipli" bilgisi (is_claimed) gerçek kurum yetkilisi hesaplarıyla eşitlenir.
     * Etkin (silinmemiş, askıya alınmamış) yetkili varsa is_claimed açılır; yoksa kapanır ve kurum ön kayıtlı olur
     * (yeni sahiplenme başvurusu onaylanabilir). Son hesap silinince süren deneme de durdurulur (hiç talep almamış
     * deneme tamamen sıfırlanır, kurum yeniden hesap açarsa denemesi baştan başlar).
     */
    public function panelDurumunuEsitle(): void
    {
        $taze = static::query()->find($this->id);
        // Bakımevleri: anlaşmalı kurumun paneli yönetici tarafından yürütülür, sahiplik durumu değiştirilmez.
        if (! $taze || $taze->is_broker_managed) {
            return;
        }
        $kullanicilar = FacilityUser::where('facility_id', $taze->id)->where('status', '!=', 'deleted');
        $var = (clone $kullanicilar)->where('status', '!=', 'suspended')->exists();
        // Panel hesabı sahiplenme demek değildir (ön kayıtlı kurumun deneme hesabı olabilir): aktif hesap varken
        // sahiplik durumuna dokunulmaz, yalnız son hesap da gidince sahipli kurum ön kayıtlıya döner.
        if ($var) {
            return;
        }
        $degisim = ['is_claimed' => false, 'claimed_at' => null];
        // Askıya alınmış hesap geri açılabilir; deneme yalnız hiç kullanıcı kalmayınca durdurulur.
        if ($taze->isTrialActive() && ! $kullanicilar->exists()) {
            $degisim += $taze->deneme_ilk_talep_at
                ? ['trial_ends_at' => now()]
                : ['trial_started_at' => null, 'trial_ends_at' => null, 'deneme_uzatma_at' => null];
        }
        $taze->forceFill($degisim)->save();
    }

    public function talepIletisimGorebilir(FacilityInterestLead $lead): bool
    {
        return $this->talepAcikMi($lead);
    }

    /**
     * 9 Aralık 2026 (kullanıcı kararı - kilitli talep sayacı): talepler kilitliyse kilidin başladığı an ve sebebi
     * ('uyelik' = üyelik süresi doldu, 'deneme' = ücretsiz deneme bitti); talepler açıksa ya da kurum hiç deneme/üyelik
     * yaşamadıysa null.
     */
    public function talepKilidi(): ?array
    {
        if ($this->is_broker_managed || $this->isActiveSubscriber() || $this->isTrialActive()) {
            return null;
        }
        $uyelikBitti = $this->subscription_paid_until ? $this->subscription_paid_until->copy()->endOfDay() : null;
        $denemeBitti = $this->trial_ends_at;
        if (! $uyelikBitti && ! $denemeBitti) {
            return null;
        }
        if ($uyelikBitti && (! $denemeBitti || $uyelikBitti->gte($denemeBitti))) {
            return ['sebep' => 'uyelik', 'tarih' => $uyelikBitti];
        }

        return ['sebep' => 'deneme', 'tarih' => $denemeBitti];
    }

    /** Kilit başladıktan sonra gelen (kurumun ulaşamadığı) aile talepleri; en yeni önce. */
    public function kilitliTalepler(?\Carbon\CarbonInterface $sonra = null): \Illuminate\Support\Collection
    {
        $kilit = $this->talepKilidi();
        if (! $kilit) {
            return collect();
        }
        $bas = $sonra && $sonra->gt($kilit['tarih']) ? $sonra : $kilit['tarih'];

        return FacilityInterestLead::where('facility_id', $this->id)->where('created_at', '>', $bas)->latest()->limit(100)->get()
            ->reject(fn ($l) => $this->talepAcikMi($l))->values();
    }

    /**
     * 16 Aralık 2026 (kullanıcının talebi): kurum sayfasında gösterilecek Google yorumları.
     * Metni olmayanlar atlanır; anlaşmalı veya ödemesi geçerli üye kurumlarda 3 yıldızın
     * altındaki (1-2 yıldız) yorumlar gösterilmez.
     */
    public function gosterilecekGoogleYorumlari(): \Illuminate\Support\Collection
    {
        $korumali = $this->is_broker_managed || $this->isActiveSubscriber();

        return $this->googleReviews
            ->filter(fn ($r) => filled(trim((string) $r->body)) && (! $korumali || (int) $r->rating >= 3))
            ->values();
    }

    public function isActiveSubscriber(): bool
    {
        return $this->is_subscribed
            && $this->subscription_paid_until
            && ! $this->subscription_paid_until->copy()->endOfDay()->isPast();
    }

    /**
     * 30 Aralık 2026 (kullanıcının talebi): ziyaretçiye görünen üyelik tipi - kartta ve kurum sayfasında ayrı rozet.
     * premium | standart | uye (Ekonomik ve diğer paketler "Üye Kurum") | null (aktif üye değil). Sıralama ile aynı ayrım.
     */
    public function uyelikTipi(): ?string
    {
        if (! $this->isActiveSubscriber()) {
            return null;
        }
        $paket = $this->subscriptionPackage;
        if ($paket && $paket->is_premium) {
            return 'premium';
        }

        return $paket && str_contains(mb_strtolower((string) $paket->name), 'standart') ? 'standart' : 'uye';
    }

    /** Üyelik tipi rozetleri: [yazı, rozet biçimi, kart çerçevesi]. Biçimler satır içi (CSS yeniden derlenmeden çalışsın). */
    public const UYELIK_ROZETLERI = [
        'premium' => ['👑 PREMIUM ÜYE', 'background:linear-gradient(to right,#6d28d9,#f59e0b);color:#ffffff;',
            'border:3px solid #f59e0b;box-shadow:0 12px 28px -6px rgba(109,40,217,.45);background:linear-gradient(to bottom,#faf5ff,#ffffff 45%,#ffffff);'],
        'standart' => ['💎 STANDART ÜYE', 'background:linear-gradient(to right,#1e3a8a,#334155);color:#ffffff;',
            'border:2px solid #94a3b8;box-shadow:0 10px 25px -5px rgba(30,58,138,.30);background:linear-gradient(to bottom,#f1f5f9,#ffffff 45%,#ffffff);'],
        'uye' => ['✔ ÜYE KURUM', 'background:linear-gradient(to right,#0d9488,#14b8a6);color:#ffffff;',
            'border:2px solid #2dd4bf;box-shadow:0 10px 25px -5px rgba(13,148,136,.30);background:linear-gradient(to bottom,#f0fdfa,#ffffff 45%,#ffffff);'],
    ];

    public function subscriptionPackage()
    {
        return $this->belongsTo(SubscriptionPackage::class);
    }

    // 18 Ekim 2026: kullanıcının talebi - İyilik Hareketi üyeliği.
    // Kullanıcının ikinci kararı: "Yayından Kaldır" yalnızca TANITIMI
    // (sayfa, menü, bant, teklif linkleri, panelde yeni satış) kapatır;
    // üyelik paketi ödeyerek üye olmuş kurumun hakları (ücretsiz teklif,
    // rozet, Vizyoner'de video, sahiplik) üyelik bitene kadar sürer. Paketi
    // seçilmemiş eski aboneler ise yalnızca program yayındayken üye sayılır.
    public function isMember(): bool
    {
        return $this->isActiveSubscriber() && ($this->subscription_package_id || membership_live());
    }

    /**
     * Kartta/profilde gösterilecek üyelik rozeti. Program yayında değilse
     * veya kurumun bir üyelik paketi yoksa null döner (görünüm eski
     * "Yardımsever Kurum" rozetine düşer).
     *
     * @return array{label: string, emoji: string}|null
     */
    public function membershipBadge(): ?array
    {
        if (! $this->isMember()) {
            return null;
        }
        $package = $this->subscriptionPackage;
        if (! $package || ! $package->badge_label) {
            return null;
        }

        return ['label' => $package->badge_label, 'emoji' => $package->badge_emoji ?: '💜'];
    }

    /**
     * Ödeme alındığında (dekont onayı veya admin "Ödeme Aldım") üyeliği
     * başlatır/uzatır. Kullanıcının 18 Ekim 2026 onayı: üyelik başlayınca
     * panel hesabı olan kurum sahipli olur, böylece sahipli kurumların tüm
     * özellikleri açılır; üyelik bitince sahipli kalır, teklif başı ücrete
     * döner. Panel hesabı olmayan kuruma sahiplik verilmez (aile talepleri
     * kimsesiz bir hesaba düşmesin diye).
     */
    public function activateMembership(SubscriptionPackage $package, ?float $amount = null): void
    {
        $base = ($this->subscription_paid_until && ! $this->subscription_paid_until->copy()->endOfDay()->isPast())
            ? $this->subscription_paid_until->copy()
            : now();

        $update = [
            'is_subscribed' => true,
            'subscription_plan' => $package->planKey(),
            'subscription_package_id' => $package->id,
            'subscription_amount' => $amount ?? $package->price,
            'subscription_paid_until' => $base->addMonths(max(1, (int) $package->months))->toDateString(),
        ];
        if (! $this->subscription_started_at) {
            $update['subscription_started_at'] = now();
        }
        $this->update($update);
        $this->uyelikDoneminiKaydet(now(), \Illuminate\Support\Carbon::parse($update['subscription_paid_until'])); // 27 Aralık 2026
        if ($this->teklif_hakki_bitti_at) {
            $this->forceFill(['teklif_hakki_bitti_at' => null])->save(); // üye oldu: ön kayıtlıya dönüş süresi iptal
        }
        $this->grantOwnerFeaturesForMembership();
    }

    /**
     * 18 Ekim 2026: kullanıcının talebi - kurum panelinden tanıtım videosu:
     * anlaşmalı kurumlar (27 Ağustos kararı) + videolu paketin aktif üyeleri.
     * 22 Ekim 2026: video hakkı artık paketteki "can_upload_video" alanından
     * gelir (Standart ve Premium üyelikte açık, Ekonomik'te kapalı).
     */
    public function canUploadVideo(): bool
    {
        return $this->is_broker_managed
            || ($this->isMember() && (bool) $this->subscriptionPackage?->can_upload_video);
    }

    /**
     * 22 Ekim 2026: kullanıcının talebi - galeri fotoğraf sınırı. Abone
     * olmayan kurumlar 10 fotoğraf; üyeler paketteki sınır (Ekonomik 10);
     * sınırı boş paketler ve paketi olmayan eski aboneler sınırsız.
     * null = sınırsız.
     */
    public function galleryImageLimit(): ?int
    {
        if (! $this->isActiveSubscriber()) {
            return 10;
        }
        $limit = $this->subscriptionPackage?->photo_limit;

        return $limit ? (int) $limit : null;
    }

    public function grantOwnerFeaturesForMembership(): void
    {
        if (($this->subscription_package_id || membership_live()) && ! $this->is_claimed && ! $this->is_broker_managed && $this->facilityUsers()->exists()) {
            $this->update(['is_claimed' => true, 'claimed_at' => now()]);
        }
    }

    /**
     * Kuruma özel, tahmin edilemeyen teklif sayfası linki için token.
     */
    public function ensureOfferToken(): string
    {
        if (! $this->offer_token) {
            $this->forceFill(['offer_token' => \Illuminate\Support\Str::random(40)])->save();
        }

        return $this->offer_token;
    }

    /**
     * 25 Aralık 2026 (kullanıcının talebi): kurumlar karışık harfli linke güvenip tıklamıyor;
     * teklif linki kurum adı + 4 haneli koddan oluşur (/teklif/{slug}-{kod}). Kod token'dan
     * türetilir, böylece token yenilenirse eski kısa link de geçersiz olur.
     */
    public function offerKodu(): string
    {
        return sprintf('%04d', crc32($this->ensureOfferToken()) % 10000);
    }

    public function offerKisaYol(): string
    {
        return $this->slug.'-'.$this->offerKodu();
    }

    /**
     * 10 Aralık 2026: zincir kurumların şubeleri aynı merkez e-postasını paylaşır; kuruma giden e-postalarda
     * hangi şube olduğu görünsün diye "İlçe / İl" etiketi (bkz. emails/_sube.blade.php).
     */
    public function subeEtiketi(): string
    {
        $ilce = trim((string) ($this->getAttributes()['district'] ?? ''));
        $il = trim((string) ($this->city->name ?? ''));

        return $ilce !== '' && $il !== '' ? "{$ilce} / {$il}" : ($ilce ?: $il);
    }

    /** 10 Aralık 2026: e-posta konuları için "Kurum Adı (İlçe / İl)". */
    public function adSubeli(): string
    {
        $sube = $this->subeEtiketi();

        return $this->name.($sube !== '' ? " ({$sube})" : '');
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    public function category()
    {
        return $this->belongsTo(FacilityCategory::class, 'facility_category_id');
    }

    /**
     * 28 Ekim 2026: kullanıcının talebi - TTB "Hekimler ile Sağlık Kurum ve Kuruluşlarının Halka
     * Açık Tanıtım ve Bilgilendirme Faaliyetlerine İlişkin Kılavuz" sağlık kuruluşlarını ve sağlık
     * meslek mensuplarını (fizyoterapist) da kapsar. Bu türlerde hasta değerlendirmesi, puan,
     * yorum alıntısı ve "öne çıkan" etiketi gösterilmez; sayfa başında uyarı yer alır.
     * Özel eğitim merkezleri (MEB) bu kapsamda değildir.
     */
    public const SAGLIK_KATEGORI_SLUGLARI = ['fizik-tedavi-ve-rehabilitasyon', 'norolojik-rehabilitasyon-merkezi', 'bireysel-fizyoterapist'];

    public function isHealthProvider(): bool
    {
        $idler = \Illuminate\Support\Facades\Cache::remember('saglik-kategori-idleri:v1', now()->addDay(),
            fn () => FacilityCategory::whereIn('slug', self::SAGLIK_KATEGORI_SLUGLARI)->pluck('id')->map(fn ($id) => (int) $id)->all());

        return in_array((int) $this->facility_category_id, $idler, true);
    }

    /** Puan/yorum gizli mi - Setting health_reviews_visible = '1' yapılırsa yeniden görünür. */
    public function hidesPatientReviews(): bool
    {
        return $this->isHealthProvider() && Setting::get('health_reviews_visible', '0') !== '1';
    }

    /** Herkese açık açıklama: sağlık kurumlarında hasta yorumu alıntısı içeren açıklama gösterilmez. */
    public function publicDescription(): ?string
    {
        if ($this->hidesPatientReviews() && preg_match('/yorum|paylaşmış|deneyimini|aktarmış|teşekkür/iu', (string) $this->description)) {
            return null;
        }

        return $this->description;
    }

    /**
     * 29 Agustos 2026: kullanicinin talebi - koguslari cinsiyete gore
     * ayrilan yasli bakim kategorilerinde (huzurevi/yasli bakim evi)
     * bay/bayan icin ayri "yer var mi" gosterilir, diger kategorilerde
     * (cocuk, rehabilitasyon vb.) tek bir genel alan yeterli.
     */
    public function usesGenderSplitVacancy(): bool
    {
        return $this->category?->brand_scope === 'yasli-bakim';
    }

    public function offerRequests()
    {
        return $this->hasMany(OfferRequest::class);
    }

    public function facilityUsers()
    {
        return $this->hasMany(FacilityUser::class);
    }

    public function marketingNotes()
    {
        return $this->hasMany(FacilityMarketingNote::class)->latest();
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class);
    }

    // 23 Ekim 2026: kurumun bizdeki internet sitesi (bkz. FacilityWebsite).
    public function website()
    {
        return $this->hasOne(FacilityWebsite::class);
    }

    public function images()
    {
        return $this->hasMany(FacilityImage::class)->orderBy('sort_order');
    }

    public function roomTypes()
    {
        return $this->hasMany(FacilityRoomType::class)->orderBy('sort_order');
    }

    public function ageGroups()
    {
        return $this->hasMany(FacilityAgeGroup::class)->orderBy('sort_order');
    }

    public function programTypes()
    {
        return $this->hasMany(FacilityProgramType::class)->orderBy('sort_order');
    }

    public function visitServiceRequests()
    {
        return $this->hasMany(VisitServiceRequest::class);
    }

    public function brokerReferrals()
    {
        return $this->hasMany(BrokerReferral::class);
    }

    /**
     * 19 Agustos 2026: kullanicinin talebi - admin/kurum yetkilisi 10
     * gorselden hangisinin ANA (kapak) gorsel olacagini secebilsin. Kasitli
     * olarak sort_order'i DEGISTIRMEZ (galeri sirasi bozulmasin) - ayri bir
     * is_primary bayragi kullanilir. Hicbir gorsel acikca "ana" olarak
     * isaretlenmemisse (ör. bu ozellikten once yuklenmis eski kurumlar),
     * geriye donuk uyumluluk icin sort_order'i en dusuk olan (ilk yuklenen)
     * gorsel varsayilan olarak kullanilir - onceki davranisla BIREBIR ayni.
     */
    public function primaryImage(): ?FacilityImage
    {
        if ($this->relationLoaded('images')) {
            return $this->images->firstWhere('is_primary', true) ?? $this->images->first();
        }

        return $this->images()->where('is_primary', true)->first() ?? $this->images()->first();
    }

    public function engagementEvents()
    {
        return $this->hasMany(FacilityEngagementEvent::class);
    }


    public function serviceOptions()
    {
        return $this->belongsToMany(FacilityServiceOption::class, 'facility_service_option_facility')->withTimestamps();
    }

    public function elderlyDetail()
    {
        return $this->hasOne(ElderlyFacilityDetail::class);
    }

    public function childDetail()
    {
        return $this->hasOne(ChildFacilityDetail::class);
    }

    public function rehabDetail()
    {
        return $this->hasOne(RehabFacilityDetail::class);
    }

    public function claims()
    {
        return $this->hasMany(FacilityClaim::class);
    }

    public function walletTopups()
    {
        return $this->hasMany(WalletTopup::class);
    }

    public function balanceLogs()
    {
        return $this->hasMany(BalanceLog::class)->latest();
    }

    // 12 Ekim 2026: bu kuruma hangi aile ihtiyac anketleri icin WhatsApp
    // gonderildiginin kaydi - bkz. FamilyNeedSurveyController::whatsapp().
    public function needSurveySends()
    {
        return $this->hasMany(FamilyNeedSurveySend::class)->latest();
    }

    // 13 Ekim 2026: Bakim Danismani uzerinden gelen (persist edilmis) lead'lere
    // bu kurumun WhatsApp'tan ulastigi kayitlar - bkz. CareAdvisorLeadSend.
    public function careAdvisorLeadSends()
    {
        return $this->hasMany(CareAdvisorLeadSend::class)->latest();
    }
    public function reviews()
    {
        return $this->hasMany(FacilityReview::class);
    }

    public function approvedReviews()
    {
        return $this->hasMany(FacilityReview::class)->where('status', 'approved')->latest();
    }

    // 20 Eylul 2026: kullanicinin talebi - veri cekici ile toplanan Google
    // yorumlari, platformun kendi aile yorumlarindan (yukarida) AYRI.
    public function googleReviews()
    {
        // 15 Aralık 2026 (kullanıcının talebi): yorumlar yüksek puandan düşüğe sıralanır; aynı puanda Google'daki sıra korunur.
        $iliski = $this->hasMany(FacilityGoogleReview::class)->orderByDesc('rating')->orderBy('position');
        // 16 Aralık 2026 (kullanıcının talebi): config/gizli_google_yorumlari.php listesindeki
        // yorumlar sitede hiçbir yerde gösterilmez. Kayıt silinmez; aylık yorum turu yorumu
        // yeniden çekse bile yazar adı eşleştiği için gizli kalır.
        foreach (config('gizli_google_yorumlari', []) as $kurumId => $yazarlar) {
            $iliski->whereNot(fn ($q) => $q->where('facility_id', $kurumId)->whereIn('author_name', $yazarlar));
        }

        return $iliski;
    }

    /**
     * 20 Eylul 2026: kullanicinin talebi - kurum kartinda "💬 X yorum"
     * rozeti icin. SADECE anlasmali/sahiplenilmis kartlarda (facility-card
     * partial'inin buyuk kart dalinda) cagirilir - on kayitli kurumlarin
     * kucuk mini-kartinda hic yok, N+1 riski o yuzden sinirli.
     */
    /**
     * 30 Eylul 2026: kullanicinin talebi - kurum sayfalarinda ANA/BUYUK
     * rakam artik "bu AY" sayacidir (ayin basinda sifirlanir, bkz. Console\
     * Commands\ResetMonthlyViewCounters) - haftalik sifirlama hemen sonrasi
     * kucuk gorunen sayi sorununu cozer. Gercek aylik goruntulenme
     * (views_count - views_count_at_month_start) + bu ay otomatik eklenen
     * (boosted_views_count). Ic analitik BUNU DEGIL, ham views_count'u
     * (lifetime) kullanmaya devam eder.
     */
    public function monthlyDisplayViewsCount(): int
    {
        $monthlyReal = max(0, (int) $this->views_count - (int) $this->views_count_at_month_start);

        return $monthlyReal + (int) $this->boosted_views_count;
    }

    /**
     * 30 Eylul 2026: "bu HAFTA" sayaci - kucuk, ikincil bir trend rozeti
     * olarak monthlyDisplayViewsCount()'un yaninda gosterilir (bkz. Console\
     * Commands\ResetWeeklyViewCounters, facilities/show.blade.php).
     */
    /** 15 Aralık 2026 (kullanıcı kararı): listelerde gösterilme sayısı kuruma (panel + aylık mail) bu sayıdan azsa gösterilmez. */
    public const LISTE_GOSTERIM_ESIGI = 50;

    /** 15 Aralık 2026: tüm zamanlar görüntülenme = gerçek (views_count) + eklenen (boosted_views_total). */
    public function lifetimeDisplayViewsCount(): int
    {
        return (int) $this->views_count + (int) $this->boosted_views_total;
    }

    public function displayViewsCount(): int
    {
        $weeklyReal = max(0, (int) $this->views_count - (int) $this->views_count_at_week_start);

        return $weeklyReal + (int) $this->boosted_views_count_weekly;
    }

    public function totalReviewCount(): int
    {
        // 22 Eylul 2026: kullanicinin bildirdigi gercek hata (N+1 testi) -
        // bu metot listeleme sayfalarinda HER kart icin 2 ayri COUNT
        // sorgusu tetikliyordu (10 kartlik bir sayfada +20 sorgu).
        // withCount(['approvedReviews', 'googleReviews']) ile onceden
        // yuklenmisse (bkz. Public\FacilityController/HomeController
        // ->with(...) cagrilari) o degerler burada sorgusuz kullanilir.
        if (array_key_exists('approved_reviews_count', $this->attributes) || array_key_exists('google_reviews_count', $this->attributes)) {
            return (int) ($this->attributes['approved_reviews_count'] ?? 0) + (int) ($this->attributes['google_reviews_count'] ?? 0);
        }

        $approved = $this->relationLoaded('approvedReviews') ? $this->approvedReviews->count() : $this->approvedReviews()->count();
        $google = $this->relationLoaded('googleReviews') ? $this->googleReviews->count() : $this->googleReviews()->count();

        return $approved + $google;
    }

    /**
     * 28 Eylul 2026: kullanicinin talebi - tanıtım kartlarında "📷 X" rozeti
     * icin GERCEK (demo HARİÇ) gorsel sayisi. images relation ZATEN listeleme
     * sorgularinda ->with('images') ile yukleniyor (bkz. facility-card.blade.php
     * ust kismindaki $ownImagePath), bu yuzden N+1 riski yok - relation
     * yuklenmemisse (tek kurum sayfalari gibi) sorguya duser.
     */
    public function realImageCount(): int
    {
        $images = $this->relationLoaded('images') ? $this->images : $this->images()->get();

        return $images->filter(fn ($img) => ! str_starts_with($img->path, 'facilities/demo/'))->count();
    }

    public function visitRequests()
    {
        return $this->hasMany(VisitRequest::class)->latest();
    }

    public function questions()
    {
        return $this->hasMany(FacilityQuestion::class)->latest();
    }

    public function answeredQuestions()
    {
        return $this->hasMany(FacilityQuestion::class)->whereNotNull('answer')->latest('answered_at');
    }

    /**
     * 19 Ekim 2026: CRM ve admin kurum listesindeki "İnternet sitesi" filtresi.
     * 'eksik' = kendi sitesi olmayanların hepsi, 'bilinmiyor' = kontrol edilmemiş.
     */
    public function scopeWebsiteFilter($query, ?string $value)
    {
        return match ($value) {
            'eksik' => $query->whereIn('website_status', self::WEBSITE_MISSING_STATUSES),
            'bilinmiyor' => $query->whereNull('website_status'),
            'yok', 'sosyal', 'rehber', 'acilmiyor', 'var' => $query->where('website_status', $value),
            default => $query,
        };
    }

    public function scopePublished($query)
    {
        // 19 Ekim 2026: admin'in gizlediği kategorilerin kurumları sitede hiçbir
        // yerde görünmez (listeler, detay, harita, sitemap - hepsi bu kapsamı kullanır).
        $hidden = hidden_category_ids();

        return $query->where('is_published', true)
            ->when($hidden, fn ($q) => $q->whereNotIn('facility_category_id', $hidden));
    }

    // 17 Agustos 2026: kullanicinin bildirdigi hata - platform:check-user-flows
    // gunluk otomatik kontrolunun kalici QATEST Daily kurum sabitleri (bkz.
    // CheckUserFlows::ensureClaimedFacility/ensureUnclaimedFacility, hepsi
    // source='qa_test') GERCEK ailelerin karsisina keşif/listeleme
    // yuzeylerinde (anasayfa, kurumlar listesi, rehber, "yeni eklenenler" vb.)
    // cikiyordu. published() scope'unu degistirmedik cunku CheckUserFlows'un
    // kendisi bu kurumlara DOGRUDAN slug ile (/kurumlar/{slug}) erisiyor -
    // published()'i kisitlasaydik gunluk kontrolun kendisi kirilirdi. Bunun
    // yerine SADECE gercekten "kesif/listeleme" yuzeylerinde kullanilacak
    // ayri bir scope: dogrudan tek-kurum sayfalarinda (show/sahiplen/teklif/
    // ziyaret/soru) hala published() kullanilir, degismedi.
    public function scopeDiscoverable($query)
    {
        // DIKKAT: source cogu gercek kurumda NULL - "!= 'qa_test'" SQL'de
        // NULL satirlari da (dogru degil, BILINMIYOR sonucu ureterek)
        // SESSIZCE eler, bu ilk denemede TUM gercek kurumlari kesif
        // sayfalarindan kaybetmisti. NULL'u acikca serbest birakmak sart.
        return $query->published()->where(function ($q) {
            $q->whereNull('source')->orWhere('source', '!=', 'qa_test');
        });
    }

    // 30 Eylul 2026: kullanicinin talebi - TUM kurum listeleme yuzeylerinde
    // (anasayfa, arama sonuclari, kategori/rehber sayfalari) AYNI siralama
    // onceligi: Anlasmali > Öne Çıkan (admin'in bilerek one cikardigi VEYA
    // odemesi gecerli abone) > Önerilen (sahiplenilmis, digerleri degil) >
    // Ön Kayıtlı. Onceden her controller kendi orderByDesc('is_broker_managed')
    // ->orderByDesc('is_featured') zincirini TEKRAR TEKRAR yaziyordu (5 ayri
    // dosyada, bazilari 'is_featured'i abone durumunu HIC saymiyordu) - bu
    // tek, paylasilan scope ile artik HEPSI ayni mantigi kullanir.
    public function scopeOrderByListingPriority($query)
    {
        // DIKKAT: CURDATE() MySQL'e ozel - yerel test paketi sqlite
        // kullaniyor, orada "near CURDATE: syntax error" ile patlardi.
        // Bugunun tarihini PHP'den parametre olarak gecmek her iki
        // veritabaninda da calisir.
        // 15 Ekim 2026: kullanicinin talebi - "siteyi daha profesyonel
        // gosterme" fikirlerinden biri: gercek (demo olmayan) fotograf
        // yukleyen kurumlar aramalarda hafifce one cikar. BILEREK sadece
        // AYNI katman ICINDE bir ikinci kriter (is_broker_managed/is_featured/
        // is_claimed katmanlarindan SONRA, rating'den ONCE) - odeme yapan/
        // sahiplenen bir kurumun onune ASLA gecmez, sadece ayni katmandaki
        // kurumlar arasinda gercek fotografi olan hafifce one cikar.
        // 21 Aralık 2026: kullanıcının talebi - önce kurum türü (27 Aralık'tan beri aşağıdaki sıra) aynen kalır; HER türün kendi içinde 360° sanal turu
        // olan > tanıtım videosu olan > görsel sayısı çok olan > puan sırası uygulanır.
        $turlar = self::sanalTurSluglari();
        $turSql = $turlar ? 'facilities.slug IN ('.implode(',', array_fill(0, count($turlar), '?')).')' : '(1 = 0)';   // düz "0" sütun numarası sanılır

        // 27 Aralık 2026 (kullanıcı kararı, KALICI KURAL): tür sırası Premium üye > Anlaşmalı > Standart üye >
        // Ekonomik üye > Sahipli > Ön kayıtlı. Üye katmanında paketler fiyata göre (Standart, Ekonomik'ten önce).
        // 30 Aralık 2026 (kullanıcının talebi, KESİN KURAL): "Öne Çıkan" rozetli kurum HER ZAMAN HER YERDE "Önerilen"
        // (sahipli) kurumlardan önce gelir. Admin'in öne çıkardığı üye olmayan kurum bu yüzden 3. katmandadır:
        // üyelerin ve anlaşmalının altında, sahipli / ön kayıtlının üstünde (27 Aralık'taki "türü aşamaz" kuralı bu kadar değişti).
        $bugun = now()->toDateString();
        $aktifUye = '(facilities.is_subscribed = 1 AND facilities.subscription_paid_until >= ?)';

        return $query
            ->orderByRaw("CASE
                WHEN {$aktifUye} AND EXISTS (SELECT 1 FROM subscription_packages sp WHERE sp.id = facilities.subscription_package_id AND sp.is_premium = 1) THEN 6
                WHEN facilities.is_broker_managed = 1 THEN 5
                WHEN {$aktifUye} THEN 4
                WHEN facilities.is_featured = 1 THEN 3
                WHEN facilities.is_claimed = 1 THEN 2
                ELSE 1 END DESC", [$bugun, $bugun])
            ->orderByRaw("(SELECT sp.price FROM subscription_packages sp WHERE sp.id = facilities.subscription_package_id AND {$aktifUye}) DESC", [$bugun])
            ->orderByDesc('is_featured')
            ->orderByRaw($turSql.' DESC', $turlar)
            ->orderByRaw("(facilities.video_path IS NOT NULL AND facilities.video_path <> '') DESC")
            ->orderByRaw("(SELECT COUNT(*) FROM facility_images fi WHERE fi.facility_id = facilities.id AND fi.path NOT LIKE 'facilities/demo/%') DESC")
            ->orderByDesc('rating');
    }

    /**
     * 21 Aralık 2026: sanal turlar veritabanında değil, public/sanal-tur/{slug}/index.html
     * klasörü olarak durur (yeni tur = klasör yükle). Sıralama için o klasörlerin
     * adları okunur; istek başına bir kez.
     */
    private static ?array $sanalTurListesi = null;

    public static function sanalTurSluglari(): array
    {
        if (self::$sanalTurListesi === null) {
            self::$sanalTurListesi = [];
            foreach (glob(public_path('sanal-tur/*/index.html')) ?: [] as $dosya) {
                $ad = basename(dirname($dosya));
                if ($ad !== '' && $ad[0] !== '.') {
                    self::$sanalTurListesi[] = $ad;
                }
            }
        }

        return self::$sanalTurListesi;
    }

    /** 27 Aralık 2026: basit/gezmeli tur kurulunca ya da kaldırılınca aynı istekte liste yeniden okunur. */
    public static function sanalTurSluglariniSifirla(): void
    {
        self::$sanalTurListesi = null;
    }

    /**
     * Sanal turlu kurum adresleri, en son eklenen başta. Eklenme günü tur klasöründeki eklendi.txt'den
     * (ör. "2026-12-21 13:22") okunur; yoksa index.html tarihi kullanılır. Dosya, eski bir turda sonradan
     * yapılan düzeltmenin o turu "yeni" göstermemesi içindir.
     */
    public static function sanalTurlarYenidenEskiye(): array
    {
        $tarihler = [];
        foreach (self::sanalTurSluglari() as $slug) {
            $klasor = public_path('sanal-tur/'.$slug);
            $yazili = is_file($klasor.'/eklendi.txt') ? strtotime(trim((string) file_get_contents($klasor.'/eklendi.txt'))) : false;
            $tarihler[$slug] = $yazili ?: (int) @filemtime($klasor.'/index.html');
        }
        arsort($tarihler);

        return array_map('strval', array_keys($tarihler));
    }

    public function scopeClaimed($query)
    {
        return $query->where('is_claimed', true);
    }

    /**
     * 1 Eylul 2026: kullanicinin bildirdigi gercek hata - anlasmali
     * (is_broker_managed) ama henuz sahiplenilmemis bir kurumda "Ücret
     * Bilgisi İste"/"Ziyaret Talebi"/"Kontenjan Sor"/"Soru Sor" formlari
     * HIC gorunmuyordu (her yerde sadece is_claimed kontrol ediliyordu) -
     * aile o kurum icin platform uzerinden YAPILANDIRILMIS hicbir talep
     * gonderemiyordu, sadece dogrudan arama/WhatsApp'a mahkumdu. Oysa bu
     * talepler anlasmali kurumlarda zaten dogru sekilde admine yonleniyor
     * (bkz. notify_facility_or_broker_admins()) - eksik olan SADECE bu
     * formlarin GORUNMESI ve sunucu tarafinda KABUL EDILMESIYDI. Bu scope
     * OfferRequestController/VisitRequestController/FacilityQuestionController'daki
     * tum ->where('is_claimed', true) kontrollerinin yerini alir -
     * scopeClaimed() ise (listeleme/filtreleme icin, gercekten kendi
     * hesabiyla yoneten kurumlar anlamina geliyor) DEGISTIRILMEDEN kaldi.
     */
    public function scopeAcceptsFamilyRequests($query)
    {
        return $query->where(function ($q) {
            $q->where('is_claimed', true)->orWhere('is_broker_managed', true);
        });
    }

    /**
     * Bir markanin kategori kapsamina giren kurumlari getirir.
     */
    public function scopeForBrand($query, array $categoryScope)
    {
        return $query->whereHas('category', function ($q) use ($categoryScope) {
            $q->whereIn('brand_scope', $categoryScope);
        });
    }

    public function isInBrandScope(array $categoryScope): bool
    {
        $scope = $this->relationLoaded('category')
            ? $this->category?->brand_scope
            : $this->category()->value('brand_scope');

        return in_array($scope, $categoryScope, true);
    }


    /**
     * Kurum yeni bir teklif (quote) gonderebilir mi? Once ucretsiz hak,
     * bitince bakiyeden teklif basina ucret dusulur.
     */
    public function canSendQuote(): bool
    {
        // 18 Ekim 2026: üyelik süresince teklif ücretsiz ve sınırsız.
        // 9 Aralık 2026 (kullanıcı kararı): talep başına bakiye ile ödeme kaldırıldı - teklif yalnız üyeye,
        // ücretsiz deneme süresindeki kuruma ve daha önce hediye edilmiş ücretsiz hakkı olan kuruma açık.
        // 27 Aralık 2026 (mantık denetimi): anlaşmalı kurum üye olmasa da teklif verir (talepleri yönetici yürütür).
        if ($this->is_broker_managed || $this->isMember() || $this->isTrialActive()) {
            return true;
        }

        return $this->free_quote_credits > 0;
    }

    /**
     * Bir teklif gonderildiginde hak/bakiye dusumunu yapar ve denetim kaydi olusturur.
     */
    public function chargeForQuote(): void
    {
        if ($this->is_broker_managed || $this->isMember() || $this->isTrialActive()) {
            BalanceLog::create([
                'facility_id' => $this->id,
                'type' => 'quote_charge_membership',
                'amount' => 0,
                'credits_amount' => 0,
                'balance_after' => $this->balance,
                'credits_after' => $this->free_quote_credits,
                'note' => $this->isMember() ? 'Üyelik kapsamında ücretsiz teklif gönderimi.' : 'Ücretsiz deneme kapsamında teklif gönderimi.',
            ]);

            return;
        }

        if ($this->free_quote_credits > 0) {
            $this->decrement('free_quote_credits');

            BalanceLog::create([
                'facility_id' => $this->id,
                'type' => 'quote_charge_credit',
                'amount' => 0,
                'credits_amount' => -1,
                'balance_after' => $this->balance,
                'credits_after' => $this->fresh()->free_quote_credits,
                'note' => 'Ücretsiz hak kullanıldı (teklif gönderimi).',
            ]);
            if ((int) $this->fresh()->free_quote_credits === 0) {
                $this->teklifHakkiBitti();
            }

            return;
        }
    }


    /** 27 Aralık 2026 (kullanıcı kararı): teklif hakkı bitince sahipli kurumun üye olması için verilen gün. */
    public const TEKLIF_HAKKI_UYELIK_SURESI_GUN = 7;

    /**
     * Eski düzende sahiplenip ücretsiz teklif hakkıyla çalışan kurumun son hakkı bitti: 7 günlük üyelik süresi
     * başlar, kuruma ve yöneticilere bildirim gider. Süre içinde üye olmazsa gece komutu kurumu ön kayıtlıya döndürür.
     */
    public function teklifHakkiBitti(): void
    {
        if (! $this->is_claimed || $this->is_broker_managed || $this->isMember() || $this->teklif_hakki_bitti_at) {
            return;
        }
        $this->forceFill(['teklif_hakki_bitti_at' => now()])->save();
        $sonGun = $this->teklifHakkiSonGun()->format('d.m.Y');
        $metin = 'Ücretsiz teklif haklarınız doldu. Ailelerden gelen talepleri almaya devam etmek istiyorsanız lütfen üye olun. '
            ."{$sonGun} tarihine kadar üye olmazsanız kurumunuz ön kayıtlı kuruma döner; paneliniz açık kalır, istediğiniz zaman üye olabilirsiniz.";
        FacilityUser::where('facility_id', $this->id)->where('status', 'active')->get()->each(function ($u) use ($metin) {
            try {
                notify_user($u, 'teklif_hakki_bitti', 'Ücretsiz teklif haklarınız doldu', $metin, ['facility_id' => $this->id]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Teklif hakkı bitti bildirimi gönderilemedi: '.$e->getMessage(), ['facility_id' => $this->id]);
            }
        });
        notify_admins_owner_activity($this, 'Ücretsiz teklif hakları bitti', "Kuruma 7 gün üyelik süresi verildi (son gün {$sonGun}). Üye olmazsa ön kayıtlıya dönecek.");
    }

    public function teklifHakkiSonGun(): ?\Illuminate\Support\Carbon
    {
        return $this->teklif_hakki_bitti_at?->copy()->addDays(self::TEKLIF_HAKKI_UYELIK_SURESI_GUN);
    }

    public function profileQuality(): array
    {
        $checks = [
            'name' => ['label' => 'Kurum adi', 'done' => filled($this->name), 'weight' => 8],
            'category' => ['label' => 'Kategori', 'done' => filled($this->facility_category_id), 'weight' => 8],
            'city' => ['label' => 'Il bilgisi', 'done' => filled($this->city_id), 'weight' => 8],
            'district' => ['label' => 'Ilce bilgisi', 'done' => filled($this->district), 'weight' => 7],
            'address' => ['label' => 'Acik adres', 'done' => filled($this->address), 'weight' => 8],
            'phone' => ['label' => 'Telefon', 'done' => filled($this->phone), 'weight' => 8],
            'description' => ['label' => 'Detayli aciklama', 'done' => mb_strlen((string) $this->description) >= 120, 'weight' => 12],
            'capacity' => ['label' => 'Kapasite', 'done' => filled($this->capacity) && (int) $this->capacity > 0, 'weight' => 7],
            'price' => ['label' => 'Fiyat araligi', 'done' => filled($this->price_min) || filled($this->price_max), 'weight' => 8],
            'services' => ['label' => 'Hizmet/ozellik secimi', 'done' => count($this->services ?? []) >= 3, 'weight' => 10],
            'images' => ['label' => 'Galeri gorselleri', 'done' => $this->qualityImagesCount() >= 3, 'weight' => 10],
            'claimed' => ['label' => 'Yetkili dogrulamasi', 'done' => (bool) $this->is_claimed, 'weight' => 6],
        ];

        $score = collect($checks)->sum(fn ($check) => $check['done'] ? $check['weight'] : 0);
        $missing = collect($checks)
            ->filter(fn ($check) => ! $check['done'])
            ->map(fn ($check) => $check['label'])
            ->values()
            ->all();

        return [
            'score' => min(100, $score),
            'missing' => $missing,
            'completed' => collect($checks)->where('done', true)->count(),
            'total' => count($checks),
        ];
    }

    public function profileQualityScore(): int
    {
        return $this->profileQuality()['score'];
    }

    private function qualityImagesCount(): int
    {
        if ($this->relationLoaded('images')) {
            return $this->images->count();
        }

        return $this->images()->count();
    }

    /**
     * 14 Agustos 2026: kullanicinin talebi - "hizli yanit veren kurum"
     * rozeti. En az 3 ornek + ortalama 2 saatin (120 dk) altinda yanit
     * SART - tek bir sansli hizli yanitla rozet kazanilmamali (bkz.
     * CalculateFacilityResponseTime komutu, response_sample_count < 3
     * icin avg_response_minutes'i zaten null birakiyor).
     */
    public function hasFastResponseBadge(): bool
    {
        return $this->avg_response_minutes !== null
            && $this->response_sample_count >= 3
            && $this->avg_response_minutes <= 120;
    }

    /**
     * 15 Ekim 2026: kullanicinin talebi - "herkese acik performans rozeti"
     * icin ONA AIT bir "X talep aldi, Y dakikada yanitladi" rakami UYDURULMAZ
     * (boyle bir veri YOK - sahiplenilmemis/anlasmali kurumlarin taleplerine
     * kurumun KENDISI degil, platform ekibi bakiyor, bkz. facilities/
     * show.blade.php'deki ayni tarihli "10-30 dk"/"30 dk - 1 sa" metinleri).
     * Bunun yerine, GERCEKTEN TAAHHUT EDILEN (ve tutulan) sureye dayali,
     * durust bir rozet donuyor. Sahipli kurumlarda GERCEK olculen
     * hasFastResponseBadge() zaten varsa, onunla CAKISMASIN diye bu metot
     * null doner - iki ayri "hizli yanit" iddiasi yan yana gorunmez.
     */
    public function responseTimePromiseBadge(): ?string
    {
        if ($this->hasFastResponseBadge()) {
            return null;
        }
        if ($this->is_broker_managed) {
            return '10-30 dk içinde yanıt';
        }
        if (! $this->is_claimed) {
            return '30 dk-1 sa içinde yanıt';
        }

        return null;
    }

    /**
     * 15 Ekim 2026: kullanicinin talebi - "ozellikle anlasmali kurumlarda
     * tesvik edici sayilar olmali ki diger kurumlar da anlasmali/uye olmak
     * istesin". Talep sayisi UYDURULAMAZ (gercegi yok denecek kadar az) ama
     * GORUNTULENME sayisi GERCEK ve dogrulandi: anlasmali kurumlarda
     * ortalama 146 (en dusuk 77), sahiplenilmemis/anlasmasiz kurumlarda
     * ortalama 41 - yani anlasmalilik GERCEKTEN daha fazla goruntulenme
     * getiriyor (oncelikli listeleme sayesinde), uydurma rakam GEREKMIYOR.
     * Sadece anlasmali VE yeterince yuksek (>=50) goruntulenmesi olan
     * kurumlarda gosterilir - dusuk/yeni bir anlasmali kurumda hic
     * gosterilmez (kullanicinin "0/az sayi asla gorunmesin" talebi).
     */
    public function viewsBoostBadge(): ?string
    {
        if ($this->is_broker_managed && $this->views_count >= 50) {
            return number_format($this->views_count, 0, ',', '.').'+ görüntülenme';
        }

        return null;
    }

    /**
     * 15 Eylul 2026: kullanicinin talebi - gorsel SEO. Kurum gorsellerindeki
     * alt metni sadece kurum adiyla sinirliydi ("ÖZEL DİLEK ANAOKULU" gibi),
     * il/ilce/kategori bilgisi eklenmiyordu - bu da Google Görseller'de
     * "Bursa anaokulu" gibi aramalarda gorsellerin yakalanma sansini
     * azaltiyordu. Bu metot city/category iliskileri ZATEN yuklu oldugu
     * (with(['city','category'])) her yerde kullanilir; yeni bir sorgu
     * tetiklemez, sadece mevcut veriyi birlestirir. Herhangi bir alan
     * eksikse (ör. city null) o kismi sessizce atlar, hicbir zaman "null"
     * metni gorunmez.
     */
    public function imageAltText(): string
    {
        $parts = array_filter([
            $this->name,
            $this->category?->name,
            $this->city?->name,
        ]);

        return implode(' - ', $parts);
    }

    /**
     * "Kurum Performans Sayfasi" icin guven/istatistik ozeti.
     * Yalnizca gercekten var olan verilerle hesaplanir; uydurma alan yok.
     */
    /**
     * 2 Aralık 2026: kullanıcının talebi - kurum performansı "son 24 saat / son 7 gün / son 30 gün" (geriye doğru,
     * ay/hafta başında sıfırlanmaz; günlük ≤ haftalık ≤ aylık). Görüntüleme = tüm açılışlar (facility_engagement_events
     * 'view') + eklenen görüntülemeler (facility_view_boosts; kullanıcının kararı: kurum da artırılmış sayıyı görür).
     * Telefon/WhatsApp = tıklama + numarası kapalı kurumda "aramak istiyorum"; yol = yol tarifi tıklaması.
     */
    public function gorunumPencereleri(): array
    {
        $simdi = now();
        $s24 = $simdi->copy()->subDay();
        $s7 = $simdi->copy()->subDays(7);
        $s30 = $simdi->copy()->subDays(30);
        $olaylar = DB::table('facility_engagement_events')->where('facility_id', $this->id)->where('created_at', '>=', $s30)
            ->whereIn('type', ['view', 'phone_click', 'phone_intent', 'whatsapp_click', 'whatsapp_intent', 'directions_click'])
            ->selectRaw('type, SUM(created_at >= ?) as p24, SUM(created_at >= ?) as p7, COUNT(*) as p30', [$s24, $s7])
            ->groupBy('type')->get()->keyBy('type');
        $artis = DB::table('facility_view_boosts')->where('facility_id', $this->id)->where('date', '>', $simdi->copy()->subDays(30)->toDateString())
            ->selectRaw('SUM(CASE WHEN date = ? THEN added ELSE 0 END) as p24, SUM(CASE WHEN date > ? THEN added ELSE 0 END) as p7, SUM(added) as p30',
                [$simdi->toDateString(), $simdi->copy()->subDays(7)->toDateString()])->first();
        $topla = fn (array $turler, string $p) => (int) collect($turler)->sum(fn ($t) => (int) ($olaylar[$t]->{$p} ?? 0));
        $sonuc = [];
        foreach (['24s' => 'p24', '7g' => 'p7', '30g' => 'p30'] as $ad => $p) {
            $sonuc[$ad] = [
                'goruntuleme' => $topla(['view'], $p) + (int) ($artis->{$p} ?? 0),
                'telefon' => $topla(['phone_click', 'phone_intent'], $p),
                'whatsapp' => $topla(['whatsapp_click', 'whatsapp_intent'], $p),
                'yol' => $topla(['directions_click'], $p),
            ];
        }

        return $sonuc;
    }

    public function performanceSummary(): array
    {
        // 30 Eylul 2026: kullanicinin talebi - bu, "HER YERDE AYNI TEK sayi"
        // diyen 28 Agustos yorumundaki TEK merkezi kaynak - kurum sahibine/
        // ziyaretcilere gosterilen ANA goruntulenme artik monthlyDisplayViewsCount()
        // ("bu ay"). Ayrica kucuk bir "bu hafta" trend rozeti icin
        // displayViewsCount() de ayri bir anahtarda dondurulur. Ic analitik
        // hicbirini kullanmaz, sadece bu metot (dis gorunum) uzerinden gecer.
        return [
            'views_count' => $this->monthlyDisplayViewsCount(),
            'weekly_views_count' => $this->displayViewsCount(),
            'pencereler' => $this->gorunumPencereleri(),
            'favorites_count' => $this->favorites_count,
            'offers_count' => $this->relationLoaded('offerRequests') ? $this->offerRequests->count() : $this->offerRequests()->count(),
            'quotes_count' => $this->relationLoaded('quotes') ? $this->quotes->count() : $this->quotes()->count(),
            'reviews_count' => $this->relationLoaded('approvedReviews') ? $this->approvedReviews->count() : $this->approvedReviews()->count(),
            'last_updated_at' => $this->updated_at,
            'is_claimed' => $this->is_claimed,
            'claimed_at' => $this->claimed_at,
        ];
    }

    // 17 Agustos 2026: kullanicinin talebi - sahiplenilmemis kurum sayfasinda
    // "size gercekten talep geliyor" kanitini son 30 gune gore gosterme.
    // Gunluk pencere (24 saat) dusuk trafikli kurumlarda cogunlukla 0
    // gosterip mesaji zayiflatirdi; 30 gun daha istikrarli.
    /**
     * 6 Kasım 2026: kuruma gösterilecek gerçek ilgi (yıllık üyelik satışı için kanıt).
     * ziyaret = sayfada betiği çalışan (gerçek tarayıcı) tekil ziyaretçi; ölçüm
     * 6 Kasım 2026'da başladı. 'sunucu' = eski sunucu tarafı tekil ölçüm (tarayıcı
     * taklidi yapan kazıyıcıları da sayabilir), geçiş döneminde yedek olarak.
     *
     * @return array{ziyaret:int, sunucu:int, arama:int, whatsapp:int, yol:int, istek:int, talep:int}
     */
    public function gercekIlgi(int $gun = 30): array
    {
        $since = now()->subDays($gun);
        $c = $this->engagementEvents()->where('created_at', '>=', $since)
            ->whereIn('type', ['js_view', 'real_view', 'phone_click', 'whatsapp_click', 'directions_click', 'phone_intent', 'whatsapp_intent'])
            ->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');
        $talep = \App\Models\FacilityInterestLead::where('facility_id', $this->id)->where('created_at', '>=', $since)->count()
            + $this->offerRequests()->where('created_at', '>=', $since)->count();

        return [
            'ziyaret' => (int) ($c['js_view'] ?? 0),
            'sunucu' => (int) ($c['real_view'] ?? 0),
            'arama' => (int) ($c['phone_click'] ?? 0),
            'whatsapp' => (int) ($c['whatsapp_click'] ?? 0),
            'yol' => (int) ($c['directions_click'] ?? 0),
            // ön kayıtlı kurumda Ara / WhatsApp düğmesine basan (numara kapalı olduğu için form açıldı)
            'istek' => (int) ($c['phone_intent'] ?? 0) + (int) ($c['whatsapp_intent'] ?? 0),
            'talep' => $talep,
        ];
    }

    /** Tarayıcı doğrulamalı ziyaret ölçümünün başladığı gün (bundan ~14 gün sonra yeterli veri olur). */
    public const GERCEK_ILGI_BASLANGIC = '2026-11-06';

    public function engagementStats30d(): array
    {
        $counts = $this->engagementEvents()
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return [
            'views' => (int) ($counts['view'] ?? 0),
            'phone_clicks' => (int) ($counts['phone_click'] ?? 0),
            'whatsapp_clicks' => (int) ($counts['whatsapp_click'] ?? 0),
        ];
    }

    /**
     * 17 Agustos 2026: kullanicinin talebi - "yol tarifi"/harita SADECE
     * kurumun GERCEK adresinden geocode edilmis konumu varsa gosterilmeli;
     * aksi halde aileyi il merkezine (yanlis yere) yonlendirir. Ayri bir
     * "hassasiyet" sutunu yok - geoFillCityCentroid() SADECE lat/lng bos
     * kurumlari il merkeziyle doldurdugu icin, kaydedilen deger o ilin
     * merkez koordinatiyla (turkiye_centroids.php) TAM ESLESIYORSA bu,
     * gercek bir adresin tesadufen tam o noktaya denk gelmesinden
     * (istatistiksel olarak imkansiza yakin) COK daha olası şekilde bir
     * il-merkezi yedegidir.
     */
    // 30 Ekim 2026: çalışma saatleri yardımcıları - 1 Kasım 2026'dan beri ortak (bkz. App\Models\Concerns\CalismaSaatleri).

    public function hasPreciseLocation(): bool
    {
        if (! $this->lat || ! $this->lng) {
            return false;
        }

        $centroid = config('turkiye_centroids.'.$this->city?->name);
        if (! $centroid) {
            return true;
        }

        return abs((float) $this->lat - $centroid[0]) > 0.0001 || abs((float) $this->lng - $centroid[1]) > 0.0001;
    }

    /**
     * 16 Temmuz 2026: 4 segmentin (Ekonomik/Standart/Premium/Ultra Premium)
     * sinir/etiket/renk tanimlarini, VERILEN esiklere (artik kurum kategorisi
     * bazinda - bkz. FacilityCategory::priceTierThresholds()) gore uretir.
     * Her tier'in [min, max) araligi vardir (max=null => sinirsiz ust sinir).
     */
    private static function tierBands(array $thresholds): array
    {
        return [
            ['key' => 'ekonomik', 'label' => 'Ekonomik', 'emoji' => '🟢', 'classes' => 'bg-green-100 text-green-800', 'min' => 0, 'max' => $thresholds['standart_min']],
            ['key' => 'standart', 'label' => 'Standart', 'emoji' => '🔵', 'classes' => 'bg-blue-100 text-blue-800', 'min' => $thresholds['standart_min'], 'max' => $thresholds['premium_min']],
            ['key' => 'premium', 'label' => 'Premium', 'emoji' => '🟣', 'classes' => 'bg-purple-100 text-purple-800', 'min' => $thresholds['premium_min'], 'max' => $thresholds['ultra_min']],
            ['key' => 'ultra_premium', 'label' => 'Ultra Premium', 'emoji' => '🟡', 'classes' => 'bg-amber-100 text-amber-800', 'min' => $thresholds['ultra_min'], 'max' => null],
        ];
    }

    /**
     * Ucretlendirme segmenti: Ekonomik / Standart / Premium / Ultra Premium.
     * price_min uzerinden, kurumun KATEGORISINE gore ayarlanmis esiklere gore
     * hesaplanir. Fiyat bilgisi olmayan (ozellikle on kayitli, veri cekiciyle
     * gelen) kurumlarda yanlis bir segment gostermemek icin null doner.
     */
    public function priceTier(): ?array
    {
        if (! $this->price_min) {
            return null;
        }

        $thresholds = $this->category?->priceTierThresholds() ?? config('platform.default_price_tiers');
        $price = (float) $this->price_min;

        foreach (array_reverse(self::tierBands($thresholds)) as $tier) {
            if ($price >= $tier['min']) {
                return $tier;
            }
        }

        return self::tierBands($thresholds)[0];
    }

    /**
     * 16 Temmuz 2026: bir kurumun fiyat araligi (price_min - price_max)
     * BIRDEN FAZLA segmenti kaplayabilir (orn. 12.000-35.000₺ hem Ekonomik'in
     * ust ucunu hem Standart'in tamamini hem Premium'un alt ucunu kapsayabilir).
     * Kurum karti/inceleme sayfasinda TEK degil, kesisen TUM segment
     * rozetlerinin gosterilmesi icin kullanilir. price_max yoksa tek nokta
     * (price_min) muamelesi gorur - priceTier() ile ayni sonucu verir.
     */
    public function priceTiers(): array
    {
        if (! $this->price_min) {
            return [];
        }

        $thresholds = $this->category?->priceTierThresholds() ?? config('platform.default_price_tiers');
        $min = (float) $this->price_min;
        $max = $this->price_max !== null ? (float) $this->price_max : $min;

        return collect(self::tierBands($thresholds))
            ->filter(fn ($tier) => $min < ($tier['max'] ?? INF) && $max >= $tier['min'])
            ->values()
            ->all();
    }

    /**
     * Aile ve Sosyal Hizmetler Bakanligi'nin resmi ozel huzurevi sicili ile
     * yapilan otomatik isim/telefon eslestirmesinin sonucu (bkz. Bakanlik
     * Kiyaslamasi raporu, 07.07.2026). Sadece bakanlik kaydi bulunan illerin
     * Huzurevi kategorisi icin dolduruldu; diger kategoriler/iller icin
     * ministry_verification hep null kalir (karsilastirilacak resmi veri yok).
     */
    public function ministryVerificationBadge(): ?array
    {
        return match ($this->ministry_verification) {
            'verified' => ['label' => 'Bakanlık: Doğrulandı (Özel)', 'classes' => 'bg-green-100 text-green-800'],
            'review' => ['label' => 'Bakanlık: İncelenmeli', 'classes' => 'bg-amber-100 text-amber-800'],
            'unverified' => ['label' => 'Bakanlık: Doğrulanamadı', 'classes' => 'bg-red-100 text-red-800'],
            'kamu_vakif' => ['label' => 'Bakanlık: Kamu/Belediye/Vakıf', 'classes' => 'bg-slate-200 text-slate-800'],
            default => null,
        };
    }

    /**
     * 18 Eylul 2026: kullanicinin talebi - rakip site (okul.com.tr)
     * kiyasinda goze carpan bir sosyal kanit unsuru: "bu ilcede en cok
     * yorum alan #X kurum". SADECE kurum DETAY sayfasinda cagirilir (bkz.
     * facilities/show.blade.php) - liste/kart dongulerinde ASLA
     * kullanilmamali, her kurum icin ayri bir sorgu calistirir (N+1 riski).
     * En az 3 onayli yorumu olmayan ya da ilcesinde ilk 5'e giremeyen
     * kurumlar icin null doner (rozet hic gosterilmez).
     */
    public function reviewRankLabel(): ?string
    {
        if (! $this->district || ! $this->facility_category_id) {
            return null;
        }

        $myCount = $this->relationLoaded('approvedReviews') ? $this->approvedReviews->count() : $this->approvedReviews()->count();
        if ($myCount < 3) {
            return null;
        }

        $betterCount = self::query()
            ->where('facility_category_id', $this->facility_category_id)
            ->where('district', $this->district)
            ->whereNull('deleted_at')
            ->where('id', '!=', $this->id)
            ->withCount('approvedReviews')
            ->having('approved_reviews_count', '>', $myCount)
            ->count();

        $rank = $betterCount + 1;
        if ($rank > 5) {
            return null;
        }

        return "Bu ilçede en çok yorum alan #{$rank} kurum";
    }

}

