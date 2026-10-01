<?php

namespace App\Tests\Management;

use App\Entity\User;
use App\Form\BonusType;
use App\Repository\UserRepository;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;

final class BonusFormTest extends TestCase
{
    public function testBonusRecipientChoicesAreLimitedToResellers(): void
    {
        $userOptions = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder
            ->expects(self::exactly(3))
            ->method('add')
            ->willReturnCallback(function (mixed $child, ?string $type, array $options) use (&$userOptions, $builder): FormBuilderInterface {
                if ('user' === $child) {
                    self::assertSame(EntityType::class, $type);
                    $userOptions = $options;
                }

                return $builder;
            });

        (new BonusType())->buildForm($builder, []);

        self::assertSame('Sélectionnez un revendeur', $userOptions['placeholder']);
        self::assertIsCallable($userOptions['query_builder']);
        self::assertIsCallable($userOptions['choice_label']);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $repository = $this->createMock(UserRepository::class);
        $repository
            ->expects(self::once())
            ->method('createResellerQueryBuilder')
            ->willReturn($queryBuilder);

        self::assertSame($queryBuilder, $userOptions['query_builder']($repository));

        $reseller = (new User())
            ->setEmail('revendeur@example.test')
            ->setNomSociete('Télécom Lille')
            ->setNomResponsable('Sarah Martin')
            ->setCodeClient('CL-100')
            ->setType('Revendeur');

        self::assertSame(
            'Télécom Lille - Sarah Martin - CL-100',
            $userOptions['choice_label']($reseller)
        );
    }
}
