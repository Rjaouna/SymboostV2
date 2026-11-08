<?php

namespace App\Twig;

use App\Service\ResellerQuotaSummary;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ResellerQuotaExtension extends AbstractExtension
{
    public function __construct(private readonly ResellerQuotaSummary $summary) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('reseller_quota', $this->summary->forUser(...))];
    }
}
