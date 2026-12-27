<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityUser;
use App\Models\SubscriptionPackage;
use App\Models\WalletTopup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

// canliyaal projesinden tasindi: paket katalogu. Satin alma, mevcut
// bakiye yukleme (dekont onay) akisina baglanir; admin onayladiginda
// paketin tutari + bonus teklif hakki kuruma islenir.
class SubscriptionController extends Controller
{
    public function index()
    {
        $user = FacilityUser::with('facility')->findOrFail(session('facility_user_id'));

        // Paket katalogu nadiren degisir; admin panelde CRUD yapilinca temizlenir.
        // 18 Ekim 2026: aynı tabloda artık İyilik Hareketi üyelik paketleri de
        // var; bu liste yalnızca bakiye paketleri. Üyelik paketleri program
        // yayındaysa (membership_live()) ayrı bölümde, önbelleksiz gösterilir
        // (admin fiyat değiştirince 3 sitede de anında güncel olsun diye).
        // 9 Aralık 2026: bakiye (kredi) paketleri kaldırıldı - artık okunmuyor; görünüm uyumu için boş liste.
        $packages = collect();

        $membershipPackages = membership_live()
            ? SubscriptionPackage::active()->membership()->orderBy('sort_order')->orderBy('price')->get()
                ->filter(fn ($p) => $p->isAvailableForFacility($user->facility))->values()
            : collect();
        $currentMembership = $user->facility->isMember() ? $user->facility->subscriptionPackage : null;

        $myTopups = WalletTopup::where('facility_id', $user->facility_id)
            ->whereNotNull('subscription_package_id')
            ->latest()
            ->limit(10)
            ->get();

        $bankInfo = platform_banka_bilgisi(app('currentBrand')['slug']);

        // 9 Aralık 2026: sahiplenme formunda ücretli paket seçildiyse o paket en başta ve "Seçtiğiniz paket" diye görünür.
        $secilenPaketId = \App\Models\SubscriptionPackage::sahiplenmeSecimindenBul(
            \App\Models\FacilityClaim::where('facility_id', $user->facility_id)->where('status', 'approved')->latest('id')->value('note')
        )?->id;
        if ($secilenPaketId) {
            $membershipPackages = $membershipPackages->sortByDesc(fn ($p) => $p->id === $secilenPaketId)->values();
        }

        return view('themes._shared.facility.packages', compact('user', 'packages', 'myTopups', 'membershipPackages', 'currentMembership', 'bankInfo', 'secilenPaketId'));
    }

    public function store(Request $request)
    {
        // 14 Agustos 2026: bu route grubu (bkz. routes/web.php $siteRoutes)
        // hem duz hem marka-onekli halde iki kez kaydediliyor - otomatik
        // route-model binding bu kurulumda test ortaminda guvenilir
        // calismiyor (ayni nedenle Family\DashboardController::
        // quoteFromRoute() ve Family\SavedSearchController da elle
        // cozumluyor) - bilerek elle findOrFail kullanildi.
        $packageId = $request->route('package');
        $package = $packageId instanceof SubscriptionPackage ? $packageId : SubscriptionPackage::findOrFail($packageId);

        abort_unless($package->is_active, 404);

        $user = FacilityUser::with('facility.city')->findOrFail(session('facility_user_id'));

        // Üyelik paketleri yalnızca program yayındayken ve paketin satıldığı
        // ilde (ör. premium yalnızca Bursa) talep edilebilir.
        if ($package->isMembership()) {
            abort_unless(membership_live() && $package->isAvailableForFacility($user->facility), 404);
        }

        // 14 Agustos 2026: kullanicinin talebi uzerine yapilan genis
        // denetimde bulunan guvenlik acigi - 'image' kurali tek basina
        // SVG'yi de kabul eder (Laravel'in varsayilan davranisi). Bu dekont
        // Admin\DocumentController::show ile dosyanin KENDI Content-Type'iyla
        // (ör. image/svg+xml) admin'in tarayicisinda aciliyor - icine
        // <script> gomulu kotu amacli bir SVG "dekont" diye yuklenip admin
        // panelinde acildiginda admin oturumunda calisabilirdi (stored XSS).
        // Diger 3 kardes yukleme ucu (WalletController, FacilityClaimController,
        // ProfileController) zaten mimes: beyaz listesiyle SVG'yi disliyordu -
        // bu ucta unutulmustu, ayni deseni burada da uyguluyoruz.
        // 27 Aralık 2026 (mantık denetimi): onay bekleyen dekont varken ikincisi alınmaz (ikisi de onaylanırsa üyelik iki kez uzuyordu).
        if (WalletTopup::where('facility_id', $user->facility_id)->where('status', 'pending')->exists()) {
            return back()->with('info', 'Onay bekleyen bir dekontunuz var. Kontrol edilince üyeliğiniz başlayacak; yeni dekont göndermenize gerek yok.');
        }

        $data = $request->validate([
            'receipt' => 'required|mimes:jpg,jpeg,png,webp|max:2048', // 27 Aralık 2026: sunucu sınırı 2 MB
        ]);

        // 21 Temmuz 2026: dekont finansal bilgi iceriyor - 'public' yerine
        // 'local' diskte, sadece admin.documents.show route'u uzerinden servis edilir.
        // 3 Agustos 2026: bkz. FacilityClaimController ayni yorum - yazimdan
        // sonra dosyanin gercekten var oldugu dogrulanir, basarisizsa
        // topup hic olusturulmaz.
        try {
            $path = $request->file('receipt')->store('dekontlar', 'local');
            if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
                throw new \RuntimeException('Dekont diske yazildiktan sonra dogrulanamadi.');
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Paket satin alma dekontu kaydedilemedi: ' . $e->getMessage());
            \Sentry\captureException($e);

            return back()->withErrors(['receipt' => 'Dekont yüklenirken bir sorun oluştu, lütfen tekrar deneyin.'])->withInput();
        }

        // 21 Temmuz 2026: bonus_quote_credits (ve paket adi) burada, satin alma
        // aninda dondurulur - amount (fiyat) zaten oyle davraniyordu. Admin
        // onaydan ONCE paketi duzenler/silerse kurum yine talep ettigi kredi
        // miktarini alir, canli paket verisine bagimli kalmaz (bkz. migration).
        WalletTopup::create([
            'facility_id' => $user->facility_id,
            'facility_user_id' => $user->id,
            'subscription_package_id' => $package->id,
            'amount' => $package->price,
            'bonus_quote_credits_snapshot' => $package->bonus_quote_credits,
            'package_name_snapshot' => $package->name,
            'receipt_path' => $path,
            'note' => "Paket talebi: {$package->name}",
            'status' => 'pending',
        ]);

        return back()->with('success', $package->isMembership()
            ? 'Üyelik talebiniz alındı. Admin onayından sonra üyeliğiniz başlayacak ve rozetiniz görünür olacak.'
            : 'Paket talebiniz alindi, admin onayindan sonra bakiyenize islenecek.');
    }
}
