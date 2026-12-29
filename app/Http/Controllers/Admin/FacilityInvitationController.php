<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RedirectsOutOfRangePagination;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Http\Request;

/**
 * On kayitli (henuz sahiplenilmemis) ozel/vakif kurumlara WhatsApp davet
 * gonderme akisini yonetir. Gonderim insan tarafindan WhatsApp uzerinden
 * yapilir (wa.me linki hazir mesajla acilir); bu ekran sadece durumu takip
 * eder ki hicbir kurum "kaybolmasin".
 */
class FacilityInvitationController extends Controller
{
    use RedirectsOutOfRangePagination;

    private const GROUPS = [
        // 28 Temmuz 2026: kullanici bir il+kategori sectiginde "bu ildeki
        // TUM kurumlari gormek" bekliyordu ('Kurumlar' sayfasindaki gibi),
        // ama varsayilan sekme sadece 'not_started' (Gonderilecekler)
        // durumundakileri gosteriyordu - digerleri (sabit hatli, kamu
        // oldugu icin haric tutulmus vb.) "kayboluyor" gibi goruniyordu.
        // Bu yeni 'all' grubu durum filtresi UYGULAMAZ, secili il/ilce/
        // kategoriye uyan TUM ozel-vakif kurumlari (durumu ne olursa
        // olsun, tablodaki "Durum" kolonuyla birlikte) gosterir ve
        // varsayilan sekme yapildi - eski durum-bazli sekmeler (toplu
        // WhatsApp gonderim is akisi icin) oldugu gibi duruyor.
        'all' => ['title' => 'Kurumlar (Tümü)', 'statuses' => null],
        'to_send' => ['title' => 'Gönderilecekler', 'statuses' => ['not_started']],
        'opened' => ['title' => 'WhatsApp açılanlar', 'statuses' => ['opened']],
        'sent' => ['title' => 'Gönderildi', 'statuses' => ['sent']],
        'claimed' => ['title' => 'Sahiplenme başlatanlar', 'statuses' => ['claimed', 'approved']],
        'unreachable' => ['title' => 'Ulaşılamayanlar', 'statuses' => ['unreachable', 'wrong_number']],
        // 22 Aralık 2026: sekme artık davet durumuna değil telefonun sabit hat olmasına bakar (bkz. index());
        // WhatsApp'ı olduğu kaydedilen sabit hatlı kurum da listeden kaybolmaz.
        'landline' => ['title' => 'Sabit hatlılar', 'statuses' => ['landline_only']],
        'contact_missing' => ['title' => 'Telefonu olmayanlar', 'statuses' => ['contact_missing']],
        'do_not_contact' => ['title' => 'İstemeyenler', 'statuses' => ['do_not_contact']],
        'excluded' => ['title' => 'Davet dışı bırakılanlar', 'statuses' => ['excluded']],
    ];

    private const UPDATABLE_STATUSES = [
        'opened', 'sent', 'claimed', 'approved', 'do_not_contact',
        'unreachable', 'wrong_number', 'landline_only', 'contact_missing', 'excluded', 'not_started',
    ];

    public function index(Request $request)
    {
        $group = $request->query('group', 'all');
        if (! isset(self::GROUPS[$group])) {
            $group = 'all';
        }

        // 30 Temmuz 2026: kullanici il/kategori filtresi secince sekmelerdeki
        // sayilarin (ve "Cep telefonu olanlar" sayacinin) HALA ulke geneli
        // gostermesi "mantiksiz" bulundu, cunku listenin kendisi filtreliyken
        // sekme sayilari filtrelenmiyordu - ikisi tutarsizdi. $baseQuery
        // olusturucusu il/ilce/kategori filtrelerini (durum ve cep-telefon
        // filtresi HARIC) hem tabloya hem sekme sayaclarina AYNI sekilde
        // uygular ki "hangi sekmeye/filtreye bakiliyorsa o sayiyi gostersin"
        // beklentisi karsilansin.
        $baseQuery = function () use ($request) {
            $q = Facility::whereIn('ownership_type', ['ozel', 'vakif']);

            if ($request->filled('city')) {
                $q->whereHas('city', fn ($c) => $c->where('slug', $request->city));
            }
            if ($request->filled('district')) {
                $q->where('district', $request->district);
            }
            if ($request->filled('category')) {
                $q->whereHas('category', fn ($c) => $c->where('slug', $request->category));
            }

            return $q;
        };

        $query = $baseQuery()->with(['city', 'category']);

        // 22 Aralık 2026: kullanıcının talebi - sabit hatlılar aranıp "WhatsApp'ınız var mı" diye soruluyor.
        // Sekme telefonu sabit hat olan tüm kurumları gösterir; "Sorulmadı / Var / Yok" süzgeci aynı
        // kurumun iki kez aranmasını önler (varsayılan: tümü — sekme sayısıyla liste aynı olsun, 23 Aralık 2026).
        $waSorgu = null;
        $waSayilar = [];
        if ($group === 'landline') {
            $query->where('phone_type', 'landline');
            $waSorgu = in_array($request->query('wa'), ['sorulmadi', 'var', 'yok', 'hepsi'], true) ? $request->query('wa') : 'hepsi';
            if ($waSorgu === 'sorulmadi') {
                $query->whereNull('whatsapp_sorgu');
            } elseif ($waSorgu !== 'hepsi') {
                $query->where('whatsapp_sorgu', $waSorgu);
            }
            $waSayilar = $baseQuery()->where('phone_type', 'landline')
                ->selectRaw("coalesce(whatsapp_sorgu, 'sorulmadi') as durum, count(*) as toplam")
                ->groupBy('durum')->pluck('toplam', 'durum')->all();
        } elseif (self::GROUPS[$group]['statuses'] !== null) {
            $query->whereIn('invitation_status', self::GROUPS[$group]['statuses']);
        }

        if ($request->boolean('has_mobile')) {
            $query->where('phone_type', 'mobile');
        }

        $facilities = $query->latest()->paginate(20)->withQueryString();

        if ($redirect = $this->redirectIfPageOutOfRange($request, $facilities)) {
            return $redirect;
        }

        $counts = $baseQuery()
            ->selectRaw('invitation_status, count(*) as total')
            ->groupBy('invitation_status')
            ->pluck('total', 'invitation_status');

        $groupCounts = [];
        foreach (self::GROUPS as $key => $def) {
            $groupCounts[$key] = $def['statuses'] === null
                ? $counts->sum()
                : collect($def['statuses'])->sum(fn ($s) => $counts[$s] ?? 0);
        }

        $groupCounts['landline'] = $baseQuery()->where('phone_type', 'landline')->count();

        $mobileCount = $baseQuery()->where('phone_type', 'mobile')->count();

        $cities = City::orderBy('name')->get();
        $categories = FacilityCategory::orderBy('name')->get();
        $districtMap = $cities->mapWithKeys(fn ($city) => [$city->slug => districts_for_city($city->name)]);
        $statusLabels = facility_invitation_statuses();
        $groups = self::GROUPS;

        return view('admin.invitations.index', compact(
            'facilities', 'group', 'groups', 'groupCounts', 'mobileCount',
            'cities', 'categories', 'districtMap', 'statusLabels', 'waSorgu', 'waSayilar'
        ));
    }

    /**
     * "WhatsApp Aç" butonu: hazir mesajli wa.me linkine yonlendirir ve ayni
     * anda durumu "opened" olarak isaretler (tek tikla hem acilir hem
     * kaydedilir). Daha ileri bir durumdaysa (sent/claimed/approved vb.)
     * geriye dusurmez.
     */
    /**
     * 18 Ekim 2026: kullanıcının talebi - İyilik Hareketi kuruma özel teklif
     * linki. Token yoksa üretilir. ?via=whatsapp -> kurumun cep telefonuna
     * hazır mesajla WhatsApp açılır; aksi halde teklif sayfası (admin
     * önizlemesi, açılış sayılmaz) açılır - adres çubuğundan kopyalanabilir.
     */
    public function offerLink(Request $request, Facility $facility)
    {
        $url = facility_offer_url($facility);

        if ($request->query('via') === 'whatsapp') {
            // 6 Kasım 2026: mesajın başında kurumun son 30 günlük gerçek rakamları (varsa) yer alır.
            $ilgi = $facility->gercekIlgi(30);
            // 22 Aralık 2026 (kullanıcının talebi): kuruma en yüksek görüntüleme yazılır (eklenen görüntülemeler dahil).
            $ziyaret = max($ilgi['ziyaret'], $ilgi['sunucu'], $facility->monthlyDisplayViewsCount());
            $iletisim = $ilgi['arama'] + $ilgi['whatsapp'] + $ilgi['yol'];
            $parcalar = array_filter([
                $ziyaret > 0 ? "kurumunuzun sayfası {$ziyaret} kez ziyaret edildi" : null,
                $iletisim > 0 ? "{$iletisim} kişi aramak, yazmak ya da yol tarifi almak için tıkladı" : null,
                $ilgi['istek'] > 0 ? "{$ilgi['istek']} kişi sizi aramak ya da WhatsApp'tan yazmak için düğmeye bastı (numaranız sitede kapalı olduğu için size doğrudan ulaşamadılar)" : null,
                $ilgi['talep'] > 0 ? "{$ilgi['talep']} aile bilgi ve fiyat talebi gönderdi" : null,
            ]);
            $rakam = $parcalar ? 'Son 30 günde sitemizde '.implode(', ', $parcalar).'. ' : '';
            $message = "Merhaba, {$facility->name}. {$rakam}Kurumunuz için hazırladığımız İyilik Hareketi üyelik teklifini aşağıdaki linkten inceleyebilirsiniz. "
                ."Bu sayfa yalnızca kurumunuza özeldir; kurumunuzun son 30 günlük ilgi rakamlarını ve üyelik seçeneklerini içerir. "
                // 22 Aralık 2026: üyelikten ayrı satılan sanal tur / tanıtım videosu.
                ."Üyelik istemezseniz internet sitesi, 360° sanal tur ve tanıtım videosunun fiyatları da aynı sayfadadır.\n\n{$url}"
                // 29 Aralık 2026 (kullanıcının talebi): kuruma özel 360° sanal tur çekim daveti.
                .\App\Http\Controllers\Public\SanalTurCekimController::whatsappEki($facility, 'teklif-whatsapp');
            $waUrl = facility_whatsapp_url_with_message($facility, $message);
            abort_if(! $waUrl, 404, 'Bu kurumun cep telefonu yok. Linki kopyalayıp başka kanaldan gönderebilirsiniz: '.$url);
            log_admin_event('membership_offer_link_whatsapp', $facility);

            return redirect()->away($waUrl);
        }

        // Program yayında değilken "Teklifi Aç" süreli imzalı önizleme linkine
        // gider - admin uygulamasından açılan oturumsuz tarayıcı da görebilsin.
        if (! membership_live()) {
            return redirect()->away(membership_signed_preview_url('membership.offer', ['token' => $facility->offer_token]));
        }

        return redirect()->away($url);
    }

    public function openWhatsapp(Facility $facility)
    {
        $url = facility_whatsapp_url($facility);
        abort_if(! $url, 404, 'Bu kurumun cep telefonu yok.');

        if (in_array($facility->invitation_status, ['not_started', 'opened'], true)) {
            $oldStatus = $facility->invitation_status;
            $facility->update(['invitation_status' => 'opened', 'invitation_status_at' => now()]);
            log_admin_event('facility_invitation_status_changed', $facility, [
                'old_status' => $oldStatus, 'new_status' => 'opened',
            ]);
        }

        return redirect()->away($url);
    }

    // 30 Temmuz 2026: WhatsApp'in kendi politikasi geregi toplu otomatik
    // gonderim yapilamiyor (bkz. kullaniciyla yapilan konusma - resmi API
    // sablonlari onaysiz gonderime izin vermiyor, resmi olmayan otomasyon
    // ise numarayi banlatma riski tasiyor). Bunun yerine INSANIN elle
    // gonderdigi ama kurum kurum ARAMAK ZORUNDA KALMADAN, tek ekrandan
    // art arda hizlica ilerleyebilecegi bir "Hizli Gonderim" modu: her
    // seferinde SIRADAKI 'not_started' (mobil telefonlu, hic gonderilmemis)
    // kurumu tek basina gosterir - WhatsApp'ta Ac yeni sekmede acilir (bu
    // sekme kaybolmaz), Siradaki butonu bir sonrakine gecer.
    public function quickSend(Request $request)
    {
        $query = Facility::with(['city', 'category'])
            ->whereIn('ownership_type', ['ozel', 'vakif'])
            ->where('invitation_status', 'not_started');

        if ($request->filled('city')) {
            $query->whereHas('city', fn ($q) => $q->where('slug', $request->city));
        }
        if ($request->filled('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->category));
        }

        $facility = (clone $query)->orderBy('id')->first();
        $remaining = $query->count();

        $cities = City::orderBy('name')->get();
        $categories = FacilityCategory::orderBy('name')->get();

        return view('admin.invitations.quick-send', compact('facility', 'remaining', 'cities', 'categories'));
    }

    public function updateStatus(Request $request, Facility $facility)
    {
        $data = $request->validate([
            'status' => 'required|string|in:'.implode(',', self::UPDATABLE_STATUSES),
        ]);

        $oldStatus = $facility->invitation_status;
        $facility->update(['invitation_status' => $data['status'], 'invitation_status_at' => now()]);

        log_admin_event('facility_invitation_status_changed', $facility, [
            'old_status' => $oldStatus,
            'new_status' => $data['status'],
        ]);

        return back()->with('success', 'Kurum davet durumu güncellendi.');
    }

    /**
     * 22 Aralık 2026: kullanıcının talebi - "WhatsApp'ta Dene": sabit hat numarasıyla, hazır davet
     * mesajıyla WhatsApp açılır. Açılıp açılmadığını site göremez; sonucu admin düğmeyle bildirir
     * (bkz. whatsappSorgu). Burada hiçbir durum değişmez.
     */
    public function whatsappDene(Facility $facility)
    {
        if (! whatsapp_numarasi_gecerli_mi($facility->phone)) {
            return back()->with('error', $facility->name.': bu hatta WhatsApp denenemez (444 hattı ya da geçersiz numara). Arayıp cep / WhatsApp numarasını sorun.');
        }

        return redirect()->away('https://wa.me/'.normalize_whatsapp_number($facility->phone)
            .'?text='.rawurlencode(facility_invitation_message($facility)));
    }

    /**
     * 22 Aralık 2026: kullanıcının talebi - sabit hatlı kurumda WhatsApp denemesinin sonucu.
     * acildi: sabit hatta WhatsApp açıldı ve davet gönderildi -> WhatsApp'ı olanlar, davet "Gönderildi";
     * yok: WhatsApp açılmadı -> WhatsApp'ı olmayan sabit hatlar;
     * numara: kurumun verdiği ayrı WhatsApp numarası kaydedilir -> WhatsApp'ı olanlar (davet oradan gönderilir);
     * geri: yanlış işaretleme geri alınır -> Denenmedi.
     */
    public function whatsappSorgu(Request $request, Facility $facility)
    {
        $data = $request->validate([
            'sonuc' => 'required|in:acildi,yok,numara,geri',
            'numara' => ['nullable', 'required_if:sonuc,numara', 'string', 'max:30', function ($attr, $deger, $fail) {
                if (filled($deger) && ! whatsapp_numarasi_gecerli_mi($deger)) {
                    $fail('WhatsApp numarası geçerli değil (örnek: 0224 123 45 67 ya da 0532 123 45 67).');
                }
            }],
        ], ['numara.required_if' => 'Kaydetmek için WhatsApp numarasını kutuya yazın.']);

        $ilerlemis = in_array($facility->invitation_status, ['claimed', 'approved', 'do_not_contact', 'excluded'], true);

        switch ($data['sonuc']) {
            case 'acildi':
                if (! whatsapp_numarasi_gecerli_mi($facility->phone)) {
                    return back()->with('error', $facility->name.': 444 hattında WhatsApp olmaz; verdikleri numarayı kutuya yazıp kaydedin.');
                }
                $degisim = ['whatsapp_phone' => $facility->phone, 'whatsapp_sorgu' => 'var', 'whatsapp_sorgu_at' => now()];
                if (! $ilerlemis) {
                    $degisim += ['invitation_status' => 'sent', 'invitation_status_at' => now()];
                }
                $facility->update($degisim);
                $mesaj = $facility->name.': WhatsApp açıldı, davet gönderildi olarak kaydedildi.';
                break;
            case 'numara':
                $facility->update(['whatsapp_phone' => trim($data['numara']), 'whatsapp_sorgu' => 'var', 'whatsapp_sorgu_at' => now()]);
                $mesaj = $facility->name.': WhatsApp numarası kaydedildi ('.trim($data['numara']).'). Daveti "WhatsApp\'ı olanlar" bölümünden gönderebilirsiniz.';
                break;
            case 'yok':
                $facility->update(['whatsapp_phone' => null, 'whatsapp_sorgu' => 'yok', 'whatsapp_sorgu_at' => now()]);
                $mesaj = $facility->name.': WhatsApp yok olarak işaretlendi.';
                break;
            default:
                $degisim = ['whatsapp_phone' => null, 'whatsapp_sorgu' => null, 'whatsapp_sorgu_at' => null];
                if (in_array($facility->invitation_status, ['not_started', 'opened', 'sent'], true)) {
                    $degisim += ['invitation_status' => 'landline_only', 'invitation_status_at' => now()];
                }
                $facility->update($degisim);
                $mesaj = $facility->name.': geri alındı, "Denenmedi" listesine döndü.';
        }

        log_admin_event('facility_whatsapp_sorgu', $facility, ['sonuc' => $data['sonuc']]);

        return back()->with('success', $mesaj);
    }
}
