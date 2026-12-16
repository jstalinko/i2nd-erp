<?php

namespace App\Enums;

enum StockReservationStatus: string
{
    case ACTIVE = 'ACTIVE';
    case RELEASED = 'RELEASED';
    case FULFILLED = 'FULFILLED';
    case EXPIRED = 'EXPIRED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Aktif',
            self::RELEASED => 'Dilepas',
            self::FULFILLED => 'Terpenuhi',
            self::EXPIRED => 'Kedaluwarsa',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
