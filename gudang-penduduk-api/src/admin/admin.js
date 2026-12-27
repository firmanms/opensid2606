const el = id => document.getElementById(id);
const message = text => el('error').textContent = text;
function refresh() {
  el('answer').value = '';
  el('quiz').src = 'captcha?t=' + Date.now();
}
function showLogin() {
  el('dashboard').hidden = el('logout').hidden = true;
  el('login').hidden = false;
  el('list').replaceChildren();
  refresh();
}
async function api(path, body) {
  const response = await fetch(path, body ? {
    method: 'POST', headers: {'Content-Type':'application/json','X-Gudang':'admin'},
    body: JSON.stringify(body)
  } : {});
  if (response.status === 204) return;
  if (response.status === 401 && path !== 'login') showLogin();
  const data = await response.json();
  if (!response.ok) throw new Error(data.message);
  return data;
}
async function load(initial = false) {
  try {
    const rows = await api('desa');
    el('login').hidden = true;
    el('dashboard').hidden = el('logout').hidden = false;
    el('count').textContent = rows.length;
    el('list').replaceChildren();
    for (const row of rows) {
      const item = document.createElement('div');
      item.className = 'entry';
      const info = document.createElement('section');
      const code = document.createElement('div');
      code.textContent = row.kode_desa;
      const syncInfo = document.createElement('div');
      if (row.last_sync_status === 'success') {
        syncInfo.textContent = 'Terhubung · ' + (row.last_direction || 'sync') + ' (' + (row.last_total_synced ?? 0) + ' data) · ' + (row.last_sync_at || '');
        syncInfo.style.color = '#146c43';
      } else if (row.last_sync_status === 'failed') {
        syncInfo.textContent = 'Gagal sinkron · ' + (row.last_sync_at || '');
        syncInfo.style.color = '#b02a37';
      } else {
        syncInfo.textContent = 'Belum pernah terhubung / sinkron';
        syncInfo.style.color = '#6c757d';
      }
      info.append(row.nama_desa, code, syncInfo);
      const side = document.createElement('div');
      side.style.display = 'flex';
      side.style.flexDirection = 'column';
      side.style.alignItems = 'flex-end';
      side.style.gap = '6px';
      const status = document.createElement('small');
      status.textContent = row.is_active ? 'Aktif' : 'Nonaktif';
      const actions = document.createElement('div');
      actions.style.display = 'flex';
      actions.style.gap = '4px';

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.textContent = 'Edit';
      editBtn.onclick = async () => {
        const newKode = prompt('Kode desa (10 digit):', row.kode_desa);
        if (newKode === null || !newKode.trim()) return;
        const nama = prompt('Nama desa:', row.nama_desa);
        if (nama === null || !nama.trim()) return;
        const aktif = confirm('Aktifkan akses desa ini? (OK = Aktif, Batal = Nonaktif)');
        try {
          await api('/admin/desa/update', {
            kode: row.kode_desa,
            new_kode: newKode.trim(),
            nama: nama.trim(),
            is_active: aktif ? 1 : 0
          });
          await load();
        } catch (err) { message(err.message); }
      };

      const tokenBtn = document.createElement('button');
      tokenBtn.type = 'button';
      tokenBtn.textContent = 'Token baru';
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
  } catch (err) {
    if (!initial || el('login').hidden) message(err.message);
  }
}
el('refresh').onclick = refresh;
for (const form of document.forms) {
  form.onsubmit = async event => {
    event.preventDefault();
    message('');
    const data = Object.fromEntries(new FormData(form));
    const login = form.id === 'login';
    const button = form.querySelector('.primary');
    button.disabled = true;
    try {
      const response = await api(login ? 'login' : 'desa', data);
      form.reset();
      if (!login) {
        el('village').textContent = data.nama + ' (' + data.kode + ')';
        el('token').value = response.token;
        el('result').showModal();
      }
      await load();
    } catch (err) {
      message(err.message);
      if (login) refresh();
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
  el('copy').textContent = 'Salin token';
};
el('logout').onclick = async () => {
  try {
    await api('logout', {});
    location.reload();
  } catch (err) { message(err.message); }
};
load(true);
