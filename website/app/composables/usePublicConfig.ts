import type { ApiResponse, PublicConfig } from '~/types/api'

function sanitizeBrandName(raw: string | null | undefined): string {
  if (!raw || !raw.trim()) return 'i2ndstore'
  const cleaned = raw.replace(/\s+retail\b/gi, '').trim()
  return cleaned || 'i2ndstore'
}

const DEFAULT_CONFIG: PublicConfig = {
  company_name: 'i2ndstore',
  website_title: 'i2ndstore',
  tagline: 'Temukan gadget impian Anda di cabang terdekat.',
  short_description:
    'Pusat smartphone baru, second berkualitas, dan aksesoris original di seluruh cabang i2ndstore.',
  logo_url: null,
  currency: 'IDR',
  timezone: 'Asia/Jakarta',
  contact: {
    phone: null,
    whatsapp: null,
    email: null,
    address: null,
  },
  social_links: {},
  display: {
    show_price: true,
    show_exact_stock: false,
  },
}

export const usePublicConfig = () => {
  const api = useApi()

  return useAsyncData<PublicConfig>(
    'public-config',
    async () => {
      try {
        const res = await api<ApiResponse<PublicConfig>>('/public-config')
        if (!res.data) return DEFAULT_CONFIG
        const brand = sanitizeBrandName(res.data.company_name)
        return {
          ...res.data,
          company_name: brand,
          website_title: res.data.website_title
            ? res.data.website_title.replace(/\s+retail\b/gi, '').trim()
            : brand,
        }
      } catch {
        return DEFAULT_CONFIG
      }
    },
    {
      default: () => DEFAULT_CONFIG,
    },
  )
}
