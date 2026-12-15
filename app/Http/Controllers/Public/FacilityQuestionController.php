<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\FacilityInterestLead;
use App\Models\FacilityQuestion;
use App\Models\FamilyUser;
use Illuminate\Http\Request;

// "Aile Sorulari": kurum profili altinda herkese acik soru-cevap.
// 15 Aralık 2026 (kullanıcı kararı): amaç kurumlara sitenin aile getirdiğini göstermek.
//  - Soru her kurumda (ön kayıtlı dahil) sorulabilir; aile hesabıyla giriş şart (ad/telefon hesaptan gelir).
//  - Art arda gönderme engeli: aynı aile aynı kuruma 24 saatte 1, günde en fazla 5 kuruma soru.
//  - Her soru "İlgi ve Ücret Talepleri"ne source=soru talebi olarak da düşer, admine bildirilir:
//      ön kayıtlı kurum → yönetici WhatsApp / "İşlem yapıldı" ile kuruma iletir (KurumTalepBildirimi);
//      sahipli / anlaşmalı kurum → soru bugünkü gibi kurumun paneline (anlaşmalıda admine) gider, talep "iletildi" sayılır.
class FacilityQuestionController extends Controller
{
    public const GUNLUK_SORU_SINIRI = 5;

    public function store(Request $request)
    {
        $brand = current_brand();
        $facility = Facility::published()->forBrand($brand['category_scope'])
            ->where('slug', $request->route('slug'))
            ->firstOrFail();
        $donus = redirect()->to(strtok(url()->previous(), '#').'#sorular');

        $data = $request->validate([
            'question' => 'required|string|min:5|max:800',
            // 15 Agustos 2026: honeypot - bkz. partials/honeypot.blade.php
            'website' => 'max:0',
        ], ['question.required' => 'Lütfen sorunuzu yazın.', 'question.min' => 'Lütfen sorunuzu biraz daha açık yazın.']);

        $family = ($id = session('family_user_id')) ? FamilyUser::find($id) : null;
        if (! $family) {
            return $donus->withErrors(['question' => 'Soru sormak için ücretsiz aile hesabı açın ya da giriş yapın.']);
        }

        $bugun = FacilityQuestion::where('family_user_id', $family->id)->where('created_at', '>=', now()->subDay());
        if ((clone $bugun)->where('facility_id', $facility->id)->exists()) {
            return $donus->with('success', 'Sorunuz zaten alındı, kuruma iletiliyor. Aynı kuruma 24 saat içinde yeni soru gönderemezsiniz.');
        }
        if ((clone $bugun)->distinct()->count('facility_id') >= self::GUNLUK_SORU_SINIRI) {
            return $donus->withErrors(['question' => 'Bugün en fazla '.self::GUNLUK_SORU_SINIRI.' kuruma soru gönderebilirsiniz. Lütfen yarın tekrar deneyin.']);
        }

        $question = $facility->questions()->create([
            'brand' => $brand['slug'],
            'family_user_id' => $family->id,
            'asker_name' => $family->name,
            'question' => $data['question'],
            'status' => 'pending',
        ]);

        $sahipli = $facility->is_claimed && ! $facility->is_broker_managed;
        $lead = FacilityInterestLead::create([
            'facility_id' => $facility->id,
            'brand' => $brand['slug'],
            'full_name' => $family->name,
            'phone' => $family->phone,
            'email' => $family->email,
            'message' => 'Sorusu: '.$data['question'],
            'source' => 'soru',
            // Sahipli kurumda soru kurumun paneline kendiliğinden gider; yöneticinin iletmesi gerekmez.
            'status' => $sahipli ? 'iletisime_gecildi' : 'yeni',
            'sent_to_facility_at' => $sahipli ? now() : null,
        ]);

        if ($facility->is_claimed || $facility->is_broker_managed) {
            // 31 Agustos 2026: anlasmali kurumda soru admine, sahipli kurumda kurumun paneline (bkz. notify_facility_or_broker_admins()).
            notify_facility_or_broker_admins(
                $facility,
                'new_question', 'Yeni bir soru aldınız', $question->question,
                'broker_new_question', 'Anlaşmalı kurum: yeni soru', "\"{$facility->name}\" kurumuna yeni bir soru soruldu: {$question->question}",
            );
        }

        $durum = $sahipli ? 'sahipli kurum, kurumun paneline iletildi' : ($facility->is_broker_managed ? 'anlaşmalı kurum' : 'ön kayıtlı kurum, kuruma iletmeniz bekleniyor');
        \Illuminate\Support\defer(fn () => \App\Models\Admin::all()->each(fn ($admin) => notify_user(
            $admin, 'facility_interest_lead', 'Yeni aile sorusu',
            "\"{$facility->name}\" ({$durum}) için {$family->name} soru sordu: {$data['question']}",
            ['facility_id' => $facility->id, 'lead_id' => $lead->id]
        )));

        // Ön kayıtlı ama ücretsiz denemesi süren (ya da üye) kuruma soru, ilgi talepleri gibi kendiliğinden mail olarak gider.
        if (! $facility->is_claimed && ! $facility->is_broker_managed) {
            \Illuminate\Support\defer(fn () => \App\Support\KurumTalepBildirimi::yeniTalepBildir($lead));
        }

        return $donus->with('success', 'Sorunuz alındı ve kuruma iletiliyor. Kurum size telefonla ya da bu sayfadan dönüş yapacaktır.');
    }
}
