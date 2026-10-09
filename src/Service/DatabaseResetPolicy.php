<?php

namespace App\Service;

use Symfony\Component\HttpKernel\KernelInterface;

final class DatabaseResetPolicy
{
    public function __construct(private readonly KernelInterface $kernel)
    {
    }

    public function isEnabled(): bool
    {
        if (in_array($this->kernel->getEnvironment(), ['dev', 'test'], true)) {
            return true;
        }

        return filter_var(
            $_SERVER['DATABASE_RESET_ENABLED'] ?? $_ENV['DATABASE_RESET_ENABLED'] ?? false,
            FILTER_VALIDATE_BOOL,
        );
    }
}
