<?php

namespace App\Service;

use App\Entity\{SimType, User};
use App\Repository\SimTypeRepository;
use Doctrine\ORM\EntityManagerInterface;

final class BonusRedemptionService
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly SimTypeRepository $simTypeRepository,
        private readonly SimOrderAvailability $availability = new SimOrderAvailability(), private readonly SimPricing $pricing = new SimPricing()) {}

    public function getCatalog(User $user): array
    {
        $catalog = [];
        foreach ($this->simTypeRepository->findCatalogWithQuotas() as $type) {
            $balance = $this->availability->getQuotaBalance($user, $type);
            if ($type->isGiftOnly() || !$balance['configured'] || $balance['limit'] < 1) continue;
            try { $price = $this->pricing->forUser($user, $type); } catch (\DomainException) { continue; }
            if ($price['unitPriceCents'] < 1) continue;
            $catalog[] = ['id' => $type->getId(), 'name' => $type->getNom(), 'code' => $type->getCode(),
                'bundleCostCents' => $price['unitPriceCents'] * 5, 'baseBundleCostCents' => $price['baseUnitPriceCents'] * 5,
                'discountPercentage' => $price['discountBasisPoints'] / 100, 'quota' => $balance['limit'], 'usage' => $user->usageFor($type)?->getUsed() ?? 0];
        }
        return $catalog;
    }

    public function redeem(User $user, array $items): array
    {
        $items = $this->normalizeItems($items);
        return $this->entityManager->wrapInTransaction(function () use ($user, $items): array {
            $lock = new SimQuotaLock($this->entityManager);
            $lock->user($user);
            if ($user->getType() !== 'Revendeur' || !$user->isVerified() || !$user->getCodeClient()) throw new \DomainException('Votre compte revendeur n’est pas activé.');
            $resolved = [];
            $cost = 0;
            foreach ($items as $id => $selection) {
                $quantity = $selection['quantity'];
                $type = $this->simTypeRepository->find($id);
                if (!$type instanceof SimType) throw new \DomainException('Un type de carte sélectionné n’est plus disponible.');
                $lock->type($type);
                $balance = $this->availability->getQuotaBalance($user, $type);
                if ($type->isGiftOnly() || !$balance['configured'] || $balance['limit'] < 1) throw new \DomainException('Ce type de carte n’est pas autorisé pour votre quota.');
                $price = $this->pricing->forUser($user, $type);
                if ($price['unitPriceCents'] < 1) throw new \DomainException('Ce tarif ne permet pas un échange de bonus.');
                if ($selection['expectedCost'] !== null && $selection['expectedCost'] !== $price['unitPriceCents'] * 5) throw new \DomainException('Le tarif a changé. Rouvrez l’espace bonus pour vérifier les nouveaux montants avant de confirmer.');
                $lineCost = $price['unitPriceCents'] * 5 * $quantity;
                $cost += $lineCost;
                $resolved[] = [$type, $quantity, $lineCost];
            }
            $amount = str_replace(',', '.', (string) $user->getTotalBonus());
            if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount)) throw new \DomainException('Votre solde de bonus doit être vérifié.');
            $balance = (int) round((float) $amount * 100);
            if ($cost > $balance) throw new \DomainException('Votre solde de bonus ne couvre plus cette sélection.');
            foreach ($resolved as [$type, $quantity, $lineCost]) $user->usageFor($type, true)->redeem($quantity, $lineCost);
            $user->setTotalBonus(number_format(($balance - $cost) / 100, 2, '.', ''));
            $this->entityManager->persist($user);
            return ['balanceCents' => $balance - $cost, 'redeemedBundles' => array_sum(array_column($items, 'quantity'))];
        });
    }

    private function normalizeItems(array $items): array
    {
        $normalized = [];
        if (count($items) > 100) throw new \DomainException('La sélection de bonus est trop longue.');
        foreach ($items as $item) {
            if (!is_array($item)) throw new \DomainException('La sélection de bonus est invalide.');
            $id = filter_var($item['typeId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            $expected = isset($item['expectedBundleCostCents']) ? filter_var($item['expectedBundleCostCents'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : null;
            if ($id === false || $quantity === false || $expected === false || ($normalized[$id]['quantity'] ?? 0) + $quantity > 10000) throw new \DomainException('Chaque chapelet doit avoir un type et une quantité valides.');
            if (isset($normalized[$id]) && $normalized[$id]['expectedCost'] !== $expected) throw new \DomainException('Les tarifs de la sélection sont incohérents.');
            $normalized[$id] = ['quantity' => ($normalized[$id]['quantity'] ?? 0) + $quantity, 'expectedCost' => $expected];
        }
        if ($normalized === []) throw new \DomainException('Sélectionnez au moins un chapelet avant de valider.');
        ksort($normalized);
        return $normalized;
    }
}
