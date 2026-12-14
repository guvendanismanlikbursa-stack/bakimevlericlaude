<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// 14 Aralık 2026: example.com / .test / iç (.internal, .local) adreslere mail gönderilmez; gerçek adrese gider.
class TeslimEdilemezMailTest extends TestCase
{
    public function test_ayrilmis_alan_adina_mail_gitmez_gercek_adrese_gider(): void
    {
        config(['mail.default' => 'array']);
        foreach (['qatest.daily.20261214@example.com', 'aile@kurum.test', 'anlasmali-7078@panel.bakimevleri.internal', 'x@silinmis.local'] as $adres) {
            Mail::raw('deneme', fn ($m) => $m->to($adres)->subject('x'));
        }
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        Mail::raw('deneme', fn ($m) => $m->to('gercek.aile@gmail.com')->subject('x'));
        Mail::raw('deneme', fn ($m) => $m->to('bilgi@ornekhuzurevi.com.tr')->subject('x'));
        $this->assertCount(2, app('mailer')->getSymfonyTransport()->messages());
    }
}
