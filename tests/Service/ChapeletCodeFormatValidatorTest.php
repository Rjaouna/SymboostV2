<?php

namespace App\Tests\Service;

use App\Entity\ChapeletCodeFormat;
use App\Entity\SimType;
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

    public function testSelectedFormatRejectsAnotherActiveOperator(): void
    {
        $syma = (new ChapeletCodeFormat())->setNom('Syma')->setPrefixe('SBL')->setNombreChiffres(11);
        $sfr = (new ChapeletCodeFormat())->setNom('SFR')->setPrefixe('SFR')->setNombreChiffres(13);
        $repository = $this->createMock(ChapeletCodeFormatRepository::class);
        $repository->expects(self::never())->method('findActiveFormats');
        $validator = new ChapeletCodeFormatValidator($repository);
        $type = (new SimType())->setChapeletCodeFormat($syma)->setCardsPerBundle(10);
        self::assertSame($syma, $validator->validateForType(' sbl12345678901 ', $type));
        self::assertTrue($validator->matches($sfr, 'SFR1234567890123'));
        self::assertSame(10, $type->getCardsPerBundle());
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('ne correspond pas à l’opérateur Syma');
        $validator->validateForType('SFR1234567890123', $type);
    }

    public function testInactiveSelectedFormatCannotCreateNewStock(): void
    {
        $format = (new ChapeletCodeFormat())->setNom('SFR')->setPrefixe('SFR')->setNombreChiffres(13)->setActif(false);
        $validator = new ChapeletCodeFormatValidator($this->createMock(ChapeletCodeFormatRepository::class));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('inactif');
        $validator->validateForType('SFR1234567890123', (new SimType())->setChapeletCodeFormat($format));
    }

    public function testLegacyTypeKeepsConfiguredFormatValidationAndLinkedNamesFollowRenaming(): void
    {
        $format = (new ChapeletCodeFormat())->setNom('Syma')->setPrefixe('SBL')->setNombreChiffres(11);
        $repository = $this->createMock(ChapeletCodeFormatRepository::class);
        $repository->method('findActiveFormats')->willReturn([$format]);
        $validator = new ChapeletCodeFormatValidator($repository);
        $type = (new SimType())->setOperator('Ancien libellé');
        self::assertSame($format, $validator->validateForType('SBL12345678901', $type));
        self::assertSame('Ancien libellé', $type->getOperator());
        $type->setChapeletCodeFormat($format);
        $format->setNom('Syma Mobile');
        self::assertSame('Syma Mobile', $type->getOperator());
    }
}
