<?php

namespace App\Command;

use App\Entity\OrderCheckout;
use App\Service\OrderCheckoutService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:stripe:reconcile', description: 'Vérifie les paiements Stripe en attente et libère les sessions réellement expirées.')]
final class StripeReconcileCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly OrderCheckoutService $payments) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = 0;
        $ids = $this->manager->getConnection()->fetchFirstColumn("SELECT id FROM order_checkout WHERE status = 'pending' ORDER BY created_at ASC");
        foreach ($ids as $id) {
            try {
                $checkout = $this->manager->find(OrderCheckout::class, $id);
                $this->payments->synchronize($checkout);
                $output->writeln($id.' : '.$checkout->getStatus());
            } catch (\Throwable) { ++$errors; $output->writeln('<error>'.$id.' : vérification indisponible, réservation conservée.</error>'); }
        }
        return $errors ? Command::FAILURE : Command::SUCCESS;
    }
}
