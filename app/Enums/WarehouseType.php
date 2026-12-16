<?php

namespace App\Enums;

enum WarehouseType: string
{
    case STORE = 'STORE';
    case MAIN = 'MAIN';
    case SERVICE = 'SERVICE';
    case TRANSIT = 'TRANSIT';
    case RETURN = 'RETURN';

    public function label(): string
    {
        return match ($this) {
            self::STORE => 'Gudang Toko',
            self::MAIN => 'Gudang Utama',
            self::SERVICE => 'Gudang Service',
            self::TRANSIT => 'Gudang Transit',
            self::RETURN => 'Gudang Retur',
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
            static fn (self $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ],
            self::cases()
        );
    }
}
