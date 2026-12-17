<?php

namespace Database\Seeders;

use App\Enums\ProductCondition;
use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\ApprovalPolicy;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Sale;
use App\Models\ServiceTicket;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\ExpenseService;
use App\Services\Governance\ApprovalWorkflowService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Sales\PosSaleService;
use App\Services\Service\ServiceTicketService;
use Illuminate\Database\Seeder;

/**
 * Idempotent realistic demo seeder for i2ndstore ERP:
 * - Categories, Brands, Units
 * - Serialized Smartphones (NEW & USED), Quantity Accessories, & Service Spareparts + Barcodes
 * - Suppliers & Customers
 * - Initial Stock Balances & Serialized IMEI Units
 * - Finance CoA, Payment Methods, Financial Accounts, Expense Categories
 * - Approval Policies
 * - Sample POS Sale, Service Ticket, & Operational Expense
 */
class DemoCatalogAndOperationsSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->where('code', 'I2ND')->first();
        if (! $company) {
            $this->call(DemoUserSeeder::class);
            $company = Company::query()->where('code', 'I2ND')->firstOrFail();
        }

        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'CB-01')->firstOrFail();
        $storeWh = Warehouse::query()->where('branch_id', $branch->id)->where('type', WarehouseType::STORE->value)->firstOrFail();
        $mainWh = Warehouse::query()->where('branch_id', $branch->id)->where('type', WarehouseType::MAIN->value)->firstOrFail();
        $serviceWh = Warehouse::query()->where('branch_id', $branch->id)->where('type', WarehouseType::SERVICE->value)->firstOrFail();

        $owner = User::query()->where('email', 'owner@demo.test')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@demo.test')->first() ?? $owner;
        $tech = User::query()->where('email', 'technician@demo.test')->first() ?? $owner;
        $financeUser = User::query()->where('email', 'finance@demo.test')->first() ?? $owner;

        $roles = Role::query()->where('company_id', $company->id)->get()->keyBy('code');

        // 1. Finance Core Bootstrap (CoA, Payment Methods, Financial Accounts, Default Expense Category)
        $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

        // 2. Units
        $pcs = Unit::query()->firstOrCreate(
            ['company_id' => $company->id, 'abbreviation' => 'PCS'],
            ['name' => 'Pieces', 'precision' => 0, 'is_active' => true]
        );
        Unit::query()->firstOrCreate(
            ['company_id' => $company->id, 'abbreviation' => 'BOX'],
            ['name' => 'Box / Pack', 'precision' => 0, 'is_active' => true]
        );

        // 3. Categories
        $categories = [];
        foreach ([
            ['code' => 'SMARTPHONE', 'name' => 'Smartphone'],
            ['code' => 'USED-PHONE', 'name' => 'HP Bekas (Second)'],
            ['code' => 'ACCESSORY', 'name' => 'Aksesoris HP'],
            ['code' => 'SPAREPART', 'name' => 'Sparepart Service'],
        ] as $cat) {
            $categories[$cat['code']] = Category::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $cat['code']],
                ['name' => $cat['name'], 'is_active' => true]
            );
        }

        // 4. Brands
        $brands = [];
        foreach ([
            ['code' => 'APPLE', 'name' => 'Apple'],
            ['code' => 'SAMSUNG', 'name' => 'Samsung'],
            ['code' => 'XIAOMI', 'name' => 'Xiaomi'],
            ['code' => 'ANKER', 'name' => 'Anker'],
            ['code' => 'BASEUS', 'name' => 'Baseus'],
            ['code' => 'OEM', 'name' => 'OEM Parts'],
        ] as $b) {
            $brands[$b['code']] = Brand::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $b['code']],
                ['name' => $b['name'], 'is_active' => true]
            );
        }

        // 5. Products, Variants & Barcodes
        $catalogSpec = [
            [
                'sku' => 'PROD-IP15P',
                'name' => 'iPhone 15 Pro',
                'type' => ProductType::SERIALIZED,
                'cat' => 'SMARTPHONE',
                'brand' => 'APPLE',
                'images' => ['/images/products/iphone-apple.png', '/images/products/iphone-duo.jpg'],
                'variants' => [
                    ['sku' => 'IP15P-256-NAT', 'variant_name' => '256GB Natural Titanium', 'color' => 'Natural Titanium', 'capacity' => '256GB', 'condition' => ProductCondition::NEW, 'price' => '18999000.00', 'barcode' => '8991000001001'],
                    ['sku' => 'IP15P-512-BLK', 'variant_name' => '512GB Black Titanium', 'color' => 'Black Titanium', 'capacity' => '512GB', 'condition' => ProductCondition::NEW, 'price' => '22499000.00', 'barcode' => '8991000001002'],
                ],
            ],
            [
                'sku' => 'PROD-IP13-USD',
                'name' => 'iPhone 13 Second',
                'type' => ProductType::SERIALIZED,
                'cat' => 'USED-PHONE',
                'brand' => 'APPLE',
                'images' => ['/images/products/iphone-duo.jpg', '/images/products/iphone-apple.png'],
                'variants' => [
                    ['sku' => 'IP13-128-MID-USD', 'variant_name' => '128GB Midnight (Used)', 'color' => 'Midnight', 'capacity' => '128GB', 'condition' => ProductCondition::USED, 'price' => '8750000.00', 'barcode' => '8991000001003'],
                ],
            ],
            [
                'sku' => 'PROD-S24U',
                'name' => 'Samsung Galaxy S24 Ultra',
                'type' => ProductType::SERIALIZED,
                'cat' => 'SMARTPHONE',
                'brand' => 'SAMSUNG',
                'images' => ['https://placehold.co/800x600/1d1d1f/ffffff.png?text=Samsung+Galaxy+S24+Ultra'],
                'variants' => [
                    ['sku' => 'S24U-256-GRY', 'variant_name' => '256GB Titanium Gray', 'color' => 'Titanium Gray', 'capacity' => '256GB', 'condition' => ProductCondition::NEW, 'price' => '19499000.00', 'barcode' => '8991000001004'],
                ],
            ],
            [
                'sku' => 'PROD-XM14',
                'name' => 'Xiaomi 14',
                'type' => ProductType::SERIALIZED,
                'cat' => 'SMARTPHONE',
                'brand' => 'XIAOMI',
                'images' => ['https://placehold.co/800x600/18181b/f4f4f5.png?text=Xiaomi+14'],
                'variants' => [
                    ['sku' => 'XM14-256-BLK', 'variant_name' => '256GB Black', 'color' => 'Black', 'capacity' => '256GB', 'condition' => ProductCondition::NEW, 'price' => '11999000.00', 'barcode' => '8991000001005'],
                ],
            ],
            [
                'sku' => 'PROD-CHG-ANK30',
                'name' => 'Anker Nano 30W USB-C Charger',
                'type' => ProductType::QUANTITY,
                'cat' => 'ACCESSORY',
                'brand' => 'ANKER',
                'images' => ['https://placehold.co/800x600/f5f5f7/1d1d1f.png?text=Anker+Nano+30W'],
                'variants' => [
                    ['sku' => 'ANK-NANO30-WHT', 'variant_name' => 'White', 'color' => 'White', 'capacity' => null, 'condition' => ProductCondition::NEW, 'price' => '299000.00', 'barcode' => '8992000002001'],
                ],
            ],
            [
                'sku' => 'PROD-CBL-BAS100',
                'name' => 'Baseus USB-C to USB-C 100W Cable',
                'type' => ProductType::QUANTITY,
                'cat' => 'ACCESSORY',
                'brand' => 'BASEUS',
                'images' => ['https://placehold.co/800x600/f5f5f7/1d1d1f.png?text=Baseus+USB-C+100W'],
                'variants' => [
                    ['sku' => 'BAS-CBL100-1M', 'variant_name' => '1 Meter Black', 'color' => 'Black', 'capacity' => '1M', 'condition' => ProductCondition::NEW, 'price' => '95000.00', 'barcode' => '8992000002002'],
                ],
            ],
            [
                'sku' => 'PROD-TG-IP15P',
                'name' => 'Tempered Glass Anti-Spy iPhone 15 Pro',
                'type' => ProductType::QUANTITY,
                'cat' => 'ACCESSORY',
                'brand' => 'BASEUS',
                'images' => ['https://placehold.co/800x600/f5f5f7/1d1d1f.png?text=Tempered+Glass+iPhone+15+Pro'],
                'variants' => [
                    ['sku' => 'TG-IP15P-SPY', 'variant_name' => 'Clear Privacy', 'color' => null, 'capacity' => null, 'condition' => ProductCondition::NEW, 'price' => '125000.00', 'barcode' => '8992000002003'],
                ],
            ],
            [
                'sku' => 'PROD-PART-LCD13',
                'name' => 'LCD OLED iPhone 13 (Sparepart)',
                'type' => ProductType::QUANTITY,
                'cat' => 'SPAREPART',
                'brand' => 'OEM',
                'variants' => [
                    ['sku' => 'PART-LCD-IP13', 'variant_name' => 'Original Grade', 'color' => null, 'capacity' => null, 'condition' => ProductCondition::NEW, 'price' => '1650000.00', 'barcode' => '8993000003001'],
                ],
            ],
            [
                'sku' => 'PROD-PART-BAT13',
                'name' => 'Baterai iPhone 13 (Sparepart)',
                'type' => ProductType::QUANTITY,
                'cat' => 'SPAREPART',
                'brand' => 'OEM',
                'variants' => [
                    ['sku' => 'PART-BAT-IP13', 'variant_name' => 'High Capacity', 'color' => null, 'capacity' => null, 'condition' => ProductCondition::NEW, 'price' => '450000.00', 'barcode' => '8993000003002'],
                ],
            ],
        ];

        $variantsBySku = [];
        foreach ($catalogSpec as $spec) {
            $product = Product::query()->firstOrCreate(
                ['company_id' => $company->id, 'sku' => $spec['sku']],
                [
                    'category_id' => $categories[$spec['cat']]->id,
                    'brand_id' => $brands[$spec['brand']]->id,
                    'name' => $spec['name'],
                    'product_type' => $spec['type']->value,
                    'images' => $spec['images'] ?? null,
                    'is_active' => true,
                ]
            );

            if (isset($spec['images']) && ($product->images === null || $product->images === [])) {
                $product->forceFill(['images' => $spec['images']])->save();
            }

            foreach ($spec['variants'] as $vSpec) {
                $variant = ProductVariant::query()->firstOrCreate(
                    ['product_id' => $product->id, 'sku' => $vSpec['sku']],
                    [
                        'variant_name' => $vSpec['variant_name'],
                        'color' => $vSpec['color'],
                        'capacity' => $vSpec['capacity'],
                        'condition' => $vSpec['condition']->value,
                        'unit_id' => $pcs->id,
                        'default_selling_price' => $vSpec['price'],
                        'is_active' => true,
                    ]
                );

                ProductBarcode::query()->firstOrCreate(
                    ['company_id' => $company->id, 'barcode' => $vSpec['barcode']],
                    ['product_variant_id' => $variant->id, 'is_primary' => true]
                );

                $variantsBySku[$vSpec['sku']] = $variant;
            }
        }

        // 6. Suppliers
        foreach ([
            ['code' => 'SUP-ERA', 'name' => 'PT Erajaya Distribusi Nusantara', 'phone' => '021-5550201', 'email' => 'order@erajaya-demo.test', 'payment_terms_days' => 30],
            ['code' => 'SUP-ACC', 'name' => 'PT Mitra Aksesoris Mobile', 'phone' => '021-5550202', 'email' => 'sales@mitra-acc.test', 'payment_terms_days' => 14],
            ['code' => 'SUP-PRT', 'name' => 'CV Sparepart Cellular Jaya', 'phone' => '021-5550203', 'email' => 'cs@sparepart-jaya.test', 'payment_terms_days' => 14],
        ] as $sup) {
            Supplier::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $sup['code']],
                [
                    'name' => $sup['name'],
                    'phone' => $sup['phone'],
                    'email' => $sup['email'],
                    'address' => 'Jakarta Pusat',
                    'payment_terms_days' => $sup['payment_terms_days'],
                    'is_active' => true,
                ]
            );
        }

        // 7. Customers
        $customers = [];
        foreach ([
            ['code' => 'CUST-001', 'name' => 'Budi Santoso', 'phone' => '081210000001', 'email' => 'budi@customer.test'],
            ['code' => 'CUST-002', 'name' => 'Rina Kusuma', 'phone' => '081210000002', 'email' => 'rina@customer.test'],
            ['code' => 'CUST-003', 'name' => 'Andi Wijaya', 'phone' => '081210000003', 'email' => 'andi@customer.test'],
            ['code' => 'CUST-004', 'name' => 'Dewi Lestari', 'phone' => '081210000004', 'email' => 'dewi@customer.test'],
            ['code' => 'CUST-005', 'name' => 'Dedi Pratama', 'phone' => '081210000005', 'email' => 'dedi@customer.test'],
        ] as $c) {
            $customers[$c['code']] = Customer::query()->firstOrCreate(
                ['company_id' => $company->id, 'customer_code' => $c['code']],
                [
                    'name' => $c['name'],
                    'phone' => $c['phone'],
                    'email' => $c['email'],
                    'address' => 'Jakarta Selatan',
                    'is_active' => true,
                ]
            );
        }

        // 8. Seed Initial Inventory (Idempotent — only if demo IMEI doesn't exist yet)
        $ledger = app(StockLedgerService::class);
        if (! ProductSerial::query()->where('imei1', '350001000000001')->exists()) {
            $ledger->postMovement($company, $branch, $owner, StockMovementType::RECEIPT, [
                [
                    'product_variant_id' => $variantsBySku['IP15P-256-NAT']->id,
                    'to_warehouse_id' => $storeWh->id,
                    'quantity' => '3',
                    'unit_cost' => '16500000.00',
                    'new_serials' => [
                        ['imei1' => '350001000000001', 'imei2' => '350001000000101'],
                        ['imei1' => '350001000000002', 'imei2' => '350001000000102'],
                        ['imei1' => '350001000000003', 'imei2' => '350001000000103'],
                    ],
                ],
                [
                    'product_variant_id' => $variantsBySku['IP15P-512-BLK']->id,
                    'to_warehouse_id' => $mainWh->id,
                    'quantity' => '2',
                    'unit_cost' => '19800000.00',
                    'new_serials' => [
                        ['imei1' => '350001000000004'],
                        ['imei1' => '350001000000005'],
                    ],
                ],
                [
                    'product_variant_id' => $variantsBySku['IP13-128-MID-USD']->id,
                    'to_warehouse_id' => $storeWh->id,
                    'quantity' => '2',
                    'unit_cost' => '7200000.00',
                    'new_serials' => [
                        ['imei1' => '350001000000006', 'condition' => ProductCondition::USED->value],
                        ['imei1' => '350001000000007', 'condition' => ProductCondition::USED->value],
                    ],
                ],
                [
                    'product_variant_id' => $variantsBySku['S24U-256-GRY']->id,
                    'to_warehouse_id' => $storeWh->id,
                    'quantity' => '2',
                    'unit_cost' => '17000000.00',
                    'new_serials' => [
                        ['imei1' => '350001000000008'],
                        ['imei1' => '350001000000009'],
                    ],
                ],
                [
                    'product_variant_id' => $variantsBySku['XM14-256-BLK']->id,
                    'to_warehouse_id' => $storeWh->id,
                    'quantity' => '2',
                    'unit_cost' => '10200000.00',
                    'new_serials' => [
                        ['imei1' => '350001000000010'],
                        ['imei1' => '350001000000011'],
                    ],
                ],
                [
                    'product_variant_id' => $variantsBySku['ANK-NANO30-WHT']->id,
                    'to_warehouse_id' => $storeWh->id,
                    'quantity' => '25',
                    'unit_cost' => '185000.00',
                ],
                [
                    'product_variant_id' => $variantsBySku['BAS-CBL100-1M']->id,
                    'to_warehouse_id' => $storeWh->id,
                    'quantity' => '40',
                    'unit_cost' => '45000.00',
                ],
                [
                    'product_variant_id' => $variantsBySku['TG-IP15P-SPY']->id,
                    'to_warehouse_id' => $storeWh->id,
                    'quantity' => '30',
                    'unit_cost' => '55000.00',
                ],
                [
                    'product_variant_id' => $variantsBySku['PART-LCD-IP13']->id,
                    'to_warehouse_id' => $serviceWh->id,
                    'quantity' => '8',
                    'unit_cost' => '950000.00',
                ],
                [
                    'product_variant_id' => $variantsBySku['PART-BAT-IP13']->id,
                    'to_warehouse_id' => $serviceWh->id,
                    'quantity' => '12',
                    'unit_cost' => '210000.00',
                ],
            ], notes: 'Stok Awal Demo i2ndstore');

            // Set low stock thresholds on store accessories
            $ledger->updateLowStockThreshold($storeWh, $variantsBySku['ANK-NANO30-WHT'], '5');
            $ledger->updateLowStockThreshold($serviceWh, $variantsBySku['PART-LCD-IP13'], '3');
        }

        // 9. Sample Approval Policies (Idempotent)
        $workflow = app(ApprovalWorkflowService::class);
        if (! ApprovalPolicy::query()->where('company_id', $company->id)->where('code', 'PO-HIGH')->exists()) {
            $workflow->createPolicy($company, $owner, [
                'code' => 'PO-HIGH',
                'name' => 'Approval PO Bernilai Tinggi (> 10 Juta)',
                'document_type' => 'PURCHASE_ORDER',
                'threshold_amount' => '10000000.00',
                'enforce_maker_checker' => true,
                'steps' => [
                    ['approver_role_id' => $roles->get('BRANCH_MANAGER')?->id],
                    ['approver_role_id' => $roles->get('OWNER')?->id],
                ],
            ]);
        }

        if (! ApprovalPolicy::query()->where('company_id', $company->id)->where('code', 'EXP-STD')->exists()) {
            $workflow->createPolicy($company, $owner, [
                'code' => 'EXP-STD',
                'name' => 'Approval Biaya Operasional',
                'document_type' => 'EXPENSE',
                'threshold_amount' => '500000.00',
                'enforce_maker_checker' => true,
                'steps' => [
                    ['approver_role_id' => $roles->get('FINANCE')?->id],
                ],
            ]);
        }

        // 10. Sample Operational Transactions (so Dashboard, POS History, Service & Finance Reports have live data)
        if (! Sale::query()->where('company_id', $company->id)->where('idempotency_key', 'demo-seed-sale-001')->exists()) {
            $firstSerial = ProductSerial::query()->where('imei1', '350001000000001')->first();
            if ($firstSerial) {
                app(PosSaleService::class)->checkout($company, $branch, $storeWh, $cashier, [
                    'customer_id' => $customers['CUST-001']->id,
                    'idempotency_key' => 'demo-seed-sale-001',
                    'notes' => 'Transaksi demo perdana (split payment)',
                    'items' => [
                        [
                            'product_variant_id' => $variantsBySku['IP15P-256-NAT']->id,
                            'quantity' => '1',
                            'unit_price' => '18999000.00',
                            'serial_ids' => [$firstSerial->id],
                        ],
                        [
                            'product_variant_id' => $variantsBySku['ANK-NANO30-WHT']->id,
                            'quantity' => '1',
                            'unit_price' => '299000.00',
                        ],
                    ],
                    'payments' => [
                        ['payment_method_id' => $finance['payment_methods']['QRIS']->id, 'amount' => '15000000.00'],
                        ['payment_method_id' => $finance['payment_methods']['CASH']->id, 'amount' => '4300000.00'],
                    ],
                ]);
            }
        }

        if (! ServiceTicket::query()->where('company_id', $company->id)->exists()) {
            app(ServiceTicketService::class)->createTicket($company, $branch, $tech, [
                'customer_id' => $customers['CUST-002']->id,
                'device_brand' => 'Apple',
                'device_model' => 'iPhone 13',
                'imei' => '359900000000099',
                'complaint' => 'Layar retak & baterai cepat habis',
                'physical_condition' => 'Kaca depan retak, bodi mulus, unit menyala',
                'accessories_notes' => 'Tanpa SIM card, dengan casing silikon',
                'assigned_technician_id' => $tech->id,
            ]);
        }

        if (! Expense::query()->where('company_id', $company->id)->exists()) {
            $expCat = ExpenseCategory::query()->forCompany($company->id)->first();
            if ($expCat) {
                $expSvc = app(ExpenseService::class);
                $exp = $expSvc->create($company, $branch, $financeUser, [
                    'category_id' => $expCat->id,
                    'financial_account_id' => $finance['financial_accounts']['CASH']->id,
                    'amount' => '350000.00',
                    'expense_date' => now('UTC')->toDateString(),
                    'description' => 'Pembelian ATK & listrik operasional cabang demo',
                ]);
                $expSvc->approve($exp, $owner);
                $expSvc->post($exp, $financeUser);
            }
        }
    }
}
