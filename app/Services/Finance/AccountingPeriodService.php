<?php

namespace App\Services\Finance;

use App\Models\AccountingPeriod;
use App\Models\Company;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class AccountingPeriodService
{
    /**
     * @param  array{name: string, start_date: string, end_date: string, notes?: ?string}  $data
     */
    public function create(Company $company, array $data): AccountingPeriod
    {
        if ($data['end_date'] < $data['start_date']) {
            throw ValidationException::withMessages([
                'end_date' => 'Tanggal akhir periode harus lebih besar atau sama dengan tanggal mulai.',
            ]);
        }

        return AccountingPeriod::query()->create([
            'company_id' => $company->id,
            'name' => trim($data['name']),
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'status' => AccountingPeriod::STATUS_OPEN,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
        ]);
    }

    public function close(AccountingPeriod $period, User $actor, ?string $notes = null): AccountingPeriod
    {
        $period->forceFill([
            'status' => AccountingPeriod::STATUS_CLOSED,
            'closed_by' => $actor->id,
            'closed_at' => now('UTC'),
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $period->notes,
        ])->save();

        return $period->refresh();
    }

    public function reopen(AccountingPeriod $period): AccountingPeriod
    {
        $period->forceFill([
            'status' => AccountingPeriod::STATUS_OPEN,
            'closed_by' => null,
            'closed_at' => null,
        ])->save();

        return $period->refresh();
    }
}
