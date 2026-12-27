require('dotenv').config();
const pool = require('../db');
const { encrypt, blindIndex } = require('../utils/crypto');

async function main() {
  // 1. Enkripsi master_penduduk dulu & kosongkan plaintext nik & no_kk
  //    (menghindari error FK jika fk_penduduk_keluarga masih ada)
  const [pRows] = await pool.execute(
    'SELECT id, nik, no_kk, nik_encrypted, nik_hash, no_kk_encrypted, no_kk_hash FROM master_penduduk WHERE nik IS NOT NULL OR no_kk IS NOT NULL'
  );
  for (const row of pRows) {
    const nikEnc = row.nik_encrypted || (row.nik ? encrypt(row.nik) : null);
    const nikHash = row.nik_hash || (row.nik ? blindIndex(row.nik) : null);
    const kkEnc = row.no_kk_encrypted || (row.no_kk ? encrypt(row.no_kk) : null);
    const kkHash = row.no_kk_hash || (row.no_kk ? blindIndex(row.no_kk) : null);

    await pool.execute(
      `UPDATE master_penduduk
       SET nik = NULL, no_kk = NULL,
           nik_encrypted = ?, nik_hash = ?,
           no_kk_encrypted = ?, no_kk_hash = ?
       WHERE id = ?`,
      [nikEnc, nikHash, kkEnc, kkHash, row.id]
    );
  }
  console.log(`master_penduduk terenkripsi & plaintext dikosongkan: ${pRows.length} baris`);

  // 2. Enkripsi master_keluarga dan kosongkan plaintext no_kk
  const [kkRows] = await pool.execute(
    'SELECT id, no_kk, no_kk_encrypted, no_kk_hash FROM master_keluarga WHERE no_kk IS NOT NULL'
  );
  for (const row of kkRows) {
    const encrypted = row.no_kk_encrypted || encrypt(row.no_kk);
    const hash = row.no_kk_hash || blindIndex(row.no_kk);
    await pool.execute(
      'UPDATE master_keluarga SET no_kk = NULL, no_kk_encrypted = ?, no_kk_hash = ? WHERE id = ?',
      [encrypted, hash, row.id]
    );
  }
  console.log(`master_keluarga terenkripsi & plaintext dikosongkan: ${kkRows.length} baris`);

  await pool.end();
}

main().catch((err) => {
  console.error('Migrasi enkripsi gagal:', err);
  process.exit(1);
});
