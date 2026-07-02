import axios from 'axios'

const BASE_URL = '/api/v1'

const http = axios.create({
  baseURL: BASE_URL,
  withCredentials: true,
})

let csrfToken = null
let csrfPromise = null

async function fetchCsrfToken(force = false) {
  if (csrfToken && !force) return csrfToken
  if (csrfPromise && !force) return csrfPromise
  csrfPromise = http
    .get('/auth/csrf-token')
    .then((res) => {
      csrfToken = res.data?.data?.csrf_token || null
      return csrfToken
    })
    .finally(() => {
      csrfPromise = null
    })
  return csrfPromise
}

export class ApiError extends Error {
  constructor(message, errors, status, code) {
    super(message || 'خطای ناشناخته‌ای رخ داد.')
    this.name = 'ApiError'
    this.errors = errors || {}
    this.status = status
    this.code = code
  }
}

const MUTATING_METHODS = new Set(['post', 'put', 'patch', 'delete'])

function isFormData(data) {
  return typeof FormData !== 'undefined' && data instanceof FormData
}

async function request(method, url, { data, params, responseType, retry = true } = {}) {
  const config = { method, url, params, responseType }

  if (MUTATING_METHODS.has(method)) {
    const token = await fetchCsrfToken()
    config.headers = { 'X-CSRF-Token': token || '' }
    if (isFormData(data)) {
      config.data = data
    } else if (data !== undefined) {
      config.data = data
    }
  } else if (data !== undefined) {
    config.data = data
  }

  try {
    const res = await http.request(config)

    // Binary/blob responses (xlsx exports, print-card HTML fetched as blob) bypass envelope.
    if (responseType === 'blob' || responseType === 'text') {
      return res.data
    }

    const body = res.data
    if (body && typeof body === 'object' && 'ok' in body) {
      if (!body.ok) {
        throw new ApiError(body.message, body.errors, res.status, body.code)
      }
      return { data: body.data, meta: body.meta, message: body.message }
    }
    return { data: body }
  } catch (err) {
    if (err instanceof ApiError) throw err

    const status = err.response?.status
    const body = err.response?.data

    // CSRF token expired/invalid - refetch once and retry.
    if (status === 419 && retry) {
      await fetchCsrfToken(true)
      return request(method, url, { data, params, responseType, retry: false })
    }

    if (body && typeof body === 'object' && 'message' in body) {
      throw new ApiError(body.message, body.errors, status, body.code)
    }

    if (err.code === 'ERR_NETWORK' || !err.response) {
      throw new ApiError('ارتباط با سرور برقرار نشد. اتصال اینترنت خود را بررسی کنید.', {}, 0, 'network_error')
    }

    throw new ApiError('خطای ناشناخته‌ای در ارتباط با سرور رخ داد.', {}, status, 'unknown_error')
  }
}

export const api = {
  get: (url, params) => request('get', url, { params }),
  post: (url, data) => request('post', url, { data }),
  put: (url, data) => request('put', url, { data }),
  patch: (url, data) => request('patch', url, { data }),
  delete: (url, data) => request('delete', url, { data }),
  download: (url, params) => request('get', url, { params, responseType: 'blob' }),
  downloadPost: (url, data) => request('post', url, { data, responseType: 'blob' }),
  ensureCsrf: () => fetchCsrfToken(),
}

/** Triggers a real browser file download from a blob response (e.g. xlsx export). */
export function downloadBlob(blob, filename) {
  const url = window.URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.URL.revokeObjectURL(url)
}

export default api
