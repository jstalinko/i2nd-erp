import type { ApiResponse, StockSummary } from '~/types/api'
import type { Brand, Category, Product, ProductAvailabilityData } from '~/types/product'

export interface ProductQueryParams {
  q?: string
  category?: string
  category_id?: string | number
  brand?: string
  brand_id?: string | number
  branch?: string
  branch_id?: string | number
  featured?: boolean
  available_only?: boolean
  sort?: string
  page?: number
  per_page?: number
}

export const useProducts = () => {
  const api = useApi()

  const fetchProducts = (params: ProductQueryParams = {}) => {
    const cleanParams = Object.fromEntries(
      Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== ''),
    )
    return api<ApiResponse<Product[]>>('/products', { query: cleanParams })
  }

  const fetchProductDetail = (slug: string) => {
    return api<ApiResponse<Product>>(`/products/${encodeURIComponent(slug)}`)
  }

  const fetchProductAvailability = (slug: string, params: { variant_id?: number; city?: string } = {}) => {
    const cleanParams = Object.fromEntries(
      Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== ''),
    )
    return api<ApiResponse<ProductAvailabilityData>>(`/products/${encodeURIComponent(slug)}/availability`, {
      query: cleanParams,
    })
  }

  const fetchCategories = () => api<ApiResponse<Category[]>>('/categories')

  const fetchBrands = () => api<ApiResponse<Brand[]>>('/brands')

  const fetchStockSummary = () => api<ApiResponse<StockSummary>>('/stock-summary')

  return {
    fetchProducts,
    fetchProductDetail,
    fetchProductAvailability,
    fetchCategories,
    fetchBrands,
    fetchStockSummary,
  }
}
