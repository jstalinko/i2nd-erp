<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\DocumentSequence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentSequence>
 */
class DocumentSequenceFactory extends Factory
{
    protected $model = DocumentSequence::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'branch_id' => null,
            'branch_scope_key' => 0,
            'document_type' => 'SALE_INVOICE',
            'prefix' => 'INV',
            'period_key' => now('UTC')->format('Ym'),
            'current_number' => 0,
            'padding' => 5,
        ];
    }
}
