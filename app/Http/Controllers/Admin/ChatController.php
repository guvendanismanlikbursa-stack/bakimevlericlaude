<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RedirectsOutOfRangePagination;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ChatBlock;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Services\ImageCompressionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ChatController extends Controller
{
    use RedirectsOutOfRangePagination;

    public function index(Request $request)
    {
        $status = $request->get('status', 'open');
        $city = $request->get('city');
        $intent = $request->get('intent');
        $brand = $request->get('brand');
        // 19 Kasım 2026: anlamlı mesaj yazılmamış (boş / "selam" gibi kısa) sohbetler ayrı listede durur.
        $kisa = $request->boolean('kisa');

        $threads = ChatThread::query()
            ->withCount('siblingThreads')
            ->where('bildirildi', ! $kisa)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($city, fn ($q) => $q->where('city_name', $city))
            ->when($intent, fn ($q) => $q->where('intent', $intent))
            ->when($brand, fn ($q) => $q->where('brand', $brand))
            ->orderByDesc('last_message_at')
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        if ($redirect = $this->redirectIfPageOutOfRange($request, $threads)) {
            return $redirect;
        }

        $cities = ChatThread::whereNotNull('city_name')->distinct()->orderBy('city_name')->pluck('city_name');
        $brands = ChatThread::distinct()->orderBy('brand')->pluck('brand');
        $kisaSayisi = ChatThread::where('bildirildi', false)->where('created_at', '>=', now()->subDays(30))->count();
        $engelliTokenlar = ChatBlock::whereIn('guest_token', $threads->pluck('guest_token')->filter())->pluck('guest_token')->all();
        $engelliTelefonlar = ChatBlock::whereIn('phone', $threads->pluck('guest_phone')->filter())->pluck('phone')->all();

        return view('admin.chat.index', compact('threads', 'status', 'city', 'intent', 'brand', 'cities', 'brands', 'kisa', 'kisaSayisi', 'engelliTokenlar', 'engelliTelefonlar'));
    }

    public function show(ChatThread $thread)
    {
        // 17 Kasım 2026: admin sohbeti açtı → misafirin mesajları iletildi + okundu (misafir mavi tik görür).
        ChatMessage::alindiIsaretle($thread->id, 'guest', true);
        $thread->load('messages', 'assignedAdmin');
        $thread->update(['unread_by_admin' => false]);
        $alindi = ChatMessage::alindiDurumu($thread->id, 'admin');

        // Ayni misafirin (guest_token) baska bolumlerde acilmis sohbetleri
        // varsa admin gorsun - her biri ayri thread/gecmis, ama ayni kisi.
        $siblingThreads = ChatThread::where('guest_token', $thread->guest_token)
            ->where('id', '!=', $thread->id)
            ->orderByDesc('last_message_at')
            ->get();

        $engelli = ChatBlock::engelliMi($thread->guest_token, $thread->guest_phone);

        $ilet = $this->iletVerisi(request(), $thread);

        return view('admin.chat.show', compact('thread', 'siblingThreads', 'alindi', 'engelli', 'ilet'));
    }

    // 15 Aralık 2026 (kullanıcının talebi): canlı sohbetten gelen talebi o bölgedeki kurumlara iletmek.
    // Arıyor → kurum türü (kategori kapsamı). 'hepsi' = tür süzgeci yok.
    public const ILET_TURLERI = [
        'yasli' => ['Huzurevi / yaşlı bakım', ['yasli-bakim']],
        'cocuk' => ['Kreş / çocuk bakım', ['cocuk-bakim']],
        'rehab' => ['Rehabilitasyon / özel eğitim / fizik tedavi', ['rehabilitasyon', 'ozel-egitim', 'fizik-tedavi']],
        'hepsi' => ['Tüm türler', null],
    ];

    public const ILET_EN_AZ = 5;

    /** Sohbetin "Arıyor" alanından varsayılan kurum türü. */
    protected static function iletVarsayilanTur(?string $arananlar): string
    {
        return match ($arananlar) {
            'huzurevi' => 'yasli',
            'kres' => 'cocuk',
            'rehabilitasyon' => 'rehab',
            'evde-bakim' => 'yasli',
            default => 'hepsi',
        };
    }

    /** Ailenin sohbetteki yazdıkları (kuruma gidecek talep metninin varsayılanı). */
    protected static function iletMesaji(ChatThread $thread): string
    {
        $metin = $thread->messages->where('sender_type', 'guest')->pluck('body')
            ->map(fn ($b) => trim((string) $b))->filter()->implode("\n");

        return mb_substr('Canlı sohbetten gelen talep: '.$metin, 0, 2000);
    }

    /** "Kurumlara ilet" kutusunun verileri: seçili il/ilçe/tür, aday kurumlar ve daha önce iletilenler. */
    protected function iletVerisi(Request $request, ChatThread $thread): array
    {
        $iller = \App\Models\City::orderBy('name')->get(['id', 'name']);
        $sohbetIli = trim((string) $thread->city_name);
        $varsayilanIl = $sohbetIli !== ''
            ? $iller->first(fn ($c) => mb_strtolower($c->name, 'UTF-8') === mb_strtolower($sohbetIli, 'UTF-8'))
            : null;
        $ilId = (int) ($request->query('il') ?: $varsayilanIl?->id);
        $ilce = trim((string) $request->query('ilce'));
        $tur = array_key_exists($request->query('tur'), self::ILET_TURLERI) ? $request->query('tur') : self::iletVarsayilanTur($thread->looking_for);

        $iletilenler = $thread->guest_phone
            ? \App\Models\FacilityInterestLead::where('source', 'sohbet')->where('phone', $thread->guest_phone)
                ->with('facility:id,name,district,city_id,phone,email,slug', 'facility.city:id,name')->orderBy('id')->get()
            : collect();
        $iletilenIdleri = $iletilenler->pluck('facility_id')->all();

        $ilceler = collect();
        $adaylar = collect();
        if ($ilId) {
            $kapsam = self::ILET_TURLERI[$tur][1];
            $tum = \App\Models\Facility::published()->where('city_id', $ilId)
                ->when($kapsam, fn ($q) => $q->forBrand($kapsam))
                ->get(['id', 'name', 'district', 'phone', 'whatsapp_phone', 'email', 'is_claimed', 'is_broker_managed', 'trial_started_at', 'trial_ends_at', 'is_subscribed', 'subscription_paid_until', 'facility_category_id']);
            $ilceler = $tum->pluck('district')->map(fn ($d) => trim((string) $d))->filter()->unique()->sort(fn ($a, $b) => strcoll($a, $b))->values();
            $ilceKucuk = mb_strtolower($ilce, 'UTF-8');
            $adaylar = $tum->map(function ($f) use ($ilceKucuk, $iletilenIdleri) {
                $f->ilet_mailli = filled($f->email) && filter_var($f->email, FILTER_VALIDATE_EMAIL);
                $f->ilet_cepli = kayit_whatsapp_numarasi($f) !== '';
                $f->ilet_ilcede = $ilceKucuk !== '' && mb_strtolower(trim((string) $f->district), 'UTF-8') === $ilceKucuk;
                $f->ilet_uye = $f->isTrialActive() || $f->isActiveSubscriber() || $f->is_broker_managed;
                $f->ilet_iletildi = in_array($f->id, $iletilenIdleri, true);

                return $f;
            })
                ->filter(fn ($f) => $f->ilet_mailli || $f->ilet_cepli || $f->ilet_uye)
                ->sortBy(fn ($f) => [
                    $f->ilet_iletildi ? 1 : 0,
                    $ilceKucuk === '' ? 0 : ($f->ilet_ilcede ? 0 : 1),
                    $f->ilet_uye ? 0 : 1,
                    ($f->ilet_mailli && $f->ilet_cepli) ? 0 : 1,
                    $f->name,
                ])->take(60)->values();
        }

        return [
            'iller' => $iller, 'ilId' => $ilId, 'ilce' => $ilce, 'ilceler' => $ilceler, 'tur' => $tur,
            'adaylar' => $adaylar, 'iletilenler' => $iletilenler, 'mesaj' => self::iletMesaji($thread),
        ];
    }

    /** Seçilen kurumların her birine ailenin talebi kaydedilir; normal talep akışı (deneme/üye kuruma otomatik bildirim). */
    public function ilet(Request $request, ChatThread $thread)
    {
        $data = $request->validate([
            'facility_ids' => 'required|array|min:1|max:30',
            'facility_ids.*' => 'integer',
            'mesaj' => 'required|string|max:2000',
            'mail_gonder' => 'nullable|boolean',
        ], ['facility_ids.required' => 'En az bir kurum seçin.']);
        if (! $thread->guest_phone) {
            return back()->with('error', 'Ailenin telefonu yok; talep kurumlara iletilemez. Önce sohbette telefonunu isteyin.');
        }

        $kurumlar = \App\Models\Facility::published()->whereIn('id', $data['facility_ids'])->with('city:id,name')->get();
        $telefon = preg_replace('/\D+/', '', $thread->guest_phone);
        $yeni = 0; $atlanan = 0; $mail = 0;
        foreach ($kurumlar as $f) {
            $varMi = \App\Models\FacilityInterestLead::where('facility_id', $f->id)->where('created_at', '>=', now()->subDays(7))->get(['phone'])
                ->contains(fn ($l) => preg_replace('/\D+/', '', (string) $l->phone) === $telefon);
            if ($varMi) {
                $atlanan++;

                continue;
            }
            $lead = \App\Models\FacilityInterestLead::create([
                'facility_id' => $f->id,
                'brand' => $thread->brand ?: 'bakimevleri',
                'full_name' => $thread->guest_name ?: 'Canlı sohbet ziyaretçisi',
                'phone' => $thread->guest_phone,
                'message' => $data['mesaj'],
                'source' => 'sohbet',
                'status' => 'yeni',
            ]);
            $lead->setRelation('facility', $f);
            $uye = \App\Support\KurumTalepBildirimi::panelHesabi($f) && ($f->isTrialActive() || $f->isActiveSubscriber() || $f->is_broker_managed);
            if ($uye) {
                \App\Support\KurumTalepBildirimi::yeniTalepBildir($lead);
            } elseif ($request->boolean('mail_gonder')) {
                \App\Support\KurumTalepBildirimi::kurumaMail($lead, 'mail');
            }
            if ($lead->fresh()->kurum_mail_at) {
                $mail++;
            }
            $yeni++;
        }
        log_admin_event('chat_thread_forwarded', $thread, ['kurum_sayisi' => $yeni, 'atlanan' => $atlanan, 'mail' => $mail]);

        $not = "Talep {$yeni} kuruma iletildi".($mail ? ", {$mail} kuruma mail gitti" : '').($atlanan ? ", {$atlanan} kurum son 7 günde bu aileden zaten talep aldığı için atlandı" : '').'. WhatsApp için aşağıdaki listeden her kurumun düğmesine basın.';

        return redirect()->route('admin.chat.show', $thread)->with('success', $not);
    }

    // 19 Kasım 2026: kullanıcının talebi - rahatsız eden ziyaretçi tek tıkla engellenir: o tarayıcıdan ve o
    // telefon numarasıyla bir daha sohbet açamaz/mesaj gönderemez. Açık sohbetleri kapatılır.
    public function block(ChatThread $thread)
    {
        ChatBlock::create([
            'guest_token' => $thread->guest_token,
            'phone' => $thread->guest_phone,
            'chat_thread_id' => $thread->id,
            'admin_id' => session('admin_id'),
        ]);
        ChatThread::where(function ($q) use ($thread) {
            $q->where('guest_token', $thread->guest_token);
            if ($thread->guest_phone) {
                $q->orWhere('guest_phone', $thread->guest_phone);
            }
        })->update(['status' => 'closed', 'unread_by_admin' => false]);

        return back()->with('success', 'Ziyaretçi engellendi. Bu tarayıcıdan ve bu telefon numarasıyla bir daha sohbet açamaz.');
    }

    public function unblock(ChatThread $thread)
    {
        ChatBlock::where(function ($q) use ($thread) {
            $q->where('guest_token', $thread->guest_token);
            if ($thread->guest_phone) {
                $q->orWhere('phone', $thread->guest_phone);
            }
        })->delete();

        return back()->with('success', 'Engel kaldırıldı.');
    }

    public function reply(Request $request, ChatThread $thread)
    {
        $data = $request->validate([
            'body' => 'nullable|string|max:4000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,mp4,pdf,doc,docx|max:20480',
        ]);

        abort_if(empty($data['body']) && ! $request->hasFile('attachment'), 422, 'Mesaj veya dosya gerekli.');

        [$attachmentPath, $attachmentType, $attachmentMime, $attachmentSize] = $this->storeAttachmentIfAny($request);

        ChatMessage::create([
            'chat_thread_id' => $thread->id,
            'sender_type' => 'admin',
            'sender_admin_id' => session('admin_id'),
            'body' => $data['body'] ?? null,
            'attachment_path' => $attachmentPath,
            'attachment_type' => $attachmentType,
            'attachment_mime' => $attachmentMime,
            'attachment_size' => $attachmentSize,
        ]);

        $thread->update([
            'last_message_at' => now(),
            'last_message_preview' => $data['body'] ? \Illuminate\Support\Str::limit($data['body'], 80) : ('['.($attachmentType ?? 'dosya').']'),
            'unread_by_guest' => true,
            'status' => 'assigned',
            'assigned_admin_id' => $thread->assigned_admin_id ?? session('admin_id'),
        ]);

        return back();
    }

    public function poll(Request $request, ChatThread $thread)
    {
        $afterId = (int) $request->query('after_id', 0);
        $messages = $thread->messages()->where('id', '>', $afterId)->orderBy('id')->get();

        // 17 Kasım 2026: sohbet sayfası açık ve sekme görünürken çekiliyor (gizliyken sorgu durur) → misafirin
        // mesajları okundu (misafir mavi tik görür).
        ChatMessage::alindiIsaretle($thread->id, 'guest', true);

        return response()->json([
            'alindi' => ChatMessage::alindiDurumu($thread->id, 'admin'),
            'messages' => $messages->map(fn ($m) => [
                'id' => $m->id,
                'sender_type' => $m->sender_type,
                'body' => $m->body,
                'attachment_url' => $m->attachment_path ? Storage::disk('public')->url($m->attachment_path) : null,
                'attachment_type' => $m->attachment_type,
                'created_at' => $m->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function stats()
    {
        $totalGuests = ChatThread::distinct('guest_token')->count('guest_token');
        $totalThreads = ChatThread::count();

        $byCity = ChatThread::whereNotNull('city_name')
            ->selectRaw('city_name, count(distinct guest_token) as guest_count')
            ->groupBy('city_name')
            ->orderByDesc('guest_count')
            ->limit(15)
            ->get();

        $byIntent = ChatThread::selectRaw('intent, count(*) as thread_count')
            ->groupBy('intent')
            ->orderByDesc('thread_count')
            ->get();

        $byBrand = ChatThread::selectRaw('brand, count(distinct guest_token) as guest_count')
            ->groupBy('brand')
            ->orderByDesc('guest_count')
            ->get();

        $ageBuckets = [
            '0-17' => ChatThread::whereNotNull('guest_age')->where('guest_age', '<', 18)->distinct('guest_token')->count('guest_token'),
            '18-34' => ChatThread::whereBetween('guest_age', [18, 34])->distinct('guest_token')->count('guest_token'),
            '35-54' => ChatThread::whereBetween('guest_age', [35, 54])->distinct('guest_token')->count('guest_token'),
            '55-74' => ChatThread::whereBetween('guest_age', [55, 74])->distinct('guest_token')->count('guest_token'),
            '75+' => ChatThread::where('guest_age', '>=', 75)->distinct('guest_token')->count('guest_token'),
        ];

        return view('admin.chat.stats', compact('totalGuests', 'totalThreads', 'byCity', 'byIntent', 'byBrand', 'ageBuckets'));
    }

    public function close(ChatThread $thread)
    {
        $thread->update(['status' => 'closed']);
        log_admin_event('chat_thread_closed', $thread);

        return back()->with('success', 'Sohbet kapatıldı.');
    }

    /**
     * 9 Eylul 2026: kullanicinin talebi - "sohbeti komple silme yok"
     * bildirimi. Mesajlar chat_messages FK'sinde cascadeOnDelete oldugu
     * icin thread silinince otomatik silinir (bkz. migration), burada
     * SADECE diskteki ek dosyalar (varsa) once temizlenir ki orphan
     * dosya kalmasin.
     */
    public function destroy(ChatThread $thread)
    {
        foreach ($thread->messages as $message) {
            if ($message->attachment_path) {
                Storage::disk('public')->delete($message->attachment_path);
            }
        }

        $threadId = $thread->id;
        log_admin_event('chat_thread_deleted', $thread);
        $thread->delete();

        return redirect()->route('admin.chat.index')->with('success', "Sohbet #{$threadId} kalıcı olarak silindi.");
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: ?int}
     */
    private function storeAttachmentIfAny(Request $request): array
    {
        if (! $request->hasFile('attachment')) {
            return [null, null, null, null];
        }

        $file = $request->file('attachment');
        $mime = $file->getMimeType();
        $size = $file->getSize();

        if (str_starts_with($mime, 'image/')) {
            $path = app(ImageCompressionService::class)->store($file, 'chat-attachments');

            return [$path, 'image', $mime, $size];
        }

        $type = str_starts_with($mime, 'video/') ? 'video' : 'document';
        $path = $file->store('chat-attachments', 'public');

        return [$path, $type, $mime, $size];
    }
}
