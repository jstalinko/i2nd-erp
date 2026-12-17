<?php

namespace Database\Seeders;

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Models\Company;
use App\Models\CompanyPublicSetting;
use App\Models\Product;
use App\Models\ProductPublicProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Development / example seeder for Public Website profiles (company, branches, products).
 * Idempotent: safe to run multiple times.
 */
class PublicCatalogProfileSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->active()->orderBy('id')->first();
        if (! $company) {
            return;
        }

        CompanyPublicSetting::query()->updateOrCreate(
            ['company_id' => $company->id],
            [
                'website_title' => 'i2ndstore',
                'tagline' => 'Temukan smartphone baru, second berkualitas, dan aksesoris original di cabang terdekat.',
                'short_description' => 'Pusat smartphone baru, second berkualitas, dan aksesoris original di seluruh cabang i2ndstore.',
                'central_phone' => '0291-591001',
                'central_whatsapp' => '6281200001001',
                'central_email' => 'halo@i2ndstore.example',
                'central_address' => 'Jl. Pemuda No. 1, Jepara, Jawa Tengah 59411',
                'social_links' => [
                    'instagram' => 'https://instagram.com/i2ndstore',
                    'tiktok' => 'https://tiktok.com/@i2ndstore',
                ],
                'show_public_price' => true,
                'show_sparepart_category' => false,
                'sellable_warehouse_types' => [
                    WarehouseType::STORE->value,
                    WarehouseType::MAIN->value,
                ],
                'low_stock_threshold' => 3,
            ]
        );

        $defaultHours = [
            'monday' => '09:00-21:00',
            'tuesday' => '09:00-21:00',
            'wednesday' => '09:00-21:00',
            'thursday' => '09:00-21:00',
            'friday' => '09:00-21:00',
            'saturday' => '09:00-21:00',
            'sunday' => '10:00-20:00',
        ];

        $branchGeo = [
            'JPR' => ['slug' => 'jepara', 'wa' => '6281200001001', 'lat' => -6.5888, 'lng' => 110.6684],
            'KDS' => ['slug' => 'kudus', 'wa' => '6281200001002', 'lat' => -6.8048, 'lng' => 110.8405],
            'DMK' => ['slug' => 'demak', 'wa' => '6281200001003', 'lat' => -6.8949, 'lng' => 110.6374],
            'PTI' => ['slug' => 'pati', 'wa' => '6281200001004', 'lat' => -6.7559, 'lng' => 111.0380],
            'KLN' => ['slug' => 'klaten', 'wa' => '6281200001005', 'lat' => -7.7058, 'lng' => 110.6064],
            'SLT' => ['slug' => 'salatiga', 'wa' => '6281200001006', 'lat' => -7.3305, 'lng' => 110.5084],
            'PML' => ['slug' => 'pemalang', 'wa' => '6281200001007', 'lat' => -6.8906, 'lng' => 109.3808],
            'KDL' => ['slug' => 'kendal', 'wa' => '6281200001008', 'lat' => -6.9261, 'lng' => 110.2037],
            'CB-01' => ['slug' => 'pusat-jakarta', 'wa' => '6281200001009', 'lat' => -6.2088, 'lng' => 106.8456],
        ];

        $branches = Branch::query()->forCompany($company->id)->orderBy('id')->get();
        foreach ($branches as $idx => $branch) {
            $meta = $branchGeo[$branch->code] ?? null;
            $slug = $meta['slug'] ?? Str::slug($branch->city.'-'.$branch->code);

            BranchPublicProfile::query()->firstOrCreate(
                ['branch_id' => $branch->id],
                [
                    'company_id' => $company->id,
                    'slug' => $slug,
                    'whatsapp' => $meta['wa'] ?? '62812000010'.str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT),
                    'public_phone' => $branch->phone,
                    'latitude' => $meta['lat'] ?? null,
                    'longitude' => $meta['lng'] ?? null,
                    'opening_hours' => $defaultHours,
                    'is_public' => true,
                    'sort_order' => $idx + 1,
                ]
            );
        }

        $seedImagesBySku = [
            'PROD-IP15P' => [
                '/images/products/iphone-apple.png',
                '/images/products/iphone-duo.jpg',
            ],
            'PROD-IP13-USD' => [
                '/images/products/iphone-duo.jpg',
                '/images/products/iphone-apple.png',
            ],
            'PROD-S24U' => [
                'https://placehold.co/800x600/1d1d1f/ffffff.png?text=Samsung+Galaxy+S24+Ultra',
            ],
            'PROD-XM14' => [
                'https://placehold.co/800x600/18181b/f4f4f5.png?text=Xiaomi+14',
            ],
            'PROD-CHG-ANK30' => [
                'https://placehold.co/800x600/f5f5f7/1d1d1f.png?text=Anker+Nano+30W',
            ],
            'PROD-CBL-BAS100' => [
                'https://placehold.co/800x600/f5f5f7/1d1d1f.png?text=Baseus+USB-C+100W',
            ],
            'PROD-TG-IP15P' => [
                'https://placehold.co/800x600/f5f5f7/1d1d1f.png?text=Tempered+Glass+iPhone+15+Pro',
            ],
        ];

        $products = Product::query()->forCompany($company->id)->with('category')->orderBy('id')->get();
        foreach ($products as $idx => $product) {
            if (isset($seedImagesBySku[$product->sku])) {
                $product->forceFill([
                    'images' => $seedImagesBySku[$product->sku],
                ])->save();
            }

            $baseSlug = Str::slug($product->name);
            $slug = $baseSlug !== '' ? $baseSlug : Str::slug($product->sku);
            if (ProductPublicProfile::query()->where('company_id', $company->id)->where('slug', $slug)->where('product_id', '!=', $product->id)->exists()) {
                $slug .= '-'.strtolower($product->sku);
            }

            $isSparepart = strtoupper((string) $product->category?->code) === 'SPAREPART';

            ProductPublicProfile::query()->firstOrCreate(
                ['product_id' => $product->id],
                [
                    'company_id' => $company->id,
                    'slug' => $slug,
                    'is_public' => ! $isSparepart,
                    'is_featured' => ! $isSparepart && $idx < 4,
                    'sort_order' => $idx + 1,
                ]
            );
        }
    }
}
