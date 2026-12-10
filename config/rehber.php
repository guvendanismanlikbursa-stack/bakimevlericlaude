<?php

// 5 Kasım 2026: rehber yazılarının konuları, site site. Her site kendi bölümünün yazılarını taşır;
// aynı yazı iki sitede yayınlanmaz (kopya içerik).
return [
    // 5 Kasım 2026: kurum ve şehir rehberi sayfalarında gösterilecek ilgili yazılar.
    // Kurum türü (brand_scope) => [yazıların bulunduğu site, sırayla kullanılacak konular].
    'kurum_eslesme' => [
        'yasli-bakim' => ['bakimevibul', ['huzurevi-ve-bakimevi', 'haklar-ve-destekler', 'aile-ve-bakim-veren']],
        'cocuk-bakim' => ['bakimevleri', ['kres-ve-anaokulu-secimi', 'uyum-ve-gelisim', 'kayit-ve-ucretler']],
        'ozel-egitim' => ['bakimeviara', ['ozel-egitim', 'merkez-secimi', 'aile-destegi']],
        'rehabilitasyon' => ['bakimeviara', ['rehabilitasyon-sureci', 'merkez-secimi', 'raporlar-ve-haklar']],
        'fizik-tedavi' => ['bakimeviara', ['rehabilitasyon-sureci', 'merkez-secimi', 'raporlar-ve-haklar']],
    ],

    'kategoriler' => [
        'bakimevibul' => [
            'huzurevi-ve-bakimevi' => 'Huzurevi ve Bakımevi',
            'evde-bakim' => 'Evde Bakım',
            'alzheimer-ve-demans' => 'Alzheimer ve Demans',
            'haklar-ve-destekler' => 'Haklar ve Destekler',
            'gunluk-yasam' => 'Günlük Yaşam ve Güvenlik',
            'aile-ve-bakim-veren' => 'Aile ve Bakım Veren',
        ],
        'bakimevleri' => [
            'kres-ve-anaokulu-secimi' => 'Kreş ve Anaokulu Seçimi',
            'uyum-ve-gelisim' => 'Uyum ve Gelişim',
            'beslenme-ve-gunluk-bakim' => 'Beslenme ve Günlük Bakım',
            'oyun-ve-etkinlik' => 'Oyun ve Etkinlik',
            'ebeveynlik' => 'Ebeveynlik',
            'kayit-ve-ucretler' => 'Kayıt ve Ücretler',
        ],
        'bakimeviara' => [
            'rehabilitasyon-sureci' => 'Rehabilitasyon Süreci',
            'ozel-egitim' => 'Özel Eğitim',
            'raporlar-ve-haklar' => 'Raporlar ve Haklar',
            'merkez-secimi' => 'Merkez Seçimi',
            'aile-destegi' => 'Aile Desteği',
            'evde-gunluk-yasam' => 'Evde Günlük Yaşam',
        ],
    ],
    // 2 Aralık 2026 (SEO fırsatları): fiyat sayfalarında ("kreş fiyatları", "huzurevi fiyatları", "fizik tedavi ücretleri")
    // rastgele yazı yerine ücreti doğrudan anlatan yazılar öne konur (bkz. ContentPage::fiyatYazilari).
    'fiyat_yazilari' => [
        'cocuk' => ['bakimevleri', ['cocuk-kres-ucretleri-2026', 'cocuk-anaokulu-ucretleri-2026', 'cocuk-kres-ucretine-dahil-olanlar', 'cocuk-kres-ucret-artislari']],
        'yasli-bakim' => ['bakimevibul', ['yasli-bakim-ozel-huzurevi-ucretleri-neye-gore', 'yasli-bakim-devlet-huzurevi-basvuru-sartlari', 'yasli-bakim-bakim-maliyeti-planlama']],
        'rehabilitasyon' => ['bakimeviara', ['rehabilitasyon-fizik-tedavi-seansi-ucretli-mi', 'rehabilitasyon-seans-suresi-ve-sikligi', 'rehabilitasyon-ucretli-ek-hizmetler']],
    ],

    // 10 Aralık 2026 (kullanıcı: "hepsini uygula, en iyisi olmalı"): her sağlık yazısı 3 sitede birer kopya olarak duruyordu;
    // yanlış sitedeki (konusuz) kopyalar kaldırıldı, eski adresleri yazının doğru sitedeki aynı adlı haline 301 ile gider.
    // Kaldırılan kayıtların yedeği: storage/app/private/_yedek/rehber_kopya_tasima_*.json. Biçim: kaynak site => [slug => hedef site].
    'tasinan' => [
        'bakimevibul' => [
            'cocuk-doktoruna-ne-zaman-basvurulmali' => 'bakimevleri',
            'cocuk-psikiyatristine-ne-zaman-basvurulmali' => 'bakimevleri',
            'cocuk-norolojisi-belirtileri-nelerdir' => 'bakimevleri',
            'cocuk-endokrinolojisi-buyume-gelisim' => 'bakimevleri',
            'cocuk-gastroenterolojisi-beslenme-sorunlari' => 'bakimevleri',
            'cocuk-kardiyolojisi-ne-zaman-basvurulmali' => 'bakimevleri',
            'cocuk-alerji-immunoloji-belirtileri' => 'bakimevleri',
            'cocuk-gogus-hastaliklari-solunum-sorunlari' => 'bakimevleri',
            'cocuk-enfeksiyon-hastaliklari-tekrarlayan-enfeksiyon' => 'bakimevleri',
            'cocuk-ortopedisi-duruş-bozuklugu' => 'bakimevleri',
            'fizik-tedavi-rehabilitasyon-kimler-icin' => 'bakimeviara',
            'cocuklarda-rehabilitasyon-serebral-palsi' => 'bakimeviara',
            'ozel-egitimde-psikiyatrik-destek-sureci' => 'bakimeviara',
            'rehabilitasyonda-genel-cocuk-sagligi-degerlendirmesi' => 'bakimeviara',
            'rehabilitasyonda-beyin-sinir-cerrahisi-sonrasi-surec' => 'bakimeviara',
            'romatolojik-hastaliklarda-rehabilitasyon' => 'bakimeviara',
            'algoloji-kronik-agri-yonetimi' => 'bakimeviara',
            // 10 Aralık 2026 ikinci tur (kullanıcı: "kusursuz olmalı" - her yazı yalnız kendi sitesinde):
            'ameliyat-sonrasi-ortopedik-rehabilitasyon' => 'bakimeviara',
            'inme-sonrasi-norolojik-rehabilitasyon' => 'bakimeviara',
            'yaslida-rehabilitasyon-geriatri-perspektifi' => 'bakimeviara',
            'yaslilarda-fizik-tedavi-rehabilitasyon' => 'bakimeviara',
            'kres-secerken-sorulacak-sorular' => 'bakimevleri',
            'rehabilitasyon-merkezi-nasil-secilir' => 'bakimeviara',
        ],
        'bakimevleri' => [
            'geriatri-nedir-ne-zaman-basvurulmali' => 'bakimevibul',
            'yaslilikta-norolojik-belirtiler-demans' => 'bakimevibul',
            'yaslilikta-ruh-sagligi-psikiyatri' => 'bakimevibul',
            'yaslilikta-kalp-sagligi-kardiyoloji' => 'bakimevibul',
            'yaslilikta-ic-hastaliklari-dahiliye-takibi' => 'bakimevibul',
            'yaslilikta-ortopedi-travmatoloji-kirik-riski' => 'bakimevibul',
            'yaslilikta-beyin-sinir-cerrahisi-ne-zaman' => 'bakimevibul',
            'yaslilikta-endokrinoloji-metabolizma-diyabet' => 'bakimevibul',
            'yaslilarda-fizik-tedavi-rehabilitasyon' => 'bakimeviara',
            'fizik-tedavi-rehabilitasyon-kimler-icin' => 'bakimeviara',
            'inme-sonrasi-norolojik-rehabilitasyon' => 'bakimeviara',
            'ameliyat-sonrasi-ortopedik-rehabilitasyon' => 'bakimeviara',
            'rehabilitasyonda-beyin-sinir-cerrahisi-sonrasi-surec' => 'bakimeviara',
            'yaslida-rehabilitasyon-geriatri-perspektifi' => 'bakimeviara',
            'romatolojik-hastaliklarda-rehabilitasyon' => 'bakimeviara',
            'algoloji-kronik-agri-yonetimi' => 'bakimeviara',
            // 10 Aralık 2026 ikinci tur (kullanıcı: "kusursuz olmalı" - her yazı yalnız kendi sitesinde):
            'ozel-egitimde-psikiyatrik-destek-sureci' => 'bakimeviara',
            'cocuklarda-rehabilitasyon-serebral-palsi' => 'bakimeviara',
            'rehabilitasyonda-genel-cocuk-sagligi-degerlendirmesi' => 'bakimeviara',
            'huzurevi-secerken-dikkat-edilmesi-gereken-15-konu' => 'bakimevibul',
            'rehabilitasyon-merkezi-nasil-secilir' => 'bakimeviara',
        ],
        'bakimeviara' => [
            // 10 Aralık 2026 ikinci tur (kullanıcı: "kusursuz olmalı" - her yazı yalnız kendi sitesinde):
            'cocuk-alerji-immunoloji-belirtileri' => 'bakimevleri',
            'cocuk-doktoruna-ne-zaman-basvurulmali' => 'bakimevleri',
            'cocuk-endokrinolojisi-buyume-gelisim' => 'bakimevleri',
            'cocuk-enfeksiyon-hastaliklari-tekrarlayan-enfeksiyon' => 'bakimevleri',
            'cocuk-gastroenterolojisi-beslenme-sorunlari' => 'bakimevleri',
            'cocuk-gogus-hastaliklari-solunum-sorunlari' => 'bakimevleri',
            'cocuk-kardiyolojisi-ne-zaman-basvurulmali' => 'bakimevleri',
            'cocuk-norolojisi-belirtileri-nelerdir' => 'bakimevleri',
            'cocuk-ortopedisi-duruş-bozuklugu' => 'bakimevleri',
            'cocuk-psikiyatristine-ne-zaman-basvurulmali' => 'bakimevleri',
            'geriatri-nedir-ne-zaman-basvurulmali' => 'bakimevibul',
            'yaslilikta-beyin-sinir-cerrahisi-ne-zaman' => 'bakimevibul',
            'yaslilikta-endokrinoloji-metabolizma-diyabet' => 'bakimevibul',
            'yaslilikta-ic-hastaliklari-dahiliye-takibi' => 'bakimevibul',
            'yaslilikta-kalp-sagligi-kardiyoloji' => 'bakimevibul',
            'yaslilikta-norolojik-belirtiler-demans' => 'bakimevibul',
            'yaslilikta-ortopedi-travmatoloji-kirik-riski' => 'bakimevibul',
            'yaslilikta-ruh-sagligi-psikiyatri' => 'bakimevibul',
            'huzurevi-secerken-dikkat-edilmesi-gereken-15-konu' => 'bakimevibul',
            'kres-secerken-sorulacak-sorular' => 'bakimevleri',
        ],
    ],

    // 10 Aralık 2026: başka sitedeki asıl yazıya yönlendiren kısa özet sayfalar önce listede gizlendi, sonra kaldırılıp
    // 'tasinan' ile asıl yazıya yönlendirildi; liste boş kaldı (yeni kısa özet sayfa açılırsa buraya eklenir).
    'listede_gizli' => [],
];
