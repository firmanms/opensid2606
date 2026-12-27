const express = require('express');
const pool = require('../db');

const router = express.Router();

// GET /api/v1/sync-logs
router.get('/', async (req, res) => {
  try {
    const requestedDesa = (req.query.kode_desa || '').trim();
    if (requestedDesa && requestedDesa !== req.apiClient.kode_desa) {
      return res.status(403).json({ success: false, message: 'Akses ditolak untuk kode desa lain.' });
    }
    const kodeDesa = req.apiClient.kode_desa;
    const [rows] = await pool.execute(
      `SELECT * FROM sync_logs
       WHERE kode_desa = ?
       ORDER BY id DESC
       LIMIT 50`,
      [kodeDesa]
    );
    return res.json({ success: true, data: rows });
  } catch (err) {
    console.error('[GET /sync-logs]', err);
    return res.status(500).json({ success: false, message: err.message });
  }
});

// POST /api/v1/sync-logs
router.post('/', async (req, res) => {
  try {
    const body = req.body || {};
    const kodeDesa = req.apiClient.kode_desa;
    const direction = body.direction === 'push' ? 'push' : 'pull';
    const status = body.status === 'failed' ? 'failed' : 'success';
    const totalSynced = Number(body.total_synced || 0);
    const lastSyncAt = body.last_sync_at || new Date().toLocaleString('sv-SE', { timeZone: 'Asia/Jakarta' });
    const errorMessage = body.error_message || null;

    const [result] = await pool.execute(
      `INSERT INTO sync_logs (kode_desa, direction, last_sync_at, total_synced, status, error_message)
       VALUES (?, ?, ?, ?, ?, ?)`,
      [kodeDesa, direction, lastSyncAt, totalSynced, status, errorMessage]
    );

    return res.status(201).json({
      success: true,
      id: result.insertId,
    });
  } catch (err) {
    console.error('[POST /sync-logs]', err);
    return res.status(500).json({ success: false, message: err.message });
  }
});

module.exports = router;
