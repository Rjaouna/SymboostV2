<?php

namespace App\Service;

final readonly class SimCardPublicationResult
{
    public function __construct(
        public int $publishedCards,
        public int $reconciledCards,
    ) {
    }

    public function hasProcessedCards(): bool
    {
        return $this->publishedCards + $this->reconciledCards > 0;
    }
}
