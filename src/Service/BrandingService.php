<?php

namespace App\Service;

use App\Repository\SymaBusinessConfigRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class BrandingService
{
    public const DEFAULT_LOGO_PATH = 'assets/img/logo-syma@4x.jpg';

    private bool $resolved = false;
    private string $logoPath = self::DEFAULT_LOGO_PATH;

    public function __construct(
        private readonly SymaBusinessConfigRepository $configRepository,
        #[Autowire('%branding_directory%')]
        private readonly string $brandingDirectory
    ) {
    }

    public function getLogoPath(): string
    {
        if ($this->resolved) {
            return $this->logoPath;
        }

        $this->resolved = true;

        try {
            $filename = $this->configRepository
                ->findOneBy([], ['id' => 'ASC'])
                ?->getLogoFilename();
        } catch (\Throwable) {
            return $this->logoPath;
        }

        if ($filename === null || $filename === '') {
            return $this->logoPath;
        }

        $filename = basename($filename);
        if (!is_file($this->brandingDirectory.DIRECTORY_SEPARATOR.$filename)) {
            return $this->logoPath;
        }

        $this->logoPath = 'uploads/branding/'.$filename;

        return $this->logoPath;
    }
}
