import axios from 'axios'

export const photoApiBaseURL = (import.meta.env.VITE_PHOTO_API_URL || 'https://biometrico.unap.edu.pe/biometrico/fotos-api').replace(/\/$/, '')
export const api = axios.create({ baseURL: photoApiBaseURL })

api.interceptors.request.use((config) => {
  const token = sessionStorage.getItem('fotos_api_token')
  if (token) config.headers.Authorization = `Bearer ${token}`

  // Evita heredar el header global de Laravel (X-Requested-With), que no está permitido
  // por la política CORS del API externa de fotos.
  if (config.headers.delete) {
    config.headers.delete('X-Requested-With')
  }
  delete config.headers['X-Requested-With']
  delete config.headers['x-requested-with']
  return config
})

export async function fetchPhoto(path, { idProceso = null, etapa = null, idRol = null } = {}) {
  const directJpeg = /\/fotos\/jpg\/[^/]+$/.test(path)
  const params = {}

  if (!directJpeg && etapa) params.etapa = etapa
  if (!directJpeg && Number(idRol) === 1 && Number(idProceso)) {
    params.id_proceso = Number(idProceso)
  }

  const response = await api.get(path, {
    params,
    responseType: directJpeg ? 'blob' : 'json',
    headers: {
      Accept: directJpeg ? 'image/jpeg' : 'application/json',
    },
  })

  if (directJpeg) {
    return URL.createObjectURL(response.data)
  }

  const { decryptPhotoPayload } = await import('./photoCrypto')
  return URL.createObjectURL(await decryptPhotoPayload(response.data))
}
