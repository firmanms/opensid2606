const express = require('express');
const crypto = require('crypto');
const pool = require('../db');
const router = express.Router();
const sessions = new Map();
const challenges = new Map();
const attempts = new Map();
const random = () => crypto.randomBytes(32).toString('hex');
const hash = value => crypto.createHash('sha256').update(value).digest();

setInterval(() => {
  for (const map of [sessions, challenges, attempts]) {
    for (const [key, item] of map) if (item.until <= Date.now()) map.delete(key);
  }
}, 60000).unref();

router.use((req, res, next) => {
  res.set('Cache-Control', 'no-store');
  res.set('Content-Security-Policy', "default-src 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
  if (req.method === 'POST' && req.get('X-Gudang') !== 'admin') return res.sendStatus(403);
  next();
});
router.use(express.static(__dirname + '/../admin'));
router.use(express.json({ limit: '4kb' }));

router.get('/captcha', (req, res) => {
  if (challenges.size >= 5000) return res.sendStatus(429);
  const id = random();
  const a = crypto.randomInt(10, 50);
  const b = crypto.randomInt(2, 10);
  challenges.set(id, { answer: String(a + b), until: Date.now() + 120000 });
  res.cookie('gudangQuiz', id, { httpOnly: true, sameSite: 'strict', secure: req.secure, path: '/admin/login' });
  res.type('svg').send(`<svg xmlns="http://www.w3.org/2000/svg" width="160" height="48">
    <rect width="100%" height="100%" fill="#def3ec"/>
    <path d="M0 35 Q70 0 160 30 M0 10 L160 40" stroke="#86bbaa" fill="none"/>
    <text x="14" y="33" font-family="monospace" font-weight="bold" font-size="23" fill="#124447" transform="rotate(-3 80 24)">${a} + ${b} = ?</text></svg>`);
});

function cookie(req, name) {
  return (req.get('cookie') || '').split(/; */).find(v => v.startsWith(name + '='))?.slice(name.length + 1);
}

router.post('/login', (req, res) => {
  const { ADMIN_USERNAME = 'admin', ADMIN_PASSWORD } = process.env;
  if (!ADMIN_PASSWORD || ADMIN_PASSWORD.length < 12) return res.status(503).json({ message: 'Atur ADMIN_PASSWORD minimal 12 karakter di .env lalu mulai ulang server.' });
  const now = Date.now();
  let limit = attempts.get(req.ip);
  if (!limit || limit.until <= now) {
    limit = { count: 0, until: now + 300000 };
    attempts.set(req.ip, limit);
  }
  if (++limit.count > 10) return res.status(429).json({ message: 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.' });
  const id = cookie(req, 'gudangQuiz');
  const quiz = challenges.get(id);
  challenges.delete(id);
  const { username, password, answer } = req.body || {};
  if (!quiz || quiz.until <= now || quiz.answer !== answer) return res.status(400).json({ message: 'Jawaban CAPTCHA salah atau kedaluwarsa.' });
  if (username !== ADMIN_USERNAME || typeof password !== 'string' || !crypto.timingSafeEqual(hash(password), hash(ADMIN_PASSWORD))) {
    return res.status(401).json({ message: 'Nama pengguna atau kata sandi salah.' });
  }
  attempts.delete(req.ip);
  const key = random();
  const maxAge = 1800000;
  sessions.delete(cookie(req, 'gudangAdmin'));
  sessions.set(key, { until: now + maxAge });
  res.cookie('gudangAdmin', key, { httpOnly: true, sameSite: 'strict', secure: req.secure, path: '/admin', maxAge });
  res.sendStatus(204);
});

router.use((req, res, next) => {
  const key = cookie(req, 'gudangAdmin');
  if (!(sessions.get(key)?.until > Date.now())) return res.status(401).json({ message: 'Silakan masuk kembali.' });
  next();
});
router.post('/logout', (req, res) => {
  sessions.delete(cookie(req, 'gudangAdmin'));
  res.clearCookie('gudangAdmin', { path: '/admin' }).sendStatus(204);
});
router.get('/desa', async (req, res) => {
  try {
    const [rows] = await pool.query(`
      SELECT
        c.kode_desa,
        c.nama_desa,
        c.is_active,
        s.direction AS last_direction,
        s.status AS last_sync_status,
        s.total_synced AS last_total_synced,
        s.last_sync_at
      FROM api_clients c
      LEFT JOIN sync_logs s ON s.id = (
        SELECT MAX(id) FROM sync_logs WHERE kode_desa = c.kode_desa
      )
      ORDER BY c.id DESC
    `);
    res.json(rows);
  } catch {
    res.status(500).json({ message: 'Daftar desa gagal dimuat.' });
  }
});
router.post('/desa', async (req, res) => {
  const { kode, nama } = req.body || {};
  if (typeof kode !== 'string' || !/^\d{10}$/.test(kode) || typeof nama !== 'string' || !nama.trim() || nama.length > 150) {
    return res.status(400).json({ message: 'Isi kode 10 digit dan nama desa maksimal 150 karakter.' });
  }
  const token = random();
  try {
    await pool.execute('INSERT INTO api_clients (kode_desa,nama_desa,api_token_hash) VALUES (?,?,?)', [kode, nama.trim(), hash(token).toString('hex')]);
    res.status(201).json({ token });
  } catch (err) {
    if (err.code === 'ER_DUP_ENTRY') return res.status(409).json({ message: 'Kode desa sudah terdaftar.' });
    res.status(500).json({ message: 'Desa gagal disimpan.' });
  }
});
router.post('/desa/update', async (req, res) => {
  const { kode, new_kode, nama, is_active } = req.body || {};
  const targetKode = typeof new_kode === 'string' && new_kode.trim() ? new_kode.trim() : kode;
  if (
    typeof kode !== 'string' || !/^\d{10}$/.test(kode) ||
    typeof targetKode !== 'string' || !/^\d{10}$/.test(targetKode) ||
    typeof nama !== 'string' || !nama.trim() || nama.length > 150
  ) {
    return res.status(400).json({ message: 'Isi kode 10 digit dan nama desa maksimal 150 karakter.' });
  }
  try {
    const active = is_active ? 1 : 0;
    const [result] = await pool.execute(
      'UPDATE api_clients SET kode_desa = ?, nama_desa = ?, is_active = ? WHERE kode_desa = ?',
      [targetKode, nama.trim(), active, kode]
    );
    if (!result.affectedRows) return res.status(404).json({ message: 'Desa tidak ditemukan.' });
    res.sendStatus(204);
  } catch (err) {
    if (err.code === 'ER_DUP_ENTRY') return res.status(409).json({ message: 'Kode desa baru sudah terdaftar.' });
    res.status(500).json({ message: 'Desa gagal diperbarui.' });
  }
});
router.post('/desa/regenerate', async (req, res) => {
  const { kode } = req.body || {};
  if (typeof kode !== 'string' || !/^\d{10}$/.test(kode)) {
    return res.status(400).json({ message: 'Kode desa tidak valid.' });
  }
  const token = random();
  try {
    const [result] = await pool.execute(
      'UPDATE api_clients SET api_token_hash = ? WHERE kode_desa = ?',
      [hash(token).toString('hex'), kode]
    );
    if (!result.affectedRows) return res.status(404).json({ message: 'Desa tidak ditemukan.' });
    res.json({ token });
  } catch {
    res.status(500).json({ message: 'Token gagal dibuat ulang.' });
  }
});
router.post('/desa/delete', async (req, res) => {
  const { kode } = req.body || {};
  if (typeof kode !== 'string' || !/^\d{10}$/.test(kode)) {
    return res.status(400).json({ message: 'Kode desa tidak valid.' });
  }
  try {
    const [result] = await pool.execute('DELETE FROM api_clients WHERE kode_desa = ?', [kode]);
    if (!result.affectedRows) return res.status(404).json({ message: 'Desa tidak ditemukan.' });
    res.sendStatus(204);
  } catch {
    res.status(500).json({ message: 'Desa gagal dihapus.' });
  }
});
module.exports = router;
