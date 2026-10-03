<?php

namespace App\Service;

use App\Entity\SimType;
use App\Entity\User;
use App\Repository\SimTypeRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Centralizes the legacy bonus redemption rules so the HTTP layer never trusts
 * a price, a remaining balance, or a SIM type name sent by the browser.
 */
final class BonusRedemptionService
{
    /** @var array<string, array{quota: string, usage: string, bonus: string}> */
    private const TYPE_FIELDS = [
        'cartesim05' => ['quota' => 'getSim5Quota', 'usage' => 'getSim5Usage', 'bonus' => 'getSim5Bonus'],
        'cartesim10' => ['quota' => 'getSim10Quota', 'usage' => 'getSim10Usage', 'bonus' => 'getSim10Bonus'],
        'cartesim15' => ['quota' => 'getSim15Quota', 'usage' => 'getSim15Usage', 'bonus' => 'getSim15Bonus'],
        'cartesim20' => ['quota' => 'getSim20Quota', 'usage' => 'getSim20Usage', 'bonus' => 'getSim20Bonus'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SimTypeRepository $simTypeRepository,
    ) {
    }

    /**
     * @return list<array{id: int, name: string, code: string, bundleCostCents: int, quota: ?int, usage: int}>
     */
    public function getCatalog(User $user): array
    {
        $catalog = [];

        foreach ($this->simTypeRepository->findBy([], ['nom' => 'ASC']) as $simType) {
            $code = strtolower((string) $simType->getCode());

            if (!isset(self::TYPE_FIELDS[$code])) {
                continue;
            }

            $bundleCostCents = $this->getBundleCostCents($simType);
            if ($bundleCostCents <= 0) {
                continue;
            }

            $fields = self::TYPE_FIELDS[$code];
            $quota = $user->getQuotas();
            $catalog[] = [
                'id' => $simType->getId(),
                'name' => (string) $simType->getNom(),
                'code' => $code,
                'bundleCostCents' => $bundleCostCents,
                'quota' => $quota ? (int) $quota->{$fields['quota']}() : null,
                'usage' => (int) $user->{$fields['usage']}(),
            ];
        }

        return $catalog;
    }

    /**
     * @param array<mixed> $items
     * @return array{balanceCents: int, redeemedBundles: int}
     */
    public function redeem(User $user, array $items): array
    {
        $requestedItems = $this->normalizeItems($items);
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $lockedUser = $this->entityManager->find(User::class, $user->getId(), LockMode::PESSIMISTIC_WRITE);

            if (!$lockedUser instanceof User) {
                throw new \DomainException('Votre compte est introuvable.');
            }

            $totalCostCents = 0;
            $resolvedItems = [];

            foreach ($requestedItems as $item) {
                $simType = $this->simTypeRepository->find($item['typeId']);
                $code = $simType instanceof SimType ? strtolower((string) $simType->getCode()) : '';

                if (!$simType instanceof SimType || !isset(self::TYPE_FIELDS[$code])) {
                    throw new \DomainException('Un type de carte sélectionné n’est plus éligible aux bonus.');
                }

                $bundleCostCents = $this->getBundleCostCents($simType);
                if ($bundleCostCents <= 0) {
                    throw new \DomainException('Le prix de ce type de carte doit être configuré avant utilisation des bonus.');
                }

                $totalCostCents += $bundleCostCents * $item['quantity'];
                $resolvedItems[] = ['code' => $code, 'quantity' => $item['quantity']];
            }

            $availableCents = $this->toCents($lockedUser->getTotalBonus());
            if ($totalCostCents > $availableCents) {
                throw new \DomainException('Votre solde de bonus ne couvre plus cette sélection.');
            }

            foreach ($resolvedItems as $item) {
                $this->applyLegacyRedemption($lockedUser, $item['code'], $item['quantity']);
            }

            $remainingCents = $availableCents - $totalCostCents;
            $lockedUser->setTotalBonus(number_format($remainingCents / 100, 2, '.', ''));
            $this->entityManager->flush();
            $connection->commit();

            return [
                'balanceCents' => $remainingCents,
                'redeemedBundles' => array_sum(array_column($resolvedItems, 'quantity')),
            ];
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @param array<mixed> $items
     * @return list<array{typeId: int, quantity: int}>
     */
    private function normalizeItems(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new \DomainException('La sélection de bonus est invalide.');
            }

            $typeId = filter_var($item['typeId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if (false === $typeId || false === $quantity) {
                throw new \DomainException('Chaque chapelet sélectionné doit avoir un type et une quantité valides.');
            }

            $normalized[$typeId] = [
                'typeId' => $typeId,
                'quantity' => ($normalized[$typeId]['quantity'] ?? 0) + $quantity,
            ];
        }

        if ([] === $normalized) {
            throw new \DomainException('Sélectionnez au moins un chapelet avant de valider.');
        }

        return array_values($normalized);
    }

    private function getBundleCostCents(SimType $simType): int
    {
        return $this->toCents($simType->getPrix()) * 5;
    }

    private function toCents(?string $amount): int
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim((string) $amount));

        if ('' === $normalized || !is_numeric($normalized)) {
            return 0;
        }

        return (int) round((float) $normalized * 100);
    }

    private function applyLegacyRedemption(User $user, string $code, int $quantity): void
    {
        $fields = self::TYPE_FIELDS[$code];
        $usageGetter = $fields['usage'];
        $bonusGetter = $fields['bonus'];
        $usageSetter = 'set' . substr($usageGetter, 3);
        $bonusSetter = 'set' . substr($bonusGetter, 3);

        // Bonus chapelets are tracked as negative usage and invoiceable bonus quantities.
        $user->{$usageSetter}((int) $user->{$usageGetter}() - $quantity);
        $user->{$bonusSetter}((int) $user->{$bonusGetter}() + $quantity);
    }
}
