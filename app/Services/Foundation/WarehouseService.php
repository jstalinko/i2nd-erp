<?php

namespace App\Services\Foundation;

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\Foundation\Contracts\WarehouseUsageChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    public function __construct(
        private readonly WarehouseUsageChecker $usageChecker,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Branch $branch, array $data): Warehouse
    {
        $branch->loadMissing('company');

        if (! $branch->company || ! $branch->company->is_active) {
            throw ValidationException::withMessages([
                'branch_id' => 'Perusahaan nonaktif tidak dapat menambahkan gudang baru.',
            ]);
        }

        if (! $branch->is_active) {
            throw ValidationException::withMessages([
                'branch_id' => 'Cabang nonaktif tidak dapat menerima gudang baru.',
            ]);
        }

        return DB::transaction(function () use ($branch, $data): Warehouse {
            $type = $data['type'] instanceof WarehouseType
                ? $data['type']
                : WarehouseType::from((string) $data['type']);

            return Warehouse::query()->create([
                'branch_id' => $branch->id,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'type' => $type->value,
                'address' => isset($data['address']) && trim((string) $data['address']) !== ''
                    ? trim((string) $data['address'])
                    : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Warehouse $warehouse, array $data, bool $allowCodeChange = false): Warehouse
    {
        return DB::transaction(function () use ($warehouse, $data, $allowCodeChange): Warehouse {
            $warehouse->loadMissing('branch');

            $newCode = array_key_exists('code', $data)
                ? strtoupper(trim((string) $data['code']))
                : $warehouse->code;

            if ($newCode !== $warehouse->code && $this->usageChecker->hasDocuments($warehouse) && ! $allowCodeChange) {
                throw ValidationException::withMessages([
                    'code' => 'Kode gudang tidak boleh diubah karena gudang sudah digunakan pada dokumen.',
                ]);
            }

            $targetBranchId = array_key_exists('branch_id', $data)
                ? (int) $data['branch_id']
                : (int) $warehouse->branch_id;

            if ($targetBranchId !== (int) $warehouse->branch_id) {
                if ($this->usageChecker->hasTransactions($warehouse)) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'Gudang tidak boleh dipindahkan ke cabang lain setelah memiliki transaksi.',
                    ]);
                }

                $targetBranch = Branch::query()->find($targetBranchId);

                if (! $targetBranch || (int) $targetBranch->company_id !== (int) $warehouse->branch->company_id) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'Cabang tujuan tidak valid untuk perusahaan ini.',
                    ]);
                }

                if (! $targetBranch->is_active) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'Gudang tidak boleh dipindahkan ke cabang nonaktif.',
                    ]);
                }
            }

            $type = $data['type'] instanceof WarehouseType
                ? $data['type']
                : WarehouseType::from((string) $data['type']);

            $warehouse->fill([
                'branch_id' => $targetBranchId,
                'code' => $newCode,
                'name' => trim((string) $data['name']),
                'type' => $type->value,
                'address' => isset($data['address']) && trim((string) $data['address']) !== ''
                    ? trim((string) $data['address'])
                    : null,
            ]);

            if (array_key_exists('is_active', $data)) {
                $warehouse->is_active = (bool) $data['is_active'];
            }

            $warehouse->save();

            return $warehouse->refresh();
        });
    }

    public function setActive(Warehouse $warehouse, bool $isActive): Warehouse
    {
        return DB::transaction(function () use ($warehouse, $isActive): Warehouse {
            $warehouse->is_active = $isActive;
            $warehouse->save();

            return $warehouse->refresh();
        });
    }
}
