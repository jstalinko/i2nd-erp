<?php

namespace App\Enums;

enum UsedPhonePurchaseStatus: string
{
    case DRAFT = 'DRAFT';
    case INSPECTED = 'INSPECTED';
    case PENDING_APPROVAL = 'PENDING_APPROVAL';
    case APPROVED = 'APPROVED';
    case POSTED = 'POSTED';
    case REJECTED = 'REJECTED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::INSPECTED => 'Selesai Inspeksi',
            self::PENDING_APPROVAL => 'Menunggu Approval Harga',
            self::APPROVED => 'Disetujui (Siap Bayar)',
            self::POSTED => 'Selesai & Diposting',
            self::REJECTED => 'Ditolak',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::POSTED, self::REJECTED, self::CANCELLED], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
