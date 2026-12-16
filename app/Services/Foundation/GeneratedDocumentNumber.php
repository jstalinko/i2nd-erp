<?php

namespace App\Services\Foundation;

readonly class GeneratedDocumentNumber
{
    public function __construct(
        public int $sequenceId,
        public int $number,
        public string $formattedNumber,
        public string $documentType,
        public string $prefix,
        public string $periodKey,
    ) {}
}
