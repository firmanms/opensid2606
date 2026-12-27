const crypto = require('crypto');
const pool = require('../db');

async function authMiddleware(req, res, next) {
  try {
    const authHeader = req.headers.authorization || '';
    const apiKeyHeader = req.headers['x-api-key'] || '';

    let token = '';
    if (authHeader.startsWith('Bearer ')) {
      token = authHeader.slice(7).trim();
    } else if (apiKeyHeader) {
      token = String(apiKeyHeader).trim();
    }

    if (!token) {
      return res.status(401).json({
        success: false,
        message: 'Token API tidak ditemukan. Gunakan header Authorization: Bearer <token>.',
      });
    }

    const tokenHash = crypto.createHash('sha256').update(token).digest('hex');

    const [rows] = await pool.execute(
      'SELECT id, kode_desa, nama_desa, is_active FROM api_clients WHERE api_token_hash = ? AND is_active = 1 LIMIT 1',
      [tokenHash]
    );

    if (!rows.length) {
      return res.status(401).json({
        success: false,
        message: 'Token API tidak valid atau tidak aktif.',
      });
    }

    req.apiClient = rows[0];
    return next();
  } catch (err) {
    console.error('[authMiddleware]', err);
    return res.status(500).json({
      success: false,
      message: 'Terjadi kesalahan saat validasi token.',
    });
  }
}

module.exports = authMiddleware;
