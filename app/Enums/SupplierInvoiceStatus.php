<?php

namespace App\Enums;

enum SupplierInvoiceStatus: string
{
    case OPEN = 'OPEN';
    case PARTIALLY_PAID = 'PARTIALLY_PAID';
    case PAID = 'PAID';
    case VOID = 'VOID';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Belum Lunas',
            self::PARTIALLY_PAID => 'Dibayar Sebagian',
            self::PAID => 'Lunas',
            self::VOID => 'Batal',
        };
    }
}
