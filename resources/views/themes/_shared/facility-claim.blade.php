@extends('layouts.brand')
@section('title', '"'.$facility->name.'" Üye Ol')
{{--
  24 Agustos 2026: kullanicinin "sahiplenme basvurusu gelmiyor" sikayeti
  uzerine erisim loglari incelendi - son ~10 gunde bu formu 992 FARKLI
  kurum icin GERCEK insanlar goruntulemis (1140 goruntuleme) ama TEK BIR
  gercek basvuru bile yapilmamis. Sebep: bu sayfa index,follow olarak
  Google'da GORUNUYORDU (ayni gunku SEO denetiminde "kopya icerik"
  listesinde de cikmisti) - kurum sahibi olmayan, sadece kurum HAKKINDA
  arama yapan kisiler dogrudan bu FORMA dusuyor, sahiplenme niyeti
  olmadigi icin hemen ayriliyordu. Form artik aramada gorunmez (noindex)
  ama linkler takip edilir (follow) - gercek kurum sahipleri hala kendi
  kurum profil sayfasindaki "Sahiplen" butonuyla buraya ulasir.
--}}
@section('robots_meta', 'noindex,follow')

@section('content')
@php
  $brand = current_brand();
  $section = service_section_for_scope($facility->category->brand_scope);
  $colors = $section['theme'] ?? ['primary' => $brand['primary_color'], 'secondary' => $brand['secondary_color'], 'soft' => '#f8fafc'];

  // 28 Agustos 2026: kullanicinin talebi - "31 Agustos'a kadar sahiplenen
  // kurumlar Öne Çıkanlar listesinde yayinlanacak" kampanya bildirimi
  // (sure dolmak uzereyken) beklenen etkiyi yaratmadigi icin bu sayfadan
  // kaldirildi. Admin onay akisindaki GERCEK is kurali (facility_featured_
  // campaign_active(), Admin\FacilityClaimController/FacilityController)
  // BILEREK dokunulmadan birakildi - sadece bu sayfadaki tanitim metni
  // silindi.
  $benefits = [
    ['title' => 'Profilinizi siz yönetin', 'text' => 'Görsel, açıklama, hizmet ve fiyat bilgilerini istediğiniz zaman güncelleyin — yanlış bilgi varsa da düzeltme yetkisi üye olunca size geçer.'],
    ['title' => 'Ailelerden doğrudan talep alın, aramanıza gerek kalmaz', 'text' => 'Google\'da sadece görünürsünüz; burada aileler fiyat/ziyaret talebini doğrudan panelinize bırakır, siz de doğrudan panelden yanıtlarsınız. Aile talepleri üye kurumlara iletilir; onaydan sonra 7 gün ücretsiz deneyebilirsiniz.'],
    ['title' => 'Doğrulanmış rozeti kazanın', 'text' => 'Üye kurumlar ziyaretçilere "Onaylı" rozetiyle gösterilir, güven artar.'],
  ];

  // 9 Aralık 2026 (kullanıcı kararı): hediye teklif hakkı yerine 7 günlük ücretsiz deneme; talepler yalnız üyelere.
  $benefits[] = ['title' => 'Üye olmak ücretsiz, 7 gün ücretsiz deneme', 'text' => 'Üye olunca profilinizi ücretsiz yönetirsiniz. Onaydan sonra 7 gün boyunca gelen aile taleplerini ücretsiz görürsünüz; devam etmek isterseniz panelinizden yıllık üyeliğinizi başlatırsınız.'];
  $benefits[] = ['title' => 'Telefonunuzdan da rahatça yönetin', 'text' => 'Panelinizi bilgisayardan olduğu kadar telefonunuzdan da kullanabilirsiniz — sahada olsanız bile talepleri kaçırmazsınız.'];
  $benefits[] = ['title' => 'Hiçbir taahhüt yok', 'text' => 'Sözleşme veya kilitlenme söz konusu değil, istediğiniz zaman kullanmayı bırakabilirsiniz.'];
  // 15 Ekim 2026: kullanicinin talebi - "sinirsiz gorsel/sinirsiz yanit/
  // sinirsiz mesajlasma/istedigi zaman guncelleme" vurgusu, bunun
  // ailelerin gozunde ne kadar kiymetli oldugu acikca belirtilerek.
  $benefits[] = ['title' => 'Sınırsız görsel, sınırsız mesajlaşma', 'text' => 'İstediğiniz kadar fotoğraf ekleyin, gelen taleplerin tamamına sınırsız yanıt verin ve ailelerle sınırsız mesajlaşın — profilinizi istediğiniz an güncelleyin. Eksiksiz, güncel ve aktif bir profil ailelerin gözünde çok değerlidir; karar verirken en çok güvendikleri kurumlar bunlar olur.'];

  // 1 Eylul 2026: kullanicinin talebi - "sahiplenme ve anlasmali calismalari
  // icin cok tesvik edici, komisyon orani yazmayacak sekilde, kurum turune
  // gore ayrilmis" metinler. Kampanya (ucretsiz Öne Cikan son tarihi) zaten
  // sona erdigi icin ikna gucu artik SOYUT vaatten degil, o kurum turunun
  // GERCEK gunluk derdine (bos yatak/kontenjan, kayit sezonu rekabeti, dogru
  // terapi eslesmesi) dogrudan hitap eden metinden gelmeli. "komisyon"/
  // "yuzde"/rakamsal ucret kelimesi kasitli olarak hicbir yerde yok - ayni
  // asagidaki broker kutusu gibi her sey iletisime yonlendiriliyor.
  $categoryPitch = match ($section['slug'] ?? null) {
    'yasli-bakim' => [
      'kicker' => 'Yaşlı bakım kurumları için',
      'hook' => 'Boş kalan her yatak bir kayıptır — biz o yatakları dolduracak aileleri bulur, kurumunuzu onlara biz anlatırız.',
      'points' => [
        ['label' => '🛏️ Doluluk', 'text' => 'Sabit giderleriniz yatak boşken de devam eder. Amacımız kontenjanınızı sürekli dolu tutacak, düzenli bir aile akışı sağlamak.'],
        ['label' => '💬 Güven', 'text' => 'Yaşlı bir yakını emanet etmek ailenin en zor kararlarından biridir; kurumunuzu bu güveni kazandıracak şekilde biz anlatırız.'],
        ['label' => '⏱️ Zaman', 'text' => 'Telefonda aile ikna etmeye, soru cevaplamaya vaktiniz kalmasın — siz bakıma odaklanın, aile bulma emeğini biz üstlenelim.'],
      ],
    ],
    'cocuk' => [
      'kicker' => 'Kreş ve anaokulları için',
      'hook' => 'Kayıt sezonu başlamadan kontenjanınızı doldurun, boş sıraların telaşını bu yıl yaşamayın.',
      'points' => [
        ['label' => '📅 Kayıt Sezonu', 'text' => 'Aileler kayıt döneminde birçok kreşi aynı anda karşılaştırır; sizi öne çıkaracak, fark yaratacak tanıtımı biz üstleniriz.'],
        ['label' => '👨‍👩‍👧 Doğru Eşleşme', 'text' => 'Yaş grubunuza ve programınıza gerçekten uygun aileleri buluruz — rastgele değil, kurumunuza uygun talep.'],
        ['label' => '⭐ İtibar', 'text' => 'Özenli tanıtımla bölgenizde konuşulan, aranan, tercih edilen bir kurum haline gelirsiniz.'],
      ],
    ],
    'rehabilitasyon' => [
      'kicker' => 'Rehabilitasyon merkezleri için',
      'hook' => 'Hangi terapiye ihtiyacı olduğunu bilmeyen aileleri, doğru anlatımla kurumunuza biz yönlendiririz.',
      'points' => [
        ['label' => '🎯 Doğru Yönlendirme', 'text' => 'Aileler çoğu zaman hangi terapi branşına ihtiyaçları olduğunu bilmez; ihtiyaca uygun kurumu biz anlatarak yönlendiririz.'],
        ['label' => '🧑‍⚕️ Dolu Program', 'text' => 'Boş seans saatleri yerine, uzmanlarınızın zamanını değerlendirecek düzenli bir danışan akışı sağlarız.'],
        ['label' => '📈 Bilinirlik', 'text' => 'Özenli tanıtımla bölgenizde daha çok aile tarafından bilinen, ilk akla gelen bir merkez olun.'],
      ],
    ],
    default => [
      'kicker' => 'İsteyen kurumlar için',
      'hook' => 'Aile bulma ve tanıtım emeğini biz üstlenelim, siz sadece kurumunuza odaklanın.',
      'points' => [
        ['label' => '💰 Maddi', 'text' => 'Sizin için bulunan, sizin için tanıtılan aile talepleri, daha çok dolu kontenjan demektir.'],
        ['label' => '🤝 Manevi', 'text' => 'Aile bulma ve tanıtım emeğini siz harcamazsınız, bu özenli süreci sizin için biz yürütürüz.'],
        ['label' => '⭐ Statü', 'text' => 'Özenli tanıtımla bölgenizde öne çıkan, tercih edilen bir kurum olun.'],
      ],
    ],
  };

  // 15 Ekim 2026: kullanicinin talebi - uyelik avantaj kutusundaki 3 madde
  // bolume gore GERCEKTEN farkli (kres/anaokulunda gercek bir ozellik olan
  // (30 Aralık 2026: ücretsiz sigorta maddesi kaldırıldı), rehabilitasyonda dogru terapi yonlendirmesi, yasli
  // bakimda donanim/hizmet vitrini) VE her bolumde ilk madde artik acikca
  // "uye kurumlar daha fazla aileye ulasir" vurgusunu tasiyor - kullanicinin
  // acik talebi: UYDURMA rakam/fiyat/dogrulama iddiasi YOK. Tek sayisal
  // iddia olan "ortalama 3 kata kadar daha fazla goruntulenme" ise GERCEK
  // ve dogrulanmis: ayni oturumda canli veritabanindan olculdu (anlasmali
  // kurumlar ort. 146 goruntulenme, sahiplenilmemisler ort. 41 - bkz.
  // OpsController'da o an calistirilan gecici tanilama). Baska hicbir
  // rakam (ziyaretci sayisi, yuzde artis, fiyat) KULLANILMAZ.
  // 15 Ekim 2026: kullanicinin talebi - "sinirsiz aile talebine ekstra ucret
  // odemeden cevap, sinirsiz gorsel, one cikanlarda gosterilme" TUM
  // bolumlerde ortak, hayati degerli bir madde olarak eklendi (daha once
  // sadece 'default' dalinda vardi, kategoriye ozel 3. madde eklenince
  // cocuk/rehabilitasyon/yasli-bakim'da kaybolmustu). "One cikanlarda
  // gosterilme" GERCEK bir mekanizma: Facility::scopeOrderByListingPriority()
  // aktif abonelik (is_subscribed + gecerli sure) oldugunda kurumu is_featured
  // ile AYNI oncelik katmaninda sıralar - uydurma degil.
  $sinirsizMadde = ['label' => '♾️ Sınırsız Kullanım & Öne Çıkan Gösterim', 'text' => 'Gelen tüm aile taleplerine ek ücret ödemeden sınırsız yanıt verin, sınırsız görsel yükleyin ve kurumunuz otomatik olarak "Öne Çıkan" kurumlar arasında gösterilsin.'];

  $membershipPoints = match ($section['slug'] ?? null) {
    'cocuk' => [
      ['label' => '🎯 Nokta Atışı Aile Eşleştirmesi', 'text' => 'Ekibimiz, ihtiyacını ve bütçesini belirten aileleri inceler; kurumunuzun öne çıkan özellikleriyle gerçekten örtüşenleri doğrudan sizinle buluşturur — üye kurumlarımız bu sayede üye olmayan kurumlara göre ortalama 3 kata kadar daha fazla görüntülenir ve çok daha fazla aileye ulaşır.'],
      ['label' => '⚡ WhatsApp Bildirimi', 'text' => 'Bölgenizden kurumunuza uygun yeni bir talep geldiği an, bilgi anında WhatsApp hattınıza ulaşır — aile başka kurumları incelemeden ilk iletişimi siz kurarsınız.'],
      $sinirsizMadde,
    ],
    'rehabilitasyon' => [
      ['label' => '🎯 Doğru Yönlendirme', 'text' => 'Hangi terapiye ihtiyacı olduğunu bilmeyen aileleri ekibimiz yönlendirir; kurumunuzun uzmanlık alanıyla gerçekten örtüşen danışanları doğrudan sizinle buluşturur — üye kurumlarımız bu sayede üye olmayan kurumlara göre ortalama 3 kata kadar daha fazla görüntülenir ve çok daha fazla aileye ulaşır.'],
      ['label' => '⚡ WhatsApp Bildirimi', 'text' => 'Bölgenizden kurumunuza uygun yeni bir talep geldiği an, bilgi anında WhatsApp hattınıza ulaşır — aile başka merkezleri incelemeden ilk iletişimi siz kurarsınız.'],
      ['label' => '👥 Uzman Kadro ve Donanım Vitrini', 'text' => 'Uzman kadronuzun deneyimini, seans odalarınızı ve kurumunuzun donanımını profilinizde öne çıkararak ailelerin güvenini kazanın.'],
      $sinirsizMadde,
    ],
    'yasli-bakim' => [
      ['label' => '📍 Bölgesel Öncelikli Eşleştirme', 'text' => 'Ekibimiz, konum ve bakım ihtiyacına göre arayan hasta yakınlarını inceler; kurumunuzun sunduğu imkanlarla gerçekten örtüşenleri doğrudan sizinle buluşturur — üye kurumlarımız bu sayede üye olmayan kurumlara göre ortalama 3 kata kadar daha fazla görüntülenir ve çok daha fazla aileye ulaşır.'],
      ['label' => '⚡ WhatsApp Bildirimi', 'text' => 'Bölgenizden kurumunuza uygun yeni bir talep geldiği an, bilgi anında WhatsApp hattınıza ulaşır — aile başka kurumları incelemeden ilk iletişimi siz kurarsınız.'],
      ['label' => '🛏️ Donanım ve Hizmet Vitrini', 'text' => 'Hemşire/doktor desteği, oda ve tesis donanımınız ile sunduğunuz bakım hizmetlerini profilinizde öne çıkararak hasta yakınlarının güvenini kazanın.'],
      $sinirsizMadde,
    ],
    default => [
      ['label' => '🎯 Nokta Atışı Aile Eşleştirmesi', 'text' => 'Ekibimiz, ihtiyacını ve bütçesini belirten aileleri inceler; kurumunuzun öne çıkan özellikleriyle gerçekten örtüşenleri doğrudan sizinle buluşturur — üye kurumlarımız bu sayede üye olmayan kurumlara göre ortalama 3 kata kadar daha fazla görüntülenir ve çok daha fazla aileye ulaşır.'],
      ['label' => '⚡ WhatsApp Bildirimi', 'text' => 'Bölgenizden kurumunuza uygun yeni bir talep geldiği an, bilgi anında WhatsApp hattınıza ulaşır — aile başka kurumları incelemeden ilk iletişimi siz kurarsınız.'],
      $sinirsizMadde,
    ],
  };
@endphp
<div class="max-w-5xl mx-auto px-4 py-12">
  <a href="{{ brand_route('facilities.show', ['slug' => $facility->slug]) }}" class="text-sm font-semibold text-gray-500">← {{ $facility->name }} sayfasına dön</a>

  <div class="mt-4 grid lg:grid-cols-[1.05fr_1fr] gap-8 items-start">
    {{-- 12 Agustos 2026: kullanicinin talebi - bu sayfa sadece bir form
         kutusuydu, hicbir gorsel/renk/aciklama yoktu. Artik sol tarafta
         "neden sahiplenmeli" faydalari + kurum ozeti, sagda form var -
         diger premium sayfalarla ayni gorsel dil. --}}
    <div>
      <div class="rounded-2xl overflow-hidden border border-gray-100 shadow-sm mb-6">
        <div class="relative h-40" style="background: {{ $colors['primary'] }};">
          @if($section['hero_image'] ?? null)
            <img src="{{ $section['hero_image'] }}" alt="" class="absolute inset-0 w-full h-full object-cover opacity-40">
          @endif
          <div class="absolute inset-0 bg-gradient-to-t from-black/40 to-transparent"></div>
          <div class="relative h-full flex flex-col justify-end p-5 text-white">
            @if($section)<span class="text-xs font-black uppercase tracking-wide bg-white/20 border border-white/25 rounded-full px-3 py-1 inline-block mb-2 w-fit">{{ $section['title'] }}</span>@endif
            <div class="font-black text-xl">{{ $facility->name }}</div>
            <div class="text-sm text-white/80">{{ $facility->city->name ?? '' }} · {{ $facility->district ?? '' }}</div>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 mb-3">
        <div class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-black" style="background: {{ $colors['soft'] }}; color: {{ $colors['primary'] }};">Üye Ol</div>
        <div class="inline-flex items-center gap-1 rounded-full bg-green-100 text-green-800 px-3 py-1 text-xs font-black">🎉 Üye olmak ücretsiz · 7 gün deneme</div>
      </div>
      <h1 class="text-2xl md:text-3xl font-black text-gray-950 mb-2">"{{ $facility->name }}" için üye olun, kurum sayfanızı siz yönetin</h1>
      <p class="text-base font-bold leading-snug mb-4" style="color: {{ $colors['primary'] }};">{{ $categoryPitch['hook'] }}</p>

      {{-- 13 Agustos 2026: kullanicinin talebi - "kurumu goren mutlaka
           sahiplenmek istemeli" - soyut vaat yerine bu kurumun KENDI
           gercek goruntulenme rakamini ve bolgesindeki sosyal kaniti
           (kac benzer kurum zaten sahiplenildi) on plana cikarir. --}}
      @if($facility->lifetimeDisplayViewsCount() > 0 || $nearbyClaimedCount > 0 || $categoryClaimedCount > 0)
        <div class="rounded-xl border p-4 mb-5" style="background: {{ $colors['soft'] }}; border-color: {{ $colors['primary'] }}33;">
          @if($facility->lifetimeDisplayViewsCount() > 0)
            <p class="text-sm font-bold" style="color: {{ $colors['primary'] }};">
              👀 Kurumunuz şu ana kadar <span class="text-lg">{{ number_format($facility->lifetimeDisplayViewsCount(), 0, ',', '.') }}</span> kez görüntülendi — ama üye olmadığınız için ailelerden gelen fiyat/ziyaret taleplerini göremiyorsunuz.
            </p>
          @endif
          @if($nearbyClaimedCount > 0)
            <p class="text-sm text-gray-600 mt-1.5">📍 {{ $facility->city->name ?? 'Bölgenizde' }}'de aynı kategoride <strong>{{ $nearbyClaimedCount }}</strong> kurum üye oldu ve aktif teklif alıyor.</p>
          @elseif($categoryClaimedCount > 0)
            <p class="text-sm text-gray-600 mt-1.5">📍 Aynı kategoride Türkiye genelinde <strong>{{ $categoryClaimedCount }}</strong> kurum üye oldu ve aktif teklif alıyor.</p>
          @endif
        </div>
      @endif

      <div class="space-y-3">
        @foreach($benefits as $b)
          <div class="flex items-start gap-3 rounded-xl border border-gray-100 bg-white p-4 shadow-sm">
            <span class="inline-flex rounded-lg p-2 shrink-0" style="background: {{ $colors['soft'] }}; color: {{ $colors['primary'] }};">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0l-3.5-3.5a1 1 0 1 1 1.4-1.4l2.8 2.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
            </span>
            <div>
              <div class="font-black text-gray-950 text-sm">{{ $b['title'] }}</div>
              <p class="text-sm text-gray-500 mt-0.5">{{ $b['text'] }}</p>
            </div>
          </div>
        @endforeach
      </div>

      {{-- 30 Aralık 2026 (kullanıcının talebi): üye ol sayfasında 360° sanal tur çekimine teşvik. Mail davetiyle aynı şartlar
           (turu olan, sağlık kurumu olan ya da çekim talebi göndermiş kuruma çıkmaz); düğme aynı tur çekimi talep sayfasına gider. --}}
      @if(\App\Http\Controllers\Public\SanalTurCekimController::davetGosterilsin($facility))
        @php $__turAile = \App\Http\Controllers\Public\SanalTurTalepController::sayi($facility->id); @endphp
        <div style="margin-top:18px;border-radius:18px;padding:20px 22px;background:linear-gradient(135deg,#0f3d3a,#0f172a);color:#fff;box-shadow:0 10px 28px rgba(15,23,42,.18);">
          <span style="display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:999px;background:rgba(255,255,255,.14);font-weight:900;font-size:12px;letter-spacing:.04em;">🎥 360° SANAL TUR</span>
          <div style="font-weight:900;font-size:20px;line-height:1.25;margin-top:10px;">Aileler kurumunuzu gelmeden gezsin</div>
          @if($__turAile > 0)
            <div style="font-size:15px;font-weight:900;color:#fde68a;margin-top:8px;">Kurum sayfanızda {{ $__turAile }} aile "Bu kurumu 360° gezmek istiyorum" dedi.</div>
          @endif
          <div style="font-size:14px;opacity:.92;margin-top:6px;line-height:1.5;">Odalarınızı, ortak alanlarınızı ve bahçenizi aileler telefonundan bölüm bölüm gezer. Kurumunuzu tanıyarak arar, ziyarete karar vermeleri kolaylaşır.</div>
          <ul style="margin:12px 0 0;padding:0;list-style:none;font-size:14px;line-height:1.6;">
            <li>✅ Turu olan kurumlar listelerde aynı türdeki kurumların önünde çıkar.</li>
            <li>✅ Tur kurum sayfanızda öne çıkar; bağlantısını ailelerle paylaşabilirsiniz.</li>
            <li>✅ Çekimi ekibimiz kurumunuza gelerek yapar, yaklaşık 1–2 saat sürer.</li>
          </ul>
          <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:14px;">
            <a href="{{ \App\Http\Controllers\Public\SanalTurCekimController::baglanti($facility, 'uye-ol') }}" style="display:inline-flex;align-items:center;padding:11px 18px;border-radius:999px;background:#fbbf24;color:#111827;font-weight:900;font-size:15px;text-decoration:none;">Kurumuma 360° sanal tur çektirmek istiyorum</a>
            <a href="{{ url('/sanal-tur/kalamis-yasli-bakim-dinlenme-evi-4').'/' }}" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;padding:11px 18px;border-radius:999px;background:rgba(255,255,255,.14);color:#fff;font-weight:800;font-size:15px;text-decoration:none;">▶ Örnek turu gezin</a>
          </div>
        </div>
      @endif

      {{-- 13 Agustos 2026: kullanicinin talebi - "panelin nasil gorunecegini
           gormeden karar veriyorum" - gercek dashboard'un sadelestirilmis,
           gercekci bir onizlemesi (gercek ekran goruntusu degil, ayni
           gorsel dili tasiyan bir maket). --}}
      <div class="mt-6 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
        <p class="text-xs font-black uppercase tracking-wide text-gray-400 mb-3">Üye Olunca Panelinizde Göreceğiniz Bazı Şeyler</p>
        <div class="rounded-xl border border-gray-100 bg-gray-50 p-4">
          <div class="grid grid-cols-3 gap-2 mb-3">
            <div class="bg-white rounded-lg p-2.5 text-center border border-gray-100">
              <div class="text-lg font-black" style="color: {{ $colors['primary'] }};">{{ max($facility->lifetimeDisplayViewsCount(), 42) }}</div>
              <div class="text-[10px] text-gray-400 font-semibold">Görüntülenme</div>
            </div>
            <div class="bg-white rounded-lg p-2.5 text-center border border-gray-100">
              <div class="text-lg font-black" style="color: {{ $colors['primary'] }};">3</div>
              <div class="text-[10px] text-gray-400 font-semibold">Teklif Talebi</div>
            </div>
            <div class="bg-white rounded-lg p-2.5 text-center border border-gray-100">
              <div class="text-lg font-black" style="color: {{ $colors['primary'] }};">7 gün</div>
              <div class="text-[10px] text-gray-400 font-semibold">Ücretsiz Deneme</div>
            </div>
          </div>
          <div class="bg-white rounded-lg p-2.5 border border-gray-100 flex items-center justify-between">
            <span class="text-xs font-semibold text-gray-600">Ayşe Y. — "Fiyat bilgisi alabilir miyim?"</span>
            <span class="text-[10px] font-black text-white px-2 py-0.5 rounded-full" style="background: {{ $colors['primary'] }};">Yanıtla</span>
          </div>
        </div>
        {{-- 15 Ekim 2026: kullanicinin talebi - "uye olduğunuzda talepleriniz
             gun gectikce artabilir" tarzi tesvik edici, gelecege donuk bir
             not (gecmise donuk/sabit bir rakam DEGIL - henuz az talep varken
             bile durust kalir, kullanicinin "az talep varken bunu gosterme"
             uyarisina uygun). --}}
        <p class="text-xs text-gray-500 mt-3">📈 Profilinizi tamamladıkça ve aktif kaldıkça gelen talepler zamanla artabilir — düzenli güncellenen, görselleri eksiksiz profiller ailelerin gözünde her zaman öne çıkar.</p>
      </div>

      {{-- 28 Agustos 2026: kullanicinin talebi - kurum yetkilisinin aklinda
           "sahiplendikten sonra nasil daha fazla aileye ulasirim" konusunda
           hic soru isareti kalmamali. "komisyon" kelimesi HIC KULLANILMADAN
           anlatildi - ucret/sart detaylari kasitli olarak sayfada YOK,
           hepsi iletisime yonlendiriliyor (kullanicinin acik talebi:
           "sadece ucret olayini bana atman gerekiyor").
           15 Ekim 2026: kullanicinin talebi - is_broker_managed ("anlasmali")
           kategorisi SILINMEDI/IPTAL EDILMEDI ama yeni kurum kazanimi icin
           ARTIK pazarlanmiyor - hedef artik 6 aylik/yillik UYELIK. "Tanitim
           videosu" vaadi KALDIRILDI (artik sunulmuyor), yerine SADECE Google
           tanitimi (sosyal medya KARISTIRILMAZ - kullanicinin acik talebi)
           ve bolgesel talep yonlendirmesi one cikariliyor. --}}
      {{-- 15 Ekim 2026: kullanicinin verdigi hazir metin dogrudan kullanildi,
           SADECE "yapay zeka algoritmasi" iddiasi (sitede gercekte olmayan
           bir teknoloji) durust bir ifadeyle degistirildi - gerisi aynen. --}}
      <div class="mt-6 rounded-2xl border-2 p-5" style="border-color: {{ $colors['primary'] }}33; background: {{ $colors['soft'] }};">
        <p class="text-xs font-black uppercase tracking-wide mb-2" style="color: {{ $colors['primary'] }};">{{ $categoryPitch['kicker'] }}: Kurumsal İş Ortaklığı</p>
        <p class="text-sm text-gray-700 leading-relaxed mb-3">
          Platformumuzda kurumunuz adına oluşturulan profili yönetmek için üye olmak her zaman <strong>ücretsizdir</strong>: profil bilgilerinizi, görsellerinizi ve hizmetlerinizi siz güncellersiniz. Ailelerden gelen talepler ise <strong>üye kurumlara</strong> iletilir.
        </p>
        <p class="text-sm text-gray-700 leading-relaxed mb-3">
          Kontenjanlarınızı daha hızlı doldurmak ve bölgenizde arayan ailelere ulaşmak için yıllık <strong>üyelik</strong> avantajları:
        </p>
        <div class="grid grid-cols-2 gap-2 mb-3">
          @foreach($membershipPoints as $mp)
            <div class="bg-white rounded-lg p-3 border border-gray-100">
              <div class="text-xs font-black text-gray-950 mb-0.5">{{ $mp['label'] }}</div>
              <p class="text-xs text-gray-500">{{ $mp['text'] }}</p>
            </div>
          @endforeach
        </div>
        <p class="text-sm text-gray-700 leading-relaxed">Sorularınız için sağ alttaki 💬 sohbet ikonundan bize hemen yazabilirsiniz.</p>
      </div>
    </div>

    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 lg:sticky lg:top-24">
      <h2 class="font-black text-gray-950 text-lg mb-1">Üye Ol</h2>
      {{-- 15 Ekim 2026: kullanicinin bildirdigi gercek hata - bu metin "evrak
           olmadan da baslatabilirsiniz" diyordu ama asagidaki form alani
           ZORUNLU (bkz. 2 Eylul 2026 yorumu - spam basvuru sorunu yuzunden
           belge zorunlu hale getirilmisti, ama bu tanitim cumlesi
           GUNCELLENMEMIS kalmisti) - kullanicinin acik talebi: "herkes kurum
           benim diye basvuru yapar" riski, metin GERCEGI yansitmali. --}}
      <p class="text-gray-500 text-sm mb-1">Ad, e-posta ve telefon bilgilerinizi girip, kurum yetkilisi olduğunuzu gösteren bir evrakla başvurun.</p>
      {{-- 14 Agustos 2026: kullanicinin talebi - "uzun surer" tereddudunu
           kirmak icin somut bir zaman tahmini; onay suresi zaten vardi,
           formu DOLDURMA suresi eksikti. --}}
      <p class="text-xs font-semibold mb-1" style="color: {{ $colors['primary'] }};">⏱️ Formu doldurmak yaklaşık 1 dakika sürer, onay genellikle 24 saat içinde tamamlanır.</p>

      <form method="POST" action="{{ brand_route('facility-claim.store', ['slug' => $facility->slug]) }}" enctype="multipart/form-data" class="space-y-4" onsubmit="if (this.dataset.gonderildi) { return false; } this.dataset.gonderildi = '1'; var b = this.querySelector('button:not([type=button])'); if (b) { b.disabled = true; b.textContent = 'Gönderiliyor…'; }">
        @csrf
        @include('themes._shared.partials.honeypot')
        <input type="hidden" name="lat" id="js-claim-lat">
        <input type="hidden" name="lng" id="js-claim-lng">
        <label for="claim-applicant-name" class="sr-only">Ad Soyad</label>
        <input type="text" id="claim-applicant-name" name="applicant_name" value="{{ old('applicant_name') }}" placeholder="Ad Soyad" required class="border rounded-lg px-3 py-2.5 w-full">
        <label for="claim-applicant-email" class="sr-only">E-posta</label>
        <input type="email" id="claim-applicant-email" name="applicant_email" value="{{ old('applicant_email', session('kurum_sahiplen_onbilgi.email')) }}" placeholder="E-posta (giriş bilgileri buraya gönderilecek)" required class="border rounded-lg px-3 py-2.5 w-full">
        <label for="claim-applicant-phone" class="sr-only">Telefon</label>
        <input type="text" id="claim-applicant-phone" name="applicant_phone" value="{{ old('applicant_phone', session('kurum_sahiplen_onbilgi.phone')) }}" placeholder="Telefon" required class="border rounded-lg px-3 py-2.5 w-full">
        <div>
          <label for="claim-document" class="text-sm font-medium block mb-1">Evrak / Fatura Görseli <span class="text-red-500 font-normal">(zorunlu)</span></label>
          <input type="file" id="claim-document" name="document" accept="image/*" required class="border rounded-lg px-3 py-2.5 w-full text-sm">
          {{-- 13 Agustos 2026: kullanicinin talebi - belge neden istendigi
               ve nasil kullanildigi acikca yazilmali, aksi halde yabanci
               bir platforma kimlik belgesi yuklerken tereddut olusur.
               2 Eylul 2026: kullanicinin bildirdigi gercek sorun - belge
               opsiyonelken kurumla hicbir ilgisi olmayan kisiler bos
               basvuru olusturabiliyordu (bkz. FacilityClaimController@store
               ayni tarihli yorum) - artik zorunlu, bu tereddut riskini
               goze alsak da spam basvuru daha buyuk sorundu. --}}
          <p class="text-xs text-gray-400 mt-1">Bu belge sadece kurum yetkilisi olduğunuzu doğrulamak için kullanılır, sitede yayınlanmaz, sadece yetkili adminler görebilir.</p>
        </div>
        {{-- 9 Aralık 2026: başvuranın tercihi - yöneticiye nota yazılır, ödeme bu formda alınmaz. --}}
        <fieldset class="rounded-lg border border-gray-200 p-3">
          <legend class="text-sm font-semibold px-1">Ne yapmak istiyorsunuz?</legend>
          @php $__istekler = array_merge(['7 gün ücretsiz deneme, sonra karar vereceğim', 'Şimdilik yalnız sayfamı yönetmek istiyorum (ücretsiz)'], $uyelikPaketleri->map(fn ($p) => $p->sahiplenmeSecimMetni())->all()); @endphp
          @foreach($__istekler as $__i => $__secenek)
            <label class="flex items-start gap-2 text-sm text-gray-700 mt-1.5 cursor-pointer">
              <input type="radio" name="istek" value="{{ $__secenek }}" @checked(old('istek', $__istekler[0]) === $__secenek) class="mt-1">
              <span>{{ $__secenek }}</span>
            </label>
          @endforeach
        </fieldset>
        <label for="claim-note" class="sr-only">Not (opsiyonel)</label>
        <textarea id="claim-note" name="note" placeholder="Eklemek istediğiniz not (opsiyonel)" rows="3" class="border rounded-lg px-3 py-2.5 w-full">{{ old('note') }}</textarea>

        {{-- 19 Agustos 2026: kullanicinin bildirdigi gercek eksik - aile
             kaydinda KVKK acik riza onay kutusu vardi, burada yoktu. --}}
        <label class="flex items-start gap-2 text-xs text-gray-600 leading-relaxed">
          <input type="checkbox" name="consent" required value="1" class="mt-0.5">
          <span>
            <a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" target="_blank" class="text-primary underline font-semibold">Açık Rıza Metni ve Kişisel Verilerin Korunması Aydınlatma Metni</a>'ni
            okudum, kişisel verilerimin belirtilen amaçlarla işlenmesine açıkça rıza gösteriyorum.
            <span class="font-semibold">Bu kutuyu işaretlemek zorunludur.</span>
          </span>
        </label>

        {{-- 29 Eylul 2026: kullanicinin talebi - kurumlar platformda
             listelendiklerinden/pazarlandiklarindan haberdar olduklarini
             acikca kabul etmeli (aksi halde "haberim yoktu" riski) - bu
             kutu SADECE kurum formlarinda ve ZORUNLUDUR (aile kaydinda yok). --}}
        <label class="flex items-start gap-2 text-xs text-gray-600 leading-relaxed">
          <input type="checkbox" name="marketing_consent" required value="1" class="mt-0.5">
          <span>
            <a href="{{ brand_route('pages.show', ['slug' => 'pazarlama-izni']) }}" target="_blank" class="text-primary underline font-semibold">Pazarlama İzni</a>'ni
            okudum, kurumumun Platform üzerinde tanıtılmasını ve bu kapsamda tarafımla iletişime geçilmesini kabul ediyorum.
            <span class="font-semibold">Bu kutuyu işaretlemek zorunludur.</span>
          </span>
        </label>

        <button class="w-full py-3 rounded-lg font-black text-white" style="background: {{ $colors['primary'] }};">Başvuruyu Gönder</button>
        {{-- 14 Agustos 2026: kullanicinin talebi - "hicbir taahhut yok" zaten
             fayda listesinde vardi ama diger 6 maddenin arasinda kayboluyordu;
             asil tereddut anı (gonder butonuna basmadan hemen once) tam
             burada - somut ve gorunur bir guvence tam bu noktada olmali. --}}
        <p class="text-xs text-center font-semibold" style="color: {{ $colors['primary'] }};">Onaydan sonra kurum paneli giriş bilgileriniz e-postanıza gelir; üyeliği panelinizdeki Paketler sayfasından başlatırsınız.</p>
        <p class="text-xs text-gray-400">Tarayıcınız konum izni isteyebilir; bu, başvurunuzun kurum adresine yakınlığını admin incelemesinde göstermek içindir. İzin vermezseniz başvurunuz yine de gönderilir.</p>
        {{-- 13 Agustos 2026: kullanicinin talebi - genel bir KVKK/veri
             guvenligi guvencesi hic yoktu (belgeye ozel guvence disinda). --}}
        <p class="text-xs text-gray-400">Girdiğiniz kişisel bilgiler <a href="{{ brand_route('pages.show', ['slug' => 'kvkk']) }}" class="underline" target="_blank" rel="noopener">KVKK</a> kapsamında korunur, üçüncü taraflarla paylaşılmaz.</p>
      </form>

      {{-- 13 Agustos 2026: kullanicinin talebi - "bir sorun olursa kime
           ulasirim" belirsizligi. Sag-alt canli sohbet zaten TUM sitede
           mevcut (bkz. layouts/brand.blade.php), burada sadece varligina
           acikca dikkat cekiliyor. --}}
      <p class="text-xs text-gray-400 mt-4 text-center">Bir sorunuz mu var? Sağ alttaki 💬 sohbet ikonuna tıklayıp bize anında ulaşabilirsiniz.</p>
    </div>
  </div>
    {{-- 9 Aralık 2026 (kullanıcı kararı): sahiplenme ve üyelik tek sayfada - paketler burada da anlatılır
         (fiyatlar bilerek yalnız kuruma özel teklif sayfasında ve kurum panelinde). --}}
    @if($uyelikPaketleri->isNotEmpty())
      <div id="uyelik-paketleri" class="mt-12">
        <h2 class="text-xl font-black text-gray-950 mb-1">Üyelik paketleri</h2>
        <p class="text-sm text-gray-600 mb-4">Tüm paketlerde: 3 sitede yayın (bakimevleri.com, bakimevibul.com, bakimeviara.com), tek kurum paneli, doğrulanmış üye rozeti, aile taleplerinin size iletilmesi ve <strong>sınırsız ücretsiz teklif</strong>. Bütün üyelikler yıllıktır.</p>
        @include('themes._shared.membership._tier-cards', ['packages' => $uyelikPaketleri, 'showPrice' => false, 'detailAnchor' => false])
        <p class="text-xs text-gray-500 mt-3">Paket ücretleri başvurunuz onaylandığında kurum panelinizdeki <strong>Paketler</strong> sayfasında görünür; ödeme havale/EFT ile yapılır, dekontunuz onaylanınca üyeliğiniz başlar.</p>
      </div>
    @endif
</div>

@include('themes._shared.partials.konum-gonderirken', ['lat' => 'js-claim-lat', 'lng' => 'js-claim-lng', 'not' => 'Başvurunun gerçekten kurum yetkilisinden geldiğini doğrulamak için konumunuz soruluyor (isteğe bağlı)…'])
@if(preg_match('/^[A-Za-z0-9]{32}$/', (string) request('mk')))
{{-- 14 Aralık 2026: aylık maildeki "Sahiplen" tıklaması yalnız gerçek bir hareketle sayılır (otomatik e-posta tarayıcıları sayılmaz). --}}
<script>
(function () {
  if (navigator.webdriver) return;
  var u = @json(brand_route('kurum-mail.gercek', ['token' => request('mk')])), gitti = false, olaylar = ['scroll', 'pointerdown', 'touchstart', 'keydown', 'wheel', 'mousemove'];
  function gonder() { if (gitti) return; gitti = true; olaylar.forEach(function (o) { window.removeEventListener(o, gonder, true); }); fetch(u, { keepalive: true, credentials: 'same-origin' }).catch(function () {}); }
  olaylar.forEach(function (o) { window.addEventListener(o, gonder, { capture: true, passive: true }); });
})();
</script>
@endif
@endsection
