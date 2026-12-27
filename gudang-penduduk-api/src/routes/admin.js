const express = require('express');
const crypto = require('crypto');
const pool = require('../db');
const { decrypt } = require('../utils/crypto');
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
  res.set('Content-Security-Policy', "default-src 'self'; img-src 'self' https: http: data:; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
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
        c.kode_kecamatan,
        c.nama_desa,
        c.nama_kecamatan,
        c.domain_web,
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
  const { kode, nama, kecamatan, domain } = req.body || {};
  if (typeof kode !== 'string' || !/^\d{10}$/.test(kode) || typeof nama !== 'string' || !nama.trim() || nama.length > 150) {
    return res.status(400).json({ message: 'Isi kode 10 digit dan nama desa maksimal 150 karakter.' });
  }
  const token = random();
  const kodeKec = kode.slice(0, 6);
  const namaKec = typeof kecamatan === 'string' && kecamatan.trim() ? kecamatan.trim().slice(0, 150) : null;
  const domainWeb = typeof domain === 'string' && domain.trim() ? domain.trim().slice(0, 255) : null;
  try {
    await pool.execute(
      'INSERT INTO api_clients (kode_desa, kode_kecamatan, nama_desa, nama_kecamatan, domain_web, api_token_hash) VALUES (?,?,?,?,?,?)',
      [kode, kodeKec, nama.trim(), namaKec, domainWeb, hash(token).toString('hex')]
    );
    res.status(201).json({ token });
  } catch (err) {
    if (err.code === 'ER_DUP_ENTRY') return res.status(409).json({ message: 'Kode desa sudah terdaftar.' });
    res.status(500).json({ message: 'Desa gagal disimpan.' });
  }
});
router.post('/desa/update', async (req, res) => {
  const { kode, new_kode, nama, kecamatan, domain, is_active } = req.body || {};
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
    const kodeKec = targetKode.slice(0, 6);
    const namaKec = typeof kecamatan === 'string' && kecamatan.trim() ? kecamatan.trim().slice(0, 150) : null;
    const domainWeb = typeof domain === 'string' && domain.trim() ? domain.trim().slice(0, 255) : null;
    const [result] = await pool.execute(
      'UPDATE api_clients SET kode_desa = ?, kode_kecamatan = ?, nama_desa = ?, nama_kecamatan = ?, domain_web = ?, is_active = ? WHERE kode_desa = ?',
      [targetKode, kodeKec, nama.trim(), namaKec, domainWeb, active, kode]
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

function maskNumber(val) {
  if (!val) return '-';
  const s = String(val);
  if (s.length <= 8) return s;
  return s.slice(0, 6) + '******' + s.slice(-4);
}

router.get('/penduduk', async (req, res) => {
  try {
    const kodeDesa = (req.query.kode_desa || '').trim();
    const q = (req.query.q || '').trim();
    const params = [];
    let sql = `
      SELECT
        p.id, p.nik, p.nik_encrypted, p.no_kk, p.no_kk_encrypted,
        p.nama, p.sex, p.tempatlahir, p.tanggallahir, p.source_desa, p.updated_at,
        w.dusun, w.rw, w.rt
      FROM master_penduduk p
      LEFT JOIN master_wilayah w ON w.id = p.id_wilayah
      WHERE p.deleted_at IS NULL
    `;
    if (kodeDesa) {
      sql += ' AND p.source_desa = ?';
      params.push(kodeDesa);
    }
    if (q) {
      sql += ' AND p.nama LIKE ?';
      params.push(`%${q}%`);
    }
    sql += ' ORDER BY p.updated_at DESC, p.id DESC LIMIT 100';

    const [rows] = await pool.execute(sql, params);
    const data = rows.map(row => {
      const nik = row.nik_encrypted ? decrypt(row.nik_encrypted) : row.nik;
      const noKk = row.no_kk_encrypted ? decrypt(row.no_kk_encrypted) : row.no_kk;
      return {
        id: row.id,
        nik_masked: maskNumber(nik),
        no_kk_masked: maskNumber(noKk),
        nama: row.nama,
        sex: row.sex,
        tempatlahir: row.tempatlahir,
        tanggallahir: row.tanggallahir,
        wilayah: [row.dusun, row.rw ? 'RW ' + row.rw : '', row.rt ? 'RT ' + row.rt : ''].filter(Boolean).join(' '),
        source_desa: row.source_desa,
        updated_at: row.updated_at,
      };
    });
    res.json(data);
  } catch (err) {
    console.error('[GET /admin/penduduk]', err);
    res.status(500).json({ message: 'Data penduduk gagal dimuat.' });
  }
});

router.get('/penduduk/duplikat', async (req, res) => {
  try {
    const [rows] = await pool.execute(`
      SELECT
        p.id, p.nik, p.nik_encrypted, p.nik_hash,
        p.nama, p.source_desa, c.nama_desa, c.nama_kecamatan, p.updated_at
      FROM master_penduduk p
      LEFT JOIN api_clients c ON c.kode_desa = p.source_desa
      WHERE p.deleted_at IS NULL
        AND p.nik_hash IS NOT NULL
        AND p.nik_hash IN (
          SELECT nik_hash
          FROM master_penduduk
          WHERE deleted_at IS NULL AND nik_hash IS NOT NULL
          GROUP BY nik_hash
          HAVING COUNT(*) > 1
        )
      ORDER BY p.nik_hash ASC, p.updated_at DESC
    `);

    const data = rows.map(row => {
      const nik = row.nik_encrypted ? decrypt(row.nik_encrypted) : row.nik;
      return {
        id: row.id,
        nik_masked: maskNumber(nik),
        nik_hash: row.nik_hash,
        nama: row.nama,
        source_desa: row.source_desa,
        nama_desa: row.nama_desa ? (row.nama_kecamatan ? `${row.nama_desa} (Kec. ${row.nama_kecamatan})` : row.nama_desa) : (row.source_desa || '-'),
        updated_at: row.updated_at,
      };
    });
    res.json(data);
  } catch (err) {
    console.error('[GET /admin/penduduk/duplikat]', err);
    res.status(500).json({ message: 'Data duplikat gagal dimuat.' });
  }
});

router.get('/modul/:modul', async (req, res) => {
  const modul = String(req.params.modul || '').trim();
  const allowed = new Set(['identitas-desa', 'program-bantuan', 'pembangunan', 'laporan-apbdes', 'artikel', 'sadajabar-keluarga', 'sadajabar-individu']);
  if (!allowed.has(modul)) {
    return res.status(400).json({ message: 'Modul tidak dikenali.' });
  }

  try {
    const kodeDesa = (req.query.kode_desa || '').trim();
    const params = [modul];
    let sql = `
      SELECT m.id, m.kode_desa, c.nama_desa, c.nama_kecamatan, m.modul, m.record_key, m.payload, m.updated_at
      FROM master_modul_data m
      LEFT JOIN api_clients c ON c.kode_desa = m.kode_desa
      WHERE m.modul = ?
    `;
    if (kodeDesa) {
      sql += ' AND m.kode_desa = ?';
      params.push(kodeDesa);
    }
    sql += ' ORDER BY m.updated_at DESC, m.id DESC LIMIT 200';

    const [rows] = await pool.execute(sql, params);
    const data = rows.map(r => {
      let parsed = r.payload;
      if (typeof parsed === 'string') {
        try { parsed = JSON.parse(parsed); } catch { /* keep string */ }
      }
      return {
        id: r.id,
        kode_desa: r.kode_desa,
        nama_desa: r.nama_desa ? (r.nama_kecamatan ? `${r.nama_desa} (Kec. ${r.nama_kecamatan})` : r.nama_desa) : r.kode_desa,
        modul: r.modul,
        record_key: r.record_key,
        payload: parsed,
        updated_at: r.updated_at,
      };
    });
    res.json(data);
  } catch (err) {
    console.error(`[GET /admin/modul/${modul}]`, err);
    res.status(500).json({ message: 'Data modul gagal dimuat.' });
  }
});

router.get('/desa/:kode/detail', async (req, res) => {
  const kode = String(req.params.kode || '').trim();
  if (!/^\d{10}$/.test(kode)) {
    return res.status(400).json({ message: 'Kode desa tidak valid.' });
  }

  try {
    const [desaRows] = await pool.execute(
      'SELECT kode_desa, kode_kecamatan, nama_desa, nama_kecamatan, domain_web, is_active FROM api_clients WHERE kode_desa = ? LIMIT 1',
      [kode]
    );
    if (!desaRows.length) {
      return res.status(404).json({ message: 'Desa tidak ditemukan.' });
    }

    const [[{ total_penduduk }]] = await pool.execute(
      'SELECT COUNT(*) AS total_penduduk FROM master_penduduk WHERE source_desa = ? AND deleted_at IS NULL',
      [kode]
    );

    const [pRows] = await pool.execute(
      `SELECT p.id, p.nik, p.nik_encrypted, p.no_kk, p.no_kk_encrypted, p.nama, p.sex, p.tempatlahir, p.tanggallahir,
              w.dusun, w.rw, w.rt
       FROM master_penduduk p
       LEFT JOIN master_wilayah w ON w.id = p.id_wilayah
       WHERE p.source_desa = ? AND p.deleted_at IS NULL
       ORDER BY p.updated_at DESC, p.id DESC
       LIMIT 50`,
      [kode]
    );

    const penduduk = pRows.map(row => {
      const nik = row.nik_encrypted ? decrypt(row.nik_encrypted) : row.nik;
      const noKk = row.no_kk_encrypted ? decrypt(row.no_kk_encrypted) : row.no_kk;
      return {
        id: row.id,
        nik_masked: maskNumber(nik),
        no_kk_masked: maskNumber(noKk),
        nama: row.nama,
        sex: row.sex,
        tempatlahir: row.tempatlahir,
        tanggallahir: row.tanggallahir,
        wilayah: [row.dusun, row.rw ? 'RW ' + row.rw : '', row.rt ? 'RT ' + row.rt : ''].filter(Boolean).join(' '),
      };
    });

    const [mRows] = await pool.execute(
      'SELECT modul, record_key, payload, updated_at FROM master_modul_data WHERE kode_desa = ? ORDER BY updated_at DESC, id DESC',
      [kode]
    );

    const grouped = {
      'identitas-desa': [],
      'program-bantuan': [],
      'pembangunan': [],
      'laporan-apbdes': [],
      'artikel': [],
      'sadajabar-keluarga': [],
      'sadajabar-individu': [],
    };
    for (const r of mRows) {
      let parsed = r.payload;
      if (typeof parsed === 'string') {
        try { parsed = JSON.parse(parsed); } catch { /* keep */ }
      }
      if (grouped[r.modul]) {
        grouped[r.modul].push({ record_key: r.record_key, payload: parsed, updated_at: r.updated_at });
      }
    }

    res.json({
      desa: desaRows[0],
      counts: {
        penduduk: total_penduduk,
        identitas_desa: grouped['identitas-desa'].length,
        program_bantuan: grouped['program-bantuan'].length,
        pembangunan: grouped['pembangunan'].length,
        laporan_apbdes: grouped['laporan-apbdes'].length,
        artikel: grouped['artikel'].length,
      },
      penduduk,
      modul: grouped,
    });
  } catch (err) {
    console.error(`[GET /admin/desa/${kode}/detail]`, err);
    res.status(500).json({ message: 'Detail desa gagal dimuat.' });
  }
});
module.exports = router;
