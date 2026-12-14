<?php

$allCategoryScopes = ['yasli-bakim', 'cocuk-bakim', 'ozel-egitim', 'rehabilitasyon', 'fizik-tedavi'];

return [
    'default' => env('BRAND_DEFAULT', 'bakimevibul'),

    'service_sections' => [
        'yasli-bakim' => [
            'slug' => 'yasli-bakim',
            'title' => 'Yaşlı Bakım',
            // 24 Agustos 2026: kullanicinin bildirdigi gercek hata - il/ilce
            // rehber sayfalarinin basligi/H1/meta'si "title" alanini ("Yasli
            // Bakim") kullaniyordu, ama kimse "yasli bakim" diye aramiyor -
            // gercek arama terimi "bakimevi"/"bakimevleri" (bkz. rehber
            // sayfasi title uretimi, location-guide.blade.php). Bu alan SEO
            // baslik/H1/meta uretiminde 'title' yerine kullanilir.
            'seo_title' => 'Bakımevi',
            'short_title' => 'Yaşlı',
            'icon' => 'elderly-care',
            'scopes' => ['yasli-bakim'],
            // 23 Kasım 2026 (SEO fırsatları): aileler 'huzurevi fiyatları' / 'yaşlı bakım evi fiyatları' diye arıyor; fiyat sayfası
            // başlığında 'Bakımevi Fiyatları' bu kelimeleri içermiyordu (ör. 'erzurum huzurevi fiyatları' 6. sıra, 31 gösterim, 0 tıklama).
            'fiyat_seo_title' => 'Huzurevi ve Yaşlı Bakımevi',
            // 15 Aralık 2026 (SEO fırsatları, kullanıcı onayı): İstanbul'da il / huzurevi / yaşlı bakım evi fiyat sayfaları aynı
            // açıklama ve büyük ölçüde aynı içerikle "huzurevi fiyatları" için birbiriyle yarışıyor, üçü de 11-13. sırada kalıyordu.
            // Bu kategorilerin fiyat sayfaları il sayfasının kopyası sayılır (asıl adres il sayfası, site haritasında yok);
            // il/ülke fiyat sayfası başlığı aranan kısa ifadeyle başlar (77 karakterlik başlık Google'da kesiliyordu).
            'fiyat_kopya_kategoriler' => ['huzurevi', 'yasli-bakim-evi'],
            'fiyat_kisa_baslik' => 'Huzurevi',
            'hero_title' => 'Bakımevi, huzurevi ve yaşlı bakım seçeneklerini güvenle karşılaştırın',
            'hero_subtitle' => 'Bakımevi, huzurevi, Alzheimer bakımı ve yaşlı yaşam merkezlerini tek ekranda inceleyin; aile ihtiyacınıza uygun kurumlardan teklif alın.',
            'search_label' => 'Bakımevi, huzurevi veya yaşlı bakım merkezi ara',
            'hero_image' => '/images/hero-yasli-bakim.webp',
            // 24 Agustos 2026: kullanicinin PageSpeed Insights ile bildirdigi
            // gercek hata - anasayfadaki kucuk "bolum karti" (bkz. home.blade.php
            // section-card-beam) bu buyuk (tam genislik banner icin olan)
            // gorseli kucuk bir kutuda gosterip binlerce KB israf ediyordu.
            // Bu, sadece o kucuk kart icin onceden kucultulmus ayri bir dosya.
            'hero_image_card' => '/images/hero-yasli-bakim-card.webp',
            'theme' => ['primary' => '#1e6f5c', 'secondary' => '#f4a259', 'soft' => '#ecfdf5'],
            // 18 Eylul 2026: kullanicinin talebi - rakip site kiyasi sonrasi
            // filtre derinligini artirmak icin listeye eklendi, mevcut
            // filtre/dropdown mekanizmasina HICBIR kod degisikligi
            // gerekmiyor (zaten bu diziyi oldugu gibi okuyor) - sadece veri.
            'features' => ['7/24 hemşire', 'Doktor kontrolü', 'Alzheimer bakımı', 'Demans bakımı', 'Palyatif bakım', 'Gündüz bakım', 'Tam zamanlı bakım', 'Fizik tedavi', 'Fiziksel aktivite', 'Diyetisyen', 'Sosyal etkinlik', 'Özel oda', 'Bahçe alanı', 'Psikolog desteği', 'Fizyoterapi seansı', 'Yatalak hasta bakımı', 'Kamera sistemi', 'Aile ziyaret programı', 'Engelli erişimi'],
            'profile_fields' => ['Kapasite', 'Oda tipleri', 'Hemşire/doktor desteği', 'Demans/Alzheimer bakımı', 'Ziyaret saatleri', 'Beslenme planı'],
            // 13 Ekim 2026 (3): kullanicinin talebi - "her bolumde en az 5 can
            // alici cok kritik soru sorulmali", onceki liste sadece 3 ogeydi.
            // Eklenen 3 yeni oge GERCEKTEN eslesme kalitesini degistiriyor
            // (yukaridaki 'features' icindeki gercek anahtar kelimelere baglı),
            // dekoratif soru eklenmedi.
            'advisor_concerns' => [
                ['key' => 'has_dementia', 'label' => 'Demans/Alzheimer var', 'keywords' => ['demans' => 'Demans/Alzheimer bakımı', 'alzheimer' => 'Demans/Alzheimer bakımı']],
                ['key' => 'is_bedridden', 'label' => 'Yatalak', 'keywords' => ['yatalak' => 'Yatalak hasta bakımı', '7/24' => '7/24 hemşire desteği', 'hemşire' => '7/24 hemşire desteği']],
                ['key' => 'needs_physio', 'label' => 'Fizik tedavi gerekiyor', 'keywords' => ['fizik tedavi' => 'Fizik tedavi', 'fizyoterap' => 'Fizik tedavi']],
                ['key' => 'has_chronic_illness', 'label' => 'Kronik hastalığı var (diyabet, kalp vb.)', 'keywords' => ['doktor' => 'Doktor kontrolü', 'diyet' => 'Diyetisyen', 'kronik' => 'Doktor kontrolü']],
                ['key' => 'needs_night_care', 'label' => 'Gece boyunca sürekli gözetim gerekiyor', 'keywords' => ['7/24' => '7/24 hemşire desteği', 'gece' => '7/24 hemşire desteği']],
                ['key' => 'independent_social_only', 'label' => 'Bağımsız, sadece sosyal ortam/arkadaşlık istiyor', 'keywords' => ['sosyal' => 'Sosyal etkinlik', 'gündüz bakım' => 'Gündüz bakım']],
            ],
        ],
        'cocuk' => [
            'slug' => 'cocuk',
            'title' => 'Çocuk',
            // bkz. yasli-bakim bolumundeki 24 Agustos 2026 yorumu - ayni sebep.
            'seo_title' => 'Kreş',
            'short_title' => 'Çocuk',
            'icon' => 'child-care',
            'scopes' => ['cocuk-bakim', 'ozel-egitim'],
            // 23 Kasım 2026 (SEO fırsatları, kullanıcı onayı): "X kreş fiyatları" / "X kreş" sayfaları (kategorisiz il/ilçe
            // fiyat + rehber sayfası, ülke geneli fiyat sayfası) yalnız kreş/çocuk bakım kurumlarını sayar ve listeler;
            // özel eğitim merkezleri kendi kategori sayfalarında kalır (Gaziantep kreş sayfasının yarısı rehabilitasyondu).
            'seo_scopes' => ['cocuk-bakim'],
            // Bu kategorinin il/ilçe sayfası bölüm sayfasının kopyası sayılır: Google'a asıl adres olarak bölüm sayfası
            // bildirilir ("bursa kreş fiyatları" için iki sayfamız 40-50. sırada birbiriyle yarışıyordu).
            'ana_kategori' => 'kres-ve-anaokulu',
            'hero_title' => 'Kreş, anaokulu, gündüz bakımevi ve özel eğitim kurumlarını bulun',
            'hero_subtitle' => 'Kreş, gündüz bakım evi, anaokulu ve özel eğitim merkezlerini yaş grubu, şehir ve hizmetlere göre karşılaştırın.',
            'search_label' => 'Kreş, anaokulu veya özel eğitim merkezi ara',
            'hero_image' => '/images/hero-cocuk.webp',
            // bkz. yasli-bakim bolumundeki 24 Agustos 2026 yorumu - ayni sebep.
            'hero_image_card' => '/images/hero-cocuk-card.webp',
            'theme' => ['primary' => '#5b3a8e', 'secondary' => '#ffd166', 'soft' => '#faf5ff'],
            // 11 Ekim 2026: kullanicinin talebi - okul.com.tr'nin anaokulu/kres
            // bolumu detayli incelendi, oradaki "Egitim Sistemi / Fiziksel
            // Imkanlar / Aktiviteler / Yabanci Diller" zenginligine yetismek
            // icin liste 13'ten 45+'a cikarildi. BILEREK duz (flat) liste
            // olarak kaldi (asagidaki feature_groups SADECE profil formunda
            // GORSEL gruplama icin, 8 ayri yerde kullanilan bu 'features'
            // dizisinin SEKLINI degistirmek riskli olurdu - services
            // DB sutunu/home filtresi/admin formu hepsi AYNI duz diziyi bekler).
            'features' => [
                'Yaş grubu', 'Oyun alanı', 'Rehberlik servisi', 'Servis imkanı', 'Yemek programı', 'Uyku odası', 'Özel eğitim', 'Dil/atölye programı', 'Kamera sistemi', 'Bahçe/oyun parkı', 'Müzik/spor atölyesi', 'Psikolojik danışmanlık', 'Sağlık kontrolü',
                'Yaz okulu programı', 'Organik/sağlıklı beslenme', 'Oyun grupları', 'Güvenlik görevlisi',
                'MEB müfredatı', 'Montessori', 'Reggio Emilia', 'STEM eğitimi', 'Waldorf pedagojisi', 'İki dilli eğitim (Bilingual)', 'Cambridge müfredatı', 'Uluslararası Bakalorya (IB)',
                'Yüzme havuzu', 'Kapalı spor salonu', 'Laboratuvar', 'Sanat atölyesi', 'Kütüphane', 'Müzik odası',
                'Futbol', 'Basketbol', 'Yüzme', 'Bale', 'Drama/tiyatro', 'Robotik ve kodlama', 'Karate', 'Yoga',
                'İngilizce', 'Almanca', 'Fransızca', 'Çince', 'İspanyolca',
            ],
            // 11 Ekim 2026: SADECE profil duzenleme formunda (bkz.
            // facility/profile.blade.php) yukaridaki duz 'features' listesini
            // okul.com.tr tarzi basliklar altinda GORSEL olarak gruplamak
            // icin - veri katmanini etkilemez, her grup sadece 'features'
            // icindeki ayni metinlere referans verir.
            'feature_groups' => [
                'Temel Özellikler' => ['Yaş grubu', 'Oyun alanı', 'Rehberlik servisi', 'Servis imkanı', 'Yemek programı', 'Uyku odası', 'Özel eğitim', 'Dil/atölye programı', 'Kamera sistemi', 'Bahçe/oyun parkı', 'Müzik/spor atölyesi', 'Psikolojik danışmanlık', 'Sağlık kontrolü'],
                'Sunulan Servisler' => ['Yaz okulu programı', 'Organik/sağlıklı beslenme', 'Oyun grupları', 'Güvenlik görevlisi'],
                'Eğitim Sistemi' => ['MEB müfredatı', 'Montessori', 'Reggio Emilia', 'STEM eğitimi', 'Waldorf pedagojisi', 'İki dilli eğitim (Bilingual)', 'Cambridge müfredatı', 'Uluslararası Bakalorya (IB)'],
                'Fiziksel İmkanlar' => ['Yüzme havuzu', 'Kapalı spor salonu', 'Laboratuvar', 'Sanat atölyesi', 'Kütüphane', 'Müzik odası'],
                'Aktiviteler' => ['Futbol', 'Basketbol', 'Yüzme', 'Bale', 'Drama/tiyatro', 'Robotik ve kodlama', 'Karate', 'Yoga'],
                'Yabancı Diller' => ['İngilizce', 'Almanca', 'Fransızca', 'Çince', 'İspanyolca'],
            ],
            'profile_fields' => ['Yaş aralığı', 'Sınıf mevcudu', 'Eğitim programı', 'Rehberlik/psikolog', 'Servis güzergahı', 'Yemek/uyku düzeni', 'Çalışma saatleri'],
            'advisor_concerns' => [
                ['key' => 'needs_special_education', 'label' => 'Özel eğitim ihtiyacı var', 'keywords' => ['özel eğitim' => 'Özel eğitim', 'otizm' => 'Otizm/gelişimsel destek', 'gelişim' => 'Gelişimsel destek']],
                ['key' => 'needs_daycare', 'label' => 'Kreş/gündüz bakım gerekiyor', 'keywords' => ['kreş' => 'Kreş hizmeti', 'gündüz bakım' => 'Gündüz bakım']],
                ['key' => 'needs_guidance', 'label' => 'Rehberlik/psikolog desteği gerekiyor', 'keywords' => ['rehberlik' => 'Rehberlik servisi', 'psikolog' => 'Psikolog desteği']],
                ['key' => 'needs_fullday', 'label' => 'Tam gün bakım gerekiyor (ebeveyn çalışıyor)', 'keywords' => ['tam gün' => 'Tam zamanlı bakım', 'tam zamanlı' => 'Tam zamanlı bakım']],
                ['key' => 'needs_feeding_program', 'label' => 'Beslenme/alerji için özel program gerekiyor', 'keywords' => ['beslenme' => 'Yemek programı', 'organik' => 'Organik/sağlıklı beslenme', 'alerji' => 'Organik/sağlıklı beslenme']],
                ['key' => 'needs_transport', 'label' => 'Servis (ulaşım) gerekiyor', 'keywords' => ['servis' => 'Servis imkanı']],
            ],
        ],
        'rehabilitasyon' => [
            'slug' => 'rehabilitasyon',
            'title' => 'Rehabilitasyon',
            // bkz. yasli-bakim bolumundeki 24 Agustos 2026 yorumu - bu bolumde
            // "title" zaten aranan terimle ayni oldugu icin degisiklik yok.
            'seo_title' => 'Rehabilitasyon Merkezi',
            'short_title' => 'Rehab',
            'icon' => 'rehab-care',
            'scopes' => ['rehabilitasyon', 'fizik-tedavi'],
            // 23 Kasım 2026 (SEO fırsatları): aileler "fizik tedavi fiyatları / ücretleri" diye arıyor; fiyat sayfalarında
            // konu adı "Rehabilitasyon Merkezi" yerine bu (yalnız fiyat rehberi; rehber/liste sayfaları değişmedi).
            'fiyat_seo_title' => 'Fizik Tedavi',
            // 15 Aralık 2026 (SEO fırsatları): "istanbul fizik tedavi merkezleri" aramasında il rehber sayfası yerine genel kurum
            // listesi 52. sırada çıkıyordu; il rehber sayfası "Rehabilitasyon Merkezleri" diyordu, ana kategorinin rehber sayfası
            // da aynı konuyla onunla yarışıyordu. Rehber başlığı aranan ifadeyle, ana kategori rehber sayfası il sayfasının kopyası.
            'rehber_seo_title' => 'Fizik Tedavi ve Rehabilitasyon',
            'rehber_ana_kopya' => true,
            'ana_kategori' => 'fizik-tedavi-ve-rehabilitasyon',
            'hero_title' => 'Rehabilitasyon ve fizik tedavi merkezlerini karşılaştırın',
            'hero_subtitle' => 'Fizik tedavi, nörolojik rehabilitasyon, özel terapi ve bakım desteklerini şehir/kategori bazında bulun.',
            'search_label' => 'Rehabilitasyon veya fizik tedavi merkezi ara',
            'hero_image' => '/images/hero-rehabilitasyon.webp',
            // bkz. yasli-bakim bolumundeki 24 Agustos 2026 yorumu - ayni sebep.
            'hero_image_card' => '/images/hero-rehabilitasyon-card.webp',
            'theme' => ['primary' => '#0b5d8c', 'secondary' => '#e63946', 'soft' => '#eaf4fb'],
            'features' => ['Fizyoterapist', 'Nörolojik rehabilitasyon', 'Ortopedik rehabilitasyon', 'Hidroterapi', 'Ergoterapi', 'Konuşma terapisi', 'Evde takip', 'Cihaz desteği', 'Solunum terapisi', 'Psikolojik destek', 'Spor rehabilitasyonu', 'Grup terapisi'],
            'profile_fields' => ['Terapi branşları', 'Uzman kadro', 'Seans süresi', 'Cihaz/ekipman', 'Raporlama', 'Evde hizmet'],
            'advisor_concerns' => [
                ['key' => 'needs_physio', 'label' => 'Fizik tedavi gerekiyor', 'keywords' => ['fizik tedavi' => 'Fizik tedavi', 'fizyoterap' => 'Fizik tedavi']],
                ['key' => 'needs_neuro_rehab', 'label' => 'Nörolojik rehabilitasyon gerekiyor', 'keywords' => ['nörolojik' => 'Nörolojik rehabilitasyon', 'inme' => 'İnme sonrası rehabilitasyon', 'felç' => 'Felç sonrası rehabilitasyon']],
                ['key' => 'needs_speech_therapy', 'label' => 'Konuşma/dil terapisi gerekiyor', 'keywords' => ['konuşma terapisi' => 'Konuşma terapisi', 'dil terapisi' => 'Dil terapisi']],
                ['key' => 'needs_home_visit', 'label' => 'Evde tedavi/takip gerekiyor', 'keywords' => ['evde' => 'Evde takip']],
                ['key' => 'needs_device_support', 'label' => 'Cihaz/ekipman desteği gerekiyor (tekerlekli sandalye, ortez vb.)', 'keywords' => ['cihaz' => 'Cihaz desteği']],
                ['key' => 'needs_autism_support', 'label' => 'Otizm/gelişimsel destek gerekiyor', 'keywords' => ['otizm' => 'Ergoterapi', 'gelişim' => 'Ergoterapi']],
            ],
        ],
    ],

    'brands' => [
        // 12 Agustos 2026: kullanicinin talebi - 3 marka artik BIRBIRIYLE
        // CAKISMAYAN 3 ayri varsayilan bolume sahip (yasli-bakim/cocuk/
        // rehabilitasyon), her biri kendi anahtar kelime kumesinde "bayrak
        // site" oluyor - toplamda tum SEO yuzeyini 3 site arasinda bolusup
        // topluyoruz (bkz. bakimevleri'nin default_section'i asagida).
        'bakimevibul' => [
            'slug' => 'bakimevibul',
            'name' => 'bakimevibul.com',
            // 9 Kasım 2026 (SEO denetimi): 1 Ekim'deki bölüm takasında tanıtım cümleleri takas edilmemişti;
            // yaşlı bakım sitesi "kreş", çocuk sitesi "huzurevi" yazıyordu (sayfa altı, açıklama, bilgi kodu).
            'tagline' => 'Bakımevi, huzurevi ve yaşlı bakım merkezlerini güvenle karşılaştırın',
            'theme' => 'bakimevibul',
            'domains' => ['bakimevibul.com', 'www.bakimevibul.com', 'bakimevibul.test', 'bakimevibul.local', 'localhost:8000'],
            'primary_color' => '#1e6f5c',
            'secondary_color' => '#f4a259',
            'category_scope' => $allCategoryScopes,
            // 1 Ekim 2026: kullanicinin talebi - bakimevleri ile
            // bakimevibul'un varsayilan bolumleri TAKAS edildi (asagidaki
            // bakimevleri'ndeki ayni tarihli yorum).
            'default_section' => 'yasli-bakim',
            'logo_text' => 'bakimevibul.com',
        ],
        'bakimeviara' => [
            'slug' => 'bakimeviara',
            'name' => 'bakimeviara.com',
            'tagline' => 'Rehabilitasyon ve fizik tedavi merkezlerini karşılaştır',
            'theme' => 'bakimeviara',
            'domains' => ['bakimeviara.com', 'www.bakimeviara.com', 'bakimeviara.test', 'bakimeviara.local'],
            'primary_color' => '#5b3a8e',
            'secondary_color' => '#ffd166',
            'category_scope' => $allCategoryScopes,
            'default_section' => 'rehabilitasyon',
            'logo_text' => 'bakimeviara.com',
        ],
        'bakimevleri' => [
            'slug' => 'bakimevleri',
            'name' => 'bakimevleri.com',
            // 12 Agustos 2026: kullanicinin talebi - bu alan adi tam olarak
            // "bakimevi/bakimevleri" kelimesini tasidigi halde varsayilan
            // bolum 'rehabilitasyon' idi; anasayfa basligi/aciklamasi hic
            // "bakimevi" gecmiyordu. Bu, sitenin kendi ana anahtar kelimesiyle
            // (Google'in en cok agirlik verdigi kok sayfada) dogrudan
            // celisiyordu - "bakimevi/bakimevleri/huzurevi" aramalarinda
            // cikmama sorununun en olasi nedeniydi.
            // 9 Kasım 2026: varsayılan bölüm 'cocuk' olduğu için tanıtım cümlesi çocuk bakımına göre.
            'tagline' => 'Kreş, anaokulu ve çocuk bakım kurumlarını güvenle bul',
            'theme' => 'bakimevleri',
            'domains' => ['bakimevleri.com', 'www.bakimevleri.com', 'bakimevleri.test', 'bakimevleri.local'],
            'primary_color' => '#0b5d8c',
            'secondary_color' => '#e63946',
            'category_scope' => $allCategoryScopes,
            // 1 Ekim 2026: kullanicinin talebi - bakimevleri artik "çocuk"
            // bolumuyle acilir, bakimevibul "yasli-bakim" ile (yukaridaki
            // ayni tarihli yorum) - 12 Agustos'taki SEO kararinin (alan adi
            // "bakimevi" kelimesini tasidigi icin yasli-bakim varsayilan
            // olmaliydi) BILEREK tersine cevrilmesi, kullanicinin acik talebi.
            'default_section' => 'cocuk',
            'logo_text' => 'bakimevleri.com',
        ],
    ],
];

