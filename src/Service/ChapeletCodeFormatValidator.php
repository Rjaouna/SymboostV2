<?php

namespace App\Service;

use App\Entity\ChapeletCodeFormat;
use App\Repository\ChapeletCodeFormatRepository;

class ChapeletCodeFormatValidator
{
    public function __construct(private readonly ChapeletCodeFormatRepository $formats)
    {
    }

    public function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', trim($code)));
    }

    /**
     * @throws \InvalidArgumentException When no active format accepts the code.
     */
    public function validate(string $code): ChapeletCodeFormat
    {
        $normalizedCode = $this->normalize($code);
        $activeFormats = $this->formats->findActiveFormats();

        foreach ($activeFormats as $format) {
            $prefix = (string) $format->getPrefixe();
            $digits = (int) $format->getNombreChiffres();
            $pattern = sprintf('/^%s\\d{%d}$/', preg_quote($prefix, '/'), $digits);

            if (preg_match($pattern, $normalizedCode) === 1) {
                return $format;
            }
        }

        if ($activeFormats === []) {
            throw new \InvalidArgumentException('Aucun format de code actif n’est configuré. Activez au moins un format dans les paramètres de l’application.');
        }

        throw new \InvalidArgumentException($this->buildInvalidFormatMessage($activeFormats));
    }

    /**
     * @param list<ChapeletCodeFormat> $formats
     */
    private function buildInvalidFormatMessage(array $formats): string
    {
        $expectedFormats = array_map(
            static fn (ChapeletCodeFormat $format): string => $format->getExpectedFormatLabel(),
            $formats,
        );

        return sprintf(
            'Format de code invalide. Formats actifs autorisés : %s.',
            implode(', ', $expectedFormats),
        );
    }
}
