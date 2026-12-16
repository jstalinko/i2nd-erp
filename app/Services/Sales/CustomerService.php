<?php

namespace App\Services\Sales;

use App\Models\Company;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Customer
    {
        return DB::transaction(function () use ($company, $data): Customer {
            return Customer::query()->create([
                'company_id' => $company->id,
                'customer_code' => isset($data['customer_code']) && trim((string) $data['customer_code']) !== ''
                    ? strtoupper(trim((string) $data['customer_code']))
                    : null,
                'name' => trim((string) $data['name']),
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
                'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? strtolower(trim((string) $data['email'])) : null,
                'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data): Customer {
            $customer->fill([
                'customer_code' => isset($data['customer_code']) && trim((string) $data['customer_code']) !== ''
                    ? strtoupper(trim((string) $data['customer_code']))
                    : null,
                'name' => trim((string) $data['name']),
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
                'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? strtolower(trim((string) $data['email'])) : null,
                'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
            ]);

            if (array_key_exists('is_active', $data)) {
                $customer->is_active = (bool) $data['is_active'];
            }

            $customer->save();

            return $customer->refresh();
        });
    }
}
