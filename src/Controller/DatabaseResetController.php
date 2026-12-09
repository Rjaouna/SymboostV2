<?php

namespace App\Controller;

use App\Entity\CarteSim;
use App\Entity\Bonus;
use App\Entity\Chapelet;
use App\Entity\Commande;
use App\Entity\CommandeItem;
use App\Entity\Facture;
use App\Entity\LigneFacture;
use App\Entity\LignesCommande;
use App\Entity\Limitation;
use App\Entity\PendingSimCards;
use App\Entity\SimType;
use App\Entity\SimTypeQuota;
use App\Entity\SurpriseActivityDaily;
use App\Entity\SurpriseAppearance;
use App\Entity\SurpriseCampaign;
use App\Entity\SurpriseWin;
use App\Entity\Usage;
use App\Entity\User;
use App\Entity\UserSimUsage;
use App\Entity\OrderCheckout;
use App\Entity\OrderCheckoutItem;
use App\Service\DatabaseResetPolicy;
use App\Service\SimTypeVisuals;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DatabaseResetController extends AbstractController
{
    /**
     * This maintenance operation requires an explicit production feature flag.
     * Invoice numbering sequences are not part of the reset: assigned references stay unique.
     *
     * @return list<array{key: string, label: string, entity?: class-string, operation?: string}>
     */
    private function resetSteps(): array
    {
        return [
            ['key' => 'checkout_items', 'label' => 'Lignes des paiements de test clôturés', 'entity' => OrderCheckoutItem::class],
            ['key' => 'checkouts', 'label' => 'Paiements de test clôturés', 'entity' => OrderCheckout::class],
            ['key' => 'user_balances', 'label' => 'Soldes de bonus et anciens compteurs des comptes', 'operation' => 'user_balances'],
            ['key' => 'bonus_history', 'label' => 'Historique des bonus attribués', 'entity' => Bonus::class],
            ['key' => 'gift_history', 'label' => 'Historique des cadeaux attribués', 'entity' => SurpriseWin::class],
            ['key' => 'gift_appearances', 'label' => 'Créneaux des cadeaux surprises', 'entity' => SurpriseAppearance::class],
            ['key' => 'gift_activity', 'label' => 'Statistiques de participation aux cadeaux', 'entity' => SurpriseActivityDaily::class],
            ['key' => 'gift_audiences', 'label' => 'Revendeurs sélectionnés dans les campagnes', 'operation' => 'campaign_resellers'],
            ['key' => 'gift_campaigns', 'label' => 'Toutes les campagnes de cadeaux', 'entity' => SurpriseCampaign::class],
            ['key' => 'invoice_links', 'label' => 'Liens des avoirs aux factures', 'operation' => 'invoice_links'],
            ['key' => 'invoice_lines', 'label' => 'Lignes de facture', 'entity' => LigneFacture::class],
            ['key' => 'invoices', 'label' => 'Factures et avoirs', 'entity' => Facture::class],
            ['key' => 'requested_items', 'label' => 'Lignes des commandes groupées', 'entity' => CommandeItem::class],
            ['key' => 'order_lines', 'label' => 'Lignes de commande', 'entity' => LignesCommande::class],
            ['key' => 'orders', 'label' => 'Commandes', 'entity' => Commande::class],
            ['key' => 'sim_cards', 'label' => 'Cartes SIM', 'entity' => CarteSim::class],
            ['key' => 'pending_sim_cards', 'label' => 'Cartes SIM en attente', 'entity' => PendingSimCards::class],
            ['key' => 'chapelets', 'label' => 'Chapelets', 'entity' => Chapelet::class],
            ['key' => 'legacy_usage', 'label' => 'Historique des consommations', 'entity' => Usage::class],
            ['key' => 'type_usage', 'label' => 'Consommations et échanges de bonus par type', 'entity' => UserSimUsage::class],
            ['key' => 'type_prices', 'label' => 'Barèmes tarifaires des cartes', 'entity' => Limitation::class],
            ['key' => 'type_quotas', 'label' => 'Plafonds associés aux types de cartes', 'entity' => SimTypeQuota::class],
            ['key' => 'sim_types', 'label' => 'Tous les types de cartes SIM', 'entity' => SimType::class],
        ];
    }

    #[Route('/reset-database', name: 'app_database_reset', methods: ['POST'])]
    public function resetDatabase(
        Request $request,
        EntityManagerInterface $entityManager,
        KernelInterface $kernel,
        DatabaseResetPolicy $databaseResetPolicy,
        LoggerInterface $logger,
        SimTypeVisuals $visuals,
    ): JsonResponse {
        if (!$databaseResetPolicy->isEnabled()) {
            return $this->json([
                'success' => false,
                'message' => 'Cette opération est désactivée dans cet environnement.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (!$this->isCsrfTokenValid('database_reset', $request->getPayload()->getString('_token'))) {
            return $this->json([
                'success' => false,
                'message' => 'La confirmation a expiré. Rechargez la page avant de réessayer.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (strtoupper(trim($request->getPayload()->getString('confirmation'))) !== 'VIDER') {
            return $this->json([
                'success' => false,
                'message' => 'Saisissez VIDER pour confirmer la suppression des données opérationnelles.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $connection = $entityManager->getConnection();
        $completedSteps = [];
        $imageFilenames = [];
        $currentStep = ['key' => 'transaction', 'label' => 'Démarrage de la transaction'];

        try {
            $connection->beginTransaction();

            $currentStep = ['key' => 'gift_campaigns', 'label' => 'Verrouillage des campagnes de cadeaux'];
            // Acquire the same row locks as gift claims before deleting their children.
            // This temporary status change is rolled back if any cleanup step fails.
            $entityManager->createQueryBuilder()->update(SurpriseCampaign::class, 'c')
                ->set('c.status', ':paused')->setParameter('paused', 'paused')->getQuery()->execute();

            // Follow gift/order locking order: campaign, account, then card type.
            $currentStep = ['key' => 'user_balances', 'label' => 'Verrouillage des comptes'];
            $entityManager->createQueryBuilder()->update(User::class, 'u')
                ->set('u.totalBonus', 'u.totalBonus')->getQuery()->execute();
            if ((int) $connection->fetchOne("SELECT COUNT(*) FROM order_checkout WHERE status = 'pending' OR live_mode = 1") > 0) {
                throw new \DomainException('La remise à zéro est bloquée par des paiements en cours ou réels. Clôturez les paiements de test avant de réessayer.');
            }
            $currentStep = ['key' => 'sim_types', 'label' => 'Verrouillage des types de cartes'];
            $entityManager->createQueryBuilder()->update(SimType::class, 't')
                ->set('t.prix', 't.prix')->getQuery()->execute();
            $imageFilenames = $entityManager->createQuery('SELECT DISTINCT t.imageFilename AS filename FROM App\Entity\SimType t WHERE t.imageFilename IS NOT NULL')->getScalarResult();

            foreach ($this->resetSteps() as $step) {
                $currentStep = $step;
                // Keep foreign keys enabled: unlink or delete child rows first.
                $affectedCount = match ($step['operation'] ?? 'delete') {
                    'campaign_resellers' => $connection->executeStatement('DELETE FROM surprise_campaign_reseller'),
                    'user_balances' => $this->resetUserBalances($entityManager),
                    'invoice_links' => $entityManager->createQuery('UPDATE App\Entity\Facture f SET f.factureOrigine = NULL WHERE f.factureOrigine IS NOT NULL')->execute(),
                    default => $entityManager->createQueryBuilder()->delete($step['entity'], 'record')->getQuery()->execute(),
                };

                $completedSteps[] = [
                    'key' => $step['key'],
                    'label' => $step['label'],
                ] + [in_array($step['operation'] ?? 'delete', ['invoice_links', 'user_balances'], true) ? 'updated' : 'deleted' => $affectedCount];
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            $logger->error('Database reset failed.', [
                'environment' => $kernel->getEnvironment(),
                'failed_step' => $currentStep['key'],
                'exception' => $exception,
            ]);

            return $this->json([
                'success' => false,
                'message' => $exception instanceof \DomainException ? $exception->getMessage() : sprintf('La remise à zéro a échoué à l’étape « %s ». Aucune donnée n’a été supprimée.', $currentStep['label']),
                'failedStep' => $currentStep['key'],
            ], $exception instanceof \DomainException ? Response::HTTP_CONFLICT : Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        // Post-commit reporting must not claim that a committed reset was rolled back.
        $entityManager->clear();
        $remainingImages = 0;
        foreach ($imageFilenames as $image) {
            // Files cannot participate in the database transaction: remove them only after commit.
            try {
                if (!$visuals->remove($image['filename'])) ++$remainingImages;
            } catch (\Throwable $exception) {
                ++$remainingImages;
                $logger->warning('Database reset image cleanup failed.', ['filename' => $image['filename'], 'exception' => $exception]);
            }
        }
        $user = $this->getUser();
        $logger->warning('Database reset completed.', [
            'environment' => $kernel->getEnvironment(),
            'user' => is_object($user) && method_exists($user, 'getUserIdentifier') ? $user->getUserIdentifier() : null,
            'steps' => $completedSteps,
        ]);
        return $this->json([
            'success' => true,
            'message' => 'Les données, les types de cartes, les cadeaux, les campagnes et les bonus ont été supprimés. Les profils de quota sont conservés.'
                .($remainingImages > 0 ? ' Certains anciens visuels n’ont pas pu être supprimés.' : ''),
            'steps' => $completedSteps,
        ]);
    }

    private function resetUserBalances(EntityManagerInterface $entityManager): int
    {
        $query = $entityManager->createQueryBuilder()->update(User::class, 'u')
            ->set('u.totalBonus', ':zeroBonus')->setParameter('zeroBonus', '0.00')->setParameter('zero', 0);
        $changed = ['u.totalBonus IS NULL', 'u.totalBonus <> :zeroBonus'];
        foreach (['sim5Usage', 'sim10Usage', 'sim15Usage', 'sim20Usage', 'sim5Bonus', 'sim10Bonus', 'sim15Bonus', 'sim20Bonus'] as $field) {
            $query->set('u.'.$field, ':zero');
            $changed[] = 'u.'.$field.' IS NULL OR u.'.$field.' <> :zero';
        }
        return $query->where(implode(' OR ', $changed))->getQuery()->execute();
    }
}
