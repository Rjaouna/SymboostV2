<?php

namespace App\Service;

use App\Entity as E;
use Doctrine\ORM\EntityManagerInterface;

/** Executes only the explicitly confirmed selection, in foreign-key order. */
final class SelectiveDatabaseReset
{
    public function execute(EntityManagerInterface $em, array $keys, bool $includeProtectedPayments = false): array
    {
        $selected = array_fill_keys($keys, true);
        $db = $em->getConnection();
        $steps = [];
        $delete = static function (string $key, string $label, string $entity) use ($em, &$steps): void {
            $count = $em->createQueryBuilder()->delete($entity, 'r')->getQuery()->execute();
            $steps[] = ['key' => $key, 'label' => $label, 'deleted' => $count];
        };

        // Financial documents cannot safely be left with their lines removed.
        foreach (['invoice_lines' => ['invoices', E\LigneFacture::class], 'order_lines' => ['orders', E\LignesCommande::class],
                  'requested_items' => ['orders', E\CommandeItem::class]] as $child => [$parent, $entity]) {
            if (isset($selected[$child]) && !isset($selected[$parent])
                && (int) $em->createQuery('SELECT COUNT(r.id) FROM '.$entity.' r')->getSingleScalarResult() > 0) {
                throw new \DomainException('Pour supprimer ces lignes existantes, sélectionnez également leurs documents parents.');
            }
        }
        if (isset($selected['payments'])) {
            $counts = $db->fetchAssociative("SELECT COUNT(CASE WHEN status = 'pending' THEN 1 END) AS pending_count,
                COUNT(CASE WHEN live_mode = 1 THEN 1 END) AS live_count FROM order_checkout");
            if (!$includeProtectedPayments && ((int) $counts['pending_count'] > 0 || (int) $counts['live_count'] > 0)) {
                throw new \DomainException(sprintf(
                    'Suppression bloquée : %d paiement(s) en attente et %d paiement(s) en mode réel. Confirmez explicitement la suppression des paiements protégés.',
                    $counts['pending_count'], $counts['live_count']
                ));
            }
        }
        if (isset($selected['sequences']) && (int) $em->createQuery('SELECT COUNT(f.id) FROM '.E\Facture::class.' f')->getSingleScalarResult() > 0
            && !isset($selected['invoices'])) {
            throw new \DomainException('Les séquences ne peuvent être effacées tant que des factures existent.');
        }

        if (isset($selected['code_formats']) && !isset($selected['sim_types'])
            && (int) $em->createQuery('SELECT COUNT(t.id) FROM '.E\SimType::class.' t WHERE t.chapeletCodeFormat IS NOT NULL')->getSingleScalarResult() > 0) {
            throw new \DomainException('Des types de cartes utilisent ces formats. Retirez leur association avant de supprimer les formats.');
        }
        // Lock the records used by the same operations in normal application workflows.
        if (isset($selected['gifts'])) {
            $em->createQueryBuilder()->update(E\SurpriseCampaign::class, 'c')->set('c.status', ':paused')
                ->setParameter('paused', 'paused')->getQuery()->execute();
        }
        if (isset($selected['bonus']) || isset($selected['resellers']) || isset($selected['commercials'])) {
            $em->createQueryBuilder()->update(E\User::class, 'u')->set('u.totalBonus', 'u.totalBonus')->getQuery()->execute();
        }
        if (isset($selected['sim_types'])) {
            $em->createQueryBuilder()->update(E\SimType::class, 't')->set('t.prix', 't.prix')->getQuery()->execute();
        }

        $operations = [
            'payments' => [E\OrderCheckoutItem::class, E\OrderCheckout::class],
            'gifts' => [E\SurpriseWin::class, E\SurpriseAppearance::class, E\SurpriseActivityDaily::class],
            'bonus' => [E\Bonus::class, E\UserSimUsage::class, E\Usage::class],
            'invoice_lines' => [E\LigneFacture::class],
            'requested_items' => [E\CommandeItem::class],
            'order_lines' => [E\LignesCommande::class],
            'orders' => [E\Commande::class],
            'invoices' => [E\Facture::class],
            'sim_cards' => [E\PendingSimCards::class, E\CarteSim::class],
            'chapelets' => [E\Chapelet::class],
            'type_prices' => [E\Limitation::class],
            'type_quotas' => [E\SimTypeQuota::class],
            'sim_types' => [E\SimType::class],
            'code_formats' => [E\ChapeletCodeFormat::class],
            'addresses' => [E\ShippingAddress::class],
            'requests' => [E\ResetPasswordRequest::class, E\RegistrationRequest::class],
            'email_logs' => [E\EmailDeliveryLog::class],
            'email_templates' => [E\EmailTemplate::class],
            'banners' => [E\Banner::class],
        ];
        foreach ($operations as $key => $entities) {
            if (!isset($selected[$key])) continue;
            if ($key === 'addresses' || $key === 'requests') {
                $protected = array_filter($em->createQuery('SELECT u FROM '.E\User::class.' u')->getResult(), self::isProtected(...));
                $ids = array_map(static fn (E\User $user) => $user->getId(), $protected);
                foreach ($entities as $entity) {
                    $field = match ($entity) {
                        E\ShippingAddress::class => 'owner',
                        E\ResetPasswordRequest::class => 'user',
                        default => null,
                    };
                    if (!$ids || !$field) {
                        if ($entity === E\RegistrationRequest::class && $ids) {
                            $count = $em->createQuery('DELETE FROM '.$entity.' r WHERE r.createdUser IS NULL OR IDENTITY(r.createdUser) NOT IN (:ids)')
                                ->setParameter('ids', $ids)->execute();
                            $steps[] = ['key' => $key, 'label' => 'Demandes d’inscription', 'deleted' => $count];
                        } else {
                            $delete($key, DatabaseResetCatalog::entries()[$key][0], $entity);
                        }
                    } else {
                        $count = $em->createQuery('DELETE FROM '.$entity.' r WHERE IDENTITY(r.'.$field.') NOT IN (:ids)')
                            ->setParameter('ids', $ids)->execute();
                        $steps[] = ['key' => $key, 'label' => DatabaseResetCatalog::entries()[$key][0], 'deleted' => $count];
                    }
                }
            } else {
                foreach ($entities as $entity) $delete($key, DatabaseResetCatalog::entries()[$key][0], $entity);
            }
            if ($key === 'gifts') {
                $db->executeStatement('DELETE FROM surprise_campaign_reseller');
                $delete($key, 'Campagnes cadeaux', E\SurpriseCampaign::class);
            }
            if ($key === 'bonus') {
                foreach ($em->createQuery('SELECT u FROM '.E\User::class.' u WHERE u.type = :type')->setParameter('type', 'Revendeur')->getResult() as $user) {
                    if (self::isProtected($user)) continue;
                    $q = $em->createQueryBuilder()->update(E\User::class, 'u')->set('u.totalBonus', ':amount')
                        ->setParameter('amount', '0.00')->where('u.id = :id')->setParameter('id', $user->getId());
                    foreach (['sim5Usage','sim10Usage','sim15Usage','sim20Usage','sim5Bonus','sim10Bonus','sim15Bonus','sim20Bonus'] as $field) {
                        $q->set('u.'.$field, ':zero')->setParameter('zero', 0);
                    }
                    $q->getQuery()->execute();
                }
            }
        }

        if (isset($selected['tours'])) {
            $em->createQuery('UPDATE '.E\User::class.' u SET u.tournee = NULL WHERE u.tournee IS NOT NULL')->execute();
            $delete('tours', 'Tournées', E\Tournee::class);
        }
        if (isset($selected['zones'])) {
            $em->createQuery('UPDATE '.E\User::class.' u SET u.codeZone = NULL WHERE u.codeZone IS NOT NULL')->execute();
            $delete('zones', 'Zones', E\Zone::class);
        }
        if (isset($selected['resellers']) || isset($selected['commercials'])) {
            $users = $em->createQuery('SELECT u FROM '.E\User::class.' u')->getResult();
            $protectedEmails = [];
            foreach ($users as $user) {
                if (self::isProtected($user)) {
                    $protectedEmails[] = mb_strtolower((string) $user->getEmail());
                    continue;
                }
                $key = match ($user->getType()) {
                    'Revendeur' => 'resellers',
                    'Commercial' => 'commercials',
                    default => null,
                };
                if (!$key || !isset($selected[$key])) continue;
                $id = $user->getId();
                // Nullable historical references may remain when their categories are retained.
                foreach ([[E\Commande::class, 'fieldSeller'], [E\Commande::class, 'fieldCancelledBy'],
                          [E\CarteSim::class, 'user'], [E\CarteSim::class, 'purchasedBy'],
                          [E\Facture::class, 'client'], [E\Commande::class, 'user'],
                          [E\Usage::class, 'user'], [E\Bonus::class, 'user']] as [$entity, $field]) {
                    $em->createQueryBuilder()->update($entity, 'r')->set('r.'.$field, 'NULL')
                        ->where('IDENTITY(r.'.$field.') = :id')->setParameter('id', $id)->getQuery()->execute();
                }
                $em->createQuery('DELETE FROM '.E\ResetPasswordRequest::class.' r WHERE IDENTITY(r.user) = :id')->execute(['id' => $id]);
                $em->createQuery('DELETE FROM '.E\ShippingAddress::class.' r WHERE IDENTITY(r.owner) = :id')->execute(['id' => $id]);
                $count = $em->createQuery('DELETE FROM '.E\User::class.' u WHERE u.id = :id')->execute(['id' => $id]);
                $steps[] = ['key' => $key, 'label' => 'Compte', 'deleted' => $count];
            }
            if (isset($selected['commercials'])) {
                foreach ($em->createQuery('SELECT c FROM '.E\Commercial::class.' c')->getResult() as $commercial) {
                    if (in_array(mb_strtolower((string) $commercial->getEmail()), $protectedEmails, true)) continue;
                    $count = $em->createQuery('DELETE FROM '.E\Commercial::class.' c WHERE c.id = :id')->execute(['id' => $commercial->getId()]);
                    $steps[] = ['key' => 'commercials', 'label' => 'Fiche commerciale', 'deleted' => $count];
                }
            }
            if (isset($selected['resellers'])) $delete('resellers', 'Clients finaux', E\ClientFinal::class);
        }
        if (isset($selected['company'])) $delete('company', 'Paramètres société', E\SymaBusinessConfig::class);
        if (isset($selected['sequences'])) {
            $count = $db->executeStatement('DELETE FROM invoice_number_sequence');
            $steps[] = ['key' => 'sequences', 'label' => 'Séquences', 'deleted' => $count];
        }
        return $steps;
    }

    private static function isProtected(E\User $user): bool
    {
        return (bool) array_filter($user->getRoles(), static fn (string $role): bool => str_contains(strtoupper($role), 'ADMIN'));
    }
}
