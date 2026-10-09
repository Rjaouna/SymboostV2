<?php

namespace App\Tests\Service;

use App\Service\DatabaseResetPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class DatabaseResetPolicyTest extends TestCase
{
    public function testProductionRequiresTheExplicitFeatureFlag(): void
    {
        $previousServerValue = $_SERVER['DATABASE_RESET_ENABLED'] ?? null;
        $previousEnvValue = $_ENV['DATABASE_RESET_ENABLED'] ?? null;
        unset($_SERVER['DATABASE_RESET_ENABLED'], $_ENV['DATABASE_RESET_ENABLED']);

        try {
            $kernel = $this->createMock(KernelInterface::class);
            $kernel->method('getEnvironment')->willReturn('prod');
            $policy = new DatabaseResetPolicy($kernel);

            self::assertFalse($policy->isEnabled());

            $_SERVER['DATABASE_RESET_ENABLED'] = '1';
            self::assertTrue($policy->isEnabled());
        } finally {
            if (null === $previousServerValue) {
                unset($_SERVER['DATABASE_RESET_ENABLED']);
            } else {
                $_SERVER['DATABASE_RESET_ENABLED'] = $previousServerValue;
            }

            if (null === $previousEnvValue) {
                unset($_ENV['DATABASE_RESET_ENABLED']);
            } else {
                $_ENV['DATABASE_RESET_ENABLED'] = $previousEnvValue;
            }
        }
    }
}
