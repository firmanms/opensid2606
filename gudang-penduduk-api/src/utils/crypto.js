const crypto = require('crypto');

const ALGORITHM = 'aes-256-gcm';
const IV_LENGTH = 12;

function getEncryptionKey() {
  const raw = process.env.ENCRYPTION_KEY || '';
  if (!raw) {
    throw new Error('ENCRYPTION_KEY belum diatur di file .env');
  }
  // Terima key hex 64 karakter (32 byte) atau hash SHA-256 dari passphrase
  if (/^[0-9a-fA-F]{64}$/.test(raw)) {
    return Buffer.from(raw, 'hex');
  }
  return crypto.createHash('sha256').update(raw).digest();
}

function getHashPepper() {
  const raw = process.env.HASH_PEPPER || process.env.ENCRYPTION_KEY || '';
  if (!raw) {
    throw new Error('HASH_PEPPER belum diatur di file .env');
  }
  return raw;
}

function encrypt(plaintext) {
  if (plaintext === null || plaintext === undefined || String(plaintext).trim() === '') {
    return null;
  }
  const key = getEncryptionKey();
  const iv = crypto.randomBytes(IV_LENGTH);
  const cipher = crypto.createCipheriv(ALGORITHM, key, iv);

  const encrypted = Buffer.concat([
    cipher.update(String(plaintext).trim(), 'utf8'),
    cipher.final(),
  ]);
  const tag = cipher.getAuthTag();

  // Format: iv:authTag:ciphertext (base64)
  return `${iv.toString('base64')}:${tag.toString('base64')}:${encrypted.toString('base64')}`;
}

function decrypt(payload) {
  if (!payload) return null;
  const parts = String(payload).split(':');
  if (parts.length !== 3) {
    return null;
  }
  const [ivB64, tagB64, dataB64] = parts;
  const key = getEncryptionKey();
  const iv = Buffer.from(ivB64, 'base64');
  const tag = Buffer.from(tagB64, 'base64');
  const data = Buffer.from(dataB64, 'base64');

  const decipher = crypto.createDecipheriv(ALGORITHM, key, iv);
  decipher.setAuthTag(tag);

  const decrypted = Buffer.concat([decipher.update(data), decipher.final()]);
  return decrypted.toString('utf8');
}

function blindIndex(value) {
  if (value === null || value === undefined || String(value).trim() === '') {
    return null;
  }
  return crypto
    .createHmac('sha256', getHashPepper())
    .update(String(value).trim())
    .digest('hex');
}

module.exports = { encrypt, decrypt, blindIndex };
