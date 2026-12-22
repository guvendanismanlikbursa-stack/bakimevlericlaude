<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use Illuminate\Http\Request;

// 20 Eylul 2026: kullanicinin talebi - bkz. migration'daki ayni tarihli
// yorum. SADECE on kayitli (sahiplenilmemis VE anlasmali olmayan)
// kurumlarda gorunen "Bilgi ve Fiyat Talep Et" formu.
class FacilityInterestLeadController extends Controller
{
    /** 7 Aralık 2026: 10 haneli Türkiye numarası (sabit hat 2/3/4, cep 5, 850 hatları); başta 0, +90, boşluk serbest. */
    public static function gecerliTelefon(string $telefon): bool
    {
        $d = preg_replace('/\D+/', '', $telefon);
        if (strlen($d) === 12 && str_starts_with($d, '90')) {
            $d = substr($d, 2);
        } elseif (strlen($d) === 11 && str_starts_with($d, '0')) {
            $d = substr($d, 1);
        }

        return strlen($d) === 10 && str_contains('23458', $d[0]);
    }

    public function store(Request $request)
    {
        $request->validate(['website' => 'max:0']);

        // 7 Aralık 2026: kullanıcının bildirdiği gerçek sorun - telefon alanına soyad yazılabiliyordu ("Maktabi"), aileye
        // ulaşılamıyordu. Yalnız geçerli Türkiye numarası kabul edilir; hata olursa form yeniden açılır ve uyarı görünür
        // (önceden doğrulama hatası sayfanın başına sessizce dönüyordu, kişi talebinin gittiğini sanıyordu).
        $dogrulayici = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'facility_id' => 'required|integer|exists:facilities,id',
            'full_name' => 'required|string|max:120',
            'phone' => ['required', 'string', 'max:30', function ($alan, $deger, $hata) {
                if (! static::gecerliTelefon((string) $deger)) {
                    $hata('Lütfen geçerli bir telefon numarası yazın (örn. 0532 123 45 67).');
                }
            }],
            'email' => 'nullable|email|max:150',
            'message' => 'nullable|string|max:1000',
            // 6 Kasım 2026: talebin geldiği düğme (form | arama | whatsapp).
            'kaynak' => 'nullable|in:form,arama,whatsapp',
            // 6 Aralık 2026: "bölgemdeki benzer kurumlara da sor" (varsayılan işaretli; alan hiç gelmezse kopyalanmaz).
            'benzer_kurumlar' => 'nullable|boolean',
        ], [
            'full_name.required' => 'Lütfen adınızı ve soyadınızı yazın.',
            'phone.required' => 'Lütfen telefon numaranızı yazın.',
        ]);
        if ($dogrulayici->fails()) {
            return redirect()->to(strtok(url()->previous(), '#').'#ilgi-formu')->withErrors($dogrulayici)->withInput();
        }
        $validated = $dogrulayici->validated();

        $brand = current_brand();
        $facility = Facility::published()->forBrand($brand['category_scope'])->findOrFail($validated['facility_id']);

        // 28 Ekim 2026: kullanıcının bildirdiği gerçek hata - bir veli aynı formu 37 kez gönderdi
        // (her biri admin'e ayrı bildirim). Aynı oturumda aynı kuruma ikinci talep oluşturulmaz;
        // oturum kaybolsa bile aynı telefonla 24 saat içinde aynı kuruma tekrar kayıt açılmaz.
        // Kişiye her durumda "talebiniz alındı" gösterilir.
        $gonderilen = (array) $request->session()->get('ilgi_talebi_gonderildi', []);
        $telefon = preg_replace('/\D+/', '', $validated['phone']);
        $tekrar = in_array($facility->id, $gonderilen, true)
            || ($telefon !== '' && FacilityInterestLead::where('facility_id', $facility->id)
                ->where('created_at', '>=', now()->subDay())
                ->get(['phone'])->contains(fn ($l) => preg_replace('/\D+/', '', (string) $l->phone) === $telefon));
        if ($tekrar) {
            $request->session()->put('ilgi_talebi_gonderildi', array_values(array_unique([...$gonderilen, $facility->id])));

            return redirect()->to(url()->previous().'#ilgi-formu')
                ->with('success', 'Talebiniz zaten alındı — ortalama 30 dakika - 1 saat içinde size dönüş yapılacaktır.');
        }

        // 22 Aralık 2026 (kullanıcı kararı): giriş yapmış aile varsa talep onun hesabına bağlanır (panelinde görünür).
        $aileId = ($id = $request->session()->get('family_user_id')) && \App\Models\FamilyUser::whereKey($id)->exists() ? (int) $id : null;

        $lead = FacilityInterestLead::create([
            'facility_id' => $facility->id,
            'family_user_id' => $aileId,
            'brand' => $brand['slug'],
            'full_name' => $validated['full_name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'message' => $validated['message'] ?? null,
            'source' => $validated['kaynak'] ?? 'form',
            // 17 Aralık 2026: ailenin benzer kurum seçimi (formda kutu yoksa null).
            'benzer_izni' => $request->has('benzer_kurumlar') ? $request->boolean('benzer_kurumlar') : null,
        ]);

        // 6 Aralık 2026: aile izin verdiyse talep en yakın 3 benzer kuruma da kopyalanır (toplam 4 kurum).
        $kopyalar = $request->boolean('benzer_kurumlar')
            ? \App\Support\KurumTalepBildirimi::benzerKurumlaraKopyala($lead, $brand['category_scope'])
            : collect();

        // 30 Eylul 2026: kullanicinin bildirdigi gercek hata - bu talepler
        // ADMIN'E HICBIR sekilde bildirilmiyordu (ne panel bildirimi ne
        // mail), admin gunlerce panele girmezse hic haberi olmuyordu.
        // notify_user() hem uygulama-ici bildirimi hem maili tek cagriyla
        // yapar (bkz. helpers.php).
        // 28 Ekim 2026: bildirim (mail + telefon) veliye yanıt döndükten SONRA gönderilir; önceden
        // gönderim bitene kadar sayfa bekliyordu ve veli "olmadı" sanıp tekrar basıyordu.
        \Illuminate\Support\defer(fn () => \App\Models\Admin::all()->each(fn ($admin) => notify_user(
            $admin, 'facility_interest_lead', 'Yeni kurum ilgi talebi',
            ($lead->family_user_id ? '⭐ Aile üyesi: ' : '')."\"{$facility->name}\" (ön kayıtlı kurum) için {$lead->full_name} ".match ($lead->source) { 'arama' => '\"Ara\" düğmesinden', 'whatsapp' => '\"WhatsApp\" düğmesinden', default => '' }." bilgi/fiyat talebi gönderdi."
                .($kopyalar->isNotEmpty() ? " Aile izniyle {$kopyalar->count()} benzer kuruma da kopyalandı." : ''),
            ['facility_id' => $facility->id, 'lead_id' => $lead->id]
        )));
        // 6 Aralık 2026 (ücretsiz deneme planı): aile izin verdiyse talep en yakın 3 benzer kuruma da kopyalanır (toplam 4);
        // kurum denemede/üye ise talep (ve kopyası) kendiliğinden kurumun mailine gider.
        \Illuminate\Support\defer(function () use ($lead, $kopyalar) {
            \App\Support\KurumTalepBildirimi::yeniTalepBildir($lead);
            $kopyalar->each(fn ($k) => \App\Support\KurumTalepBildirimi::yeniTalepBildir($k));
        });
        $request->session()->put('ilgi_talebi_gonderildi', array_values(array_unique([...$gonderilen, $facility->id])));

        // 15 Ekim 2026: kullanicinin talebi - "en kisa surede" belirsizligi
        // yerine, formun kendisinde de gosterilen somut taahhut (bkz.
        // facilities/show.blade.php ayni tarihli "30 dk-1 sa" metni) burada
        // da tekrarlanir - gonderim SONRASI da ayni guven devam etsin.
        // 22 Aralık 2026 (kullanıcı kararı): aile üyesine öncelikli dönüş ayrıcalığı.
        return redirect()->to(url()->previous().'#ilgi-formu')->with('success', $aileId
            ? 'Talebiniz alındı ve aile üyemiz olduğunuz için öncelikli işleme alındı. Taleplerinizi panelinizden takip edebilirsiniz.'
            : 'Talebiniz alındı — ortalama 30 dakika - 1 saat içinde size dönüş yapılacaktır.');
    }
}
