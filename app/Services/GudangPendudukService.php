<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

defined('BASEPATH') || exit('No direct script access allowed');

class GudangPendudukService
{
    private array $config;

    private string $jsonConfigFile;

    public function __construct(?array $config = null)
    {
        $this->jsonConfigFile = FCPATH . 'desa/config/gudang_penduduk.json';

        if ($config !== null) {
            $this->config = $config;
            return;
        }

        $desaConfigFile = FCPATH . 'desa/config/gudang_penduduk.php';
        $exampleFile    = FCPATH . 'desa/config/gudang_penduduk.example.php';

        if (is_file($this->jsonConfigFile)) {
            $decoded = json_decode((string) file_get_contents($this->jsonConfigFile), true);
            $loaded  = is_array($decoded) ? $decoded : [];
        } elseif (is_file($desaConfigFile)) {
            $loaded = require $desaConfigFile;
        } elseif (is_file($exampleFile)) {
            $loaded = require $exampleFile;
        } else {
            $loaded = [];
        }

        $this->config = array_merge([
            'enabled'           => false,
            'base_url'          => 'http://127.0.0.1:3001',
            'token'             => '',
            'timeout'           => 15,
            'auto_sync_enabled' => false,
            'auto_sync_time'    => '01:00',
        ], is_array($loaded) ? $loaded : []);
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function saveConfig(array $input): void
    {
        $newToken = trim((string) ($input['token'] ?? ''));
        $syncTime = trim((string) ($input['auto_sync_time'] ?? '01:00'));
        if (! preg_match('/^\d{2}:\d{2}$/', $syncTime)) {
            $syncTime = '01:00';
        }
        $config = array_merge($this->config, [
            'enabled'           => ! empty($input['enabled']),
            'base_url'          => rtrim(trim((string) ($input['base_url'] ?? 'http://127.0.0.1:3001')), '/'),
            'token'             => $newToken !== '' ? $newToken : (string) ($this->config['token'] ?? ''),
            'timeout'           => max(1, (int) ($input['timeout'] ?? 15)),
            'auto_sync_enabled' => ! empty($input['auto_sync_enabled']),
            'auto_sync_time'    => $syncTime,
        ]);

        $dir = dirname($this->jsonConfigFile);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($this->jsonConfigFile, $json . PHP_EOL) === false) {
            throw new RuntimeException('Gagal menyimpan file konfigurasi JSON ke desa/config/gudang_penduduk.json.');
        }

        $this->config = $config;
    }

    public function isEnabled(): bool
    {
        return ! empty($this->config['enabled']) && ! empty($this->config['base_url']) && ! empty($this->config['token']);
    }

    public function getKodeDesa(): string
    {
        if (function_exists('identitas') && identitas() && ! empty(identitas()->kode_desa)) {
            return (string) identitas()->kode_desa;
        }

        $kodeDesa = DB::table('config')->value('kode_desa');
        if (! empty($kodeDesa)) {
            return (string) $kodeDesa;
        }

        return '';
    }

    /**
     * Tarik data keluarga & penduduk dari REST API Gudang Penduduk lalu upsert ke tabel lokal OpenSID.
     *
     * @return array{keluarga: int, penduduk: int, server_time: string}
     */
    public function pull(?string $updatedSince = null): array
    {
        $this->assertConfigured();

        $kodeDesa = $this->getKodeDesa();
        $configId = function_exists('identitas') && identitas() ? identitas()->id : 1;

        $query = array_filter([
            'kode_desa'     => $kodeDesa,
            'updated_since' => $updatedSince,
        ], static fn($v) => $v !== null && $v !== '');

        try {
            $kkResponse = $this->client()->get('/api/v1/keluarga', $query)->throw()->json();
            $kkRows     = $kkResponse['data'] ?? [];
            $syncedKk   = 0;

            foreach ($kkRows as $kk) {
                $noKk = trim((string) ($kk['no_kk'] ?? ''));
                if ($noKk === '') {
                    continue;
                }

                $idCluster = $this->ensureCluster($kk, $configId);
                $this->upsertKeluarga($kk, $idCluster, $configId);
                $syncedKk++;
            }

            $syncedPenduduk = 0;
            $serverTime     = date('Y-m-d H:i:s');
            $afterUpdatedAt = null;
            $afterId        = null;

            do {
                $pageQuery = array_filter([
                    'kode_desa'        => $kodeDesa,
                    'updated_since'    => $afterUpdatedAt === null ? ($updatedSince ?? ($this->config['last_sync_at'] ?? null)) : null,
                    'after_updated_at' => $afterUpdatedAt,
                    'after_id'         => $afterId,
                    'limit'            => 500,
                ], static fn ($v) => $v !== null && $v !== '');

                $pendudukResponse = $this->client()->get('/api/v1/penduduk', $pageQuery)->throw()->json();
                $pendudukRows     = $pendudukResponse['data'] ?? [];
                $serverTime       = (string) ($pendudukResponse['server_time'] ?? $serverTime);
                $hasMore          = ! empty($pendudukResponse['has_more']);
                $nextCursor       = $pendudukResponse['next_cursor'] ?? null;

                foreach ($pendudukRows as $row) {
                    $nik = trim((string) ($row['nik'] ?? ''));
                    if ($nik === '') {
                        continue;
                    }

                    $idCluster = $this->ensureCluster($row, $configId);
                    $idKk      = $this->resolveKeluargaId($row['no_kk'] ?? null, $configId);

                    $this->upsertPenduduk($row, $idCluster, $idKk, $configId);
                    $syncedPenduduk++;
                }

                $afterUpdatedAt = $nextCursor['updated_at'] ?? null;
                $afterId        = $nextCursor['id'] ?? null;
            } while ($hasMore && $afterUpdatedAt !== null);

            $this->saveLastSyncAt($serverTime);
            $this->sendSyncLog('pull', $syncedPenduduk, 'success', null, $serverTime);

            return [
                'keluarga'    => $syncedKk,
                'penduduk'    => $syncedPenduduk,
                'server_time' => $serverTime,
            ];
        } catch (\Throwable $e) {
            $this->sendSyncLog('pull', 0, 'failed', $e->getMessage());
            throw $e;
        }
    }

    /**
     * Kirim satu record penduduk dari OpenSID ke REST API Gudang Penduduk.
     */
    public function push(array $penduduk): array
    {
        $this->assertConfigured();

        $payload = [
            'nik'                  => $penduduk['nik'] ?? null,
            'no_kk'                => $penduduk['no_kk'] ?? null,
            'nama'                 => $penduduk['nama'] ?? null,
            'sex'                  => $this->toNullableInt($penduduk['sex'] ?? null),
            'tempatlahir'          => $penduduk['tempatlahir'] ?? null,
            'tanggallahir'         => $penduduk['tanggallahir'] ?? null,
            'agama_id'             => $this->toNullableInt($penduduk['agama_id'] ?? null),
            'pendidikan_kk_id'     => $this->toNullableInt($penduduk['pendidikan_kk_id'] ?? null),
            'pendidikan_sedang_id' => $this->toNullableInt($penduduk['pendidikan_sedang_id'] ?? null),
            'pekerjaan_id'         => $this->toNullableInt($penduduk['pekerjaan_id'] ?? null),
            'status_kawin'         => $this->toNullableInt($penduduk['status_kawin'] ?? null),
            'kk_level'             => $this->toIntDefault($penduduk['kk_level'] ?? null, 0),
            'warganegara_id'       => $this->toIntDefault($penduduk['warganegara_id'] ?? null, 1),
            'golongan_darah_id'    => $this->toNullableInt($penduduk['golongan_darah_id'] ?? null),
            'ayah_nik'             => $penduduk['ayah_nik'] ?? null,
            'nama_ayah'            => $penduduk['nama_ayah'] ?? null,
            'ibu_nik'              => $penduduk['ibu_nik'] ?? null,
            'nama_ibu'             => $penduduk['nama_ibu'] ?? null,
            'dusun'                => $penduduk['dusun'] ?? null,
            'rw'                   => $penduduk['rw'] ?? null,
            'rt'                   => $penduduk['rt'] ?? null,
            'alamat_sekarang'      => $penduduk['alamat_sekarang'] ?? null,
            'telepon'              => $penduduk['telepon'] ?? null,
            'email'                => $penduduk['email'] ?? null,
            'status'               => $this->toIntDefault($penduduk['status'] ?? null, 1),
            'status_dasar'         => $this->toIntDefault($penduduk['status_dasar'] ?? null, 1),
            'extra_data'           => $this->extractExtraData($penduduk),
            'source_desa'          => $this->getKodeDesa(),
        ];

        return $this->client()->post('/api/v1/penduduk/upsert', $payload)->throw()->json();
    }

    /**
     * Kirim satu penduduk berdasarkan ID lokal OpenSID (dipanggil otomatis saat insert/update).
     */
    public function pushById(int $id): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $row = DB::table('tweb_penduduk as p')
            ->leftJoin('tweb_keluarga as k', 'k.id', '=', 'p.id_kk')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'p.id_cluster')
            ->select(['p.*', 'k.no_kk', 'w.dusun', 'w.rw', 'w.rt'])
            ->where('p.id', $id)
            ->first();

        if (! $row) {
            return;
        }

        $data = (array) $row;
        if (empty($data['nik']) || empty($data['nama'])) {
            return;
        }

        $this->push($data);
    }

    /**
     * Kirim semua penduduk aktif dari tabel lokal tweb_penduduk ke Gudang Penduduk.
     */
    public function pushAll(): int
    {
        $this->assertConfigured();

        $pushed = 0;
        DB::table('tweb_penduduk as p')
            ->leftJoin('tweb_keluarga as k', 'k.id', '=', 'p.id_kk')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'p.id_cluster')
            ->select([
                'p.*',
                'k.no_kk',
                'w.dusun',
                'w.rw',
                'w.rt',
            ])
            ->orderBy('p.id')
            ->chunk(500, function ($rows) use (&$pushed): void {
                $items = [];
                foreach ($rows as $row) {
                    $data = (array) $row;
                    if (empty($data['nik']) || empty($data['nama'])) {
                        continue;
                    }
                    $items[] = $this->buildPayload($data);
                }

                if (! empty($items)) {
                    $res = $this->client()->post('/api/v1/penduduk/bulk-upsert', ['items' => $items])->throw()->json();
                    $pushed += (int) ($res['total'] ?? count($items));
                }
            });

        $this->sendSyncLog('push', $pushed, 'success');

        return $pushed;
    }

    /**
     * Jalankan auto-sync harian sesuai jadwal di gudang_penduduk.json.
     */
    public function runAutoSync(bool $force = false): array
    {
        if (! $this->isEnabled() || empty($this->config['auto_sync_enabled'])) {
            return ['ran' => false, 'reason' => 'Auto-sync nonaktif'];
        }

        $today      = date('Y-m-d');
        $targetHour = substr((string) ($this->config['auto_sync_time'] ?? '01:00'), 0, 2);

        if (! $force) {
            if (($this->config['last_auto_sync_date'] ?? '') === $today) {
                return ['ran' => false, 'reason' => 'Sudah dijalankan hari ini'];
            }
            if (date('H') !== $targetHour) {
                return ['ran' => false, 'reason' => "Belum waktunya (target jam {$targetHour}:00)"];
            }
        }

        $results = [
            'penduduk'        => $this->pushAll(),
            'identitas-desa'  => $this->pushModul('identitas-desa'),
            'program-bantuan' => $this->pushModul('program-bantuan'),
            'pembangunan'     => $this->pushModul('pembangunan'),
            'laporan-apbdes'  => $this->pushModul('laporan-apbdes'),
            'artikel'         => $this->pushModul('artikel'),
        ];

        $this->config['last_auto_sync_date'] = $today;
        $json = json_encode($this->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false && is_file($this->jsonConfigFile)) {
            @file_put_contents($this->jsonConfigFile, $json . PHP_EOL);
        }

        return ['ran' => true, 'results' => $results];
    }

    /**
     * Ambil 1 record modul dari DataHub berdasarkan record_key.
     */
    public function getModulRecord(string $modul, string $recordKey): ?array
    {
        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $res  = $this->client()->get("/api/v1/modul/{$modul}")->throw()->json();
            $rows = $res['data'] ?? [];
            foreach ($rows as $row) {
                if ((string) ($row['record_key'] ?? '') === $recordKey) {
                    $payload = $row['payload'] ?? [];
                    if (is_string($payload)) {
                        $payload = json_decode($payload, true) ?: [];
                    }
                    return is_array($payload) ? $payload : null;
                }
            }
        } catch (\Throwable $e) {
            // Abaikan jika DataHub belum terjangkau saat buka form
        }

        return null;
    }

    /**
     * Simpan 1 record modul langsung ke DataHub (tanpa mengubah DB OpenSID).
     */
    public function pushModulRecord(string $modul, string $recordKey, array $payload): void
    {
        $this->assertConfigured();
        $this->client()->post("/api/v1/modul/{$modul}/bulk-upsert", [
            'items' => [
                [
                    'record_key' => $recordKey,
                    'payload'    => $payload,
                ],
            ],
        ])->throw();
    }

    /**
     * Kirim data modul lain (identitas-desa, program-bantuan, pembangunan, laporan-apbdes) ke DataHub.
     */
    public function pushModul(string $modul): int
    {
        $this->assertConfigured();

        $tableMap = [
            'identitas-desa'  => 'config',
            'program-bantuan' => 'program',
            'pembangunan'     => 'pembangunan',
            'laporan-apbdes'  => 'laporan_sinkronisasi',
            'artikel'         => 'artikel',
        ];

        if (! isset($tableMap[$modul])) {
            throw new RuntimeException("Modul '{$modul}' tidak dikenali.");
        }

        $table = $tableMap[$modul];
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            return 0;
        }

        $query = DB::table($table);
        if ($modul === 'laporan-apbdes' && DB::getSchemaBuilder()->hasColumn($table, 'tipe')) {
            $query->where('tipe', 'laporan_apbdes');
        }

        $pushed = 0;
        $query
            ->orderBy('id')
            ->chunk(500, function ($rows) use ($modul, &$pushed): void {
                $items = [];
                foreach ($rows as $row) {
                    $data = (array) $row;
                    $key  = (string) ($data['id'] ?? $data['kode_desa'] ?? md5(json_encode($data)));
                    $items[] = [
                        'record_key' => $key,
                        'payload'    => $data,
                    ];
                }

                if (! empty($items)) {
                    $res = $this->client()->post("/api/v1/modul/{$modul}/bulk-upsert", ['items' => $items])->throw()->json();
                    $pushed += (int) ($res['total'] ?? count($items));
                }
            });

        $this->sendSyncLog('push', $pushed, 'success');

        return $pushed;
    }

    private function buildPayload(array $penduduk): array
    {
        return [
            'nik'                  => $penduduk['nik'] ?? null,
            'no_kk'                => $penduduk['no_kk'] ?? null,
            'nama'                 => $penduduk['nama'] ?? null,
            'sex'                  => $this->toNullableInt($penduduk['sex'] ?? null),
            'tempatlahir'          => $penduduk['tempatlahir'] ?? null,
            'tanggallahir'         => $penduduk['tanggallahir'] ?? null,
            'agama_id'             => $this->toNullableInt($penduduk['agama_id'] ?? null),
            'pendidikan_kk_id'     => $this->toNullableInt($penduduk['pendidikan_kk_id'] ?? null),
            'pendidikan_sedang_id' => $this->toNullableInt($penduduk['pendidikan_sedang_id'] ?? null),
            'pekerjaan_id'         => $this->toNullableInt($penduduk['pekerjaan_id'] ?? null),
            'status_kawin'         => $this->toNullableInt($penduduk['status_kawin'] ?? null),
            'kk_level'             => $this->toIntDefault($penduduk['kk_level'] ?? null, 0),
            'warganegara_id'       => $this->toIntDefault($penduduk['warganegara_id'] ?? null, 1),
            'golongan_darah_id'    => $this->toNullableInt($penduduk['golongan_darah_id'] ?? null),
            'ayah_nik'             => $penduduk['ayah_nik'] ?? null,
            'nama_ayah'            => $penduduk['nama_ayah'] ?? null,
            'ibu_nik'              => $penduduk['ibu_nik'] ?? null,
            'nama_ibu'             => $penduduk['nama_ibu'] ?? null,
            'dusun'                => $penduduk['dusun'] ?? null,
            'rw'                   => $penduduk['rw'] ?? null,
            'rt'                   => $penduduk['rt'] ?? null,
            'alamat_sekarang'      => $penduduk['alamat_sekarang'] ?? null,
            'telepon'              => $penduduk['telepon'] ?? null,
            'email'                => $penduduk['email'] ?? null,
            'status'               => $this->toIntDefault($penduduk['status'] ?? null, 1),
            'status_dasar'         => $this->toIntDefault($penduduk['status_dasar'] ?? null, 1),
            'extra_data'           => $this->extractExtraData($penduduk),
            'source_desa'          => $this->getKodeDesa(),
        ];
    }

    private function saveLastSyncAt(string $serverTime): void
    {
        if (! is_file($this->jsonConfigFile)) {
            return;
        }
        $this->config['last_sync_at'] = $serverTime;
        $json = json_encode($this->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            @file_put_contents($this->jsonConfigFile, $json . PHP_EOL);
        }
    }

    private function upsertKeluarga(array $kk, ?int $idCluster, int $configId): void
    {
        $noKk = trim((string) $kk['no_kk']);
        $data = [
            'id_cluster' => $idCluster,
            'alamat'     => $kk['alamat'] ?? null,
            'tgl_daftar' => $this->toDateTime($kk['tgl_daftar'] ?? null) ?? date('Y-m-d H:i:s'),
            'config_id'  => $configId,
        ];

        $existing = DB::table('tweb_keluarga')
            ->where('no_kk', $noKk)
            ->where('config_id', $configId)
            ->first();

        if ($existing) {
            DB::table('tweb_keluarga')->where('id', $existing->id)->update($data);
        } else {
            $data['no_kk'] = $noKk;
            DB::table('tweb_keluarga')->insert($data);
        }
    }

    private function upsertPenduduk(array $row, ?int $idCluster, ?int $idKk, int $configId): void
    {
        $nik = trim((string) $row['nik']);

        // Pastikan nilai integer valid (bukan '') agar lolos MySQL strict mode
        $data = [
            'nama'                 => $row['nama'] ?? '',
            'id_kk'                => $idKk,
            'kk_level'             => $this->toIntDefault($row['kk_level'] ?? null, 0),
            'sex'                  => $this->toIntDefault($row['sex'] ?? null, 1),
            'tempatlahir'          => $row['tempatlahir'] ?? '',
            'tanggallahir'         => $this->toDate($row['tanggallahir'] ?? null),
            'agama_id'             => $this->toNullableInt($row['agama_id'] ?? null),
            'pendidikan_kk_id'     => $this->toNullableInt($row['pendidikan_kk_id'] ?? null),
            'pendidikan_sedang_id' => $this->toNullableInt($row['pendidikan_sedang_id'] ?? null),
            'pekerjaan_id'         => $this->toNullableInt($row['pekerjaan_id'] ?? null),
            'status_kawin'         => $this->toNullableInt($row['status_kawin'] ?? null),
            'warganegara_id'       => $this->toIntDefault($row['warganegara_id'] ?? null, 1),
            'golongan_darah_id'    => $this->toNullableInt($row['golongan_darah_id'] ?? null),
            'ayah_nik'             => $row['ayah_nik'] ?? null,
            'nama_ayah'            => $row['nama_ayah'] ?? '',
            'ibu_nik'              => $row['ibu_nik'] ?? null,
            'nama_ibu'             => $row['nama_ibu'] ?? '',
            'id_cluster'           => $idCluster,
            'alamat_sekarang'      => $row['alamat_sekarang'] ?? null,
            'telepon'              => $row['telepon'] ?? null,
            'email'                => $row['email'] ?? null,
            'status'               => $this->toIntDefault($row['status'] ?? null, 1),
            'status_dasar'         => $this->toIntDefault($row['status_dasar'] ?? null, 1),
            'updated_at'           => date('Y-m-d H:i:s'),
            'config_id'            => $configId,
        ];

        $extra = $row['extra_data'] ?? null;
        if (is_string($extra)) {
            $extra = json_decode($extra, true);
        }
        if (is_array($extra)) {
            foreach ($this->extraFields() as $field) {
                if (array_key_exists($field, $extra)) {
                    $data[$field] = $extra[$field];
                }
            }
        }

        $existing = DB::table('tweb_penduduk')
            ->where('nik', $nik)
            ->where('config_id', $configId)
            ->first();

        // Hindari duplicate entry pada unique key (config_id, email)
        if (! empty($data['email'])) {
            $emailQuery = DB::table('tweb_penduduk')
                ->where('config_id', $configId)
                ->where('email', $data['email']);

            if ($existing) {
                $emailQuery->where('id', '!=', $existing->id);
            }

            if ($emailQuery->exists()) {
                $data['email'] = null;
            }
        }

        if ($existing) {
            DB::table('tweb_penduduk')->where('id', $existing->id)->update($data);
        } else {
            $data['nik']        = $nik;
            $data['created_at'] = date('Y-m-d H:i:s');
            DB::table('tweb_penduduk')->insert($data);
        }
    }

    private function ensureCluster(array $row, int $configId): ?int
    {
        $dusun = trim((string) ($row['dusun'] ?? ''));
        $rw    = trim((string) ($row['rw'] ?? ''));
        $rt    = trim((string) ($row['rt'] ?? ''));

        if ($dusun === '' && $rw === '' && $rt === '') {
            return null;
        }

        $dusun = $dusun !== '' ? $dusun : '-';
        $rw    = $rw !== '' ? $rw : '0';
        $rt    = $rt !== '' ? $rt : '0';

        $existing = DB::table('tweb_wil_clusterdesa')
            ->where('config_id', $configId)
            ->where('dusun', $dusun)
            ->where('rw', $rw)
            ->where('rt', $rt)
            ->first();

        if ($existing) {
            return (int) $existing->id;
        }

        return (int) DB::table('tweb_wil_clusterdesa')->insertGetId([
            'config_id' => $configId,
            'dusun'     => $dusun,
            'rw'        => $rw,
            'rt'        => $rt,
        ]);
    }

    private function resolveKeluargaId(?string $noKk, int $configId): ?int
    {
        $noKk = trim((string) $noKk);
        if ($noKk === '') {
            return null;
        }

        $existing = DB::table('tweb_keluarga')
            ->where('no_kk', $noKk)
            ->where('config_id', $configId)
            ->first();

        return $existing ? (int) $existing->id : null;
    }

    private function sendSyncLog(string $direction, int $total, string $status, ?string $error = null, ?string $lastSyncAt = null): void
    {
        try {
            $this->client()->post('/api/v1/sync-logs', [
                'kode_desa'     => $this->getKodeDesa(),
                'direction'     => $direction,
                'total_synced'  => $total,
                'status'        => $status,
                'error_message' => $error,
                'last_sync_at'  => $lastSyncAt ?? date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Jangan gagalkan proses utama hanya karena log gagal terkirim
        }
    }

    private function client()
    {
        return Http::baseUrl(rtrim((string) $this->config['base_url'], '/'))
            ->withToken((string) $this->config['token'])
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 15));
    }

    private function assertConfigured(): void
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('Konfigurasi Gudang Penduduk belum aktif. Salin desa/config/gudang_penduduk.example.php menjadi desa/config/gudang_penduduk.php.');
        }
    }

    private function toNullableInt($val): ?int
    {
        if ($val === null || $val === '') {
            return null;
        }

        return is_numeric($val) ? (int) $val : null;
    }

    private function toIntDefault($val, int $default): int
    {
        $int = $this->toNullableInt($val);
        return $int === null ? $default : $int;
    }

    private function toDate($val): ?string
    {
        if (empty($val)) {
            return null;
        }

        $ts = strtotime((string) $val);
        return $ts === false ? null : date('Y-m-d', $ts);
    }

    private function toDateTime($val): ?string
    {
        if (empty($val)) {
            return null;
        }

        $ts = strtotime((string) $val);
        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
    }

    private function extraFields(): array
    {
        return [
            'ktp_el', 'status_rekam', 'tag_id_card', 'tempat_cetak_ktp', 'tanggal_cetak_ktp',
            'akta_lahir', 'waktu_lahir', 'tempat_dilahirkan', 'jenis_kelahiran', 'kelahiran_anak_ke',
            'penolong_kelahiran', 'berat_lahir', 'panjang_lahir', 'pekerja_migran', 'adat', 'suku', 'marga',
            'dokumen_pasport', 'tanggal_akhir_paspor', 'dokumen_kitas', 'negara_asal', 'alamat_sebelumnya',
            'telegram', 'hubung_warga', 'cacat_id', 'sakit_menahun_id', 'hamil', 'id_asuransi', 'no_asuransi',
            'status_asuransi', 'bpjs_ketenagakerjaan', 'bahasa_id', 'ket', 'tanggalperkawinan',
            'tanggalperceraian', 'cara_kb_id', 'akta_perkawinan', 'akta_perceraian', 'no_kk_sebelumnya',
            'foto',
        ];
    }

    private function extractExtraData(array $penduduk): array
    {
        $extra = [];
        foreach ($this->extraFields() as $field) {
            if (array_key_exists($field, $penduduk)) {
                $extra[$field] = $penduduk[$field];
            }
        }
        return $extra;
    }
}
