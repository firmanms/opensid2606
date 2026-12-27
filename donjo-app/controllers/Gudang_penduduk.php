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
     * Ambil konfigurasi Gudang Penduduk saat ini (JSON, tanpa token asli).
     * URL: /index.php/gudang_penduduk/config
     */
    public function get_config(): void
    {
        $service = new GudangPendudukService();
        $cfg     = $service->getConfig();

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'enabled'           => ! empty($cfg['enabled']),
                'base_url'          => (string) ($cfg['base_url'] ?? 'http://127.0.0.1:3001'),
                'has_token'         => ! empty($cfg['token']),
                'timeout'           => (int) ($cfg['timeout'] ?? 15),
                'auto_sync_enabled' => ! empty($cfg['auto_sync_enabled']),
                'auto_sync_time'    => (string) ($cfg['auto_sync_time'] ?? '01:00'),
                'kode_desa'         => $service->getKodeDesa(),
            ]));
    }

    /**
     * Simpan konfigurasi Gudang Penduduk ke desa/config/gudang_penduduk.json.
     * URL: /index.php/gudang_penduduk/save_config (POST)
     */
    public function save_config(): void
    {
        try {
            $service = new GudangPendudukService();
            $service->saveConfig([
                'enabled'           => $this->input->post('enabled') === '1',
                'base_url'          => (string) $this->input->post('base_url'),
                'token'             => (string) $this->input->post('token'),
                'timeout'           => (int) $this->input->post('timeout'),
                'auto_sync_enabled' => $this->input->post('auto_sync_enabled') === '1',
                'auto_sync_time'    => (string) $this->input->post('auto_sync_time'),
            ]);

            redirect_with('success', 'Pengaturan DataHub berhasil disimpan ke desa/config/gudang_penduduk.json.', 'sinkronisasi');
        } catch (Throwable $e) {
            redirect_with('error', 'Gagal menyimpan pengaturan DataHub: ' . $e->getMessage(), 'sinkronisasi');
        }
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
                'Sinkronisasi DataHub Penduduk berhasil: %d KK dan %d penduduk diperbarui.',
                $result['keluarga'],
                $result['penduduk']
            );
            redirect_with('success', $pesan, 'penduduk');
        } catch (Throwable $e) {
            redirect_with('error', 'Sinkronisasi DataHub Penduduk gagal: ' . $e->getMessage(), 'penduduk');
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

            redirect_with('success', "Berhasil mengirim {$total} data penduduk ke DataHub Penduduk.", 'penduduk');
        } catch (Throwable $e) {
            redirect_with('error', 'Kirim data ke DataHub Penduduk gagal: ' . $e->getMessage(), 'penduduk');
        }
    }

    /**
     * Kirim data modul lain ke DataHub.
     * URL: /index.php/gudang_penduduk/push_modul/{modul}
     */
    public function push_modul(string $modul = ''): void
    {
        try {
            $service = new GudangPendudukService();
            $total   = $service->pushModul($modul);

            redirect_with('success', "Berhasil mengirim {$total} data modul {$modul} ke DataHub.", 'sinkronisasi');
        } catch (Throwable $e) {
            redirect_with('error', "Kirim data modul {$modul} ke DataHub gagal: " . $e->getMessage(), 'sinkronisasi');
        }
    }

    /**
     * Endpoint untuk dipanggil oleh Cron / Windows Task Scheduler.
     * URL: php index.php gudang_penduduk cron_sync
     */
    public function cron_sync(): void
    {
        $service = new GudangPendudukService();
        $result  = $service->runAutoSync();

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($result));
    }
}
