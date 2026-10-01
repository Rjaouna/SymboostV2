<?php

namespace App\Tests\Service;

use App\Entity\SymaBusinessConfig;
use App\Repository\SymaBusinessConfigRepository;
use App\Service\BrandingService;
use PHPUnit\Framework\TestCase;

final class BrandingServiceTest extends TestCase
{
    public function testItUsesTheDefaultLogoWhenNoConfigurationExists(): void
    {
        $repository = $this->createMock(SymaBusinessConfigRepository::class);
        $repository
            ->expects(self::once())
            ->method('findOneBy')
            ->with([], ['id' => 'ASC'])
            ->willReturn(null);

        $service = new BrandingService($repository, sys_get_temp_dir());

        self::assertSame(BrandingService::DEFAULT_LOGO_PATH, $service->getLogoPath());
    }

    public function testItUsesTheConfiguredLogoWhenTheFileExists(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'symboost-branding-'.bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'logo-test.png', 'test');

        try {
            $config = (new SymaBusinessConfig())->setLogoFilename('logo-test.png');
            $repository = $this->createMock(SymaBusinessConfigRepository::class);
            $repository->method('findOneBy')->willReturn($config);

            $service = new BrandingService($repository, $directory);

            self::assertSame('uploads/branding/logo-test.png', $service->getLogoPath());
            self::assertSame('uploads/branding/logo-test.png', $service->getLogoPath());
        } finally {
            unlink($directory.DIRECTORY_SEPARATOR.'logo-test.png');
            rmdir($directory);
        }
    }

    public function testItFallsBackWhenTheConfiguredFileIsMissing(): void
    {
        $config = (new SymaBusinessConfig())->setLogoFilename('missing.png');
        $repository = $this->createMock(SymaBusinessConfigRepository::class);
        $repository->method('findOneBy')->willReturn($config);

        $service = new BrandingService($repository, sys_get_temp_dir());

        self::assertSame(BrandingService::DEFAULT_LOGO_PATH, $service->getLogoPath());
    }
}
