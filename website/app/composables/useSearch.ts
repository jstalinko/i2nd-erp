import type { ApiResponse } from '~/types/api'
import type { Product } from '~/types/product'

export interface SearchQueryParams {
  q?: string
  branch_id?: string | number
  branch?: string
  city?: string
  brand?: string
  brand_id?: string | number
  category?: string
  category_id?: string | number
  available_only?: boolean
  sort?: string
  page?: number
  per_page?: number
}

export const useSearch = () => {
  const api = useApi()

  const searchProducts = (params: SearchQueryParams = {}) => {
    const cleanParams = Object.fromEntries(
      Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== ''),
    )
    return api<ApiResponse<{ products: Product[] }>>('/search', { query: cleanParams })
  }

  return {
    searchProducts,
  }
}
