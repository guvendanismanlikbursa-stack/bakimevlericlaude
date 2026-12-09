<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;

/**
 * 9 Aralık 2026 (kullanıcı kararı): talep başına bakiye sistemi kaldırıldı. Eski "Bakiyem" adresi (görüntüleme ve form
 * gönderimi) artık iş yapmaz, Paketler sayfasına yönlenir - doğrudan bu adrese gönderimle eski usul bakiye yükleme talebi
 * oluşturulamaz. Üyelik dekontları Paketler sayfasından (Facility\SubscriptionController) yüklenir.
 */
class WalletController extends Controller
{
    public function index()
    {
        return redirect(brand_route('facility.packages.index'));
    }

    public function store()
    {
        return redirect(brand_route('facility.packages.index'))
            ->with('info', 'Bakiye yükleme kaldırıldı; üyelik paketinizi bu sayfadan seçip dekontunuzu yükleyebilirsiniz.');
    }
}
