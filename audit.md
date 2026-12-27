# Laporan Audit Keamanan — Gudang Data Penduduk & Integrasi OpenSID

**Tanggal Audit:** 2026-12-27  
**Cakupan:** `gudang-penduduk-api/` (Node.js REST API & Admin Dashboard) serta `app/Services/GudangPendudukService.php` (OpenSID).

---

## 1. Ringkasan Temuan & Status Perbaikan

| No | Temuan | Tingkat | Status | Lokasi |
| :--- | :--- | :---: | :---: | :--- |
| 1 | Broken Object Level Authorization (BOLA / IDOR) pada `kode_desa` / `source_desa` | **Tinggi** | **Diperbaiki** | `src/routes/penduduk.js`, `keluarga.js`, `sync.js` |
| 2 | Konfigurasi CORS terbuka (`*`) | **Sedang** | **Diperbaiki** | `src/server.js` |
| 3 | Tidak ada Rate Limiting pada `/api/v1/*` | **Sedang** | **Diperbaiki** | `src/server.js` |
| 4 | `trust proxy` belum diaktifkan untuk cookie `secure` di balik reverse proxy | **Sedang** | **Diperbaiki** | `src/server.js` |
| 5 | Sebagian PII (`ayah_nik`, `ibu_nik`, `telepon`, `email`, `extra_data`) masih plaintext | **Sedang** | Rekomendasi | `src/routes/penduduk.js` |
| 6 | Belum ada tabel `admin_audit_logs` untuk aksi admin | **Rendah** | Rekomendasi | `src/routes/admin.js` |

---

## 2. Detail Perbaikan yang Sudah Diterapkan

1. **Pencegahan BOLA / IDOR (`403 Forbidden`)**
   - `GET /api/v1/penduduk`, `GET /api/v1/penduduk/:nik`, `POST /api/v1/penduduk/upsert`, `GET /api/v1/keluarga`, dan `GET/POST /api/v1/sync-logs` kini **selalu mengikat akses ke `req.apiClient.kode_desa`** dari token yang terautentikasi.
   - Jika klien mengirim `kode_desa` atau `source_desa` yang berbeda dengan miliknya, server langsung menolak dengan HTTP `403`.

2. **Pembatasan CORS**
   - `app.use(cors())` wildcard diganti dengan whitelist `CORS_ORIGIN` dari `.env` (kosong = hanya izinkan request *server-to-server* tanpa `Origin` header).

3. **Rate Limiting `/api/v1/*`**
   - Ditambahkan `apiRateLimiter` (maksimal **120 request/menit** per IP) sebelum `authMiddleware` untuk mencegah *brute-force* dan *DoS*.

4. **Reverse Proxy (`trust proxy`)**
   - `app.set('trust proxy', 1)` ditambahkan di `server.js` agar `req.secure` akurat saat dijalankan di belakang Nginx/Apache HTTPS.

---

## 3. Rekomendasi Lanjutan (Produksi)

- **Wajibkan HTTPS (TLS)** untuk seluruh komunikasi antara OpenSID dan `gudang-penduduk-api`.
- **Enkripsi PII tambahan** (`ayah_nik`, `ibu_nik`, `extra_data`) dengan `encrypt()` AES-256-GCM jika kebijakan privasi mewajibkan seluruh PII terenkripsi *at-rest*.
- **Tambahkan `admin_audit_logs`** untuk mencatat aktivitas admin (ubah desa, buat ulang token, hapus desa, lihat data penduduk).

---

## 4. Hasil Verifikasi Sintaks

Seluruh file yang diubah lolos pemeriksaan sintaks:
- `node --check gudang-penduduk-api/src/server.js` — OK
- `node --check gudang-penduduk-api/src/routes/penduduk.js` — OK
- `node --check gudang-penduduk-api/src/routes/keluarga.js` — OK
- `node --check gudang-penduduk-api/src/routes/sync.js` — OK
- `node --check gudang-penduduk-api/src/routes/admin.js` — OK
- `php -l app/Services/GudangPendudukService.php` — No syntax errors detected
