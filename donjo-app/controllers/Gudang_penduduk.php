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

    /**
     * Tampilkan form wizard SadaJabar untuk 1 KK (tanpa mengubah DB OpenSID).
     * URL: /index.php/gudang_penduduk/sadajabar/{id_kk}
     */
    public function sadajabar($id = null): void
    {
        $idKk = (int) $id;
        $kk   = \Illuminate\Support\Facades\DB::table('tweb_keluarga as k')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'k.id_cluster')
            ->leftJoin('tweb_penduduk as p', 'p.id', '=', 'k.nik_kepala')
            ->select(['k.*', 'w.dusun', 'w.rw', 'w.rt', 'p.nama as nama_kepala', 'p.nik as nik_kepala_str'])
            ->where('k.id', $idKk)
            ->first();

        if (! $kk) {
            redirect_with('error', 'Data keluarga tidak ditemukan.', 'keluarga');
            return;
        }

        $identitas = identitas();
        $anggota   = \Illuminate\Support\Facades\DB::table('tweb_penduduk')
            ->where('id_kk', $idKk)
            ->where('status_dasar', 1)
            ->orderBy('kk_level')
            ->get(['id', 'nik', 'nama', 'kk_level', 'sex', 'tanggallahir'])
            ->map(static fn ($r) => (array) $r)
            ->all();

        $service  = new GudangPendudukService();
        $existing = $service->getModulRecord('sadajabar-keluarga', (string) $kk->no_kk) ?? [];

        view('admin.keluarga.sadajabar', [
            'kk'        => $kk,
            'identitas' => $identitas,
            'anggota'   => $anggota,
            'saved'     => $existing,
        ]);
    }

    /**
     * Simpan Draft / Final wizard SadaJabar langsung ke DataHub.
     * URL: /index.php/gudang_penduduk/sadajabar_save/{id_kk}
     */
    public function sadajabar_save($id = null): void
    {
        $idKk = (int) $id;
        $kk   = \Illuminate\Support\Facades\DB::table('tweb_keluarga')->where('id', $idKk)->first();
        if (! $kk) {
            redirect_with('error', 'Data keluarga tidak ditemukan.', 'keluarga');
            return;
        }

        try {
            $post = $this->input->post();
            unset($post[$this->security->get_csrf_token_name()]);

            $status = ($post['action_type'] ?? 'draft') === 'final' ? 'final' : 'draft';
            $post['status']     = $status;
            $post['no_kk']      = $kk->no_kk;
            $post['updated_at'] = date('Y-m-d H:i:s');

            $service = new GudangPendudukService();
            $service->pushModulRecord('sadajabar-keluarga', (string) $kk->no_kk, $post);

            $label = $status === 'final' ? 'Data SadaJabar berhasil difinalisasi & dikirim ke DataHub.' : 'Draft SadaJabar berhasil disimpan ke DataHub.';
            redirect_with('success', $label, 'keluarga');
        } catch (Throwable $e) {
            redirect_with('error', 'Gagal menyimpan SadaJabar ke DataHub: ' . $e->getMessage(), "gudang_penduduk/sadajabar/{$idKk}");
        }
    }

    /**
     * Tampilkan form wizard SadaJabar Individu untuk 1 penduduk.
     * URL: /index.php/gudang_penduduk/sadajabar_individu/{id_penduduk}
     */
    public function sadajabar_individu($id = null): void
    {
        $idPenduduk = (int) $id;
        $penduduk   = \Illuminate\Support\Facades\DB::table('tweb_penduduk as p')
            ->leftJoin('tweb_keluarga as k', 'k.id', '=', 'p.id_kk')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'p.id_cluster')
            ->select(['p.*', 'k.no_kk', 'w.dusun', 'w.rw', 'w.rt'])
            ->where('p.id', $idPenduduk)
            ->first();

        if (! $penduduk) {
            redirect_with('error', 'Data penduduk tidak ditemukan.', 'penduduk');
            return;
        }

        $identitas = identitas();
        $service   = new GudangPendudukService();
        $existing  = $service->getModulRecord('sadajabar-individu', (string) $penduduk->nik) ?? [];

        $autoFill = [
            'nik'         => $penduduk->nik ?? '',
            'no_kk'       => $penduduk->no_kk ?? '',
            'nama'        => $penduduk->nama ?? '',
            'no_hp'       => $penduduk->telepon ?? '',
            'email'       => $penduduk->email ?? '',
            'tempat_lahir'=> $penduduk->tempatlahir ?? '',
            'tanggal_lahir'=> $penduduk->tanggallahir ?? '',
            'nama_ibu'    => $penduduk->nama_ibu ?? '',
            'rt'          => $penduduk->rt ?? '',
            'rw'          => $penduduk->rw ?? '',
            'dusun'       => $penduduk->dusun ?? '',
            'alamat'      => $penduduk->alamat_sekarang ?? '',
            'kabupaten'   => $identitas->kode_kabupaten ?? '',
            'kecamatan'   => $identitas->kode_kecamatan ?? '',
            'desa'        => $identitas->kode_desa ?? '',
        ];

        view('admin.penduduk.sadajabar', [
            'penduduk' => $penduduk,
            'saved'    => $existing,
            'autoFill' => $autoFill,
        ]);
    }

    /**
     * Simpan Draft / Final wizard SadaJabar Individu langsung ke DataHub.
     * URL: /index.php/gudang_penduduk/sadajabar_individu_save/{id_penduduk}
     */
    public function sadajabar_individu_save($id = null): void
    {
        $idPenduduk = (int) $id;
        $penduduk   = \Illuminate\Support\Facades\DB::table('tweb_penduduk')->where('id', $idPenduduk)->first();
        if (! $penduduk) {
            redirect_with('error', 'Data penduduk tidak ditemukan.', 'penduduk');
            return;
        }

        try {
            $post = $this->input->post();
            unset($post[$this->security->get_csrf_token_name()]);

            $status = ($post['action_type'] ?? 'draft') === 'final' ? 'final' : 'draft';
            $post['status']        = $status;
            $post['nik']           = $penduduk->nik;
            $post['nama_penduduk'] = $penduduk->nama;
            $post['updated_at']    = date('Y-m-d H:i:s');

            $service = new GudangPendudukService();
            $service->pushModulRecord('sadajabar-individu', (string) $penduduk->nik, $post);

            $label = $status === 'final' ? 'Data SadaJabar Individu berhasil difinalisasi & dikirim ke DataHub.' : 'Draft SadaJabar Individu berhasil disimpan ke DataHub.';
            redirect_with('success', $label, 'penduduk');
        } catch (Throwable $e) {
            redirect_with('error', 'Gagal menyimpan SadaJabar Individu ke DataHub: ' . $e->getMessage(), "gudang_penduduk/sadajabar_individu/{$idPenduduk}");
        }
    }
}
