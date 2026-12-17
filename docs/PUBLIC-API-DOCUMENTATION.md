# Public REST API Documentation (`/api/v1`)

**Service:** i2ndstore ERP Public API  
**Version:** `v1`  
**Local Base URL:** `http://localhost:8000/api/v1`  
**Website Local URL:** `http://localhost:3000` (`./website`)  
**Format:** REST + JSON (`UTF-8`, stateless, read-only public catalog)

---

## 1. General Conventions

### 1.1. Standardized Success Response
```json
{
  "success": true,
  "message": "Request successful",
  "data": {},
  "meta": {}
}
```

Paginated responses include `meta.current_page`, `meta.per_page`, `meta.total`, `meta.last_page`, and `meta.stock_as_of`.

### 1.2. Standardized Error Response
```json
{
  "success": false,
  "message": "Resource not found",
  "errors": {},
  "data": null
}
```

Status codes: `200`, `400`, `401`, `403`, `404`, `405`, `422`, `429`, `500`. Stack traces and internal errors are never exposed on `/api/*`.

---

## 2. Security, CORS, Rate Limiting & Locked Policies

- **CORS (`config/cors.php`):** Scoped to `api/v1/*`, methods `GET`/`HEAD`/`OPTIONS`, allowed origins via `PUBLIC_API_ALLOWED_ORIGINS` (default `http://localhost:3000`), `supports_credentials => false`.
- **Rate Limiting (`config/public_api.php`):**
  - `public-api` (`120`/min default): general catalog, branches, categories, brands, health, public-config
  - `public-api-search` (`60`/min default): `/api/v1/search`
  - `public-api-availability` (`60`/min default): `/api/v1/products/{slug}/availability`, `/api/v1/stock-summary`
- **Separate Public Profile Tables (Zero Core Table Alterations):**
  - `company_public_settings`
  - `branch_public_profiles` (`slug`, `whatsapp`, `public_phone`, `latitude`, `longitude`, `google_maps_url`, `opening_hours`, `is_public`, `sort_order`)
  - `product_public_profiles` (`slug`, `public_description`, `specifications`, `is_public`, `is_featured`, `sort_order`)
  - `product_images` (`public` disk)
  - Managed via ERP Settings UI: **`/settings/public-website`** (protected by `company.manage` permission).
- **Inventory & Privacy Rules:**
  - **No numeric stock counts exposed:** Only `in_stock`, `stock_status` (`available` | `low_stock` | `out_of_stock` | `unknown`), and `stock_label` (`Tersedia` | `Stok Terbatas` | `Tidak Tersedia`).
  - **Single Source of Truth:**
    - `SERIALIZED` products: `COUNT(*)` on `product_serials` with `status = 'AVAILABLE'` in active sellable warehouses (`STORE`, `MAIN`). Automatically excludes `RESERVED`, `RECEIVED` (QC), `IN_TRANSIT`, `RETURNED`, `UNDER_SERVICE`, `DEFECTIVE`, `SOLD`, `WRITTEN_OFF`.
    - `QUANTITY` products: `SUM(MAX(0, quantity - reserved_quantity))` on `stock_balances` in active sellable warehouses (`STORE`, `MAIN`).
  - **Public Pricing:** Uses `product_variants.default_selling_price` (never falls back to `unit_cost` or `avg_unit_cost`); returns `null` when unset or disabled.
  - **Never Exposed:** IMEI, serial numbers, unit costs, suppliers, customers, internal notes, staff personal phones, tax numbers, or private attachments.

---

## 3. Implemented Endpoints (`/api/v1`)

| Endpoint | Limiter | Cache-Control | Description |
| --- | --- | --- | --- |
| `GET /api/v1/health` | `public-api` | `no-store` | Health check (`status: ok`, `service: public-api`) |
| `GET /api/v1/public-config` | `public-api` | `public, max-age=300` | Public store branding, central contact, social links, display flags |
| `GET /api/v1/categories` | `public-api` | `public, max-age=300` | Active public categories with product counts |
| `GET /api/v1/brands` | `public-api` | `public, max-age=300` | Active public brands with product counts |
| `GET /api/v1/branches` | `public-api` | `public, max-age=300` | Active public branches (`?q=`, `?city=`) + `meta.cities` |
| `GET /api/v1/branches/{slug}` | `public-api` | `public, max-age=300` | Branch public profile (address, phone, E.164 WhatsApp, Maps URL, opening hours) |
| `GET /api/v1/products` | `public-api` | `public, max-age=30` | Paginated product listing with `variants[]`, price range, and status-only availability (`?q=`, `category`, `brand`, `branch`, `featured`, `available_only`, `sort`, `page`, `per_page`) |
| `GET /api/v1/products/{slug}` | `public-api` | `public, max-age=30` | Full product detail with `variants[]`, `images[]`, `description`, `specifications`, price, and availability |
| `GET /api/v1/products/{slug}/availability` | `public-api-availability` | `public, max-age=10` | Branch-by-branch availability status + WhatsApp + Google Maps (`?variant_id=`, `?city=`) + `meta.stock_as_of` & `meta.disclaimer` |
| `GET /api/v1/search` | `public-api-search` | `public, max-age=30` | Main cross-branch search (`?q=`, `branch_id`, `branch`, `city`, `brand`, `category`, `available_only`, `sort`, `page`, `per_page`) returning `data.products[]` with branch badges |
| `GET /api/v1/stock-summary` | `public-api-availability` | `public, max-age=10` | Aggregate global availability counts (`active_branches_count`, `total_catalog_products`, `in_stock_products_count`, `multi_branch_products_count`) |

---

## 4. Local Development & Separate Deployment

### Local Development
1. **Start ERP + Public API (`http://localhost:8000`):**
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```
2. **Start NuxtJS Website (`http://localhost:3000`):**
   ```bash
   cd website
   npm run dev
   ```

### Environment Variables
- **Backend (root `.env`):**
  - `PUBLIC_API_ALLOWED_ORIGINS=https://www.example.com`
  - `PUBLIC_API_RATE_LIMIT=120`
  - `PUBLIC_API_SEARCH_RATE_LIMIT=60`
  - `PUBLIC_API_AVAILABILITY_RATE_LIMIT=60`
  - `PUBLIC_API_LOW_STOCK_THRESHOLD=3`
- **Website (`./website/.env`):**
  - `NUXT_PUBLIC_API_BASE=https://api.example.com/api/v1`
  - `NUXT_PUBLIC_SITE_URL=https://www.example.com`
