<?php

namespace App\Twig;

use App\Service\BrandingService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class BrandingExtension extends AbstractExtension
{
    public function __construct(private readonly BrandingService $brandingService)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('symboost_logo_path', $this->brandingService->getLogoPath(...)),
        ];
    }
}
