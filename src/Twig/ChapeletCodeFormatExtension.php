<?php

namespace App\Twig;

use App\Repository\ChapeletCodeFormatRepository;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ChapeletCodeFormatExtension extends AbstractExtension
{
    public function __construct(private readonly ChapeletCodeFormatRepository $repository)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('chapelet_code_formats', $this->getActiveFormats(...)),
        ];
    }

    /**
     * @return list<array{prefix: string, digits: int}>
     */
    public function getActiveFormats(): array
    {
        return array_map(
            static fn ($format): array => [
                'prefix' => (string) $format->getPrefixe(),
                'digits' => (int) $format->getNombreChiffres(),
            ],
            $this->repository->findActiveFormats(),
        );
    }
}
