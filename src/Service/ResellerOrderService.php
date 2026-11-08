<?php

namespace App\Service;

use App\Entity\Commande;
use App\Entity\CommandeItem;
use App\Entity\SimType;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class ResellerOrderService
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly ResellerOrderCart $cart,
        private readonly SimOrderAvailability $availability, private readonly SimUsageUpdater $usage, private readonly OrderNumberingService $numbering) {}

    public function create(User $user, array $input, ?string $token = null, ?array $expectedQuote = null): Commande
    {
        if ($token !== null && !preg_match('/^[a-f0-9]{32}$/D', $token)) { throw new \DomainException('La confirmation de commande est invalide.'); }
        return $this->manager->wrapInTransaction(function () use ($user, $input, $token, $expectedQuote): Commande {
            $lock = new SimQuotaLock($this->manager);
            $lock->user($user);
            if ($user->getType() !== 'Revendeur' || !$user->isVerified() || !$user->getCodeClient()) { throw new \DomainException('Votre compte revendeur n’est pas activé.'); }
            if ($token !== null) {
                $existing = $this->manager->createQueryBuilder()->select('c')->from(Commande::class, 'c')->where('c.user = :user AND c.clientRequestToken = :token')
                    ->setParameter('user', $user)->setParameter('token', $token)->getQuery()->getOneOrNullResult();
                if ($existing !== null) { return $existing; }
            }
            $options = [];
            foreach ($this->manager->createQueryBuilder()->select('t')->from(SimType::class, 't')->orderBy('t.id', 'ASC')->getQuery()->getResult() as $type) {
                $lock->type($type);
                $options[] = $this->availability->option($user, $type);
            }
            $lines = $this->cart->select($input, $options);
            if ($expectedQuote !== null && $this->cart->quote($lines) !== $expectedQuote) throw new \DomainException('Les tarifs ou la réduction ont changé. Vérifiez à nouveau le récapitulatif avant de confirmer.');
            $total = array_sum(array_column($lines, 'totalCents'));
            $order = (new Commande())->setNumero($this->numbering->nextNumber())->setUser($user)->setCodeClient($user->getCodeClient())
                ->setClientRequestToken($token)->setCanalVente(Commande::CANAL_CLIENT)->setStatus('en_attente')->setQtevalidee(0)
                ->setQte(array_sum(array_column($lines, 'quantity')) * 5)->setTotal(number_format($total / 100, 2, '.', ''))->setMontantHt(round($total / 120, 2))
                ->setTypeSim(count($lines) === 1 ? $lines[0]['type'] : null)->setSimType(count($lines) === 1 ? $lines[0]['type']->getNom() : 'Commande groupée ('.count($lines).' types)');
            foreach ($lines as $line) {
                $order->addRequestedItem(new CommandeItem($order, $line['type'], $line['quantity'] * 5, $line['unitPriceCents'], $line['baseUnitPriceCents'], $line['discountBasisPoints']));
                $this->usage->updateSimUsage($user, $line['type'], $line['quantity']);
            }
            $order->setMontantHt(array_sum($order->getRequestedItems()->map(static fn (CommandeItem $item): int => $item->getHtCents())->toArray()) / 100);
            $this->manager->persist($order);
            return $order;
        });
    }
}
