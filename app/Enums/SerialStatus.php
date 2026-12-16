<?php

namespace App\Enums;

enum SerialStatus: string
{
    case RECEIVED = 'RECEIVED';
    case AVAILABLE = 'AVAILABLE';
    case RESERVED = 'RESERVED';
    case IN_TRANSIT = 'IN_TRANSIT';
    case SOLD = 'SOLD';
    case RETURNED = 'RETURNED';
    case UNDER_SERVICE = 'UNDER_SERVICE';
    case DEFECTIVE = 'DEFECTIVE';
    case WRITTEN_OFF = 'WRITTEN_OFF';

    public function label(): string
    {
        return match ($this) {
            self::RECEIVED => 'Diterima',
            self::AVAILABLE => 'Tersedia',
            self::RESERVED => 'Direservasi',
            self::IN_TRANSIT => 'Dalam Transit',
            self::SOLD => 'Terjual',
            self::RETURNED => 'Retur',
            self::UNDER_SERVICE => 'Sedang Service',
            self::DEFECTIVE => 'Rusak / Cacat',
            self::WRITTEN_OFF => 'Dihapusbukukan',
        };
    }

    /**
     * Valid domain state transitions (rejects arbitrary status changes).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::RECEIVED => [self::AVAILABLE, self::DEFECTIVE, self::WRITTEN_OFF],
            self::AVAILABLE => [self::RESERVED, self::IN_TRANSIT, self::SOLD, self::UNDER_SERVICE, self::DEFECTIVE, self::WRITTEN_OFF],
            self::RESERVED => [self::AVAILABLE, self::SOLD, self::IN_TRANSIT],
            self::IN_TRANSIT => [self::AVAILABLE, self::DEFECTIVE, self::WRITTEN_OFF],
            self::SOLD => [self::RETURNED],
            self::RETURNED => [self::AVAILABLE, self::DEFECTIVE, self::UNDER_SERVICE, self::WRITTEN_OFF],
            self::UNDER_SERVICE => [self::AVAILABLE, self::DEFECTIVE, self::WRITTEN_OFF],
            self::DEFECTIVE => [self::AVAILABLE, self::UNDER_SERVICE, self::WRITTEN_OFF],
            self::WRITTEN_OFF => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isInActiveWarehouseStock(): bool
    {
        return in_array($this, [self::RECEIVED, self::AVAILABLE, self::RESERVED, self::RETURNED, self::DEFECTIVE], true);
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
