import { api } from './api'

let privateKey = null
let currentKeyStorageName = null

const bytesToBase64 = (value) => btoa(String.fromCharCode(...new Uint8Array(value)))
const base64ToBytes = (value) => Uint8Array.from(atob(value), (char) => char.charCodeAt(0))
const randomBytes = (length) => crypto.getRandomValues(new Uint8Array(length))

const deriveStorageKey = async (password, salt) => {
  const material = await crypto.subtle.importKey('raw', new TextEncoder().encode(password), 'PBKDF2', false, ['deriveKey'])
  return crypto.subtle.deriveKey(
    { name: 'PBKDF2', salt, iterations: 310000, hash: 'SHA-256' },
    material,
    { name: 'AES-GCM', length: 256 },
    false,
    ['encrypt', 'decrypt'],
  )
}

const toPem = (bytes) => {
  const encoded = btoa(String.fromCharCode(...new Uint8Array(bytes)))
  const lines = encoded.match(/.{1,64}/g)?.join('\n') || encoded
  return `-----BEGIN PUBLIC KEY-----\n${lines}\n-----END PUBLIC KEY-----`
}

const importPrivateKey = (pkcs8) => crypto.subtle.importKey(
  'pkcs8', pkcs8,
  { name: 'RSA-OAEP', hash: 'SHA-256' },
  false,
  ['decrypt'],
)

const openKeyDatabase = () => new Promise((resolve, reject) => {
  const request = indexedDB.open('carnet-photo-keys', 1)
  request.onupgradeneeded = () => request.result.createObjectStore('unlocked')
  request.onsuccess = () => resolve(request.result)
  request.onerror = () => reject(new Error('No se pudo abrir el almacén local de claves de fotos'))
})

const saveUnlockedPrivateKey = async (storageName, key) => {
  const db = await openKeyDatabase()
  try {
    await new Promise((resolve, reject) => {
      const transaction = db.transaction('unlocked', 'readwrite')
      transaction.objectStore('unlocked').put(key, storageName)
      transaction.oncomplete = resolve
      transaction.onerror = () => reject(new Error('No se pudo guardar la clave de fotos para esta sesión'))
      transaction.onabort = () => reject(new Error('Se canceló el guardado de la clave de fotos'))
    })
  } finally {
    db.close()
  }
}

const loadUnlockedPrivateKey = async (storageName) => {
  const db = await openKeyDatabase()
  try {
    return await new Promise((resolve, reject) => {
      const transaction = db.transaction('unlocked', 'readonly')
      const request = transaction.objectStore('unlocked').get(storageName)
      let key = null
      request.onsuccess = () => { key = request.result || null }
      request.onerror = () => reject(new Error('No se pudo recuperar la clave de fotos de esta sesión'))
      transaction.oncomplete = () => resolve(key)
      transaction.onerror = () => reject(new Error('No se pudo recuperar la clave de fotos de esta sesión'))
    })
  } finally {
    db.close()
  }
}

export function clearPhotoKeySession() {
  const storageName = currentKeyStorageName || sessionStorage.getItem('photo_key_storage_name')
  privateKey = null
  currentKeyStorageName = null
  sessionStorage.removeItem('photo_key_storage_name')
  if (!storageName) return Promise.resolve()

  return openKeyDatabase().then((db) => new Promise((resolve, reject) => {
    const transaction = db.transaction('unlocked', 'readwrite')
    transaction.objectStore('unlocked').delete(storageName)
    transaction.oncomplete = () => {
      db.close()
      resolve()
    }
    transaction.onerror = () => {
      db.close()
      reject(new Error('No se pudo borrar la clave de fotos al cerrar sesión'))
    }
    transaction.onabort = () => {
      db.close()
      reject(new Error('Se canceló el borrado de la clave de fotos'))
    }
  }))
}

export async function initializePhotoKeys(usuario, password) {
  const secureContext = globalThis.isSecureContext
    || (typeof window !== 'undefined' && window.location?.protocol === 'http:' && ['localhost', '127.0.0.1'].includes(window.location.hostname))
  if (!secureContext || !globalThis.crypto?.subtle) {
    throw new Error('El cifrado de fotos requiere HTTPS. Las fotos JPEG directas siguen disponibles.')
  }
  const identity = String(usuario || '').trim().toLowerCase()
  if (!identity || !password) throw new Error('Falta la identidad o contraseña de la cuenta local')
  currentKeyStorageName = `carnet-photo-key-v1:${identity}`
  sessionStorage.setItem('photo_key_storage_name', currentKeyStorageName)

  let saved = JSON.parse(localStorage.getItem(currentKeyStorageName) || 'null')
  let publicKeyPem = saved?.public_key || ''
  let pkcs8
  try {
    if (!saved?.private_key) throw new Error('No existe una clave local')
    const wrappingKey = await deriveStorageKey(password, base64ToBytes(saved.salt))
    pkcs8 = await crypto.subtle.decrypt(
      { name: 'AES-GCM', iv: base64ToBytes(saved.iv) },
      wrappingKey,
      base64ToBytes(saved.private_key),
    )
  } catch {
    const pair = await crypto.subtle.generateKey(
      { name: 'RSA-OAEP', modulusLength: 3072, publicExponent: new Uint8Array([1, 0, 1]), hash: 'SHA-256' },
      true,
      ['encrypt', 'decrypt'],
    )
    pkcs8 = await crypto.subtle.exportKey('pkcs8', pair.privateKey)
    publicKeyPem = toPem(await crypto.subtle.exportKey('spki', pair.publicKey))
    const salt = randomBytes(16)
    const iv = randomBytes(12)
    const wrappingKey = await deriveStorageKey(password, salt)
    const encryptedPrivateKey = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, wrappingKey, pkcs8)
    saved = {
      version: 1,
      public_key: publicKeyPem,
      salt: bytesToBase64(salt),
      iv: bytesToBase64(iv),
      private_key: bytesToBase64(encryptedPrivateKey),
    }
    localStorage.setItem(currentKeyStorageName, JSON.stringify(saved))
  }

  privateKey = await importPrivateKey(pkcs8)
  await saveUnlockedPrivateKey(currentKeyStorageName, privateKey)
  await api.put('/usuarios/clave-publica', { clave_publica: publicKeyPem }, {
    headers: { Accept: 'application/json' },
  })
}

export async function decryptPhotoPayload(value) {
  let payload = value
  if (payload instanceof Blob) payload = await payload.text()
  if (typeof payload === 'string') payload = JSON.parse(payload)
  if (payload?.algorithm !== 'RSA-OAEP-256+A256GCM') {
    throw new Error('El servidor no devolvió una respuesta cifrada de foto válida')
  }
  if (!privateKey) {
    if (!currentKeyStorageName) currentKeyStorageName = sessionStorage.getItem('photo_key_storage_name')
    if (currentKeyStorageName) privateKey = await loadUnlockedPrivateKey(currentKeyStorageName)
    if (!privateKey) throw new Error('Vuelve a iniciar sesión para preparar el acceso a fotos')
  }
  const aesKeyBytes = await crypto.subtle.decrypt(
    { name: 'RSA-OAEP' },
    privateKey,
    base64ToBytes(payload.encrypted_key),
  )
  const aesKey = await crypto.subtle.importKey('raw', aesKeyBytes, 'AES-GCM', false, ['decrypt'])
  const plaintext = await crypto.subtle.decrypt(
    { name: 'AES-GCM', iv: base64ToBytes(payload.nonce) },
    aesKey,
    base64ToBytes(payload.ciphertext),
  )
  return new Blob([plaintext], { type: payload.content_type || 'application/octet-stream' })
}
