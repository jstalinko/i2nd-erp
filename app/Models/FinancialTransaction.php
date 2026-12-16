<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialTransaction extends Model
{
    public const STATUS_POSTED = 'POSTED';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'transaction_number',
        'transaction_date',
        'description',
        'source_type',
        'source_id',
        'reversed_transaction_id',
        'status',
        'posted_at',
        'posted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $tx): void {
            if ($tx->getOriginal('status') === self::STATUS_POSTED) {
                throw new DomainException('Jurnal yang sudah POSTED bersifat immutable dan tidak boleh diubah.');
            }
        });

        static::deleting(static function (self $tx): void {
            if ($tx->getOriginal('status') === self::STATUS_POSTED) {
                throw new DomainException('Jurnal yang sudah POSTED tidak boleh dihapus; buat jurnal reversal.');
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FinancialTransactionLine::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
