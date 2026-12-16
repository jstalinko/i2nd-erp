<?php

namespace App\Enums;

enum ServiceTicketStatus: string
{
    case RECEIVED = 'RECEIVED';
    case CHECKING = 'CHECKING';
    case WAITING_APPROVAL = 'WAITING_APPROVAL';
    case WAITING_PART = 'WAITING_PART';
    case IN_PROGRESS = 'IN_PROGRESS';
    case QUALITY_CONTROL = 'QUALITY_CONTROL';
    case COMPLETED = 'COMPLETED';
    case DELIVERED = 'DELIVERED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::RECEIVED => 'Diterima',
            self::CHECKING => 'Pengecekan / Diagnosis',
            self::WAITING_APPROVAL => 'Menunggu Persetujuan Pelanggan',
            self::WAITING_PART => 'Menunggu Sparepart',
            self::IN_PROGRESS => 'Sedang Dikerjakan',
            self::QUALITY_CONTROL => 'Quality Control (QC)',
            self::COMPLETED => 'Selesai (Siap Diambil)',
            self::DELIVERED => 'Diserahkan ke Pelanggan',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    /**
     * Valid status state-machine transitions (enforces QC before delivery).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::RECEIVED => [self::CHECKING, self::CANCELLED],
            self::CHECKING => [self::WAITING_APPROVAL, self::WAITING_PART, self::IN_PROGRESS, self::CANCELLED],
            self::WAITING_APPROVAL => [self::WAITING_PART, self::IN_PROGRESS, self::CANCELLED],
            self::WAITING_PART => [self::IN_PROGRESS, self::CANCELLED],
            self::IN_PROGRESS => [self::WAITING_PART, self::QUALITY_CONTROL, self::CANCELLED],
            self::QUALITY_CONTROL => [self::IN_PROGRESS, self::COMPLETED],
            self::COMPLETED => [self::DELIVERED],
            self::DELIVERED => [],
            self::CANCELLED => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::DELIVERED, self::CANCELLED], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
