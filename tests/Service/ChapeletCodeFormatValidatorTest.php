<?php

namespace App\Tests\Service;

use App\Entity\ChapeletCodeFormat;
use App\Repository\ChapeletCodeFormatRepository;
use App\Service\ChapeletCodeFormatValidator;
use PHPUnit\Framework\TestCase;

final class ChapeletCodeFormatValidatorTest extends TestCase
{
    public function testItAcceptsAnyActiveConfiguredFormat(): void
    {
        $syma = (new ChapeletCodeFormat())->setNom('Syma')->setPrefixe('SBL')->setNombreChiffres(11);
        $sfr = (new ChapeletCodeFormat())->setNom('SFR')->setPrefixe('SFR')->setNombreChiffres(15);
        $repository = $this->createMock(ChapeletCodeFormatRepository::class);
        $repository->method('findActiveFormats')->willReturn([$syma, $sfr]);
        $validator = new ChapeletCodeFormatValidator($repository);

        self::assertSame($syma, $validator->validate(' sbl12345678901 '));
        self::assertSame($sfr, $validator->validate('SFR124545235458754'));
    }

    public function testItRejectsAFormatThatIsNotActive(): void
    {
        $syma = (new ChapeletCodeFormat())->setNom('Syma')->setPrefixe('SBL')->setNombreChiffres(11);
        $repository = $this->createMock(ChapeletCodeFormatRepository::class);
        $repository->method('findActiveFormats')->willReturn([$syma]);
        $validator = new ChapeletCodeFormatValidator($repository);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Formats actifs autorisés : SBL suivi de 11 chiffres.');
        $validator->validate('SFR124545235458754');
    }

    public function testItReportsWhenNoFormatIsActive(): void
    {
        $repository = $this->createMock(ChapeletCodeFormatRepository::class);
        $repository->method('findActiveFormats')->willReturn([]);
        $validator = new ChapeletCodeFormatValidator($repository);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Aucun format de code actif n’est configuré.');
        $validator->validate('SBL12345678901');
    }
}
