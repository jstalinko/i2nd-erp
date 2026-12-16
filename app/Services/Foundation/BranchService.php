<?php

namespace App\Services\Foundation;

use App\Models\Branch;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Branch
    {
        if (! $company->is_active) {
            throw ValidationException::withMessages([
                'company_id' => 'Perusahaan nonaktif tidak dapat menambahkan cabang baru.',
            ]);
        }

        return DB::transaction(function () use ($company, $data): Branch {
            $code = strtoupper(trim((string) $data['code']));

            return Branch::query()->create([
                'company_id' => $company->id,
                'code' => $code,
                'name' => trim((string) $data['name']),
                'address' => trim((string) $data['address']),
                'city' => trim((string) $data['city']),
                'province' => trim((string) $data['province']),
                'postal_code' => isset($data['postal_code']) && trim((string) $data['postal_code']) !== ''
                    ? trim((string) $data['postal_code'])
                    : null,
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                    ? trim((string) $data['phone'])
                    : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data, bool $allowCodeChange = false): Branch
    {
        return DB::transaction(function () use ($branch, $data, $allowCodeChange): Branch {
            $newCode = array_key_exists('code', $data)
                ? strtoupper(trim((string) $data['code']))
                : $branch->code;

            if ($newCode !== $branch->code && $branch->hasDocuments() && ! $allowCodeChange) {
                throw ValidationException::withMessages([
                    'code' => 'Kode cabang tidak boleh diubah karena cabang sudah memiliki dokumen.',
                ]);
            }

            $branch->fill([
                'code' => $newCode,
                'name' => trim((string) $data['name']),
                'address' => trim((string) $data['address']),
                'city' => trim((string) $data['city']),
                'province' => trim((string) $data['province']),
                'postal_code' => isset($data['postal_code']) && trim((string) $data['postal_code']) !== ''
                    ? trim((string) $data['postal_code'])
                    : null,
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                    ? trim((string) $data['phone'])
                    : null,
            ]);

            if (array_key_exists('is_active', $data)) {
                $branch->is_active = (bool) $data['is_active'];
            }

            $branch->save();

            return $branch->refresh();
        });
    }

    public function setActive(Branch $branch, bool $isActive): Branch
    {
        return DB::transaction(function () use ($branch, $isActive): Branch {
            $branch->is_active = $isActive;
            $branch->save();

            return $branch->refresh();
        });
    }
}
