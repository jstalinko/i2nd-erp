<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Company;
use Illuminate\Database\Seeder;

/**
 * Seeds the initial eight branches (one head office in Jepara plus seven others).
 * Idempotent: safe to run multiple times.
 */
class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->firstOrCreate(
            ['code' => 'I2ND'],
            [
                'name' => 'i2ndstore Retail',
                'legal_name' => 'PT i2ndstore Teknologi Nusantara',
                'tax_number' => null,
                'currency_code' => 'IDR',
                'timezone' => 'Asia/Jakarta',
                'locale' => 'id_ID',
                'is_active' => true,
            ]
        );

        $branches = [
            [
                'code' => 'JPR',
                'name' => 'Cabang Pusat Jepara',
                'address' => 'Jl. Pemuda No. 1',
                'city' => 'Jepara',
                'province' => 'Jawa Tengah',
                'postal_code' => '59411',
                'phone' => '0291-591001',
            ],
            [
                'code' => 'KDS',
                'name' => 'Cabang Kudus',
                'address' => 'Jl. Sunan Muria No. 12',
                'city' => 'Kudus',
                'province' => 'Jawa Tengah',
                'postal_code' => '59313',
                'phone' => '0291-437002',
            ],
            [
                'code' => 'DMK',
                'name' => 'Cabang Demak',
                'address' => 'Jl. Sultan Fatah No. 5',
                'city' => 'Demak',
                'province' => 'Jawa Tengah',
                'postal_code' => '59511',
                'phone' => '0291-685003',
            ],
            [
                'code' => 'PTI',
                'name' => 'Cabang Pati',
                'address' => 'Jl. Tombronegoro No. 8',
                'city' => 'Pati',
                'province' => 'Jawa Tengah',
                'postal_code' => '59111',
                'phone' => '0295-381004',
            ],
            [
                'code' => 'KLN',
                'name' => 'Cabang Klaten',
                'address' => 'Jl. Pemuda No. 20',
                'city' => 'Klaten',
                'province' => 'Jawa Tengah',
                'postal_code' => '57411',
                'phone' => '0272-321005',
            ],
            [
                'code' => 'SLT',
                'name' => 'Cabang Salatiga',
                'address' => 'Jl. Diponegoro No. 15',
                'city' => 'Salatiga',
                'province' => 'Jawa Tengah',
                'postal_code' => '50711',
                'phone' => '0298-321006',
            ],
            [
                'code' => 'PML',
                'name' => 'Cabang Pemalang',
                'address' => 'Jl. Jend. Sudirman No. 9',
                'city' => 'Pemalang',
                'province' => 'Jawa Tengah',
                'postal_code' => '52311',
                'phone' => '0284-321007',
            ],
            [
                'code' => 'KDL',
                'name' => 'Cabang Kendal',
                'address' => 'Jl. Soekarno-Hatta No. 7',
                'city' => 'Kendal',
                'province' => 'Jawa Tengah',
                'postal_code' => '51311',
                'phone' => '0294-381008',
            ],
        ];

        foreach ($branches as $branch) {
            Branch::query()->updateOrCreate(
                ['company_id' => $company->id, 'code' => $branch['code']],
                $branch + ['is_active' => true]
            );
        }
    }
}
