<?php

use App\Enums\ProductCondition;
use App\Enums\ProductType;
use App\Enums\SerialStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyPublicSetting;
use App\Models\Product;
use App\Models\ProductPublicProfile;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buildPublicCatalogFixture(): array
{
    $company = Company::query()->create([
        'name' => 'i2ndstore Retail',
        'code' => 'I2ND',
        'legal_name' => 'PT i2ndstore Nusantara',
        'tax_number' => '99.888.777.6-555.000',
        'currency_code' => 'IDR',
        'timezone' => 'Asia/Jakarta',
        'locale' => 'id_ID',
        'is_active' => true,
    ]);

    CompanyPublicSetting::query()->create([
        'company_id' => $company->id,
        'website_title' => 'i2ndstore Official Catalog',
        'tagline' => 'Cari HP di Semua Cabang',
        'short_description' => 'Katalog multi-cabang i2ndstore.',
        'central_phone' => '0291-591001',
        'central_whatsapp' => '6281200001001',
        'central_email' => 'halo@i2ndstore.test',
        'show_public_price' => true,
        'show_sparepart_category' => false,
        'sellable_warehouse_types' => [WarehouseType::STORE->value, WarehouseType::MAIN->value],
        'low_stock_threshold' => 2,
    ]);

    $branchKudus = Branch::query()->create([
        'company_id' => $company->id,
        'code' => 'KDS',
        'name' => 'Cabang Kudus',
        'address' => 'Jl. Sunan Muria No. 12',
        'city' => 'Kudus',
        'province' => 'Jawa Tengah',
        'postal_code' => '59313',
        'phone' => '0291-437002',
        'is_active' => true,
    ]);
    BranchPublicProfile::query()->create([
        'company_id' => $company->id,
        'branch_id' => $branchKudus->id,
        'slug' => 'kudus',
        'whatsapp' => '6281200001002',
        'latitude' => -6.8048,
        'longitude' => 110.8405,
        'opening_hours' => ['monday' => '09:00-21:00'],
        'is_public' => true,
        'sort_order' => 1,
    ]);

    $branchJepara = Branch::query()->create([
        'company_id' => $company->id,
        'code' => 'JPR',
        'name' => 'Cabang Jepara',
        'address' => 'Jl. Pemuda No. 1',
        'city' => 'Jepara',
        'province' => 'Jawa Tengah',
        'postal_code' => '59411',
        'phone' => '0291-591001',
        'is_active' => true,
    ]);
    BranchPublicProfile::query()->create([
        'company_id' => $company->id,
        'branch_id' => $branchJepara->id,
        'slug' => 'jepara',
        'whatsapp' => '6281200001001',
        'is_public' => true,
        'sort_order' => 2,
    ]);

    $branchHidden = Branch::query()->create([
        'company_id' => $company->id,
        'code' => 'WH-INT',
        'name' => 'Gudang Internal',
        'address' => 'Jl. Rahasia No. 99',
        'city' => 'Semarang',
        'province' => 'Jawa Tengah',
        'is_active' => true,
    ]);
    BranchPublicProfile::query()->create([
        'company_id' => $company->id,
        'branch_id' => $branchHidden->id,
        'slug' => 'internal',
        'is_public' => false,
    ]);

    $whKudusMain = Warehouse::query()->create([
        'branch_id' => $branchKudus->id,
        'code' => 'MAIN',
        'name' => 'Gudang Utama Kudus',
        'type' => WarehouseType::MAIN->value,
        'is_active' => true,
    ]);
    $whKudusTransit = Warehouse::query()->create([
        'branch_id' => $branchKudus->id,
        'code' => 'TRANSIT',
        'name' => 'Gudang Transit Kudus',
        'type' => WarehouseType::TRANSIT->value,
        'is_active' => true,
    ]);
    $whKudusReturn = Warehouse::query()->create([
        'branch_id' => $branchKudus->id,
        'code' => 'RETURN',
        'name' => 'Gudang Retur Kudus',
        'type' => WarehouseType::RETURN->value,
        'is_active' => true,
    ]);
    $whJeparaStore = Warehouse::query()->create([
        'branch_id' => $branchJepara->id,
        'code' => 'STORE',
        'name' => 'Gudang Toko Jepara',
        'type' => WarehouseType::STORE->value,
        'is_active' => true,
    ]);

    $unitPcs = Unit::query()->create([
        'company_id' => $company->id,
        'name' => 'Pieces',
        'abbreviation' => 'PCS',
        'precision' => 0,
        'is_active' => true,
    ]);

    $catPhone = Category::query()->create([
        'company_id' => $company->id,
        'code' => 'SMARTPHONE',
        'name' => 'Smartphone',
        'is_active' => true,
    ]);
    $catAcc = Category::query()->create([
        'company_id' => $company->id,
        'code' => 'ACCESSORY',
        'name' => 'Aksesoris',
        'is_active' => true,
    ]);
    $catSparepart = Category::query()->create([
        'company_id' => $company->id,
        'code' => 'SPAREPART',
        'name' => 'Sparepart Service',
        'is_active' => true,
    ]);

    $brandSamsung = Brand::query()->create([
        'company_id' => $company->id,
        'code' => 'SAMSUNG',
        'name' => 'Samsung',
        'is_active' => true,
    ]);
    $brandAnker = Brand::query()->create([
        'company_id' => $company->id,
        'code' => 'ANKER',
        'name' => 'Anker',
        'is_active' => true,
    ]);

    // Serialized Smartphone with 2 variants
    $phone = Product::query()->create([
        'company_id' => $company->id,
        'category_id' => $catPhone->id,
        'brand_id' => $brandSamsung->id,
        'sku' => 'PROD-A55',
        'name' => 'Samsung Galaxy A55',
        'product_type' => ProductType::SERIALIZED->value,
        'description' => 'Smartphone 5G tangguh.',
        'is_active' => true,
    ]);
    ProductPublicProfile::query()->create([
        'company_id' => $company->id,
        'product_id' => $phone->id,
        'slug' => 'samsung-galaxy-a55',
        'specifications' => ['Layar' => '6.6 inch Super AMOLED'],
        'is_public' => true,
        'is_featured' => true,
        'sort_order' => 1,
    ]);

    $vA55_128 = ProductVariant::query()->create([
        'product_id' => $phone->id,
        'sku' => 'A55-128-BLK',
        'variant_name' => '128GB Awesome Navy',
        'color' => 'Awesome Navy',
        'capacity' => '128GB',
        'condition' => ProductCondition::NEW->value,
        'unit_id' => $unitPcs->id,
        'default_selling_price' => '4999000.00',
        'is_active' => true,
    ]);
    $vA55_256 = ProductVariant::query()->create([
        'product_id' => $phone->id,
        'sku' => 'A55-256-ICE',
        'variant_name' => '256GB Iceblue',
        'color' => 'Iceblue',
        'capacity' => '256GB',
        'condition' => ProductCondition::NEW->value,
        'unit_id' => $unitPcs->id,
        'default_selling_price' => '5499000.00',
        'is_active' => true,
    ]);

    // Kudus MAIN: 3 AVAILABLE serials + 1 RESERVED + 1 RECEIVED(QC) + 1 DEFECTIVE + 1 RETURNED
    foreach (['356000000000001', '356000000000002', '356000000000003'] as $imei) {
        ProductSerial::query()->create([
            'company_id' => $company->id,
            'product_variant_id' => $vA55_128->id,
            'imei1' => $imei,
            'warehouse_id' => $whKudusMain->id,
            'status' => SerialStatus::AVAILABLE->value,
            'condition' => ProductCondition::NEW->value,
            'unit_cost' => '4100000.00',
        ]);
    }
    foreach ([
        ['356000000000004', SerialStatus::RESERVED, $whKudusMain->id],
        ['356000000000005', SerialStatus::RECEIVED, $whKudusMain->id],
        ['356000000000006', SerialStatus::DEFECTIVE, $whKudusMain->id],
        ['356000000000007', SerialStatus::RETURNED, $whKudusReturn->id],
        ['356000000000008', SerialStatus::IN_TRANSIT, $whKudusTransit->id],
    ] as [$imei, $status, $whId]) {
        ProductSerial::query()->create([
            'company_id' => $company->id,
            'product_variant_id' => $vA55_256->id,
            'imei1' => $imei,
            'warehouse_id' => $whId,
            'status' => $status->value,
            'condition' => ProductCondition::NEW->value,
            'unit_cost' => '4500000.00',
        ]);
    }

    // Even if stock_balances has inflated numbers for vA55_256 (e.g. RECEIVED/DEFECTIVE), serialized availability must STILL be out_of_stock!
    StockBalance::query()->create([
        'warehouse_id' => $whKudusMain->id,
        'product_variant_id' => $vA55_256->id,
        'quantity' => '3.0000',
        'reserved_quantity' => '0.0000',
        'avg_unit_cost' => '4500000.00',
    ]);

    // Jepara STORE: 1 AVAILABLE serial for vA55_128 (<= low_stock_threshold 2 -> low_stock)
    ProductSerial::query()->create([
        'company_id' => $company->id,
        'product_variant_id' => $vA55_128->id,
        'imei1' => '356000000000009',
        'warehouse_id' => $whJeparaStore->id,
        'status' => SerialStatus::AVAILABLE->value,
        'condition' => ProductCondition::NEW->value,
        'unit_cost' => '4100000.00',
    ]);

    // Quantity Accessory
    $charger = Product::query()->create([
        'company_id' => $company->id,
        'category_id' => $catAcc->id,
        'brand_id' => $brandAnker->id,
        'sku' => 'PROD-ANKER-30W',
        'name' => 'Anker Charger 30W USB-C',
        'product_type' => ProductType::QUANTITY->value,
        'is_active' => true,
    ]);
    ProductPublicProfile::query()->create([
        'company_id' => $company->id,
        'product_id' => $charger->id,
        'slug' => 'anker-charger-30w',
        'is_public' => true,
        'is_featured' => false,
    ]);
    $vCharger = ProductVariant::query()->create([
        'product_id' => $charger->id,
        'sku' => 'ANKER-30W-WHT',
        'variant_name' => '30W Putih',
        'condition' => ProductCondition::NEW->value,
        'unit_id' => $unitPcs->id,
        'default_selling_price' => '199000.00',
        'is_active' => true,
    ]);

    // Kudus MAIN: qty 5, reserved 5 => available 0 (out_of_stock!)
    StockBalance::query()->create([
        'warehouse_id' => $whKudusMain->id,
        'product_variant_id' => $vCharger->id,
        'quantity' => '5.0000',
        'reserved_quantity' => '5.0000',
        'avg_unit_cost' => '110000.00',
    ]);
    // Kudus TRANSIT: qty 10 => MUST NOT be counted!
    StockBalance::query()->create([
        'warehouse_id' => $whKudusTransit->id,
        'product_variant_id' => $vCharger->id,
        'quantity' => '10.0000',
        'reserved_quantity' => '0.0000',
        'avg_unit_cost' => '110000.00',
    ]);
    // Jepara STORE: qty 10, reserved 2 => available 8 (available!)
    StockBalance::query()->create([
        'warehouse_id' => $whJeparaStore->id,
        'product_variant_id' => $vCharger->id,
        'quantity' => '10.0000',
        'reserved_quantity' => '2.0000',
        'avg_unit_cost' => '110000.00',
    ]);

    // Sparepart product (must be hidden by default since show_sparepart_category = false)
    $sparepart = Product::query()->create([
        'company_id' => $company->id,
        'category_id' => $catSparepart->id,
        'sku' => 'PROD-LCD-A55',
        'name' => 'LCD Replacement A55',
        'product_type' => ProductType::QUANTITY->value,
        'is_active' => true,
    ]);
    ProductVariant::query()->create([
        'product_id' => $sparepart->id,
        'sku' => 'LCD-A55-OEM',
        'variant_name' => 'OEM',
        'condition' => ProductCondition::NEW->value,
        'unit_id' => $unitPcs->id,
        'default_selling_price' => null,
        'is_active' => true,
    ]);

    return compact('company', 'branchKudus', 'branchJepara', 'branchHidden', 'phone', 'vA55_128', 'vA55_256', 'charger', 'vCharger');
}

test('products listing and detail expose variants, price range, status-only stock, and zero sensitive data', function (): void {
    $fx = buildPublicCatalogFixture();

    $list = $this->getJson('/api/v1/products')->assertOk();
    $list->assertJsonPath('success', true)
        ->assertJsonPath('meta.total', 2) // Sparepart excluded
        ->assertJsonPath('data.0.slug', 'samsung-galaxy-a55')
        ->assertJsonPath('data.0.price.min_amount', 4999000)
        ->assertJsonPath('data.0.price.max_amount', 5499000)
        ->assertJsonPath('data.0.price.is_range', true)
        ->assertJsonPath('data.0.availability.in_stock', true)
        ->assertJsonPath('data.0.availability.stock_status', 'available')
        ->assertJsonPath('data.0.availability.stock_label', 'Tersedia');

    $detail = $this->getJson('/api/v1/products/samsung-galaxy-a55')->assertOk();
    $detail->assertJsonPath('data.slug', 'samsung-galaxy-a55')
        ->assertJsonCount(2, 'data.variants')
        ->assertJsonPath('data.variants.0.sku', 'A55-128-BLK')
        ->assertJsonPath('data.variants.0.availability.stock_status', 'available')
        // vA55_256 has only RESERVED/RECEIVED/DEFECTIVE/RETURNED/IN_TRANSIT serials -> MUST be out_of_stock even though stock_balances.quantity=3!
        ->assertJsonPath('data.variants.1.sku', 'A55-256-ICE')
        ->assertJsonPath('data.variants.1.availability.in_stock', false)
        ->assertJsonPath('data.variants.1.availability.stock_status', 'out_of_stock');

    // Never expose IMEI, unit cost, exact numeric stock count, or tax number
    $rawDetail = (string) $detail->getContent();
    expect($rawDetail)
        ->not->toContain('356000000000')
        ->not->toContain('unit_cost')
        ->not->toContain('avg_unit_cost')
        ->not->toContain('available_stock')
        ->not->toContain('total_available')
        ->not->toContain('99.888.777');

    // Optional products.images: defaults to placehold.co when empty, uses column URLs when provided
    expect((string) $detail->json('data.image'))->toStartWith('https://placehold.co/')
        ->and($detail->json('data.images.0.is_placeholder'))->toBeTrue();

    $fx['phone']->update(['images' => ['https://cdn.example.com/products/a55-front.jpg']]);
    $detailWithImage = $this->getJson('/api/v1/products/samsung-galaxy-a55')->assertOk();
    expect($detailWithImage->json('data.image'))->toBe('https://cdn.example.com/products/a55-front.jpg')
        ->and($detailWithImage->json('data.images.0.is_placeholder'))->toBeFalse();
});

test('product availability endpoint enforces serialized, quantity, reserved, and transit integrity without exposing counts', function (): void {
    $fx = buildPublicCatalogFixture();

    // Smartphone availability across branches
    $phoneAvail = $this->getJson('/api/v1/products/samsung-galaxy-a55/availability')->assertOk();
    $phoneAvail->assertJsonPath('data.availability.stock_status', 'available')
        ->assertJsonPath('data.availability.available_branches', 2)
        ->assertJsonCount(2, 'data.branches') // Hidden branch excluded!
        ->assertJsonStructure(['meta' => ['stock_as_of', 'disclaimer']]);

    $branchesBySlug = collect($phoneAvail->json('data.branches'))->keyBy('branch_slug');
    expect($branchesBySlug['kudus']['stock_status'])->toBe('available')
        ->and($branchesBySlug['kudus']['stock_label'])->toBe('Tersedia')
        ->and($branchesBySlug['kudus']['whatsapp'])->toBe('6281200001002')
        ->and($branchesBySlug['kudus']['google_maps_url'])->toContain('-6.8048,110.8405')
        ->and($branchesBySlug['jepara']['stock_status'])->toBe('low_stock')
        ->and($branchesBySlug['jepara']['stock_label'])->toBe('Stok Terbatas')
        ->and(array_key_exists('available_stock', $branchesBySlug['kudus']))->toBeFalse();

    // Quantity product availability: Kudus has 5 qty & 5 reserved (+ 10 in TRANSIT) -> MUST be out_of_stock! Jepara has 10-2=8 -> available!
    $chargerAvail = $this->getJson('/api/v1/products/anker-charger-30w/availability')->assertOk();
    $chargerBranches = collect($chargerAvail->json('data.branches'))->keyBy('branch_slug');
    expect($chargerBranches['kudus']['in_stock'])->toBeFalse()
        ->and($chargerBranches['kudus']['stock_status'])->toBe('out_of_stock')
        ->and($chargerBranches['jepara']['in_stock'])->toBeTrue()
        ->and($chargerBranches['jepara']['stock_status'])->toBe('available');
});

test('search, branches, taxonomy, public-config, and stock-summary endpoints work accurately', function (): void {
    $fx = buildPublicCatalogFixture();

    // Search with branch city filter
    $searchKudus = $this->getJson('/api/v1/search?q=Anker&city=Kudus')->assertOk();
    expect($searchKudus->json('data.products'))->toHaveCount(0); // Anker out of stock in Kudus!

    $searchJepara = $this->getJson('/api/v1/search?q=Anker&city=Jepara')->assertOk();
    $searchJepara->assertJsonCount(1, 'data.products')
        ->assertJsonPath('data.products.0.slug', 'anker-charger-30w')
        ->assertJsonPath('data.products.0.branches.0.slug', 'jepara');

    // Branches directory hides is_public=false branch
    $branches = $this->getJson('/api/v1/branches')->assertOk();
    $branches->assertJsonCount(2, 'data');

    $this->getJson('/api/v1/branches/kudus')->assertOk()
        ->assertJsonPath('data.whatsapp', '6281200001002');
    $this->getJson('/api/v1/branches/internal')->assertNotFound();

    // Categories & Brands
    $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/brands')->assertOk()->assertJsonCount(2, 'data');

    // Public Config
    $this->getJson('/api/v1/public-config')->assertOk()
        ->assertJsonPath('data.website_title', 'i2ndstore Official Catalog')
        ->assertJsonPath('data.display.show_price', true)
        ->assertJsonPath('data.display.show_exact_stock', false);

    // Stock Summary
    $this->getJson('/api/v1/stock-summary')->assertOk()
        ->assertJsonPath('data.active_branches_count', 2)
        ->assertJsonPath('data.total_catalog_products', 2)
        ->assertJsonPath('data.in_stock_products_count', 2)
        ->assertJsonPath('data.multi_branch_products_count', 1);
});
