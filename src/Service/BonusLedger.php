<?php

namespace App\Service;

use App\Entity\{Bonus, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class BonusLedger
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    /** Called inside the redemption transaction, before updating the quota counters. */
    public function spend(User $user, int $cost): int
    {
        if (!$this->manager->getConnection()->isTransactionActive()) throw new \LogicException('Une consommation de bonus doit être transactionnelle.');
        $this->manager->refresh($user, LockMode::PESSIMISTIC_WRITE);
        $balance = $this->balance($user);
        if ($cost < 1 || $cost > $balance) throw new \DomainException('Votre solde de bonus ne couvre plus cette sélection.');
        $entries = $this->entries($user);
        $remaining = array_sum(array_map(static fn (Bonus $entry): int => $entry->getRemainingCents(), $entries));
        if ($remaining > $balance) throw new \DomainException('Le détail des bonus et le solde doivent être vérifiés par votre administrateur.');
        // Welcome credit and old, untracked balances precede newly tracked grants.
        $allocated = max(0, $cost - ($balance - $remaining));
        foreach ($entries as $entry) {
            $debit = min($allocated, $entry->getRemainingCents());
            if ($debit > 0) $entry->consume($debit);
            $allocated -= $debit;
            if ($allocated === 0) break;
        }
        $user->setTotalBonus(number_format(($balance - $cost) / 100, 2, '.', ''));
        return $balance - $cost;
    }

    /** Returns false for a repeated cancellation, without debiting the wallet again. */
    public function cancel(Bonus $bonus, ?User $actor): bool
    {
        return $this->manager->wrapInTransaction(function () use ($bonus, $actor): bool {
            $user = $bonus->getUser();
            if ($user === null) throw new \DomainException('Ce bonus n’est rattaché à aucun revendeur.');
            $this->manager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $this->manager->refresh($bonus, LockMode::PESSIMISTIC_WRITE);
            if ($bonus->getUser()?->getId() !== $user->getId()) throw new \DomainException('Le bénéficiaire a changé. Rouvrez la fiche du bonus.');
            if ($bonus->getCancelledAt() !== null) return false;
            if ($reason = $bonus->getCancellationReason()) throw new \DomainException($reason);
            $balance = $this->balance($user);
            $remaining = array_sum(array_map(static fn (Bonus $entry): int => $entry->getRemainingCents(), $this->entries($user)));
            if ($remaining > $balance) throw new \DomainException('Le détail des bonus et le solde doivent être vérifiés avant annulation.');
            $amount = $bonus->getAmountCents();
            $bonus->cancel($actor, new \DateTimeImmutable());
            $user->setTotalBonus(number_format(($balance - $amount) / 100, 2, '.', ''));
            return true;
        });
    }

    /** @return list<Bonus> */
    private function entries(User $user): array
    {
        $entries = $this->manager->createQueryBuilder()->select('b')->from(Bonus::class, 'b')
            ->where('b.user = :user AND b.cancelledAt IS NULL AND b.consumedCents IS NOT NULL')->setParameter('user', $user)
            ->orderBy('b.createdAt', 'ASC')->addOrderBy('b.id', 'ASC')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
        foreach ($entries as $entry) {
            $this->manager->refresh($entry);
            if ($entry->getAmountCents() === null || $entry->getConsumedCents() < 0 || $entry->getConsumedCents() > $entry->getAmountCents()) throw new \DomainException('Une attribution de bonus doit être vérifiée.');
        }
        return $entries;
    }

    private function balance(User $user): int
    {
        $amount = str_replace(',', '.', (string) $user->getTotalBonus());
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount)) throw new \DomainException('Votre solde de bonus doit être vérifié.');
        return (int) round((float) $amount * 100);
    }
}
