<?php

namespace App\Service;

final class CarteSimImportResult
{
    /** @param list<string> $errors */
    public function __construct(
        public readonly int $importedCards,
        public readonly int $createdChapelets,
        public readonly array $errors = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->errors === [];
    }
}
