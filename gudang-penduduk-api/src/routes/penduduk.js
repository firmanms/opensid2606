const express = require('express');
const pool = require('../db');
const { encrypt, decrypt, blindIndex } = require('../utils/crypto');

const router = express.Router();

function formatPendudukRow(row) {
  const out = { ...row };
  if (out.nik_encrypted) {
    out.nik = decrypt(out.nik_encrypted);
  }
  if (out.no_kk_encrypted) {
    out.no_kk = decrypt(out.no_kk_encrypted);
  }
  delete out.nik_encrypted;
  delete out.nik_hash;
  delete out.no_kk_encrypted;
  delete out.no_kk_hash;
  return out;
}

function toNullableInt(val) {
  if (val === undefined || val === null || val === '') return null;
  const num = Number(val);
  return Number.isFinite(num) ? Math.trunc(num) : null;
}

function toIntDefault(val, fallback) {
  const num = toNullableInt(val);
  return num === null ? fallback : num;
}

function toNullableString(val) {
  if (val === undefined || val === null) return null;
  const s = String(val).trim();
  return s === '' ? null : s;
}

// GET /api/v1/penduduk?updated_since=...&after_updated_at=...&after_id=...&limit=500
router.get('/', async (req, res) => {
  try {
    const requestedDesa = toNullableString(req.query.kode_desa);
    if (requestedDesa && requestedDesa !== req.apiClient.kode_desa) {
      return res.status(403).json({ success: false, message: 'Akses ditolak untuk kode desa lain.' });
    }
    const kodeDesa = req.apiClient.kode_desa;
    const updatedSince = toNullableString(req.query.updated_since);
    const afterUpdatedAt = toNullableString(req.query.after_updated_at);
    const afterId = toIntDefault(req.query.after_id, 0);
    const limit = Math.min(Math.max(Number(req.query.limit || 500), 1), 1000);

    const params = [];
    let sql = `
      SELECT
        p.*,
        w.kode_wilayah,
        w.dusun,
        w.rw,
        w.rt
      FROM master_penduduk p
      LEFT JOIN master_wilayah w ON w.id = p.id_wilayah
      WHERE p.deleted_at IS NULL
    `;

    if (kodeDesa) {
      sql += ' AND (p.source_desa = ? OR w.kode_desa = ?)';
      params.push(kodeDesa, kodeDesa);
    }

    if (afterUpdatedAt) {
      sql += ' AND (p.updated_at > ? OR (p.updated_at = ? AND p.id > ?))';
      params.push(afterUpdatedAt, afterUpdatedAt, afterId);
    } else if (updatedSince) {
      sql += ' AND p.updated_at >= ?';
      params.push(updatedSince);
    }

    sql += ` ORDER BY p.updated_at ASC, p.id ASC LIMIT ${limit}`;

    const [rows] = await pool.execute(sql, params);
    const lastRow = rows.length ? rows[rows.length - 1] : null;

    return res.json({
      success: true,
      kode_desa: kodeDesa,
      count: rows.length,
      has_more: rows.length === limit,
      next_cursor: lastRow ? { updated_at: lastRow.updated_at, id: lastRow.id } : null,
      server_time: new Date().toLocaleString('sv-SE', { timeZone: 'Asia/Jakarta' }),
      data: rows.map(formatPendudukRow),
    });
  } catch (err) {
    console.error('[GET /penduduk]', err);
    return res.status(500).json({ success: false, message: err.message });
  }
});

// GET /api/v1/penduduk/:nik
router.get('/:nik', async (req, res) => {
  try {
    const nik = toNullableString(req.params.nik);
    if (!nik) {
      return res.status(400).json({ success: false, message: 'NIK wajib diisi.' });
    }

    const nikHash = blindIndex(nik);
    const [rows] = await pool.execute(
      `
      SELECT p.*, w.kode_wilayah, w.dusun, w.rw, w.rt
      FROM master_penduduk p
      LEFT JOIN master_wilayah w ON w.id = p.id_wilayah
      WHERE (p.nik_hash = ? OR p.nik = ?) AND p.source_desa = ? AND p.deleted_at IS NULL
      LIMIT 1
      `,
      [nikHash, nik, req.apiClient.kode_desa]
    );

    if (!rows.length) {
      return res.status(404).json({ success: false, message: 'Penduduk tidak ditemukan.' });
    }

    return res.json({ success: true, data: formatPendudukRow(rows[0]) });
  } catch (err) {
    console.error('[GET /penduduk/:nik]', err);
    return res.status(500).json({ success: false, message: err.message });
  }
});

// POST /api/v1/penduduk/upsert
router.post('/upsert', async (req, res) => {
  const conn = await pool.getConnection();
  try {
    const payload = req.body || {};
    const nik = toNullableString(payload.nik);
    const nama = toNullableString(payload.nama);

    if (!nik || !nama) {
      return res.status(400).json({
        success: false,
        message: 'Field nik dan nama wajib diisi.',
      });
    }

    const requestedDesa = toNullableString(payload.source_desa);
    if (requestedDesa && requestedDesa !== req.apiClient.kode_desa) {
      return res.status(403).json({
        success: false,
        message: 'Akses ditolak: source_desa tidak sesuai dengan token desa.',
      });
    }
    const kodeDesa = req.apiClient.kode_desa;
    await conn.beginTransaction();

    // 1. Pastikan wilayah tersedia jika dikirim
    let idWilayah = toNullableInt(payload.id_wilayah);
    if (!idWilayah && (payload.dusun || payload.rw || payload.rt)) {
      const dusun = toNullableString(payload.dusun) || '-';
      const rw = toNullableString(payload.rw) || '00';
      const rt = toNullableString(payload.rt) || '00';
      const kodeWilayah =
        toNullableString(payload.kode_wilayah) ||
        `${kodeDesa}-${dusun.toUpperCase().replace(/\s+/g, '_')}-${rw}-${rt}`.slice(0, 32);

      await conn.execute(
        `INSERT INTO master_wilayah (kode_wilayah, kode_desa, dusun, rw, rt)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           dusun = VALUES(dusun),
           rw = VALUES(rw),
           rt = VALUES(rt)`,
        [kodeWilayah, kodeDesa, dusun, rw, rt]
      );

      const [wilRows] = await conn.execute(
        'SELECT id FROM master_wilayah WHERE kode_wilayah = ? LIMIT 1',
        [kodeWilayah]
      );
      if (wilRows.length) idWilayah = wilRows[0].id;
    }

    // 2. Pastikan KK tersedia jika no_kk dikirim
    const noKk = toNullableString(payload.no_kk);
    const nikEncrypted = encrypt(nik);
    const nikHash = blindIndex(nik);
    const noKkEncrypted = noKk ? encrypt(noKk) : null;
    const noKkHash = noKk ? blindIndex(noKk) : null;

    if (noKk) {
      await conn.execute(
        `INSERT INTO master_keluarga (no_kk, no_kk_encrypted, no_kk_hash, id_wilayah, alamat, source_desa)
         VALUES (NULL, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           no_kk = NULL,
           no_kk_encrypted = VALUES(no_kk_encrypted),
           no_kk_hash = VALUES(no_kk_hash),
           id_wilayah = COALESCE(VALUES(id_wilayah), id_wilayah),
           alamat = COALESCE(VALUES(alamat), alamat),
           source_desa = COALESCE(VALUES(source_desa), source_desa)`,
        [noKkEncrypted, noKkHash, idWilayah, toNullableString(payload.alamat_sekarang), kodeDesa]
      );
    }

    // 3. Cek apakah sudah ada di desa yang sama untuk menentukan jenis mutasi
    const [existing] = await conn.execute(
      'SELECT id, version FROM master_penduduk WHERE (nik_hash = ? OR nik = ?) AND source_desa = ? LIMIT 1',
      [nikHash, nik, kodeDesa]
    );

    const record = [
      nikEncrypted,
      nikHash,
      noKkEncrypted,
      noKkHash,
      nama,
      toNullableInt(payload.sex),
      toNullableString(payload.tempatlahir),
      toNullableString(payload.tanggallahir),
      toNullableInt(payload.agama_id),
      toNullableInt(payload.pendidikan_kk_id),
      toNullableInt(payload.pendidikan_sedang_id),
      toNullableInt(payload.pekerjaan_id),
      toNullableInt(payload.status_kawin),
      toIntDefault(payload.kk_level, 0),
      toIntDefault(payload.warganegara_id, 1),
      toNullableInt(payload.golongan_darah_id),
      toNullableString(payload.ayah_nik),
      toNullableString(payload.nama_ayah),
      toNullableString(payload.ibu_nik),
      toNullableString(payload.nama_ibu),
      idWilayah,
      toNullableString(payload.alamat_sekarang),
      toNullableString(payload.telepon),
      toNullableString(payload.email),
      toIntDefault(payload.status, 1),
      toIntDefault(payload.status_dasar, 1),
      payload.extra_data ? JSON.stringify(payload.extra_data) : null,
      kodeDesa,
    ];

    await conn.execute(
      `INSERT INTO master_penduduk (
        nik, nik_encrypted, nik_hash, no_kk, no_kk_encrypted, no_kk_hash, nama, sex, tempatlahir, tanggallahir,
        agama_id, pendidikan_kk_id, pendidikan_sedang_id, pekerjaan_id,
        status_kawin, kk_level, warganegara_id, golongan_darah_id,
        ayah_nik, nama_ayah, ibu_nik, nama_ibu,
        id_wilayah, alamat_sekarang, telepon, email,
        status, status_dasar, extra_data, source_desa
      ) VALUES (NULL, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      ON DUPLICATE KEY UPDATE
        nik = NULL,
        nik_encrypted = VALUES(nik_encrypted),
        nik_hash = VALUES(nik_hash),
        no_kk = NULL,
        no_kk_encrypted = VALUES(no_kk_encrypted),
        no_kk_hash = VALUES(no_kk_hash),
        nama = VALUES(nama),
        sex = VALUES(sex),
        tempatlahir = VALUES(tempatlahir),
        tanggallahir = VALUES(tanggallahir),
        agama_id = VALUES(agama_id),
        pendidikan_kk_id = VALUES(pendidikan_kk_id),
        pendidikan_sedang_id = VALUES(pendidikan_sedang_id),
        pekerjaan_id = VALUES(pekerjaan_id),
        status_kawin = VALUES(status_kawin),
        kk_level = VALUES(kk_level),
        warganegara_id = VALUES(warganegara_id),
        golongan_darah_id = VALUES(golongan_darah_id),
        ayah_nik = VALUES(ayah_nik),
        nama_ayah = VALUES(nama_ayah),
        ibu_nik = VALUES(ibu_nik),
        nama_ibu = VALUES(nama_ibu),
        id_wilayah = COALESCE(VALUES(id_wilayah), id_wilayah),
        alamat_sekarang = VALUES(alamat_sekarang),
        telepon = VALUES(telepon),
        email = VALUES(email),
        status = VALUES(status),
        status_dasar = VALUES(status_dasar),
        extra_data = COALESCE(VALUES(extra_data), extra_data),
        source_desa = VALUES(source_desa),
        version = version + 1,
        deleted_at = NULL`,
      record
    );

    const jenisPeristiwa = existing.length ? 'update' : (payload.jenis_peristiwa || 'datang');
    await conn.execute(
      `INSERT INTO master_penduduk_mutasi (nik, jenis_peristiwa, kode_desa, tanggal_peristiwa, catatan)
       VALUES (?, ?, ?, CURDATE(), ?)`,
      [nik, jenisPeristiwa, kodeDesa, existing.length ? 'Update via API upsert' : 'Insert via API upsert']
    );

    await conn.commit();

    const [saved] = await pool.execute(
      `SELECT p.*, w.kode_wilayah, w.dusun, w.rw, w.rt
       FROM master_penduduk p
       LEFT JOIN master_wilayah w ON w.id = p.id_wilayah
       WHERE p.nik = ? LIMIT 1`,
      [nik]
    );

    return res.status(existing.length ? 200 : 201).json({
      success: true,
      action: existing.length ? 'updated' : 'created',
      data: formatPendudukRow(saved[0]),
    });
  } catch (err) {
    await conn.rollback();
    console.error('[POST /penduduk/upsert]', err);
    return res.status(500).json({ success: false, message: err.message });
  } finally {
    conn.release();
  }
});

// POST /api/v1/penduduk/bulk-upsert (maks 1000 data per batch)
router.post('/bulk-upsert', async (req, res) => {
  const items = Array.isArray(req.body?.items) ? req.body.items : [];
  if (!items.length) {
    return res.status(400).json({ success: false, message: 'Array items wajib diisi.' });
  }
  if (items.length > 1000) {
    return res.status(400).json({ success: false, message: 'Maksimal 1000 data per batch.' });
  }

  const kodeDesa = req.apiClient.kode_desa;
  const conn = await pool.getConnection();
  try {
    await conn.beginTransaction();
    let processed = 0;

    for (const payload of items) {
      const nik = toNullableString(payload?.nik);
      const nama = toNullableString(payload?.nama);
      if (!nik || !nama) continue;

      let idWilayah = toNullableInt(payload.id_wilayah);
      if (!idWilayah && (payload.dusun || payload.rw || payload.rt)) {
        const dusun = toNullableString(payload.dusun) || '-';
        const rw = toNullableString(payload.rw) || '00';
        const rt = toNullableString(payload.rt) || '00';
        const kodeWilayah =
          toNullableString(payload.kode_wilayah) ||
          `${kodeDesa}-${dusun.toUpperCase().replace(/\s+/g, '_')}-${rw}-${rt}`.slice(0, 32);

        await conn.execute(
          `INSERT INTO master_wilayah (kode_wilayah, kode_desa, dusun, rw, rt)
           VALUES (?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE dusun = VALUES(dusun), rw = VALUES(rw), rt = VALUES(rt)`,
          [kodeWilayah, kodeDesa, dusun, rw, rt]
        );
        const [wilRows] = await conn.execute(
          'SELECT id FROM master_wilayah WHERE kode_wilayah = ? LIMIT 1',
          [kodeWilayah]
        );
        if (wilRows.length) idWilayah = wilRows[0].id;
      }

      const noKk = toNullableString(payload.no_kk);
      const nikEncrypted = encrypt(nik);
      const nikHash = blindIndex(nik);
      const noKkEncrypted = noKk ? encrypt(noKk) : null;
      const noKkHash = noKk ? blindIndex(noKk) : null;

      if (noKk) {
        await conn.execute(
          `INSERT INTO master_keluarga (no_kk, no_kk_encrypted, no_kk_hash, id_wilayah, alamat, source_desa)
           VALUES (NULL, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE
             no_kk = NULL,
             no_kk_encrypted = VALUES(no_kk_encrypted),
             no_kk_hash = VALUES(no_kk_hash),
             id_wilayah = COALESCE(VALUES(id_wilayah), id_wilayah),
             alamat = COALESCE(VALUES(alamat), alamat),
             source_desa = COALESCE(VALUES(source_desa), source_desa)`,
          [noKkEncrypted, noKkHash, idWilayah, toNullableString(payload.alamat_sekarang), kodeDesa]
        );
      }

      await conn.execute(
        `INSERT INTO master_penduduk (
          nik, nik_encrypted, nik_hash, no_kk, no_kk_encrypted, no_kk_hash, nama, sex, tempatlahir, tanggallahir,
          agama_id, pendidikan_kk_id, pendidikan_sedang_id, pekerjaan_id,
          status_kawin, kk_level, warganegara_id, golongan_darah_id,
          ayah_nik, nama_ayah, ibu_nik, nama_ibu,
          id_wilayah, alamat_sekarang, telepon, email,
          status, status_dasar, extra_data, source_desa
        ) VALUES (NULL, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          nik = NULL,
          nik_encrypted = VALUES(nik_encrypted),
          nik_hash = VALUES(nik_hash),
          no_kk = NULL,
          no_kk_encrypted = VALUES(no_kk_encrypted),
          no_kk_hash = VALUES(no_kk_hash),
          nama = VALUES(nama),
          sex = VALUES(sex),
          tempatlahir = VALUES(tempatlahir),
          tanggallahir = VALUES(tanggallahir),
          agama_id = VALUES(agama_id),
          pendidikan_kk_id = VALUES(pendidikan_kk_id),
          pendidikan_sedang_id = VALUES(pendidikan_sedang_id),
          pekerjaan_id = VALUES(pekerjaan_id),
          status_kawin = VALUES(status_kawin),
          kk_level = VALUES(kk_level),
          warganegara_id = VALUES(warganegara_id),
          golongan_darah_id = VALUES(golongan_darah_id),
          ayah_nik = VALUES(ayah_nik),
          nama_ayah = VALUES(nama_ayah),
          ibu_nik = VALUES(ibu_nik),
          nama_ibu = VALUES(nama_ibu),
          id_wilayah = COALESCE(VALUES(id_wilayah), id_wilayah),
          alamat_sekarang = VALUES(alamat_sekarang),
          telepon = VALUES(telepon),
          email = VALUES(email),
          status = VALUES(status),
          status_dasar = VALUES(status_dasar),
          extra_data = COALESCE(VALUES(extra_data), extra_data),
          source_desa = VALUES(source_desa),
          version = version + 1,
          deleted_at = NULL`,
        [
          nikEncrypted, nikHash, noKkEncrypted, noKkHash, nama,
          toNullableInt(payload.sex), toNullableString(payload.tempatlahir), toNullableString(payload.tanggallahir),
          toNullableInt(payload.agama_id), toNullableInt(payload.pendidikan_kk_id),
          toNullableInt(payload.pendidikan_sedang_id), toNullableInt(payload.pekerjaan_id),
          toNullableInt(payload.status_kawin), toIntDefault(payload.kk_level, 0),
          toIntDefault(payload.warganegara_id, 1), toNullableInt(payload.golongan_darah_id),
          toNullableString(payload.ayah_nik), toNullableString(payload.nama_ayah),
          toNullableString(payload.ibu_nik), toNullableString(payload.nama_ibu),
          idWilayah, toNullableString(payload.alamat_sekarang),
          toNullableString(payload.telepon), toNullableString(payload.email),
          toIntDefault(payload.status, 1), toIntDefault(payload.status_dasar, 1),
          payload.extra_data ? JSON.stringify(payload.extra_data) : null,
          kodeDesa,
        ]
      );
      processed++;
    }

    await conn.commit();
    return res.json({ success: true, total: processed });
  } catch (err) {
    await conn.rollback();
    console.error('[POST /penduduk/bulk-upsert]', err);
    return res.status(500).json({ success: false, message: err.message });
  } finally {
    conn.release();
  }
});

module.exports = router;
