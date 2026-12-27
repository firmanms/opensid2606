# Gudang Penduduk REST API (Node.js)

REST API *Single Source of Truth* untuk sinkronisasi data penduduk ke OpenSID sesuai [skema_ambil_penduduk.md](../skema_ambil_penduduk.md).

## 1. Import Database
Import file `sql/schema.sql` ke MySQL/MariaDB (Laragon/HeidiSQL/phpMyAdmin):
```sql
SOURCE sql/schema.sql;
```
Data seed otomatis membuat:
- Database: `gudang_penduduk`
- Kode Desa: `3201012002` (Desa Cikancung)
- API Token (plain): `dev-token-cikancung-2026`
- 1 wilayah contoh, 1 KK contoh, 1 penduduk contoh.

## 2. Install & Jalankan Server
Di folder `gudang-penduduk-api`:
```powershell
npm.cmd install
npm.cmd start
```
*(Gunakan `npm.cmd` jika PowerShell memblokir `npm.ps1`.)*

Server berjalan di `http://127.0.0.1:3001`.

## 3. Contoh Test API (PowerShell)
```powershell
# Health check
Invoke-RestMethod http://127.0.0.1:3001/health

# Ambil data penduduk
$headers = @{ Authorization = "Bearer dev-token-cikancung-2026" }
Invoke-RestMethod -Uri "http://127.0.0.1:3001/api/v1/penduduk?kode_desa=3201012002" -Headers $headers

# Upsert penduduk baru
$body = @{
  nik = "3204250101990002"
  no_kk = "3204250101200001"
  nama = "BUDI SANTOSO"
  sex = 1
  tempatlahir = "BANDUNG"
  tanggallahir = "1999-01-01"
  agama_id = 1
  pendidikan_kk_id = 1
  pendidikan_sedang_id = 18
  pekerjaan_id = 1
  status_kawin = 1
  kk_level = 4
  dusun = "Babakan"
  rw = "01"
  rt = "01"
  alamat_sekarang = "Kp. Babakan RT 01/01"
  source_desa = "3201012002"
} | ConvertTo-Json

Invoke-RestMethod -Method Post -Uri "http://127.0.0.1:3001/api/v1/penduduk/upsert" -Headers $headers -ContentType "application/json" -Body $body
```

## 4. Test dari OpenSID
1. Salin `desa/config/gudang_penduduk.example.php` menjadi `desa/config/gudang_penduduk.php`.
2. Buka menu **Kependudukan > Penduduk** di OpenSID.
3. Klik tombol **Sinkron Gudang**.

## Admin Gudang

Atur ADMIN_USERNAME dan ADMIN_PASSWORD (minimal 12 karakter acak) di .env lalu jalankan ulang server.
Buka http://127.0.0.1:3001/admin/ dan jawab CAPTCHA hitung yang berlaku dua menit.
Sesi berlaku 30 menit dan berakhir saat server dimulai ulang.

Isi kode desa 10 digit dan nama desa, lalu klik **Tambah Desa & Generate Token**.
Salin token sebelum menutup dialog dan gunakan sebagai token pada konfigurasi Gudang di OpenSID desa terkait.
Database hanya menyimpan hash token. Pendaftaran ini membuat akun API tanpa menambah data wilayah atau penduduk.
Untuk akses jarak jauh gunakan HTTPS dan pastikan .env tidak dapat diakses melalui web.
