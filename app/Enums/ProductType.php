<?php

namespace App\Enums;

enum ProductType: string
{
    case SERIALIZED = 'SERIALIZED';
    case QUANTITY = 'QUANTITY';

    public function label(): string
    {
        return match ($this) {
            self::SERIALIZED => 'Serialized (IMEI / SN)',
            self::QUANTITY => 'Quantity (Non-Serial)',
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
