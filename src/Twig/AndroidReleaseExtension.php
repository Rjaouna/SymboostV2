<?php

namespace App\Twig;

use App\Service\AndroidRelease;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class AndroidReleaseExtension extends AbstractExtension
{
    public function __construct(private readonly AndroidRelease $releases) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('android_current_release', $this->releases->current(...))];
    }
}
