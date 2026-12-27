# Skema & Alur Integrasi SadaJabar (OpenSID ↔ DataHub ↔ SadaJabar)

Dokumen ini menjelaskan arsitektur, alur data, struktur penyimpanan, dan konfigurasi integrasi **SadaJabar** (Data Keluarga & Data Individu) tanpa mengubah database standar OpenSID.

---

## 1. Arsitektur Hub-and-Spoke

```text
[OpenSID Desa (280 Desa)] ◄──(Draft / Final)──► [DataHub Kabupaten] ◄──(Final Only)──► [API SadaJabar (Jabar)]
```

- **Database OpenSID tetap 100% standar** (0 tabel baru di OpenSID).
- **DataHub (`gudang-penduduk-api`)** berperan sebagai penyangga (*cache* & *gateway* tunggal) di tabel `master_modul_data`.

---

## 2. Alur Data

### A. SadaJabar Data Keluarga (`/keluarga` → Aksi `SadaJabar`)
1. **Buka Form:** OpenSID membaca data KK (`tweb_keluarga`, `tweb_wil_clusterdesa`, `config`) + draft/data terakhir dari DataHub (`GET /api/v1/modul/sadajabar-keluarga`).
2. **Pengisian Wizard (4 Blok):**
   - **Blok 1 (`I`):** `KETERANGAN TEMPAT` (10 pertanyaan, termasuk select berjenjang Kabupaten → Kecamatan → Desa dari `assets/sadajabar_wilayah.json`).
   - **Blok 2 (`II`):** `PERUMAHAN` (15 pertanyaan, termasuk GPS & Peta Leaflet + URL/Upload Foto).
   - **Blok 3 (`VII`):** `ASET` (32 pertanyaan).
   - **Blok 4 (`VIII`):** `PROGRAM PERLINDUNGAN SOSIAL` (`rutilahu`, `jabar_caang`, catatan).
3. **Simpan Draft:** Disimpan ke DataHub dengan `status: "draft"` (`record_key = no_kk`). Belum diteruskan ke SadaJabar.
4. **Simpan & Kirim Final:** Disimpan ke DataHub dengan `status: "final"`, lalu DataHub otomatis meneruskan ke API SadaJabar melalui `src/services/sadajabar.js` (jika `SADAJABAR_ENABLED=true`).

### B. SadaJabar Data Individu (`/penduduk` → Aksi `SadaJabar`)
1. **Buka Form:** OpenSID membaca data penduduk (`tweb_penduduk`, `tweb_keluarga`, `tweb_wil_clusterdesa`, `config`) + draft/data terakhir dari DataHub (`GET /api/v1/modul/sadajabar-individu`).
2. **Pengisian Wizard (8 Blok, 115 Pertanyaan dari `assets/sadajabar_individu_schema.json`):**
   - `III` Kependudukan (auto-fill NIK `readOnly`, No KK, Nama, No HP, Email, TTL, Nama Ibu, Wilayah)
   - `IV` Pendidikan
   - `V` Ketenagakerjaan
   - `VI` Umum
   - `VIII` Program Perlindungan Sosial
   - `IX` Keluarga Berencana
   - `X` Penggunaan Internet
   - `XI` Intervensi
3. **Simpan Draft / Final:** Disimpan ke DataHub (`record_key = nik`). Jika `status: "final"`, DataHub meneruskan ke API SadaJabar.

---

## 3. Struktur Penyimpanan di DataHub (`master_modul_data`)

| Kolom | Keterangan |
| :--- | :--- |
| `kode_desa` | Kode desa 10 digit dari token `api_clients` |
| `modul` | `sadajabar-keluarga` atau `sadajabar-individu` |
| `record_key` | `no_kk` (untuk KK) atau `nik` (untuk Individu) |
| `payload` | JSON seluruh jawaban wizard beserta `status` (`draft` / `final`) |
| `updated_at` | Waktu pembaruan terakhir (WIB) |

---

## 4. Konfigurasi di DataHub (`gudang-penduduk-api/.env`)

```env
SADAJABAR_ENABLED=false
SADAJABAR_BASE_URL=https://api.sadajabar.jabarprov.go.id
SADAJABAR_TOKEN=isi_token_resmi_sadajabar
```

---

## 5. Pembaruan Referensi Pertanyaan

- **Individu:** Ganti `sadajabarref/pertanyaanindividu.txt` lalu regenerate `assets/sadajabar_individu_schema.json`.
- **Wilayah & Definisi KK:** Regenerate `assets/sadajabar_wilayah.json` & `assets/sadajabar_kk_definitions.json` dari `sadajabarref/pertanyaankk.txt`.
