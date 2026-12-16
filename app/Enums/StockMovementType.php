<?php

namespace App\Enums;

enum StockMovementType: string
{
    case RECEIPT = 'RECEIPT';
    case SALE = 'SALE';
    case SALE_RETURN = 'SALE_RETURN';
    case TRANSFER_OUT = 'TRANSFER_OUT';
    case TRANSFER_IN = 'TRANSFER_IN';
    case SERVICE_ISSUE = 'SERVICE_ISSUE';
    case SERVICE_RETURN = 'SERVICE_RETURN';
    case USED_PURCHASE = 'USED_PURCHASE';
    case ADJUSTMENT = 'ADJUSTMENT';
    case REVERSAL = 'REVERSAL';

    public function label(): string
    {
        return match ($this) {
            self::RECEIPT => 'Penerimaan Barang',
            self::SALE => 'Penjualan',
            self::SALE_RETURN => 'Retur Penjualan',
            self::TRANSFER_OUT => 'Transfer Keluar',
            self::TRANSFER_IN => 'Transfer Masuk',
            self::SERVICE_ISSUE => 'Pemakaian Service',
            self::SERVICE_RETURN => 'Pengembalian Service',
            self::USED_PURCHASE => 'Pembelian HP Bekas',
            self::ADJUSTMENT => 'Penyesuaian Stok',
            self::REVERSAL => 'Reversal Mutasi',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $item): array => [
                'value' => $item->value,
                'label' => $item->label(),
            ],
            self::cases()
        );
    }
}
