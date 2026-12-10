import axios from 'axios'

export const photoApiBaseURL = (import.meta.env.VITE_PHOTO_API_URL || 'https://biometrico.unap.edu.pe/biometrico/fotos-api').replace(/\/$/, '')
export const api = axios.create({ baseURL: photoApiBaseURL })

api.interceptors.request.use((config) => {
  const token = sessionStorage.getItem('fotos_api_token')
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

export async function fetchPhoto(path) {
  const response = await api.get(path)
  const { decryptPhotoPayload } = await import('./photoCrypto')
  return URL.createObjectURL(await decryptPhotoPayload(response.data))
}
