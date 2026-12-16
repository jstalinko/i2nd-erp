<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BrandService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Brand
    {
        return DB::transaction(function () use ($company, $data): Brand {
            return Brand::query()->create([
                'company_id' => $company->id,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Brand $brand, array $data): Brand
    {
        return DB::transaction(function () use ($brand, $data): Brand {
            $brand->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
            ]);

            if (array_key_exists('is_active', $data)) {
                $brand->is_active = (bool) $data['is_active'];
            }

            $brand->save();

            return $brand->refresh();
        });
    }

    public function delete(Brand $brand): void
    {
        if ($brand->products()->exists()) {
            throw ValidationException::withMessages([
                'brand' => 'Brand tidak dapat dihapus karena masih digunakan oleh produk.',
            ]);
        }

        $brand->delete();
    }
}
