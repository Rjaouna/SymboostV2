<?php

namespace App\Tests\Management;

use App\Entity\User;
use App\Form\ClientSelectType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;

final class ClientSelectionTest extends TestCase
{
    public function testSelectorUsesAnUnambiguousClientLabel(): void
    {
        $options = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder
            ->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (mixed $child, ?string $type, array $fieldOptions) use (&$options, $builder): FormBuilderInterface {
                self::assertSame('client', $child);
                self::assertSame(EntityType::class, $type);
                $options = $fieldOptions;

                return $builder;
            });

        (new ClientSelectType())->buildForm($builder, []);

        $client = (new User())
            ->setEmail('revendeur@example.test')
            ->setNomSociete('SYM Boost 122145')
            ->setNomResponsable('Revendeur SYM Boost')
            ->setCodeClient('C41027545')
            ->setType('Revendeur');

        self::assertIsCallable($options['choice_label']);
        self::assertSame(
            'SYM Boost 122145 - Revendeur SYM Boost - C41027545',
            $options['choice_label']($client),
        );

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $repository = $this->createMock(UserRepository::class);
        $repository
            ->expects(self::once())
            ->method('createSelectableClientQueryBuilder')
            ->willReturn($queryBuilder);

        self::assertSame($queryBuilder, $options['query_builder']($repository));
    }

    public function testRepositoryOnlySelectsValidatedResellers(): void
    {
        $conditions = [];
        $parameters = [];
        $orders = [];

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder
            ->method('andWhere')
            ->willReturnCallback(function (mixed $condition) use (&$conditions, $queryBuilder): QueryBuilder {
                $conditions[] = $condition;

                return $queryBuilder;
            });
        $queryBuilder
            ->method('setParameter')
            ->willReturnCallback(function (string|int $key, mixed $value) use (&$parameters, $queryBuilder): QueryBuilder {
                $parameters[$key] = $value;

                return $queryBuilder;
            });
        $queryBuilder
            ->method('orderBy')
            ->willReturnCallback(function (string $sort, ?string $order) use (&$orders, $queryBuilder): QueryBuilder {
                $orders[] = [$sort, $order];

                return $queryBuilder;
            });
        $queryBuilder
            ->method('addOrderBy')
            ->willReturnCallback(function (string $sort, ?string $order) use (&$orders, $queryBuilder): QueryBuilder {
                $orders[] = [$sort, $order];

                return $queryBuilder;
            });

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('createQueryBuilder')->willReturn($queryBuilder);
        $entityManager
            ->method('getClassMetadata')
            ->with(User::class)
            ->willReturn(new ClassMetadata(User::class));

        $registry = $this->createMock(ManagerRegistry::class);
        $registry
            ->method('getManagerForClass')
            ->with(User::class)
            ->willReturn($entityManager);

        $repository = new UserRepository($registry);

        self::assertSame($queryBuilder, $repository->createSelectableClientQueryBuilder());
        self::assertSame([
            'u.type = :clientType',
            'u.codeClient IS NOT NULL',
            'u.sim5Usage >= 0',
            'u.sim10Usage >= 0',
            'u.sim15Usage >= 0',
            'u.sim20Usage >= 0',
        ], $conditions);
        self::assertSame(['clientType' => 'Revendeur'], $parameters);
        self::assertSame([
            ['u.nomSociete', 'ASC'],
            ['u.nomResponsable', 'ASC'],
        ], $orders);
    }
}
