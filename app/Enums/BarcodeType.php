<?php

namespace App\Enums;

enum BarcodeType: string
{
    case EAN13 = 'EAN13';
    case EAN8 = 'EAN8';
    case UPC = 'UPC';
    case CODE128 = 'CODE128';
    case QR = 'QR';
    case INTERNAL = 'INTERNAL';

    public function label(): string
    {
        return match ($this) {
            self::EAN13 => 'EAN-13',
            self::EAN8 => 'EAN-8',
            self::UPC => 'UPC',
            self::CODE128 => 'Code 128',
            self::QR => 'QR Code',
            self::INTERNAL => 'Internal',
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
