const el = id => document.getElementById(id);

const MODULES = {
  'mod-dashboard': { title: 'Dashboard', subtitle: 'Ringkasan status DataHub' },
  'mod-desa': { title: 'Akses Desa & Token', subtitle: 'Kelola klien API desa dan token autentikasi' },
  'mod-penduduk': { title: 'Data Penduduk', subtitle: 'Data penduduk terenkripsi dari seluruh desa' },
  'mod-duplikat': { title: 'NIK Duplikat Lintas Desa', subtitle: 'Monitoring NIK yang tercatat di lebih dari satu desa' },
  'mod-modul': { title: 'Data Modul Desa', subtitle: 'Identitas Desa, Program Bantuan, Pembangunan, dan Laporan APBDes' },
};

function message(text) {
  const target = el('app').hidden ? el('login-error') : el('error');
  target.textContent = text || '';
}

function switchModule(moduleId) {
  for (const id of Object.keys(MODULES)) {
    el(id).hidden = id !== moduleId;
  }
  for (const btn of document.querySelectorAll('.nav-item')) {
    btn.classList.toggle('active', btn.dataset.module === moduleId);
  }
  el('page-title').textContent = MODULES[moduleId].title;
  el('page-subtitle').textContent = MODULES[moduleId].subtitle;
}

for (const btn of document.querySelectorAll('.nav-item')) {
  btn.onclick = () => switchModule(btn.dataset.module);
}

function refresh() {
  el('answer').value = '';
  el('quiz').src = 'captcha?t=' + Date.now();
}

function showLogin() {
  el('app').hidden = true;
  el('login-wrap').hidden = false;
  el('list').replaceChildren();
  refresh();
}

async function api(path, body) {
  const response = await fetch(path, body ? {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-Gudang': 'admin' },
    body: JSON.stringify(body)
  } : {});
  if (response.status === 204) return;
  if (response.status === 401 && path !== 'login') showLogin();
  const data = await response.json();
  if (!response.ok) throw new Error(data.message);
  return data;
}

function renderDashboardSync(rows) {
  const body = el('dash-sync-body');
  body.replaceChildren();
  for (const row of rows) {
    const tr = document.createElement('tr');
    const syncText = row.last_sync_status === 'success'
      ? `Terhubung · ${row.last_direction || 'sync'} (${row.last_total_synced ?? 0} data) · ${row.last_sync_at || ''}`
      : row.last_sync_status === 'failed'
        ? `Gagal · ${row.last_sync_at || ''}`
        : 'Belum pernah sinkron';

    const cells = [
      row.nama_desa,
      row.kode_desa,
      row.nama_kecamatan || '-',
      row.is_active ? 'Aktif' : 'Nonaktif',
      syncText,
    ];
    for (const text of cells) {
      const td = document.createElement('td');
      td.textContent = text;
      tr.append(td);
    }
    body.append(tr);
  }
}

async function load(initial = false) {
  try {
    const rows = await api('/admin/desa');
    el('login-wrap').hidden = true;
    el('app').hidden = false;
    el('count').textContent = `(${rows.length})`;
    el('kpi-desa').textContent = rows.length;
    el('kpi-aktif').textContent = rows.filter(r => r.is_active).length;

    renderDashboardSync(rows);
    el('list').replaceChildren();

    for (const row of rows) {
      const item = document.createElement('div');
      item.className = 'entry';

      const info = document.createElement('div');
      const title = document.createElement('div');
      title.className = 'entry-title';
      title.textContent = row.nama_desa;

      const sub = document.createElement('div');
      sub.className = 'entry-sub';
      sub.textContent = row.kode_desa + (row.nama_kecamatan ? ' · Kec. ' + row.nama_kecamatan : '');

      const syncInfo = document.createElement('div');
      syncInfo.className = 'entry-sync';
      if (row.last_sync_status === 'success') {
        syncInfo.textContent = `Terhubung · ${row.last_direction || 'sync'} (${row.last_total_synced ?? 0} data) · ${row.last_sync_at || ''}`;
        syncInfo.style.color = '#16a34a';
      } else if (row.last_sync_status === 'failed') {
        syncInfo.textContent = `Gagal sinkron · ${row.last_sync_at || ''}`;
        syncInfo.style.color = '#dc2626';
      } else {
        syncInfo.textContent = 'Belum pernah terhubung / sinkron';
        syncInfo.style.color = '#64748b';
      }
      info.append(title, sub, syncInfo);

      const side = document.createElement('div');
      side.className = 'entry-actions';

      const status = document.createElement('span');
      status.className = 'badge ' + (row.is_active ? 'badge-ok' : 'badge-off');
      status.textContent = row.is_active ? 'Aktif' : 'Nonaktif';

      const actions = document.createElement('div');
      actions.className = 'btn-group';

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn-ghost btn-sm';
      editBtn.textContent = 'Edit';
      editBtn.onclick = async () => {
        const newKode = prompt('Kode desa (10 digit):', row.kode_desa);
        if (newKode === null || !newKode.trim()) return;
        const nama = prompt('Nama desa:', row.nama_desa);
        if (nama === null || !nama.trim()) return;
        const kecamatan = prompt('Nama kecamatan (opsional):', row.nama_kecamatan || '');
        if (kecamatan === null) return;
        const aktif = confirm('Aktifkan akses desa ini? (OK = Aktif, Batal = Nonaktif)');
        try {
          await api('/admin/desa/update', {
            kode: row.kode_desa,
            new_kode: newKode.trim(),
            nama: nama.trim(),
            kecamatan: kecamatan.trim(),
            is_active: aktif ? 1 : 0,
          });
          await load();
        } catch (err) { message(err.message); }
      };

      const tokenBtn = document.createElement('button');
      tokenBtn.type = 'button';
      tokenBtn.className = 'btn-ghost btn-sm';
      tokenBtn.textContent = 'Token Baru';
      tokenBtn.onclick = async () => {
        if (!confirm('Buat ulang token untuk ' + row.nama_desa + '? Token lama langsung tidak berlaku.')) return;
        try {
          const response = await api('/admin/desa/regenerate', { kode: row.kode_desa });
          el('village').textContent = row.nama_desa + ' (' + row.kode_desa + ')';
          el('token').value = response.token;
          el('result').showModal();
          await load();
        } catch (err) { message(err.message); }
      };

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn-danger btn-sm';
      delBtn.textContent = 'Hapus';
      delBtn.onclick = async () => {
        if (!confirm('Hapus akses API untuk ' + row.nama_desa + ' (' + row.kode_desa + ')?')) return;
        try {
          await api('/admin/desa/delete', { kode: row.kode_desa });
          await load();
        } catch (err) { message(err.message); }
      };

      actions.append(editBtn, tokenBtn, delBtn);
      side.append(status, actions);
      item.append(info, side);
      el('list').append(item);
    }

    const select = el('filter-desa');
    const prev = select.value;
    select.replaceChildren(new Option('Semua Desa', ''));
    const selectModul = el('filter-modul-desa');
    const prevModul = selectModul.value;
    selectModul.replaceChildren(new Option('Semua Desa', ''));
    for (const row of rows) {
      select.append(new Option(row.nama_desa + ' (' + row.kode_desa + ')', row.kode_desa));
      selectModul.append(new Option(row.nama_desa + ' (' + row.kode_desa + ')', row.kode_desa));
    }
    select.value = prev;
    selectModul.value = prevModul;

    await Promise.all([loadPenduduk(), loadDuplikat(), loadModul()]);
  } catch (err) {
    if (!initial || !el('login-wrap').hidden) message(err.message);
  }
}

async function loadPenduduk() {
  try {
    const params = new URLSearchParams();
    if (el('filter-desa').value) params.set('kode_desa', el('filter-desa').value);
    if (el('filter-nama').value.trim()) params.set('q', el('filter-nama').value.trim());
    const rows = await api('/admin/penduduk?' + params.toString());
    el('penduduk-count').textContent = `(${rows.length} data)`;
    if (!el('filter-desa').value && !el('filter-nama').value.trim()) {
      el('kpi-penduduk').textContent = rows.length;
    }
    const body = el('penduduk-body');
    body.replaceChildren();
    for (const r of rows) {
      const tr = document.createElement('tr');
      const cells = [
        r.nik_masked,
        r.no_kk_masked,
        r.nama || '-',
        r.sex === 1 ? 'L' : (r.sex === 2 ? 'P' : '-'),
        [r.tempatlahir, r.tanggallahir].filter(Boolean).join(', ') || '-',
        r.wilayah || '-',
        r.source_desa || '-',
      ];
      for (const text of cells) {
        const td = document.createElement('td');
        td.textContent = text;
        tr.append(td);
      }
      body.append(tr);
    }
  } catch (err) { message(err.message); }
}

async function loadDuplikat() {
  try {
    const rows = await api('/admin/penduduk/duplikat');
    el('duplikat-count').textContent = `(${rows.length} entri)`;
    el('kpi-duplikat').textContent = rows.length;
    const badge = el('nav-dup-badge');
    badge.textContent = rows.length;
    badge.hidden = rows.length === 0;

    const body = el('duplikat-body');
    body.replaceChildren();
    for (const r of rows) {
      const tr = document.createElement('tr');
      for (const text of [r.nik_masked, r.nama || '-', r.nama_desa, r.source_desa || '-', r.updated_at || '-']) {
        const td = document.createElement('td');
        td.textContent = text;
        tr.append(td);
      }
      body.append(tr);
    }
  } catch (err) { message(err.message); }
}

el('btn-cari-penduduk').onclick = loadPenduduk;
el('filter-desa').onchange = loadPenduduk;
el('btn-cari-modul').onclick = loadModul;
el('filter-modul').onchange = loadModul;
el('filter-modul-desa').onchange = loadModul;

async function loadModul() {
  try {
    const modul = el('filter-modul').value;
    const params = new URLSearchParams();
    if (el('filter-modul-desa').value) params.set('kode_desa', el('filter-modul-desa').value);
    const rows = await api('/admin/modul/' + encodeURIComponent(modul) + '?' + params.toString());
    el('modul-count').textContent = `(${rows.length} data)`;
    const body = el('modul-body');
    body.replaceChildren();
    for (const r of rows) {
      const tr = document.createElement('tr');
      const p = r.payload || {};
      const summary = p.nama_desa || p.nama || p.judul || p.uraian || p.kode_rekening || JSON.stringify(p).slice(0, 120);
      for (const text of [r.nama_desa, r.kode_desa, r.record_key, String(summary), r.updated_at || '-']) {
        const td = document.createElement('td');
        td.textContent = text;
        tr.append(td);
      }
      const tdAct = document.createElement('td');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn-ghost btn-sm';
      btn.textContent = 'Lihat Payload';
      btn.onclick = () => openPayloadModal(r);
      tdAct.append(btn);
      tr.append(tdAct);
      body.append(tr);
    }
  } catch (err) { message(err.message); }
}

function openPayloadModal(row) {
  const p = row.payload || {};
  el('payload-title').textContent = `${row.modul} · ${row.nama_desa} (#${row.record_key})`;

  const tbody = el('payload-table-body');
  tbody.replaceChildren();
  for (const [k, v] of Object.entries(p)) {
    const tr = document.createElement('tr');
    const tdK = document.createElement('td');
    tdK.style.fontWeight = '600';
    tdK.textContent = k;
    const tdV = document.createElement('td');
    tdV.textContent = v === null || v === undefined ? '-' : (typeof v === 'object' ? JSON.stringify(v) : String(v));
    tr.append(tdK, tdV);
    tbody.append(tr);
  }

  el('payload-json-view').textContent = JSON.stringify(p, null, 2);
  setPayloadView('table');
  el('payload-dialog').showModal();
}

function setPayloadView(mode) {
  const isTable = mode === 'table';
  el('payload-table-wrap').hidden = !isTable;
  el('payload-json-view').hidden = isTable;
  el('btn-view-table').className = isTable ? 'btn-primary btn-sm' : 'btn-ghost btn-sm';
  el('btn-view-json').className = isTable ? 'btn-ghost btn-sm' : 'btn-primary btn-sm';
}

el('btn-view-table').onclick = () => setPayloadView('table');
el('btn-view-json').onclick = () => setPayloadView('json');
el('payload-close').onclick = () => el('payload-dialog').close();
el('refresh').onclick = refresh;

for (const form of document.forms) {
  form.onsubmit = async event => {
    event.preventDefault();
    message('');
    const data = Object.fromEntries(new FormData(form));
    const isLogin = form.id === 'login';
    const button = form.querySelector('.btn-primary');
    button.disabled = true;
    try {
      const response = await api(isLogin ? 'login' : '/admin/desa', data);
      form.reset();
      if (!isLogin) {
        el('village').textContent = data.nama + ' (' + data.kode + ')';
        el('token').value = response.token;
        el('result').showModal();
      }
      await load();
    } catch (err) {
      message(err.message);
      if (isLogin) refresh();
    } finally {
      button.disabled = false;
    }
  };
}

el('copy').onclick = async () => {
  try {
    await navigator.clipboard.writeText(el('token').value);
    el('copy').textContent = 'Tersalin';
  } catch {
    el('token').select();
    el('copy').textContent = 'Salin secara manual';
  }
};
el('done').onclick = () => el('result').close();
el('result').onclose = () => {
  el('token').value = '';
  el('copy').textContent = 'Salin Token';
};
el('logout').onclick = async () => {
  try {
    await api('logout', {});
    location.reload();
  } catch (err) { message(err.message); }
};

load(true);
