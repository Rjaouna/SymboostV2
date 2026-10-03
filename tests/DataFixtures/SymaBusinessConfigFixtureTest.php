<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\SymaBusinessConfigFixture;
use App\Entity\SymaBusinessConfig;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use PHPUnit\Framework\TestCase;

final class SymaBusinessConfigFixtureTest extends TestCase
{
    public function testFixtureCreatesTheDefaultCompanyConfiguration(): void
    {
        $persistedConfig = null;

        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects(self::once())->method('findOneBy')->with([])->willReturn(null);

        $manager = $this->createMock(ObjectManager::class);
        $manager->method('getRepository')->with(SymaBusinessConfig::class)->willReturn($repository);
        $manager
            ->expects(self::once())
            ->method('persist')
            ->willReturnCallback(static function (object $config) use (&$persistedConfig): void {
                $persistedConfig = $config;
            });
        $manager->expects(self::once())->method('flush');

        (new SymaBusinessConfigFixture())->load($manager);

        self::assertInstanceOf(SymaBusinessConfig::class, $persistedConfig);
        self::assertSame('PRO-MOBILE', $persistedConfig->getRaisonSociale());
        self::assertSame('53156559600016', $persistedConfig->getNumeroSiret());
        self::assertSame('FR19531565596', $persistedConfig->getNumeroDeTvaIntracommunautaire());
    }

    public function testFixtureKeepsAnExistingCompanyConfiguration(): void
    {
        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects(self::once())->method('findOneBy')->with([])->willReturn(new SymaBusinessConfig());

        $manager = $this->createMock(ObjectManager::class);
        $manager->method('getRepository')->with(SymaBusinessConfig::class)->willReturn($repository);
        $manager->expects(self::never())->method('persist');
        $manager->expects(self::never())->method('flush');

        (new SymaBusinessConfigFixture())->load($manager);
    }
}
