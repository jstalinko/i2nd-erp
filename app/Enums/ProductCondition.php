<?php

namespace App\Enums;

enum ProductCondition: string
{
    case NEW = 'NEW';
    case USED = 'USED';
    case REFURBISHED = 'REFURBISHED';

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'Baru',
            self::USED => 'Bekas',
            self::REFURBISHED => 'Refurbished',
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
