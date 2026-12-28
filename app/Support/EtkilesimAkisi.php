<?php

namespace App\Support;

use App\Models\Facility;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 28 Aralık 2026 (kullanıcının talebi): "Etkileşim Takibi" - sitedeki kurum/okul ve aile/veli arasındaki her türlü
 * kaydı (teklif talebi, talep mesajları, bilgi talebi, ziyaret/randevu, soru, yorum, 360° tur isteği, bursluluk ve iş
 * başvurusu, danışman önerisi, üyelik/deneme başvurusu, kurumun kendi işlemleri) tek akışta toplar.
 *
 * Yalnız OKUR: hiçbir kaydı değiştirmez, bildirim göndermez. Tablo veya sütun yoksa o kaynak sessizce atlanır;
 * böylece aynı sınıf Bakımevleri'nde de kullanılabilir. Her kaynaktan en çok KAYNAK_SINIRI kayıt alınır.
 */
class EtkilesimAkisi
{
    // 28 Aralık 2026 (kullanıcının talebi): sayılar gerçek olsun - kayıtların hepsi okunur; bu yalnız aşırı büyümeye karşı güvenlik tavanıdır.
    public const KAYNAK_SINIRI = 50000;

    public const GECIKME_SAAT = 48;

    /** Bilgi taleplerinin kuruma gönderim kanalları (süzgeç). */
    public const KANALLAR = [
        'ikisi' => 'WhatsApp + mail',
        'wa_mail_hata' => 'WhatsApp gitti, mail gitmedi',
        'wa' => 'Yalnız WhatsApp',
        'mail' => 'Yalnız mail',
        'telefon' => 'Telefonla',
        'basarisiz' => 'Gönderilemedi',
        'eski' => 'Kanal kaydı yok (eski)',
        'yok' => 'Henüz gönderilmedi',
    ];

    /** Talepleri kendi panelinden görüp cevaplayan kurum durumları. */
    public const PANELLI_DURUMLAR = ['Üye', 'Denemede', 'Sahipli'];

    public const TURLER = [
        'teklif' => '💬 Teklif / ücret talebi',
        'mesaj' => '✉️ Talep mesajı',
        'ilgi' => '📋 Bilgi talebi',
        'ziyaret' => '📅 Ziyaret / randevu',
        'soru' => '❓ Soru',
        'yorum' => '⭐ Yorum',
        'tur' => '🌐 360° tur isteği',
        'burs' => '🎓 Bursluluk başvurusu',
        'is' => '👔 İş başvurusu',
        'danisman' => '🧭 Danışman önerisi',
        'basvuru' => '📝 Üyelik / deneme başvurusu',
        'kurum' => '🛠️ Kurum işlemi',
        'tiklama' => '📞 Ara / WhatsApp düğmesi',
    ];

    /** @var array<string, bool> */
    private array $tabloVar = [];

    /** @var array<string, array<int, string>> */
    private array $sutunlar = [];

    /** @var array<int, int>|null  null = kurum kısıtı yok */
    private ?array $kurumIdleri = null;

    private ?string $telefonDeseni = null;

    private ?int $aileId = null;

    private ?string $arama = null;

    /** @var array<int, int> */
    private array $aramaKurumIdleri = [];

    private Carbon $baslangic;

    /**
     * @param  array{tur?: ?string, kurum_turu?: ?string, facility_id?: ?int, telefon?: ?string, family_user_id?: ?int, gun?: ?int, q?: ?string, cevapsiz?: bool, geciken?: bool}  $f
     * @return array{satirlar: Collection, sayilar: array<string, int>, geciken: int, cevapsiz: int, kurumlar: Collection, gonderilmemis: int, kayit: int, kurumSayisi: int, sinirli: array<string, bool>}
     */
    public function getir(array $f): array
    {
        $gun = (int) ($f['gun'] ?? 30);
        $this->baslangic = $gun > 0 ? now()->subDays($gun)->startOfDay() : Carbon::create(2000, 1, 1);
        $this->kurumIdleri = $this->kurumKisiti($f);
        $this->telefonDeseni = $this->telefonDeseni($f['telefon'] ?? null);
        $this->aileId = ! empty($f['family_user_id']) ? (int) $f['family_user_id'] : null;
        $q = trim((string) ($f['q'] ?? ''));
        $this->arama = $q !== '' ? mb_substr($q, 0, 80) : null;
        $this->aramaKurumIdleri = $this->arama
            ? Facility::withTrashed()->where('name', 'like', '%'.$this->arama.'%')->limit(300)->pluck('id')->all()
            : [];

        // 28 Aralık 2026 (kullanıcının talebi): kaç kayıt varsa o kadar görünür; kurum işlemleri de her zaman sayılır.
        $kurumIslemleri = true;

        $satirlar = collect()
            ->concat($this->teklifler())
            ->concat($this->mesajlar())
            ->concat($this->ilgiTalepleri())
            ->concat($this->ziyaretler())
            ->concat($this->bakimTakipTalepleri())
            ->concat($this->sorular())
            ->concat($this->yorumlar())
            ->concat($this->turIstekleri())
            ->concat($this->bursBasvurulari())
            ->concat($this->isBasvurulari())
            ->concat($this->danismanGonderimleri())
            ->concat($this->basvurular())
            ->concat($kurumIslemleri ? $this->kurumIslemleri() : [])
            ->concat($this->tiklamalar());

        // 28 Aralık 2026 (kullanıcının talebi): mesajlar ait oldukları talebin kartında sırasıyla görünür;
        // talebi listede olan mesaj ayrıca satır olarak yazılmaz.
        $listedekiTalepler = $satirlar->where('tur', 'teklif')->pluck('talep_id')->filter()->flip();
        $satirlar = $satirlar->reject(fn ($s) => $s['tur'] === 'mesaj' && isset($listedekiTalepler[$s['talep_id']]))->values();

        // 28 Aralık 2026: bir kaynaktan KAYNAK_SINIRI kadar kayıt geldiyse daha fazlası vardır; ekranda "600+" yazılır.
        $sinirli = [];
        foreach ($satirlar->groupBy(fn ($s) => $s['tur'].'|'.($s['kaynak'] ?? '')) as $anahtar => $g) {
            if ($g->count() >= self::KAYNAK_SINIRI) {
                $sinirli[explode('|', $anahtar)[0]] = true;
            }
        }

        $kurumlar = $this->kurumBilgileri($satirlar->pluck('facility_id')->filter()->unique()->all());
        $satirlar = $satirlar
            ->filter(fn ($s) => ! $s['facility_id'] || ! str_starts_with((string) ($kurumlar[$s['facility_id']]->name ?? ''), 'QATEST'))
            // 28 Aralık 2026 (kullanıcının uyarısı): yöneticinin sildiği kurumların kayıtları bu bölümde hiç görünmez.
            ->filter(fn ($s) => ! $s['facility_id'] || self::kurumDurumu($kurumlar[$s['facility_id']] ?? null)['etiket'] !== 'Silinmiş')
            ->map(function ($s) use ($kurumlar) {
                $s['geciken'] = $s['cevap'] === false && $s['tarih']->lt(now()->subHours(self::GECIKME_SAAT));
                // 28 Aralık 2026 (kullanıcının talebi): "bekliyor" yazısı kimin işlem yapacağını söylesin.
                // Panelini kullanan kurum (üye / deneme / sahipli) talebi kendisi görür ve cevaplar; diğerlerinde iş yöneticidedir.
                // 28 Aralık 2026 (kullanıcının kararı): kurum statüsüne göre değerlendirilir. Paneli olan kurumdan (üye / deneme /
                // sahipli) cevap beklenir; anlaşmalı ve ön kayıtlı kurumlara talebi yönetici gönderir, cevap beklenmez, gönderim durumu yazılır.
                $etiket = $s['facility_id'] ? self::kurumDurumu($kurumlar[$s['facility_id']] ?? null)['etiket'] : null;
                $s['statu'] = $etiket;
                if ($etiket === 'Silinmiş') {
                    $s['cevap'] = null;
                    $s['geciken'] = false;
                    $s['gonderilmedi'] = false;
                    $s['durum'] = $s['gonderim'] !== null && ! in_array($s['kanal'], ['yok', 'basarisiz'], true)
                        ? '🗑️ Kurum sonradan silindi · '.$s['gonderim']
                        : '🗑️ Kurum silindiği için bu kuruma gönderilmedi';
                    $s['kanal'] = 'silinmis';
                }
                if (! in_array($etiket, self::PANELLI_DURUMLAR, true) && $s['cevap'] !== null) {
                    $s['cevap'] = null;
                    $s['geciken'] = false;
                    if ($s['gonderim'] !== null) {
                        $s['durum'] = $s['gonderim'];
                    }
                }
                if (in_array($etiket, self::PANELLI_DURUMLAR, true)) {
                    $s['gonderilmedi'] = false;
                }
                $s['bekleyen'] = $s['cevap'] === false ? 'kurum' : null;

                return $s;
            })
            ->sortByDesc(fn ($s) => $s['tarih']->getTimestamp())
            ->values();

        // 28 Aralık 2026 (kullanıcının uyarısı): sayılar her zaman ekranda açık olan seçimlere göre hesaplanır.
        // Tür düğmelerindeki sayılar durum seçimine (cevap bekleyen / 48 saat / gönderilmemiş / kanal) göre,
        // üstteki kartlar seçili türe göre; böylece düğmede yazan sayı ile açılan liste hep aynı olur.
        $turSuz = function (Collection $c) use ($f) {
            return (! empty($f['tur']) && isset(self::TURLER[$f['tur']])) ? $c->where('tur', $f['tur'])->values() : $c;
        };
        $durumSuz = function (Collection $c) use ($f) {
            if (! empty($f['cevapsiz'])) {
                $c = $c->whereStrict('cevap', false);
            }
            if (! empty($f['geciken'])) {
                $c = $c->whereStrict('geciken', true);
            }
            if (! empty($f['kanal']) && isset(self::KANALLAR[$f['kanal']])) {
                $c = $c->whereStrict('kanal', $f['kanal']);
            }
            if (! empty($f['gonderilmedi'])) {
                $c = $c->whereStrict('gonderilmedi', true);
            }

            return $c->values();
        };

        $sayilar = array_fill_keys(array_keys(self::TURLER), 0);
        foreach ($durumSuz($satirlar) as $s) {
            $sayilar[$s['tur']]++;
        }
        $tureGore = $turSuz($satirlar);
        $kayit = $tureGore->count();
        $geciken = $tureGore->whereStrict('geciken', true)->count();
        // Yönetici gönderimi bekleyen (anlaşmalı / ön kayıtlı kurumda henüz gönderilmemiş) talepler.
        $gonderilmemis = $tureGore->whereStrict('gonderilmedi', true)->count();
        // whereStrict: cevabı beklenmeyen kayıtlarda (yorum, tur isteği) değer null'dur, false sayılmamalı.
        $cevapsiz = $tureGore->whereStrict('cevap', false)->count();
        $satirlar = $durumSuz($tureGore);
        // Kurum kartı: açık seçimlerle listelenen kayıtların kurum sayısı (kurum listesindeki satır sayısıyla aynı).
        $kurumSayisi = $satirlar->pluck('facility_id')->filter()->unique()->count();

        return compact('satirlar', 'sayilar', 'geciken', 'cevapsiz', 'kurumlar', 'gonderilmemis', 'kayit', 'kurumSayisi', 'sinirli');
    }

    /** Kurumun sitedeki durumu: üye / deneme / sahipli / anlaşmalı / ön kayıtlı. */
    // 28 Aralık 2026 (kullanıcının uyarısı): kayıtlardaki İngilizce durum kodları ekranda Türkçe yazılır.
    public static function durumYazisi(?string $d): string
    {
        $d = trim((string) $d);
        if ($d === '') {
            return '—';
        }
        $sozluk = [
            'pending' => 'Bekliyor', 'new' => 'Yeni', 'yeni' => 'Yeni', 'approved' => 'Onaylandı', 'rejected' => 'Reddedildi',
            'contacted' => 'İletişime geçildi', 'completed' => 'Tamamlandı', 'done' => 'Tamamlandı', 'cancelled' => 'İptal edildi',
            'canceled' => 'İptal edildi', 'confirmed' => 'Onaylandı', 'accepted' => 'Kabul edildi', 'declined' => 'Reddedildi',
            'closed' => 'Kapatıldı', 'scheduled' => 'Planlandı', 'visited' => 'Ziyaret edildi', 'in_progress' => 'İşlemde',
            'called' => 'Arandı', 'reviewed' => 'İncelendi', 'hired' => 'İşe alındı', 'shortlisted' => 'Ön değerlendirmeyi geçti',
            'expired' => 'Süresi doldu', 'answered' => 'Cevaplandı', 'replied' => 'Cevaplandı', 'sent' => 'Gönderildi',
            'quoted' => 'Teklif verildi', 'won' => 'Anlaşıldı', 'lost' => 'Anlaşılamadı', 'converted' => 'Üye oldu',
            'interviewed' => 'Görüşme yapıldı', 'archived' => 'Arşivlendi', 'spam' => 'İstenmeyen kayıt', 'trial' => 'Denemede',
            'active' => 'Etkin', 'inactive' => 'Pasif', 'paid' => 'Ödendi', 'unpaid' => 'Ödenmedi', 'open' => 'Açık',
            'approved_trial' => 'Deneme onaylandı', 'needs_info' => 'Bilgi bekleniyor', 'waiting' => 'Bekliyor',
            'iletisime_gecildi' => 'İletişime geçildi', 'aktif' => 'Etkin',
        ];

        return $sozluk[mb_strtolower($d)] ?? str_replace('_', ' ', $d);
    }

    public static function kurumDurumu(?object $k): array
    {
        // 28 Aralık 2026: silinen (çöp kutusundaki) kurum ayrı gösterilir; ona giden talep "gönderilmedi" sayılmaz.
        if (! $k || ! empty($k->deleted_at)) {
            return ['etiket' => 'Silinmiş', 'renk' => '#6b7280'];
        }
        $bugun = now()->toDateString();
        if (! empty($k->is_subscribed) && ! empty($k->subscription_paid_until) && substr((string) $k->subscription_paid_until, 0, 10) >= $bugun) {
            return ['etiket' => 'Üye', 'renk' => '#0d6e6a'];
        }
        if (! empty($k->trial_ends_at) && Carbon::parse($k->trial_ends_at)->isFuture()) {
            return ['etiket' => 'Denemede', 'renk' => '#b45309'];
        }
        if (! empty($k->is_broker_managed)) {
            return ['etiket' => 'Anlaşmalı', 'renk' => '#1d4ed8'];
        }
        if (! empty($k->is_claimed)) {
            return ['etiket' => 'Sahipli', 'renk' => '#7c3aed'];
        }

        return ['etiket' => 'Ön kayıtlı', 'renk' => '#6b7280'];
    }

    // ---------------------------------------------------------------- kaynaklar

    private function teklifler(): array
    {
        if (! $this->var('offer_requests')) {
            return [];
        }
        $q = $this->sorgu('offer_requests', 'full_name', 'phone');
        if ($this->sutun('offer_requests', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $kayitlar = $q->get();
        if ($kayitlar->isEmpty()) {
            return [];
        }
        $idler = $kayitlar->pluck('id')->all();
        // 28 Aralık 2026 (kullanıcının talebi): kurumun verdiği teklifler ve karşılıklı mesajlar talebin kartında tam metin görünür.
        $teklifKayitlari = $this->var('quotes')
            ? collect(array_chunk($idler, 800))->flatMap(fn ($p) => DB::table('quotes')->whereIn('offer_request_id', $p)->orderBy('created_at')->get())->groupBy('offer_request_id')
            : collect();
        $mesajKayitlari = $this->var('messages')
            ? collect(array_chunk($idler, 800))->flatMap(fn ($p) => DB::table('messages')->whereIn('offer_request_id', $p)->orderBy('created_at')->get(['offer_request_id', 'sender_type', 'body', 'created_at']))->groupBy('offer_request_id')
            : collect();
        $teklifler = $teklifKayitlari->map(fn ($g) => (object) ['ilk' => $g->min('created_at'), 'adet' => $g->count()]);
        $kurumMesaj = $mesajKayitlari->map(fn ($g) => $g->where('sender_type', 'facility')->isEmpty() ? null : (object) ['ilk' => $g->where('sender_type', 'facility')->min('created_at')])->filter();

        return $kayitlar->map(function ($r) use ($teklifler, $kurumMesaj, $teklifKayitlari, $mesajKayitlari) {
            $ek = array_filter([
                $this->deger($r, 'patient_name') ? 'Kimin için: '.$r->patient_name : null,
                $this->deger($r, 'patient_age') ? 'Yaş: '.$r->patient_age : null,
                $this->deger($r, 'needed_from') ? 'Başlangıç: '.$r->needed_from : null,
                ($this->deger($r, 'budget_min') || $this->deger($r, 'budget_max')) ? 'Bütçe: '.trim(($r->budget_min ?? '').' – '.($r->budget_max ?? ''), ' –') : null,
            ]);
            $t = $teklifler[$r->id] ?? null;
            $m = $kurumMesaj[$r->id] ?? null;
            $cevapTarihi = collect([$t->ilk ?? null, $m->ilk ?? null])->filter()->min();
            // Bakımevleri: yönetici aileyle görüştüğünde talep "contacted" olur; bu da cevap sayılır.
            $islendi = ! in_array((string) ($r->status ?? ''), ['', 'new', 'pending', 'yeni'], true);
            if ($cevapTarihi) {
                $durum = 'Kurum cevap verdi'.($t ? " ({$t->adet} teklif)" : '');
            } elseif ($islendi) {
                $cevapTarihi = $r->updated_at ?? null;
                $durum = 'İletişime geçildi';
            } else {
                $durum = ($this->deger($r, 'sent_to_facility_at') || ! $this->sutun('offer_requests', 'sent_to_facility_at')) ? 'Kuruma iletildi, cevap yok' : 'Kuruma henüz iletilmedi';
            }

            $iletildi = $this->deger($r, 'sent_to_facility_at');

            // Aile ile kurum arasındaki akış: talep → kuruma iletilme → kurumun teklifleri → karşılıklı mesajlar → sonuç.
            $akis = [['zaman' => Carbon::parse($r->created_at), 'kim' => 'Aile', 'metin' => 'Talep gönderdi']];
            if ($iletildi) {
                $akis[] = ['zaman' => Carbon::parse($iletildi), 'kim' => 'Yönetici', 'metin' => 'Talep kuruma iletildi'];
            }
            foreach ($teklifKayitlari[$r->id] ?? [] as $tk) {
                $fiyat = $this->deger($tk, 'price') ? number_format((float) $tk->price, 0, ',', '.').' TL'.($this->deger($tk, 'price_period') ? ' / '.self::donemYazisi($tk->price_period) : '') : null;
                $akis[] = ['zaman' => Carbon::parse($tk->created_at), 'kim' => 'Kurum',
                    'metin' => trim('Teklif verdi'.($fiyat ? ': '.$fiyat : '').($this->deger($tk, 'message') ? "\n".$tk->message : ''))];
            }
            $kimler = ['family' => 'Aile', 'guest' => 'Aile', 'facility' => 'Kurum', 'admin' => 'Yönetici'];
            foreach ($mesajKayitlari[$r->id] ?? [] as $m) {
                $akis[] = ['zaman' => Carbon::parse($m->created_at), 'kim' => $kimler[$m->sender_type] ?? (string) $m->sender_type, 'metin' => (string) $m->body];
            }
            usort($akis, fn ($a, $b) => $a['zaman'] <=> $b['zaman']);
            if ($islendi) {
                $akis[] = ['zaman' => null, 'kim' => 'Sonuç', 'metin' => self::durumYazisi($r->status ?? null)];
            }

            return $this->satir('teklif', $r, $r->full_name, $r->phone ?? null, trim(($r->message ?? '').($ek ? "\n".implode(' · ', $ek) : '')), $durum, ($cevapTarihi || $islendi) ? true : false, $cevapTarihi,
                $this->rota('admin.offer-requests.messages', $r->id) ?? $this->rota('admin.fee-info-requests.index'),
                $iletildi ? 'Kuruma iletildi · '.Carbon::parse($iletildi)->format('d.m.Y H:i').($islendi ? ' · iletişime geçildi' : '') : ($islendi ? 'İletişime geçildi' : 'Kuruma henüz gönderilmedi'),
                ! $iletildi && ! $islendi, null, $akis, (int) $r->id);
        })->all();
    }

    private function mesajlar(): array
    {
        if (! $this->var('messages') || ! $this->var('offer_requests')) {
            return [];
        }
        $this->kaynakTablo = 'messages';
        $q = DB::table('messages as m')->join('offer_requests as o', 'o.id', '=', 'm.offer_request_id')
            ->where('m.created_at', '>=', $this->baslangic)
            ->select('m.id', 'm.offer_request_id', 'm.sender_type', 'm.body', 'm.created_at', 'o.facility_id', 'o.full_name', 'o.phone')
            ->orderByDesc('m.created_at')->limit(self::KAYNAK_SINIRI);
        $this->kisitla($q, 'o.facility_id', 'o.full_name', 'o.phone', $this->sutun('offer_requests', 'family_user_id') ? 'o.family_user_id' : null);
        $gonderen = ['family' => 'Aileden kuruma', 'guest' => 'Aileden kuruma', 'facility' => 'Kurumdan aileye', 'admin' => 'Yöneticiden'];

        return $q->get()->map(fn ($r) => $this->satir('mesaj', $r, $r->full_name, $r->phone, (string) $r->body,
            $gonderen[$r->sender_type] ?? (string) $r->sender_type, null, null, $this->rota('admin.offer-requests.messages', $r->offer_request_id), null, false, null, [], (int) $r->offer_request_id))->all();
    }

    private function ilgiTalepleri(): array
    {
        if (! $this->var('facility_interest_leads')) {
            return [];
        }
        $kaynak = ['form' => 'Bilgi formu', 'benzer' => 'Benzer kuruma önerildi', 'soru' => 'Soru formundan', 'sohbet' => 'Canlı sohbetten iletildi',
            'arama' => 'Telefonla aranmak istedi', 'whatsapp' => 'WhatsApp\'tan yazmak istedi'];

        return $this->sorgu('facility_interest_leads', 'full_name', 'phone')->get()->map(function ($r) use ($kaynak) {
            $goruldu = $this->deger($r, 'kurum_goruldu_at');
            $islem = $this->deger($r, 'admin_islem_at');
            $durum = $goruldu ? 'Kurum gördü' : ($islem ? 'Yönetici işlem yaptı' : ($this->deger($r, 'sent_to_facility_at') ? 'Kuruma iletildi, kurum henüz görmedi' : 'Kuruma henüz iletilmedi'));
            $icerik = trim(($kaynak[$r->source ?? ''] ?? ($r->source ?? '')).($r->message ? ': '.$r->message : ''), ': ');
            // 28 Aralık 2026 (kullanıcının talebi): hangi kanaldan gittiği ayrı ayrı yazılır.
            // WhatsApp: yöneticinin "WhatsApp'tan gönder"e bastığı kaydedilir (mesajın ulaştığı doğrulanamaz).
            $wa = $this->deger($r, 'admin_whatsapp_at');
            $mail = $this->deger($r, 'kurum_mail_at');
            $mailHata = ! $mail ? $this->deger($r, 'kurum_mail_hata') : null;
            $tel = $this->deger($r, 'admin_islem_at');
            $t = fn ($v) => Carbon::parse($v)->format('d.m.Y H:i');
            $mailNotu = $mailHata ? '✉️ Mail gitmedi ('.mb_substr((string) $mailHata, 0, 80).')' : null;
            [$kanal, $gonderimMetni] = match (true) {
                $wa && $mail => ['ikisi', '💬 WhatsApp ('.$t($wa).') + ✉️ Mail ('.$t($mail).') ile gönderildi'],
                $wa && $mailHata => ['wa_mail_hata', '💬 WhatsApp ile gönderildi ('.$t($wa).') · '.$mailNotu],
                (bool) $wa => ['wa', '💬 WhatsApp ile gönderildi ('.$t($wa).')'],
                (bool) $mail => ['mail', '✉️ Mail ile gönderildi ('.$t($mail).')'],
                (bool) $tel => ['telefon', '📞 Telefonla iletildi ('.$t($tel).', yönetici "işlem yapıldı" dedi)'.($mailNotu ? ' · '.$mailNotu : '')],
                (bool) $mailHata => ['basarisiz', '❌ Gönderilemedi: '.$mailNotu],
                (bool) $this->deger($r, 'sent_to_facility_at') => ['eski', 'Kuruma iletildi ('.$t($r->sent_to_facility_at).'), kanal kaydı yok (eski kayıt)'],
                default => ['yok', 'Kuruma henüz gönderilmedi'],
            };
            if ($goruldu) {
                $gonderimMetni .= ' · 👁️ Kurum gördü';
            }
            $gonderildi = ! in_array($kanal, ['basarisiz', 'yok'], true);

            return $this->satir('ilgi', $r, $r->full_name, $r->phone, $icerik, $durum, ($goruldu || $islem) ? true : false, $goruldu ?: $islem,
                $this->rota('admin.fee-info-requests.index') ?? $this->rota('admin.facility-interest-leads.index'),
                $gonderimMetni, ! $gonderildi, $kanal);
        })->all();
    }

    private function ziyaretler(): array
    {
        if (! $this->var('visit_requests')) {
            return [];
        }
        $tur = ['kontenjan' => 'Boş yer soruldu', 'visit' => 'Ziyaret', 'ziyaret' => 'Ziyaret', 'call' => 'Arama'];

        return $this->sorgu('visit_requests', 'full_name', 'phone')->get()->map(function ($r) use ($tur) {
            $tarih = trim(($r->preferred_day ?? '').' '.($r->preferred_time ?? ''));
            $icerik = trim(($tur[$r->type ?? ''] ?? 'Ziyaret talebi').($tarih ? " · İstenen: {$tarih}" : '').($r->message ? "\n".$r->message : ''));
            $bekliyor = in_array((string) ($r->status ?? ''), ['', 'pending', 'new', 'yeni'], true);

            return $this->satir('ziyaret', $r, $r->full_name, $r->phone, $icerik, $bekliyor ? 'Kurum henüz dönüş yapmadı' : 'Durum: '.self::durumYazisi($r->status ?? null),
                ! $bekliyor, $bekliyor ? null : ($r->updated_at ?? null), $this->rota('admin.visit-requests.index'));
        })->all();
    }

    /** Bakımevleri: evde/kurumda bakım takip ziyareti talepleri. */
    private function bakimTakipTalepleri(): array
    {
        if (! $this->var('visit_service_requests')) {
            return [];
        }

        return $this->sorgu('visit_service_requests', 'patient_name', 'phone')->get()->map(fn ($r) => $this->satir('ziyaret', $r, $r->patient_name, $r->phone ?? null,
            trim('Bakım takip ziyareti talebi'.($this->deger($r, 'patient_age') ? ' · Yaş: '.$r->patient_age : '').($this->deger($r, 'desired_frequency') ? ' · Sıklık: '.$r->desired_frequency : '')
                .($this->deger($r, 'patient_condition') ? "\n".$r->patient_condition : '')),
            'Durum: '.self::durumYazisi($r->status ?? null), null, $r->admin_reviewed_at ?? null, null))->all();
    }

    private function sorular(): array
    {
        if (! $this->var('facility_questions')) {
            return [];
        }

        return $this->sorgu('facility_questions', 'asker_name', null)->get()->map(function ($r) {
            $cevap = $this->deger($r, 'answered_at');

            return $this->satir('soru', $r, $r->asker_name, null, trim((string) $r->question.($r->answer ? "\n↳ Cevap: ".$r->answer : '')),
                $cevap ? 'Cevaplandı' : 'Kurum henüz cevaplamadı', $cevap ? true : false, $cevap, $this->rota('admin.questions.index'));
        })->all();
    }

    private function yorumlar(): array
    {
        if (! $this->var('facility_reviews')) {
            return [];
        }

        return $this->sorgu('facility_reviews', 'reviewer_name', 'reviewer_phone')->get()->map(function ($r) {
            $yanit = $this->deger($r, 'facility_replied_at');
            $durum = ['approved' => 'Yayında', 'rejected' => 'Reddedildi', 'pending' => 'Onay bekliyor'][$r->status ?? ''] ?? (string) ($r->status ?? '');

            return $this->satir('yorum', $r, $r->reviewer_name, $r->reviewer_phone ?? null,
                str_repeat('★', (int) ($r->rating ?? 0)).' '.($r->body ?? '').($this->deger($r, 'facility_reply') ? "\n↳ Kurumun yanıtı: ".$r->facility_reply : ''),
                $durum.($yanit ? ' · kurum yanıtladı' : ''), null, $yanit, $this->rota('admin.reviews.index'));
        })->all();
    }

    private function turIstekleri(): array
    {
        if (! $this->var('sanal_tur_talepleri')) {
            return [];
        }

        return $this->sorgu('sanal_tur_talepleri', null, 'telefon')->get()->map(fn ($r) => $this->satir('tur', $r, null, $r->telefon ?? null,
            ($r->telefon ?? null) ? 'Tur eklenince aranmak istiyor' : 'Telefon bırakmadı', $this->deger($r, 'bildirildi_at') ? 'Bildirildi' : '—',
            null, null, $this->rota('admin.tur-talepleri.index')))->all();
    }

    private function bursBasvurulari(): array
    {
        if (! $this->var('scholarship_applications')) {
            return [];
        }

        return $this->sorgu('scholarship_applications', 'guardian_name', 'phone')->get()->map(function ($r) {
            $bekliyor = in_array((string) ($r->status ?? ''), ['', 'pending', 'new', 'yeni'], true);

            return $this->satir('burs', $r, $r->guardian_name, $r->phone, 'Öğrenci: '.($r->student_name ?? '—').($r->student_class ? ' · '.$r->student_class : ''),
                $bekliyor ? 'Kurum henüz aramadı' : 'Durum: '.self::durumYazisi($r->status ?? null), ! $bekliyor, $bekliyor ? null : ($r->updated_at ?? null), null);
        })->all();
    }

    private function isBasvurulari(): array
    {
        if (! $this->var('job_applications')) {
            return [];
        }

        return $this->sorgu('job_applications', 'applicant_name', 'applicant_phone')->get()->map(function ($r) {
            $iletildi = $this->deger($r, 'forwarded_at');

            return $this->satir('is', $r, $r->applicant_name, $r->applicant_phone ?? null,
                trim(($r->desired_position ?? '').($r->experience ? ' · Deneyim: '.$r->experience : ''), ' ·'), $iletildi ? 'Kuruma iletildi' : 'İletilmedi', null, $iletildi, null);
        })->all();
    }

    private function danismanGonderimleri(): array
    {
        foreach (['advisor_request_sends' => ['advisor_requests', 'advisor_request_id'], 'care_advisor_lead_sends' => ['care_advisor_leads', 'care_advisor_lead_id']] as $gonderim => [$ana, $anahtar]) {
            if ($this->var($gonderim) && $this->var($ana)) {
                $this->kaynakTablo = $gonderim;
                $q = DB::table($gonderim.' as s')->join($ana.' as a', 'a.id', '=', 's.'.$anahtar)
                    ->where('s.created_at', '>=', $this->baslangic)
                    ->select('s.id', 's.facility_id', 's.created_at', 'a.name', 'a.phone', $this->sutun($ana, 'note') ? 'a.note' : DB::raw('null as note'),
                        $this->sutun($ana, 'level') ? 'a.level' : DB::raw('null as level'))
                    ->orderByDesc('s.created_at')->limit(self::KAYNAK_SINIRI);
                $this->kisitla($q, 's.facility_id', 'a.name', 'a.phone', null);
                $satirlar[] = $q->get()->map(fn ($r) => $this->satir('danisman', $r, $r->name, $r->phone,
                    trim('Danışman bu kurumu önerdi'.($r->level ? ' · '.$r->level : '').($r->note ? "\n".$r->note : '')), 'Kuruma gönderildi', null, null,
                    $this->rota('admin.egitim-danismani.index') ?? $this->rota('admin.care-advisor-leads.index')))->all();
            }
        }

        return array_merge(...($satirlar ?? [[]]));
    }

    private function basvurular(): array
    {
        $sonuc = [];
        if ($this->var('membership_applications')) {
            $sonuc = $this->sorgu('membership_applications', 'contact_name', 'phone')->get()->map(fn ($r) => $this->satir('basvuru', $r, $r->contact_name, $r->phone,
                'Üyelik başvurusu'.($r->note ? ': '.$r->note : ''), 'Durum: '.self::durumYazisi($r->status ?? null), null, $r->contacted_at ?? null, $this->rota('admin.uyelik-basvurulari.index')))->all();
        }
        if ($this->var('facility_claims')) {
            $q = $this->sorgu('facility_claims', 'applicant_name', 'applicant_phone');
            if ($this->sutun('facility_claims', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            $sonuc = array_merge($sonuc, $q->get()->map(fn ($r) => $this->satir('basvuru', $r, $r->applicant_name, $r->applicant_phone,
                'Deneme / sahiplenme başvurusu'.($r->note ? ': '.$r->note : ''), 'Durum: '.self::durumYazisi($r->status ?? null), null, $r->reviewed_at ?? null, $this->rota('admin.claims.index')))->all());
        }

        return $sonuc;
    }

    private function kurumIslemleri(): array
    {
        if (! $this->var('admin_events') || $this->telefonDeseni || $this->aileId) {
            return [];
        }
        $this->kaynakTablo = 'admin_events';
        // 28 Aralık 2026 (kullanıcının uyarısı): bu bölüm kurum ve aile işlemleri içindir; yöneticinin yaptığı işlemler alınmaz.
        $q = DB::table('admin_events')->where('entity_type', 'Facility')->whereNull('admin_id')->where('created_at', '>=', $this->baslangic)
            ->orderByDesc('created_at')->limit(self::KAYNAK_SINIRI);
        if ($this->kurumIdleri !== null) {
            $q->whereIn('entity_id', $this->kurumIdleri ?: [0]);
        }
        if ($this->arama) {
            $q->whereIn('entity_id', $this->aramaKurumIdleri ?: [0]);
        }

        return $q->get()->map(function ($r) {
            $r->facility_id = $r->entity_id;
            $detay = json_decode((string) $r->detail_json, true) ?: [];
            $ozet = collect($detay)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)))->take(6)->implode(' · ');

            return $this->satir('kurum', $r, $r->admin_id ? 'Yönetici' : 'Kurum yetkilisi', null, str_replace('_', ' ', (string) $r->event_type).($ozet ? "\n".mb_substr($ozet, 0, 400) : ''),
                '—', null, null, $this->rota('admin.audit-log.index'));
        })->all();
    }

    /** 28 Aralık 2026 (kullanıcının talebi): kurum sayfasındaki Ara / WhatsApp düğmesine basılması. */
    private function tiklamalar(): array
    {
        if (! $this->var('facility_engagement_events')) {
            return [];
        }
        $this->kaynakTablo = 'facility_engagement_events';
        $turler = [
            'phone_click' => '📞 Kurum sayfasında Ara düğmesine bastı',
            'whatsapp_click' => '💬 Kurum sayfasında WhatsApp düğmesine bastı',
            'phone_intent' => '📞 Ara düğmesine bastı (numara kapalı, arama formu açıldı)',
            'whatsapp_intent' => '💬 WhatsApp düğmesine bastı (numara kapalı, form açıldı)',
        ];
        $aileVar = $this->sutun('facility_engagement_events', 'family_user_id') && $this->var('family_users');
        $q = DB::table('facility_engagement_events as e')->whereIn('e.type', array_keys($turler))
            ->where('e.created_at', '>=', $this->baslangic)->orderByDesc('e.created_at')->limit(self::KAYNAK_SINIRI);
        if ($aileVar) {
            $q->leftJoin('family_users as fu', 'fu.id', '=', 'e.family_user_id')->select('e.id', 'e.facility_id', 'e.type', 'e.created_at', 'fu.name as aile_adi', 'fu.phone as aile_tel');
        } else {
            $q->select('e.id', 'e.facility_id', 'e.type', 'e.created_at');
        }
        $this->kisitla($q, 'e.facility_id', $aileVar ? 'fu.name' : null, $aileVar ? 'fu.phone' : null, $aileVar ? 'e.family_user_id' : null);

        return $q->get()->map(fn ($r) => $this->satir('tiklama', $r, $r->aile_adi ?? 'Ziyaretçi (giriş yapmamış)', $r->aile_tel ?? null, $turler[$r->type],
            'Aile kurumla doğrudan iletişime geçmek istedi', null, null, null))->all();
    }

    private static function donemYazisi(?string $d): string
    {
        return ['monthly' => 'aylık', 'month' => 'aylık', 'aylik' => 'aylık', 'yearly' => 'yıllık', 'year' => 'yıllık', 'yillik' => 'yıllık',
            'daily' => 'günlük', 'gunluk' => 'günlük', 'weekly' => 'haftalık', 'once' => 'tek sefer', 'one_time' => 'tek sefer', 'term' => 'dönemlik'][mb_strtolower((string) $d)] ?? (string) $d;
    }

    // ---------------------------------------------------------------- yardımcılar

    private string $kaynakTablo = '';

    private function sorgu(string $tablo, ?string $adSutunu, ?string $telSutunu)
    {
        $this->kaynakTablo = $tablo;
        $q = DB::table($tablo)->where('created_at', '>=', $this->baslangic)->orderByDesc('created_at')->limit(self::KAYNAK_SINIRI);
        $this->kisitla($q, 'facility_id', $adSutunu && $this->sutun($tablo, $adSutunu) ? $adSutunu : null,
            $telSutunu && $this->sutun($tablo, $telSutunu) ? $telSutunu : null, $this->sutun($tablo, 'family_user_id') ? 'family_user_id' : null);

        return $q;
    }

    private function kisitla($q, string $kurumSutunu, ?string $adSutunu, ?string $telSutunu, ?string $aileSutunu): void
    {
        if ($this->kurumIdleri !== null) {
            $q->whereIn($kurumSutunu, $this->kurumIdleri ?: [0]);
        }
        if ($this->telefonDeseni || $this->aileId) {
            $q->where(function ($w) use ($telSutunu, $aileSutunu) {
                $bos = true;
                if ($this->telefonDeseni && $telSutunu) {
                    $w->orWhere($telSutunu, 'like', $this->telefonDeseni);
                    $bos = false;
                }
                if ($this->aileId && $aileSutunu) {
                    $w->orWhere($aileSutunu, $this->aileId);
                    $bos = false;
                }
                if ($bos) {
                    $w->whereRaw('1 = 0');
                }
            });
        }
        if ($this->arama) {
            $q->where(function ($w) use ($kurumSutunu, $adSutunu, $telSutunu) {
                $w->whereIn($kurumSutunu, $this->aramaKurumIdleri ?: [0]);
                if ($adSutunu) {
                    $w->orWhere($adSutunu, 'like', '%'.$this->arama.'%');
                }
                if ($telSutunu && ($desen = $this->telefonDeseni($this->arama))) {
                    $w->orWhere($telSutunu, 'like', $desen);
                }
            });
        }
        if ($adSutunu) {
            $q->where(fn ($w) => $w->whereNull($adSutunu)->orWhere($adSutunu, 'not like', 'QATEST%'));
        }
    }

    /** @return array<int, int>|null */
    private function kurumKisiti(array $f): ?array
    {
        if (! empty($f['facility_id'])) {
            return [(int) $f['facility_id']];
        }
        $tur = $f['kurum_turu'] ?? 'calisan';
        if ($tur === 'hepsi') {
            return null;
        }
        $s = fn (string $c) => Schema::hasColumn('facilities', $c);
        $uye = fn ($q) => $q->where('is_subscribed', true)->whereDate('subscription_paid_until', '>=', now()->toDateString());
        $q = Facility::withTrashed()->select('id');
        match ($tur) {
            'uye' => $uye($q),
            'deneme' => $q->where('trial_ends_at', '>', now()),
            'sahipli' => $q->where('is_claimed', true),
            'anlasmali' => $s('is_broker_managed') ? $q->where('is_broker_managed', true) : $q->whereRaw('1 = 0'),
            // Varsayılan: sitenin birlikte çalıştığı kurumlar (üye, denemede, sahipli, anlaşmalı).
            default => $q->where(function ($w) use ($uye, $s) {
                $w->where(fn ($x) => $uye($x))->orWhere('trial_ends_at', '>', now())->orWhere('is_claimed', true);
                if ($s('is_broker_managed')) {
                    $w->orWhere('is_broker_managed', true);
                }
            }),
        };

        return $q->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    private function kurumBilgileri(array $idler): Collection
    {
        if (! $idler) {
            return collect();
        }
        $sutunlar = array_values(array_filter(['id', 'name', 'slug', 'is_subscribed', 'subscription_paid_until', 'trial_ends_at', 'is_claimed', 'is_broker_managed', 'deleted_at'],
            fn ($c) => Schema::hasColumn('facilities', $c)));

        return collect(array_chunk($idler, 800))->flatMap(fn ($p) => DB::table('facilities')->whereIn('id', $p)->get($sutunlar))->keyBy('id');
    }

    /** "0532 123 45 67" → "%5%3%2%1%2%3%4%5%6%7%" (boşluk/tire/parantez farkı olsa da eşleşir). */
    private function telefonDeseni(?string $tel): ?string
    {
        $rakam = preg_replace('/\D/', '', (string) $tel);
        if (strlen($rakam) < 7) {
            return null;
        }

        return '%'.implode('%', str_split(substr($rakam, -10))).'%';
    }

    /**
     * @param  string|null  $gonderim  anlaşmalı / ön kayıtlı kurumda gösterilecek gönderim durumu (cevap yerine)
     * @param  bool  $gonderilmedi  yönetici bu talebi kuruma henüz göndermedi
     */
    private function satir(string $tur, object $r, ?string $kisi, ?string $telefon, string $icerik, string $durum, ?bool $cevap, $cevapTarihi, ?string $baglanti,
        ?string $gonderim = null, bool $gonderilmedi = false, ?string $kanal = null, array $akis = [], ?int $talepId = null): array
    {
        return [
            'anahtar' => $tur.'-'.$r->id,
            // Aynı türün birden çok tablosu olabilir (ör. üyelik ve deneme başvurusu); sınır her tablo için ayrı izlenir.
            'kaynak' => $this->kaynakTablo,
            'tur' => $tur,
            'tarih' => Carbon::parse($r->created_at),
            'facility_id' => isset($r->facility_id) ? (int) $r->facility_id : null,
            'kisi' => $kisi ? trim($kisi) : null,
            'telefon' => $telefon ? trim($telefon) : null,
            'icerik' => mb_substr(trim($icerik), 0, 1500),
            'durum' => $durum,
            'cevap' => $cevap,
            'cevap_tarihi' => $cevapTarihi ? Carbon::parse($cevapTarihi) : null,
            'baglanti' => $baglanti,
            'gonderim' => $gonderim,
            'gonderilmedi' => $gonderilmedi,
            'kanal' => $kanal,
            'akis' => $akis,
            'talep_id' => $talepId,
        ];
    }

    private function rota(string $ad, $param = null): ?string
    {
        if (! \Illuminate\Support\Facades\Route::has($ad)) {
            return null;
        }
        try {
            return $param === null ? route($ad) : route($ad, $param);
        } catch (\Throwable) {
            return null;
        }
    }

    private function var(string $tablo): bool
    {
        return $this->tabloVar[$tablo] ??= Schema::hasTable($tablo);
    }

    private function sutun(string $tablo, string $sutun): bool
    {
        $this->sutunlar[$tablo] ??= Schema::getColumnListing($tablo);

        return in_array($sutun, $this->sutunlar[$tablo], true);
    }

    private function deger(object $r, string $alan)
    {
        return $r->{$alan} ?? null;
    }
}
