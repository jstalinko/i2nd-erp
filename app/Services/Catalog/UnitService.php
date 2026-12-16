<?php

namespace App\Services\Catalog;

use App\Enums\ProductType;
use App\Models\Company;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UnitService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Unit
    {
        return DB::transaction(function () use ($company, $data): Unit {
            return Unit::query()->create([
                'company_id' => $company->id,
                'name' => trim((string) $data['name']),
                'abbreviation' => strtoupper(trim((string) $data['abbreviation'])),
                'precision' => (int) ($data['precision'] ?? 0),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Unit $unit, array $data): Unit
    {
        return DB::transaction(function () use ($unit, $data): Unit {
            $newPrecision = (int) ($data['precision'] ?? $unit->precision);

            if ($newPrecision > 0) {
                $usedBySerialized = $unit->variants()
                    ->whereHas('product', static fn ($q) => $q->where('product_type', ProductType::SERIALIZED->value))
                    ->exists();

                if ($usedBySerialized) {
                    throw ValidationException::withMessages([
                        'precision' => 'Presisi unit harus 0 karena sudah dipakai oleh produk SERIALIZED.',
                    ]);
                }
            }

            $unit->fill([
                'name' => trim((string) $data['name']),
                'abbreviation' => strtoupper(trim((string) $data['abbreviation'])),
                'precision' => $newPrecision,
            ]);

            if (array_key_exists('is_active', $data)) {
                $unit->is_active = (bool) $data['is_active'];
            }

            $unit->save();

            return $unit->refresh();
        });
    }

    public function delete(Unit $unit): void
    {
        if ($unit->variants()->exists()) {
            throw ValidationException::withMessages([
                'unit' => 'Unit tidak dapat dihapus karena masih digunakan oleh varian produk.',
            ]);
        }

        $unit->delete();
    }
}
