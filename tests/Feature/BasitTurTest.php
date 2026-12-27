<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// 27 Aralık 2026 (kullanıcının talebi, Elitokullar'dan taşındı): admin bölüm bölüm 360° görsel yükler (basit tur) ya da Stüdyo zip'ini
// gezmeli tur olarak kurar. Sunucu sınırı 2 MB olduğu için dosyalar parça parça gelir.
class BasitTurTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'zz-test-basit-tur-kurumu';

    private Facility $okul;

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $sehir = City::firstOrCreate(['slug' => 'bursa'], ['name' => 'Bursa']);
        $kat = FacilityCategory::firstOrCreate(['slug' => 'huzurevi'], ['name' => 'Huzurevi', 'brand_scope' => 'yasli-bakim']);
        $this->okul = Facility::create(['name' => 'Deneme Basit Turlu Huzurevi', 'slug' => self::SLUG, 'city_id' => $sehir->id,
            'facility_category_id' => $kat->id, 'district' => 'Nilüfer', 'address' => 'Adres', 'phone' => '05550001166', 'is_published' => true, 'services' => ['bakim']]);
        $this->admin = ['admin_id' => Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('Admin12345!'), 'role' => 'superadmin'])->id];
        $this->temizle();
    }

    protected function tearDown(): void
    {
        $this->temizle();
        parent::tearDown();
    }

    private function temizle(): void
    {
        foreach (array_merge(glob(public_path('sanal-tur/'.self::SLUG)) ?: [], glob(public_path('sanal-tur/.eski-'.self::SLUG.'*')) ?: [],
            glob(public_path('sanal-tur/.kurulum-'.$this->okul->id.'-*')) ?: [], [storage_path('app/basit-tur/'.$this->okul->id)]) as $k) {
            if (is_dir($k)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($k, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($it as $f) {
                    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
                }
                rmdir($k);
            }
        }
    }

    private function jpeg(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocate($img, 90, 140, 200));
        $yol = tempnam(sys_get_temp_dir(), 'bt').'.jpg';
        imagejpeg($img, $yol, 92);
        imagedestroy($img);

        return $yol;
    }

    private function yukle(string $yol, array $alan, string $rota = 'admin.basit-tur.yukle')
    {
        $veri = file_get_contents($yol);
        $parcalar = str_split($veri, (int) ceil(strlen($veri) / 2));
        $kimlik = 'abcdef0123456789'.random_int(1000, 9999);
        $son = null;
        foreach ($parcalar as $i => $p) {
            $t = tempnam(sys_get_temp_dir(), 'pc');
            file_put_contents($t, $p);
            $son = $this->withSession($this->admin)->post(route($rota, $this->okul), $alan + [
                'kimlik' => $kimlik, 'sira' => $i, 'son' => $i === count($parcalar) - 1 ? 1 : 0,
                'parca' => new UploadedFile($t, 'parca.bin', 'application/octet-stream', null, true),
            ], ['Accept' => 'application/json']);
        }

        return $son;
    }

    public function test_bolum_yuklenince_tur_yayinda_olur_silinince_kalkar(): void
    {
        $this->withSession($this->admin)->get(route('admin.basit-tur.index', $this->okul))->assertOk()
            ->assertSee('Binanın Önü', false)->assertSee('Hemşire Odası', false)->assertSee('Gezmeli tur zip yükle', false);

        $jpg = $this->jpeg(4096, 2048);
        $this->yukle($jpg, ['sablon' => 'on', 'dosya_adi' => 'IMG_1.jpg'])->assertOk()->assertJson(['ok' => true]);
        $this->yukle($jpg, ['sablon' => 'on', 'dosya_adi' => 'IMG_1.jpg'])->assertStatus(422);   // tek görsellik bölüm
        $this->yukle($jpg, ['sablon' => 'oda', 'dosya_adi' => 'a.jpg'])->assertOk();
        $this->yukle($jpg, ['sablon' => 'oda', 'dosya_adi' => 'b.jpg'])->assertOk();
        $this->yukle($jpg, ['sablon' => 'ozel', 'ad' => 'Kış Bahçesi', 'grup' => 'bahce', 'dosya_adi' => 'c.jpg'])->assertOk();
        $this->yukle($this->jpeg(4000, 3000), ['sablon' => 'bahce', 'dosya_adi' => 'd.jpg'])->assertStatus(422);   // 360° değil
        $this->yukle($jpg, ['sablon' => 'bahce', 'dosya_adi' => 'X.insp'])->assertStatus(422);

        $k = public_path('sanal-tur/'.self::SLUG);
        $this->assertFileExists($k.'/index.html');
        $this->assertFileExists($k.'/basit.txt');
        $this->assertFileExists($k.'/kart.jpg');
        $this->assertSame([800, 800], array_slice(getimagesize($k.'/kart.jpg'), 0, 2));
        $veri = (string) file_get_contents($k.'/tur-verisi.js');
        $this->assertStringContainsString('Binanın Önü', $veri);
        $this->assertStringContainsString('Oda 2', $veri);
        $this->assertStringContainsString('Kış Bahçesi', $veri);
        $ek = (string) file_get_contents($k.'/tur-ek.js');
        $this->assertStringContainsString('"sirali": true', $ek);
        $this->assertStringContainsString('"kelime": "kurum"', $ek);
        $this->assertStringContainsString('bakimevleri.com', (string) file_get_contents($k.'/index.html'));
        $this->assertSame(4, DB::table('basit_tur_bolumleri')->count());
        Facility::sanalTurSluglariniSifirla();

        $this->followingRedirects()->get('/site/bakimevleri/kurumlar/'.self::SLUG)->assertOk()->assertSee('Sanal Turu Başlat', false);

        foreach (DB::table('basit_tur_bolumleri')->pluck('id') as $id) {
            $this->withSession($this->admin)->post(route('admin.basit-tur.sil', [$this->okul, $id]))->assertRedirect();
        }
        $this->assertDirectoryDoesNotExist($k);
        $this->assertSame(4, DB::table('basit_tur_bolumleri')->whereNotNull('deleted_at')->count(), 'yumuşak silme');
    }

    public function test_gezmeli_tur_zip_kurulur_tehlikeli_dosya_acilmaz_kaldirilinca_saklanir(): void
    {
        $zipYol = tempnam(sys_get_temp_dir(), 'tz').'.zip';
        $z = new \ZipArchive;
        $z->open($zipYol, \ZipArchive::CREATE);
        $z->addFromString('tur/index.html', "<html><body><div id=\"tur\"></div><script>TourViewer.create(document.getElementById('tur'), window.TUR_VERISI, { fullPage: true });</script></body></html>");
        $z->addFromString('tur/tur-verisi.js', 'window.TUR_VERISI = {"first":"p1","points":[{"id":"p1","name":"Giriş","img":"img/p1.jpg","links":[]}]};');
        $z->addFile($this->jpeg(4096, 2048), 'tur/img/p1.jpg');
        $z->addFromString('tur/kotu.php', '<?php echo 1;');
        $z->addFromString('tur/.htaccess', 'x');
        $z->addFromString('tur/Bilgisayarda-Onizle.bat', 'x');
        $z->close();

        $this->yukle($zipYol, [], 'admin.basit-tur.gezmeli')->assertOk()->assertJson(['ok' => true]);
        $k = public_path('sanal-tur/'.self::SLUG);
        $this->assertFileExists($k.'/index.html');
        $this->assertFileDoesNotExist($k.'/kotu.php');
        $this->assertFileDoesNotExist($k.'/.htaccess');
        $this->assertFileDoesNotExist($k.'/basit.txt');
        $this->assertFileExists($k.'/kart.jpg');
        $html = (string) file_get_contents($k.'/index.html');
        $this->assertStringContainsString('window.TUR = TourViewer.create(', $html);
        $this->assertStringContainsString('/sanal-tur-ortak/lib/tur-ekleri.js', $html);
        $this->assertStringContainsString('/sanal-tur-say', $html);

        // Gezmeli tur varken basit bölüm yüklenmez (profesyonel tura dokunulmaz).
        $this->yukle($this->jpeg(4096, 2048), ['sablon' => 'on', 'dosya_adi' => 'a.jpg'])->assertStatus(422);
        $this->assertFileDoesNotExist($k.'/basit.txt');

        $this->withSession($this->admin)->post(route('admin.basit-tur.gezmeli-kaldir', $this->okul))->assertRedirect();
        $this->assertDirectoryDoesNotExist($k);
        $this->assertNotEmpty(glob(public_path('sanal-tur/.eski-'.self::SLUG.'-*')), 'eski tur saklanır');

        // Yol dışına çıkan kayıt içeren zip reddedilir.
        $kotu = tempnam(sys_get_temp_dir(), 'tz').'.zip';
        $z = new \ZipArchive;
        $z->open($kotu, \ZipArchive::CREATE);
        $z->addFromString('index.html', '<html></html>');
        $z->addFromString('tur-verisi.js', 'window.TUR_VERISI = {"points":[{"id":"a"}]};');
        $z->addFromString('img/../../kacak.js', 'x');
        $z->close();
        $this->yukle($kotu, [], 'admin.basit-tur.gezmeli')->assertStatus(422);
        $this->assertDirectoryDoesNotExist($k);
    }
}
