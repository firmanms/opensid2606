require('dotenv').config();
const express = require('express');
const cors = require('cors');
const pool = require('./db');
const authMiddleware = require('./middleware/auth');
const pendudukRoutes = require('./routes/penduduk');
const keluargaRoutes = require('./routes/keluarga');
const syncRoutes = require('./routes/sync');

const app = express();
const PORT = Number(process.env.PORT || 3001);

app.use('/admin', require('./routes/admin'));
app.use(cors());
app.use(express.json({ limit: '2mb' }));

// Health check (tanpa token)
app.get('/health', async (req, res) => {
  try {
    await pool.query('SELECT 1');
    return res.json({ status: 'ok', service: 'gudang-penduduk-api', db: 'connected' });
  } catch (err) {
    return res.status(500).json({ status: 'error', db: err.message });
  }
});

// Semua endpoint /api/v1 wajib Bearer token
app.use('/api/v1', authMiddleware);
app.use('/api/v1/penduduk', pendudukRoutes);
app.use('/api/v1/keluarga', keluargaRoutes);
app.use('/api/v1/sync-logs', syncRoutes);

app.use((req, res) => {
  res.status(404).json({ success: false, message: 'Endpoint tidak ditemukan.' });
});

app.listen(PORT, () => {
  console.log(`Gudang Penduduk API berjalan di http://127.0.0.1:${PORT}`);
});
