export type StockStatus = 'available' | 'low_stock' | 'out_of_stock' | 'unknown'

export interface PriceInfo {
  amount: number
  currency: string
  display: string
}

export interface ProductPriceRange extends PriceInfo {
  min_amount: number
  max_amount: number
  is_range: boolean
}

export interface AvailabilityInfo {
  in_stock: boolean
  stock_status: StockStatus
  stock_label: string
  available_branches: number
}

export interface ProductVariant {
  id: number
  sku: string
  variant_name: string
  color: string | null
  capacity: string | null
  condition: 'NEW' | 'USED' | 'REFURBISHED'
  condition_label: string
  price: PriceInfo | null
  availability: AvailabilityInfo
}

export interface ProductImageItem {
  id: number | null
  url: string
  alt_text: string
  is_primary: boolean
  variant_id: number | null
  is_placeholder?: boolean
}

export interface ProductBranchBadge {
  id: number
  name: string
  slug: string
  city: string
  whatsapp: string | null
  in_stock: boolean
  stock_status: StockStatus
  stock_label: string
}

export interface Product {
  id: number
  sku: string
  name: string
  slug: string
  product_type: 'SERIALIZED' | 'QUANTITY'
  is_featured: boolean
  brand: {
    id: number
    name: string
    slug: string
  } | null
  category: {
    id: number
    name: string
    slug: string
  } | null
  image: string | null
  price: ProductPriceRange | null
  availability: AvailabilityInfo
  variants: ProductVariant[]
  branches?: ProductBranchBadge[]
  description?: string | null
  specifications?: Record<string, string>
  images?: ProductImageItem[]
}

export interface Category {
  id: number
  parent_id: number | null
  name: string
  slug: string
  products_count: number
}

export interface Brand {
  id: number
  name: string
  slug: string
  products_count: number
}

export interface ProductAvailabilityBranch {
  branch_id: number
  branch_name: string
  branch_slug: string
  address: string
  city: string
  province: string
  phone: string | null
  whatsapp: string | null
  latitude: number | null
  longitude: number | null
  google_maps_url: string | null
  opening_hours: Record<string, string> | null
  in_stock: boolean
  stock_status: StockStatus
  stock_label: string
  variants: Array<{
    variant_id: number
    sku: string
    variant_name: string
    condition: string
    in_stock: boolean
    stock_status: StockStatus
    stock_label: string
  }>
}

export interface ProductAvailabilityData {
  product: {
    id: number
    name: string
    slug: string
  }
  availability: AvailabilityInfo
  branches: ProductAvailabilityBranch[]
}
