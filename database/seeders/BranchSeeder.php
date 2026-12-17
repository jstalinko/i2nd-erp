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
                'latitude' => -6.5888,
                'longitude' => 110.6684,
            ],
            [
                'code' => 'KDS',
                'name' => 'Cabang Kudus',
                'address' => 'Jl. Sunan Muria No. 12',
                'city' => 'Kudus',
                'province' => 'Jawa Tengah',
                'postal_code' => '59313',
                'phone' => '0291-437002',
                'latitude' => -6.8048,
                'longitude' => 110.8405,
            ],
            [
                'code' => 'DMK',
                'name' => 'Cabang Demak',
                'address' => 'Jl. Sultan Fatah No. 5',
                'city' => 'Demak',
                'province' => 'Jawa Tengah',
                'postal_code' => '59511',
                'phone' => '0291-685003',
                'latitude' => -6.8949,
                'longitude' => 110.6374,
            ],
            [
                'code' => 'PTI',
                'name' => 'Cabang Pati',
                'address' => 'Jl. Tombronegoro No. 8',
                'city' => 'Pati',
                'province' => 'Jawa Tengah',
                'postal_code' => '59111',
                'phone' => '0295-381004',
                'latitude' => -6.7559,
                'longitude' => 111.0380,
            ],
            [
                'code' => 'KLN',
                'name' => 'Cabang Klaten',
                'address' => 'Jl. Pemuda No. 20',
                'city' => 'Klaten',
                'province' => 'Jawa Tengah',
                'postal_code' => '57411',
                'phone' => '0272-321005',
                'latitude' => -7.7058,
                'longitude' => 110.6064,
            ],
            [
                'code' => 'SLT',
                'name' => 'Cabang Salatiga',
                'address' => 'Jl. Diponegoro No. 15',
                'city' => 'Salatiga',
                'province' => 'Jawa Tengah',
                'postal_code' => '50711',
                'phone' => '0298-321006',
                'latitude' => -7.3305,
                'longitude' => 110.5084,
            ],
            [
                'code' => 'PML',
                'name' => 'Cabang Pemalang',
                'address' => 'Jl. Jend. Sudirman No. 9',
                'city' => 'Pemalang',
                'province' => 'Jawa Tengah',
                'postal_code' => '52311',
                'phone' => '0284-321007',
                'latitude' => -6.8906,
                'longitude' => 109.3808,
            ],
            [
                'code' => 'KDL',
                'name' => 'Cabang Kendal',
                'address' => 'Jl. Soekarno-Hatta No. 7',
                'city' => 'Kendal',
                'province' => 'Jawa Tengah',
                'postal_code' => '51311',
                'phone' => '0294-381008',
                'latitude' => -6.9261,
                'longitude' => 110.2037,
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
