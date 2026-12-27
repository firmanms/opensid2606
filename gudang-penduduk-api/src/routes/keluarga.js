const express = require('express');
const pool = require('../db');
const { decrypt } = require('../utils/crypto');

const router = express.Router();

function formatKeluargaRow(row) {
  const out = { ...row };
  if (out.no_kk_encrypted) {
    out.no_kk = decrypt(out.no_kk_encrypted);
  }
  delete out.no_kk_encrypted;
  delete out.no_kk_hash;
  return out;
}

// GET /api/v1/keluarga?updated_since=...
router.get('/', async (req, res) => {
  try {
    const requestedDesa = (req.query.kode_desa || '').trim();
    if (requestedDesa && requestedDesa !== req.apiClient.kode_desa) {
      return res.status(403).json({ success: false, message: 'Akses ditolak untuk kode desa lain.' });
    }
    const kodeDesa = req.apiClient.kode_desa;
    const updatedSince = (req.query.updated_since || '').trim();

    const params = [];
    let sql = `
      SELECT
        k.*,
        w.kode_wilayah,
        w.dusun,
        w.rw,
        w.rt
      FROM master_keluarga k
      LEFT JOIN master_wilayah w ON w.id = k.id_wilayah
      WHERE k.deleted_at IS NULL
    `;

    if (kodeDesa) {
      sql += ' AND (k.source_desa = ? OR w.kode_desa = ?)';
      params.push(kodeDesa, kodeDesa);
    }

    if (updatedSince) {
      sql += ' AND k.updated_at >= ?';
      params.push(updatedSince);
    }

    sql += ' ORDER BY k.updated_at ASC, k.id ASC';

    const [rows] = await pool.execute(sql, params);

    return res.json({
      success: true,
      kode_desa: kodeDesa,
      count: rows.length,
      data: rows.map(formatKeluargaRow),
    });
  } catch (err) {
    console.error('[GET /keluarga]', err);
    return res.status(500).json({ success: false, message: err.message });
  }
});

module.exports = router;
