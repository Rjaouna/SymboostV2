<?php

namespace App\Twig;

use App\Service\BannerService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class BannerExtension extends AbstractExtension
{
    public function __construct(private readonly BannerService $bannerService)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('symboost_banners', $this->bannerService->getBanners(...)),
        ];
    }
}
