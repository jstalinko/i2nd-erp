<?php

namespace App\Services\Foundation;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

class CompanyService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Company $company, array $data): Company
    {
        return DB::transaction(function () use ($company, $data): Company {
            $company->fill([
                'name' => trim((string) $data['name']),
                'legal_name' => trim((string) $data['legal_name']),
                'tax_number' => isset($data['tax_number']) && trim((string) $data['tax_number']) !== ''
                    ? trim((string) $data['tax_number'])
                    : null,
                'currency_code' => strtoupper(trim((string) $data['currency_code'])),
                'timezone' => trim((string) $data['timezone']),
                'locale' => trim((string) $data['locale']),
            ]);

            if (array_key_exists('is_active', $data)) {
                $company->is_active = (bool) $data['is_active'];
            }

            $company->save();

            return $company->refresh();
        });
    }
}
