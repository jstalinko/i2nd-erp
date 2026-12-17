export interface ApiMeta {
  current_page?: number
  per_page?: number
  total?: number
  last_page?: number
  stock_as_of?: string
  disclaimer?: string
  cities?: string[]
  version?: string
  timestamp?: string
}

export interface ApiResponse<T> {
  success: boolean
  message: string
  data: T
  meta: ApiMeta
}

export interface PublicConfig {
  company_name: string
  website_title: string
  tagline: string | null
  short_description: string | null
  logo_url: string | null
  currency: string
  timezone: string
  contact: {
    phone: string | null
    whatsapp: string | null
    email: string | null
    address: string | null
  }
  social_links: Record<string, string>
  display: {
    show_price: boolean
    show_exact_stock: boolean
  }
}

export interface StockSummary {
  active_branches_count: number
  total_catalog_products: number
  in_stock_products_count: number
  multi_branch_products_count: number
}
