require('dotenv').config();
const express = require('express');
const cors = require('cors');
const pool = require('./db');
const authMiddleware = require('./middleware/auth');
const pendudukRoutes = require('./routes/penduduk');
const keluargaRoutes = require('./routes/keluarga');
const syncRoutes = require('./routes/sync');
const modulRoutes = require('./routes/modul');

const app = express();
const PORT = Number(process.env.PORT || 3001);

app.set('trust proxy', 1);
app.use('/admin', require('./routes/admin'));

const allowedOrigins = (process.env.CORS_ORIGIN || '')
  .split(',')
  .map(s => s.trim())
  .filter(Boolean);
app.use(cors({
  origin: (origin, cb) => {
    if (!origin || allowedOrigins.includes(origin)) return cb(null, true);
    return cb(new Error('Origin tidak diizinkan oleh CORS'));
  },
}));
app.use(express.json({ limit: '2mb' }));

// Rate limiter sederhana untuk /api/v1 (120 request / menit per IP)
const apiRateMap = new Map();
function apiRateLimiter(req, res, next) {
  const now = Date.now();
  const key = req.ip || 'unknown';
  let entry = apiRateMap.get(key);
  if (!entry || entry.until <= now) {
    entry = { count: 0, until: now + 60000 };
    apiRateMap.set(key, entry);
  }
  if (++entry.count > 120) {
    return res.status(429).json({ success: false, message: 'Terlalu banyak request. Coba lagi dalam 1 menit.' });
  }
  return next();
}

// Health check (tanpa token)
app.get('/health', async (req, res) => {
  try {
    await pool.query('SELECT 1');
    return res.json({ status: 'ok', service: 'gudang-penduduk-api', db: 'connected' });
  } catch (err) {
    return res.status(500).json({ status: 'error', db: err.message });
  }
});

// Semua endpoint /api/v1 wajib Bearer token & rate limit
app.use('/api/v1', apiRateLimiter, authMiddleware);
app.use('/api/v1/penduduk', pendudukRoutes);
app.use('/api/v1/keluarga', keluargaRoutes);
app.use('/api/v1/sync-logs', syncRoutes);
app.use('/api/v1/modul', modulRoutes);

app.use((req, res) => {
  res.status(404).json({ success: false, message: 'Endpoint tidak ditemukan.' });
});

app.listen(PORT, () => {
  console.log(`Gudang Penduduk API berjalan di http://127.0.0.1:${PORT}`);
});
