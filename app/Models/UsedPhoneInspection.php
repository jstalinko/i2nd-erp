<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsedPhoneInspection extends Model
{
    public const RESULT_PASS = 'PASS';

    public const RESULT_PASS_WITH_NOTES = 'PASS_WITH_NOTES';

    public const RESULT_FAIL = 'FAIL';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'used_phone_purchase_id',
        'imei1',
        'imei2',
        'serial_number',
        'brand',
        'model',
        'storage',
        'color',
        'condition_grade',
        'functional_test',
        'cosmetic_notes',
        'inspection_result',
        'inspected_by',
        'inspected_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'functional_test' => 'array',
            'inspected_at' => 'datetime',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(UsedPhonePurchase::class, 'used_phone_purchase_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
