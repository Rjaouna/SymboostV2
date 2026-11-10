<?php

namespace App\Service;

use App\Entity\ChapeletCodeFormat;
use App\Entity\SimType;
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

    public function matches(ChapeletCodeFormat $format, string $code): bool
    {
        return preg_match(sprintf('/^%s[0-9]{%d}$/D', preg_quote((string) $format->getPrefixe(), '/'), (int) $format->getNombreChiffres()), $this->normalize($code)) === 1;
    }

    /** New stock must match the selected operator; old unlinked types keep their existing validation. */
    public function validateForType(string $code, SimType $type): ChapeletCodeFormat
    {
        $format = $type->getChapeletCodeFormat();
        if ($format === null) return $this->validate($code);
        if (!$format->isActif()) throw new \InvalidArgumentException('Le format '.$format->getNom().' est inactif. Réactivez-le avant de créer du stock pour ce type.');
        if (!$this->matches($format, $code)) throw new \InvalidArgumentException(sprintf('Ce code ne correspond pas à l’opérateur %s. Format attendu : %s.', $format->getNom(), $format->getExpectedFormatLabel()));
        return $format;
    }

    /**
     * @throws \InvalidArgumentException When no active format accepts the code.
     */
    public function validate(string $code): ChapeletCodeFormat
    {
        $normalizedCode = $this->normalize($code);
        $activeFormats = $this->formats->findActiveFormats();

        foreach ($activeFormats as $format) {
            if ($this->matches($format, $normalizedCode)) {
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
