async function forwardToSadaJabar(modul, kodeDesa, recordKey, payload) {
  if (process.env.SADAJABAR_ENABLED !== 'true') return { forwarded: false, reason: 'disabled' };
  if (payload?.status !== 'final') return { forwarded: false, reason: 'draft' };

  const baseUrl = (process.env.SADAJABAR_BASE_URL || '').replace(/\/+$/, '');
  const token = process.env.SADAJABAR_TOKEN || '';
  if (!baseUrl || !token) return { forwarded: false, reason: 'missing_config' };

  const endpoint = modul === 'sadajabar-keluarga' ? '/api/keluarga' : '/api/individu';
  const res = await fetch(`${baseUrl}${endpoint}`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify({ kode_desa: kodeDesa, record_key: recordKey, payload }),
  });

  if (!res.ok) {
    throw new Error(`SadaJabar HTTP ${res.status}`);
  }
  return { forwarded: true };
}

module.exports = { forwardToSadaJabar };
