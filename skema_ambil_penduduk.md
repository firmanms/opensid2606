# Skema Gudang Data Penduduk & Sinkronisasi OpenSID

Dokumen ini menjelaskan arsitektur, skema database, endpoint API, dan alur sinkronisasi agar OpenSID dapat mengambil data penduduk dari **1 sumber kebenaran (*Single Source of Truth*)**.

---

## 1. Arsitektur

Untuk OpenSID, pendekatan paling aman adalah **sinkronisasi (sync/mirror) dari API ke tabel lokal `tweb_penduduk`**, bukan mengganti seluruh query OpenSID menjadi HTTP call ke API. Alasannya, hampir seluruh modul OpenSID (Layanan Surat, Statistik, Keluarga, Bantuan, Calon Pemilih, dsb.) melakukan `JOIN` SQL langsung ke `tweb_penduduk`.

```text
[Gudang Data Penduduk (Master DB)]
            │
        REST API (Auth Token / API Key)
      ┌─────┴──────────┐
[OpenSID Desa A]  [OpenSID Desa B]  [Aplikasi Lain]
 (tweb_penduduk)   (tweb_penduduk)
```

- **Tarik data (Pull):** Cron job atau tombol *Sinkronisasi* di OpenSID memanggil API dengan filter `updated_since`, lalu melakukan *upsert* ke `tweb_penduduk` berdasarkan `nik`.
- **Kirim perubahan (Push):** Jika ada input/edit penduduk di OpenSID, kirim balik ke API Gudang Data agar tetap 1 sumber.

---

## 2. Skema Database Gudang Penduduk (MySQL/MariaDB)

Gunakan **kode referensi standar OpenSID / Dukcapil** (mis. `sex`, `agama_id`, `pekerjaan_id`, `pendidikan_kk_id`, `status_kawin`, `kk_level`) supaya tidak perlu *mapping* ulang.

```sql
-- 1. Master Wilayah (Dusun / RW / RT per Desa)
CREATE TABLE master_wilayah (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_wilayah VARCHAR(32) NOT NULL UNIQUE,
    kode_desa VARCHAR(16) NOT NULL,
    dusun VARCHAR(100) NULL,
    rw VARCHAR(10) NULL,
    rt VARCHAR(10) NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_wilayah_desa (kode_desa)
);

-- 2. Master Keluarga (KK)
CREATE TABLE master_keluarga (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_kk CHAR(16) NOT NULL UNIQUE,
    nik_kepala CHAR(16) NULL,
    id_wilayah BIGINT UNSIGNED NULL,
    alamat TEXT NULL,
    tgl_daftar DATE NULL,
    source_desa VARCHAR(16) NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    CONSTRAINT fk_keluarga_wilayah FOREIGN KEY (id_wilayah) REFERENCES master_wilayah(id)
);

-- 3. Master Penduduk (Single Source of Truth)
CREATE TABLE master_penduduk (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nik CHAR(16) NOT NULL UNIQUE,
    no_kk CHAR(16) NULL,
    nama VARCHAR(150) NOT NULL,
    sex TINYINT UNSIGNED NULL,
    tempatlahir VARCHAR(100) NULL,
    tanggallahir DATE NULL,
    agama_id TINYINT UNSIGNED NULL,
    pendidikan_kk_id TINYINT UNSIGNED NULL,
    pendidikan_sedang_id TINYINT UNSIGNED NULL,
    pekerjaan_id SMALLINT UNSIGNED NULL,
    status_kawin TINYINT UNSIGNED NULL,
    kk_level TINYINT UNSIGNED NULL,
    warganegara_id TINYINT UNSIGNED NULL DEFAULT 1,
    golongan_darah_id TINYINT UNSIGNED NULL,
    ayah_nik CHAR(16) NULL,
    nama_ayah VARCHAR(150) NULL,
    ibu_nik CHAR(16) NULL,
    nama_ibu VARCHAR(150) NULL,
    id_wilayah BIGINT UNSIGNED NULL,
    alamat_sekarang TEXT NULL,
    telepon VARCHAR(32) NULL,
    email VARCHAR(150) NULL,
    status TINYINT UNSIGNED NULL DEFAULT 1,        -- 1: Tetap, 2: Tidak Tetap
    status_dasar TINYINT UNSIGNED NULL DEFAULT 1,  -- 1: Hidup, 2: Mati, 3: Pindah, 4: Hilang
    source_desa VARCHAR(16) NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    INDEX idx_penduduk_updated (updated_at),
    INDEX idx_penduduk_kk (no_kk),
    INDEX idx_penduduk_desa (source_desa),
    CONSTRAINT fk_penduduk_keluarga FOREIGN KEY (no_kk) REFERENCES master_keluarga(no_kk),
    CONSTRAINT fk_penduduk_wilayah FOREIGN KEY (id_wilayah) REFERENCES master_wilayah(id)
);

-- 4. Riwayat Mutasi / Peristiwa Penduduk
CREATE TABLE master_penduduk_mutasi (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nik CHAR(16) NOT NULL,
    jenis_peristiwa ENUM('lahir', 'mati', 'pindah', 'datang', 'update') NOT NULL,
    kode_desa VARCHAR(16) NULL,
    tanggal_peristiwa DATE NULL,
    catatan TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mutasi_nik (nik)
);

-- 5. Klien API per Desa
CREATE TABLE api_clients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_desa VARCHAR(16) NOT NULL UNIQUE,
    nama_desa VARCHAR(150) NOT NULL,
    api_token_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- 6. Log Sinkronisasi
CREATE TABLE sync_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_desa VARCHAR(16) NOT NULL,
    direction ENUM('pull', 'push') NOT NULL,
    last_sync_at TIMESTAMP NULL,
    total_synced INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('success', 'failed') NOT NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sync_desa (kode_desa)
);
```

---

## 3. Endpoint API Minimal

| Method | Endpoint | Fungsi |
| :--- | :--- | :--- |
| `GET` | `/api/v1/penduduk?kode_desa=...&updated_since=...` | Ambil perubahan data terbaru (*incremental sync*) |
| `GET` | `/api/v1/penduduk/{nik}` | Cek detail 1 penduduk |
| `POST` | `/api/v1/penduduk/upsert` | Kirim penduduk baru/perubahan dari OpenSID ke Gudang Data |
| `GET` | `/api/v1/keluarga?kode_desa=...&updated_since=...` | Sinkronisasi data KK (`tweb_keluarga`) |

---

## 4. Alur Sinkronisasi (OpenSID ↔ Gudang Data)

1. **Initial Sync:** Tarik seluruh `master_wilayah`, `master_keluarga`, dan `master_penduduk` untuk `kode_desa` terkait, lalu masukkan ke `tweb_wil_clusterdesa`, `tweb_keluarga`, dan `tweb_penduduk`.
2. **Incremental Pull (terjadwal / manual):**
   - Ambil `last_sync_at` terakhir dari `sync_logs`.
   - Panggil `GET /api/v1/penduduk?kode_desa=...&updated_since={last_sync_at}`.
   - Lakukan *upsert* berdasarkan `nik`.
   - Pastikan nilai integer seperti `kk_level` diisi angka valid (bukan `''`) agar tidak gagal di MySQL strict mode.
3. **Push Perubahan:**
   - Saat data penduduk ditambah/diubah di OpenSID, kirim payload ke `POST /api/v1/penduduk/upsert`.
   - Gudang Data menaikkan `version` dan memperbarui `updated_at`.
4. **Penanganan Konflik:**
   - Gunakan `version` atau bandingkan `updated_at` terbaru (*last-write-wins*) sebelum menimpa data.
