<?php

namespace App\Services\Purchasing;

use App\Models\Company;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Supplier
    {
        return DB::transaction(function () use ($company, $data): Supplier {
            return Supplier::query()->create([
                'company_id' => $company->id,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
                'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? strtolower(trim((string) $data['email'])) : null,
                'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
                'tax_number' => isset($data['tax_number']) && trim((string) $data['tax_number']) !== '' ? trim((string) $data['tax_number']) : null,
                'payment_terms_days' => (int) ($data['payment_terms_days'] ?? 0),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        return DB::transaction(function () use ($supplier, $data): Supplier {
            $supplier->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
                'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? strtolower(trim((string) $data['email'])) : null,
                'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
                'tax_number' => isset($data['tax_number']) && trim((string) $data['tax_number']) !== '' ? trim((string) $data['tax_number']) : null,
                'payment_terms_days' => (int) ($data['payment_terms_days'] ?? $supplier->payment_terms_days),
            ]);

            if (array_key_exists('is_active', $data)) {
                $supplier->is_active = (bool) $data['is_active'];
            }

            $supplier->save();

            return $supplier->refresh();
        });
    }

    public function delete(Supplier $supplier): void
    {
        if ($supplier->purchaseOrders()->exists() || $supplier->invoices()->exists()) {
            throw ValidationException::withMessages([
                'supplier' => 'Supplier yang sudah memiliki transaksi tidak boleh dihapus; silakan nonaktifkan.',
            ]);
        }

        $supplier->delete();
    }
}
