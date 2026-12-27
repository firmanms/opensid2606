const express = require('express');
const pool = require('../db');
const { forwardToSadaJabar } = require('../services/sadajabar');

const router = express.Router();

const ALLOWED_MODULS = new Set([
  'identitas-desa',
  'program-bantuan',
  'pembangunan',
  'laporan-apbdes',
  'artikel',
  'sadajabar-keluarga',
  'sadajabar-individu',
]);

// GET /api/v1/modul/:modul
router.get('/:modul', async (req, res) => {
  const modul = String(req.params.modul || '').trim();
  if (!ALLOWED_MODULS.has(modul)) {
    return res.status(400).json({ success: false, message: 'Modul tidak dikenali.' });
  }

  try {
    const [rows] = await pool.execute(
      `SELECT id, kode_desa, modul, record_key, payload, updated_at
       FROM master_modul_data
       WHERE kode_desa = ? AND modul = ?
       ORDER BY updated_at DESC, id DESC`,
      [req.apiClient.kode_desa, modul]
    );
    return res.json({ success: true, modul, count: rows.length, data: rows });
  } catch (err) {
    console.error(`[GET /modul/${modul}]`, err);
    return res.status(500).json({ success: false, message: err.message });
  }
});

// POST /api/v1/modul/:modul/bulk-upsert
router.post('/:modul/bulk-upsert', async (req, res) => {
  const modul = String(req.params.modul || '').trim();
  if (!ALLOWED_MODULS.has(modul)) {
    return res.status(400).json({ success: false, message: 'Modul tidak dikenali.' });
  }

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
    let total = 0;

    for (const item of items) {
      const recordKey = String(item?.record_key || '').trim().slice(0, 64);
      if (!recordKey || !item?.payload) continue;

      await conn.execute(
        `INSERT INTO master_modul_data (kode_desa, modul, record_key, payload)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           payload = VALUES(payload),
           updated_at = CURRENT_TIMESTAMP`,
        [kodeDesa, modul, recordKey, JSON.stringify(item.payload)]
      );
      total++;
      if (modul === 'sadajabar-keluarga' || modul === 'sadajabar-individu') {
        forwardToSadaJabar(modul, kodeDesa, recordKey, item.payload).catch(err => {
          console.error(`[SadaJabar forward ${modul}/${recordKey}]`, err.message);
        });
      }
    }

    await conn.commit();
    return res.json({ success: true, modul, total });
  } catch (err) {
    await conn.rollback();
    console.error(`[POST /modul/${modul}/bulk-upsert]`, err);
    return res.status(500).json({ success: false, message: err.message });
  } finally {
    conn.release();
  }
});

module.exports = router;
