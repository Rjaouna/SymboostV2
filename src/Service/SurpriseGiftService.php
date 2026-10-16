<?php

namespace App\Service;

use App\Entity\Commande;
use App\Entity\SurpriseAppearance;
use App\Entity\SurpriseCampaign;
use App\Entity\SurpriseWin;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

final class SurpriseGiftService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SurpriseScheduleService $schedule,
        private readonly OrderNumberingService $orderNumbering,
        private readonly InvoiceService $invoices,
        private readonly ClockInterface $clock = new NativeClock('UTC'),
    ) {}

    public function now(): \DateTimeImmutable { return $this->clock->now()->setTimezone(new \DateTimeZone('UTC')); }

    public function available(User $reseller): ?SurpriseAppearance
    {
        if (!$this->activeAccount($reseller)) { return null; }
        $now = $this->now();
        $campaigns = $this->entityManager->createQueryBuilder()->select('c')->from(SurpriseCampaign::class, 'c')
            ->where('c.status = :live AND c.startsAt <= :now AND c.endsAt > :now AND c.winsCount < c.maxWinners')
            ->setParameter('live', 'live')->setParameter('now', $now)->orderBy('c.endsAt', 'ASC')->addOrderBy('c.id', 'ASC')
            ->getQuery()->getResult();
        $expired = null;
        foreach ($campaigns as $campaign) {
            $appearance = $this->entityManager->wrapInTransaction(function () use ($campaign, $reseller): ?SurpriseAppearance {
                $this->entityManager->refresh($campaign, LockMode::PESSIMISTIC_WRITE);
                $now = $this->now();
                if (!$this->eligible($campaign, $reseller, $now)) { return null; }
                foreach ($this->schedule->windows($campaign, (int) $reseller->getId(), $now) as $slot) {
                    if ($now < $slot['start'] || $now >= $slot['end']) { continue; }
                    $appearance = $this->entityManager->createQueryBuilder()->select('a')->from(SurpriseAppearance::class, 'a')
                        ->where('a.campaign = :campaign AND a.reseller = :user AND a.day = :day AND a.scheduleVersion = :version AND a.slotNumber = :number')
                        ->setParameter('campaign', $campaign)->setParameter('user', $reseller)->setParameter('day', $slot['day'])
                        ->setParameter('version', $campaign->getScheduleVersion())->setParameter('number', $slot['number'])
                        ->getQuery()->getOneOrNullResult();
                    if ($appearance === null) {
                        $seen = (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM surprise_appearance WHERE campaign_id = ? AND reseller_id = ? AND day = ?', [$campaign->getId(), $reseller->getId(), $slot['day']]);
                        if ($seen >= $campaign->getAppearancesPerDay()) { return null; }
                        $appearance = new SurpriseAppearance($campaign, $reseller, $slot['day'], $slot['number'], $slot['start'], $slot['end'], $slot['claimUntil'], $now);
                        $this->entityManager->persist($appearance);
                    } elseif ($this->existingWinId((int) $appearance->getId()) !== null) {
                        return null;
                    }
                    return $appearance;
                }
                return null;
            });
            if ($appearance !== null && $now < $appearance->getClaimUntil()) { return $appearance; }
            $expired ??= $appearance;
        }
        return $expired;
    }

    public function claim(User $reseller, int $appearanceId): SurpriseWin
    {
        $identity = $this->entityManager->getConnection()->fetchAssociative('SELECT campaign_id, reseller_id FROM surprise_appearance WHERE id = ?', [$appearanceId]);
        if (!$identity || $reseller->getId() === null || (int) $identity['reseller_id'] !== $reseller->getId()) {
            throw new \DomainException('Ce cadeau est indisponible pour votre compte.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($reseller, $appearanceId, $identity): SurpriseWin {
            // All claims and admin changes acquire the campaign lock first, before reading limits.
            $campaign = $this->entityManager->getReference(SurpriseCampaign::class, (int) $identity['campaign_id']);
            $this->entityManager->refresh($campaign, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($reseller, LockMode::PESSIMISTIC_WRITE);
            $appearance = $this->entityManager->find(SurpriseAppearance::class, $appearanceId, LockMode::PESSIMISTIC_WRITE);
            if ($appearance === null || $appearance->getReseller()->getId() !== $reseller->getId()) {
                throw new \DomainException('Ce cadeau est indisponible pour votre compte.');
            }

            // A retry returns the original order and documents, even after expiry or exhaustion.
            if (($winId = $this->existingWinId($appearanceId)) !== null) {
                return $this->entityManager->find(SurpriseWin::class, $winId);
            }
            $now = $this->now();
            if (!$this->eligible($campaign, $reseller, $now)) { throw new \DomainException('Cette campagne est suspendue, terminée ou votre limite de gains est atteinte.'); }
            if ($appearance->getScheduleVersion() !== $campaign->getScheduleVersion() || $now < $appearance->getStartsAt() || $now >= $appearance->getEndsAt() || $now >= $appearance->getClaimUntil()) {
                throw new \DomainException('Le délai pour réclamer ce cadeau est terminé.');
            }
            $price = $campaign->getUnitPriceCents();
            if ($price === null || $price < 1 || $campaign->getSimType() === null || $campaign->getQuantity() < 1) {
                throw new \DomainException('La configuration du cadeau est incomplète. Contactez votre distributeur.');
            }

            $quantity = $campaign->getSimQuantity();
            $htCents = $quantity * $price;
            $vatCents = intdiv($htCents * 20 + 50, 100);
            $order = (new Commande())->setNumero($this->orderNumbering->nextNumber())->setUser($reseller)
                ->setCodeClient((string) $reseller->getCodeClient())->setGift(true)->setCanalVente(Commande::CANAL_CLIENT)
                ->setQte($quantity)->setQtevalidee(0)->setTypeSim($campaign->getSimType())->setSimType((string) $campaign->getSimType()->getNom())
                ->setMontantHt($htCents / 100)->setTotal(number_format(($htCents + $vatCents) / 100, 2, '.', ''))
                ->setStatus('en_attente')->setQteBonusUsed('0');
            $this->entityManager->persist($order);
            $documents = $this->invoices->createGiftDocuments($order, $now);
            $win = new SurpriseWin($appearance, $order, $documents['invoice'], $documents['creditNote'], $now);
            $this->entityManager->persist($win);
            $campaign->recordWin();
            if ($campaign->getRemainingGifts() === 0) { $campaign->setStatus('exhausted'); }
            $campaign->touch();
            // No quota or bonus mutation: gifts are additional to normal SIM allowances.
            return $win;
        });
    }

    private function activeAccount(User $reseller): bool
    {
        return $reseller->getId() !== null && $reseller->getType() === 'Revendeur' && $reseller->isVerified()
            && (bool) $reseller->getCodeClient() && !$reseller->mustChangePassword();
    }

    private function eligible(SurpriseCampaign $campaign, User $reseller, \DateTimeImmutable $now): bool
    {
        if (!$this->activeAccount($reseller) || $campaign->effectiveStatus($now) !== 'active' || $campaign->getStatus() !== 'live' || $campaign->getRemainingGifts() < 1) { return false; }
        $connection = $this->entityManager->getConnection();
        if ($campaign->getAudience() === 'selected' && !$connection->fetchOne('SELECT 1 FROM surprise_campaign_reseller WHERE surprise_campaign_id = ? AND user_id = ?', [$campaign->getId(), $reseller->getId()])) { return false; }
        $wins = (int) $connection->fetchOne('SELECT COUNT(*) FROM surprise_win WHERE campaign_id = ? AND reseller_id = ?', [$campaign->getId(), $reseller->getId()]);
        return $wins < $campaign->getMaxWinsPerReseller();
    }

    private function existingWinId(int $appearanceId): ?int
    {
        $id = $this->entityManager->getConnection()->fetchOne('SELECT id FROM surprise_win WHERE appearance_id = ?', [$appearanceId]);
        return $id === false ? null : (int) $id;
    }
}
