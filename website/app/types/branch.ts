export interface Branch {
  id: number
  code: string
  name: string
  slug: string
  address: string
  city: string
  province: string
  postal_code: string | null
  phone: string | null
  whatsapp: string | null
  latitude: number | null
  longitude: number | null
  google_maps_url: string | null
  opening_hours: Record<string, string> | null
  is_active: boolean
}
