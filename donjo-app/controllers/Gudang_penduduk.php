<?php

use App\Services\GudangPendudukService;

defined('BASEPATH') || exit('No direct script access allowed');

class Gudang_penduduk extends Admin_Controller
{
    public $modul_ini     = 'kependudukan';
    public $sub_modul_ini = 'penduduk';

    public function __construct()
    {
        parent::__construct();
        isCan('u');
    }

    /**
     * Tarik data penduduk dari REST API Gudang Penduduk ke database lokal OpenSID.
     * URL: /index.php/gudang_penduduk/sync
     */
    public function sync(): void
    {
        try {
            $service = new GudangPendudukService();
            $result  = $service->pull();

            $pesan = sprintf(
                'Sinkronisasi Gudang Penduduk berhasil: %d KK dan %d penduduk diperbarui.',
                $result['keluarga'],
                $result['penduduk']
            );
            redirect_with('success', $pesan, 'penduduk');
        } catch (Throwable $e) {
            redirect_with('error', 'Sinkronisasi Gudang Penduduk gagal: ' . $e->getMessage(), 'penduduk');
        }
    }

    /**
     * Kirim semua penduduk lokal OpenSID ke REST API Gudang Penduduk.
     * URL: /index.php/gudang_penduduk/push_all
     */
    public function push_all(): void
    {
        try {
            $service = new GudangPendudukService();
            $total   = $service->pushAll();

            redirect_with('success', "Berhasil mengirim {$total} data penduduk ke Gudang Penduduk.", 'penduduk');
        } catch (Throwable $e) {
            redirect_with('error', 'Kirim data ke Gudang Penduduk gagal: ' . $e->getMessage(), 'penduduk');
        }
    }
}
