<?php

namespace App\Service;

use App\Entity\SimType;
use App\Repository\SimTypeRepository;
use Doctrine\ORM\EntityManagerInterface;

final class SimTypeCatalogImporter
{
    public function __construct(
        private readonly SimTypeRepository $simTypeRepository,
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    /**
     * @return array{
     *     total: int,
     *     present: int,
     *     missing: int,
     *     types: list<array{code: string, nom: string, prix: string, present: bool}>
     * }
     */
    public function getStatus(): array
    {
        $existingCodes = [];

        foreach ($this->simTypeRepository->findAll() as $simType) {
            $code = strtolower(trim((string) $simType->getCode()));

            if ('' !== $code) {
                $existingCodes[$code] = true;
            }
        }

        $types = [];
        $present = 0;

        foreach (SimTypeCatalog::all() as $code => $definition) {
            $isPresent = isset($existingCodes[strtolower($code)]);
            $present += $isPresent ? 1 : 0;
            $types[] = [
                'code' => $code,
                'nom' => $definition['nom'],
                'prix' => $definition['prix'],
                'present' => $isPresent,
            ];
        }

        return [
            'total' => count($types),
            'present' => $present,
            'missing' => count($types) - $present,
            'types' => $types,
        ];
    }

    /**
     * @return array{created: list<string>, preserved: int}
     */
    public function importMissing(): array
    {
        $status = $this->getStatus();
        $created = [];

        foreach ($status['types'] as $typeStatus) {
            if ($typeStatus['present']) {
                continue;
            }

            $definition = SimTypeCatalog::all()[$typeStatus['code']];
            $simType = (new SimType())
                ->setNom($definition['nom'])
                ->setCode($typeStatus['code'])
                ->setPrix($definition['prix'])
                ->setCreatedAt(new \DateTimeImmutable($definition['createdAt']))
                ->setUpdatedAt(new \DateTimeImmutable($definition['updatedAt']));

            $simType->setGiftOnly($typeStatus['code'] === 'carteoffert');
            $this->entityManager->persist($simType);
            $created[] = $definition['nom'];
        }

        if ([] !== $created) {
            $this->entityManager->flush();
        }

        return [
            'created' => $created,
            'preserved' => $status['present'],
        ];
    }
}
