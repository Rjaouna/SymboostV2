<?php

namespace App\Twig;

use App\Service\SimTypeVisuals;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class SimTypeVisualExtension extends AbstractExtension
{
    public function __construct(private readonly SimTypeVisuals $visuals) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('sim_type_visual', $this->visuals->path(...)),
            new TwigFunction('sim_type_default_visual', $this->visuals->defaultPath(...))];
    }
}
