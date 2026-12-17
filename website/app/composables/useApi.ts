import type { FetchError } from 'ofetch'

export function normalizeApiError(err: unknown): string {
  const fetchErr = err as FetchError<{ message?: string }> | undefined
  const status = fetchErr?.statusCode ?? fetchErr?.response?.status

  if (status === 404) {
    return 'Data yang Anda cari tidak ditemukan.'
  }
  if (status === 422) {
    return 'Filter atau kata kunci pencarian tidak valid. Silakan periksa kembali.'
  }
  if (status === 429) {
    return 'Terlalu banyak permintaan. Mohon tunggu beberapa detik lalu coba lagi.'
  }
  if (status && status >= 500) {
    return 'Layanan sedang mengalami gangguan sementara. Silakan coba lagi beberapa saat lagi.'
  }

  return 'Tidak dapat terhubung ke server katalog. Pastikan koneksi internet Anda stabil.'
}

export const useApi = () => {
  const config = useRuntimeConfig()

  const api = $fetch.create({
    baseURL: config.public.apiBase,
    retry: 1,
    timeout: 10000,
    headers: {
      Accept: 'application/json',
    },
  })

  return api
}
