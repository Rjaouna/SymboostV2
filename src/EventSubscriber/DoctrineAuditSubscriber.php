<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Monitoring\AppEventLogger;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Proxy;
use Psr\Log\LoggerInterface;

final class DoctrineAuditSubscriber implements EventSubscriber
{
    /** @var list<array<string, mixed>> */
    private array $pending = [];

    private const AUDITED_ENTITIES = [
        'User' => 'Compte',
        'Commande' => 'Commande',
        'Facture' => 'Facture',
        'FieldSaleInvoice' => 'Facture terrain',
        'CarteSim' => 'Carte SIM',
        'SimType' => 'Type de carte',
        'Chapelet' => 'Stock SIM',
        'Tournee' => 'Tournée',
        'Zone' => 'Zone',
        'Limitation' => 'Tarif de tournée',
        'ShippingAddress' => 'Adresse de livraison',
    ];

    private const SAFE_VALUE_FIELDS = [
        'status', 'statut', 'qte', 'qtevalidee', 'total', 'prix', 'prixUnitaire', 'price', 'quantite',
        'isVerified', 'isActive', 'active', 'roles', 'type', 'code', 'label', 'limite',
        'consomation', 'counterGeneration', 'fieldCancelledAt', 'fieldCancelledBy',
    ];

    public function __construct(private readonly AppEventLogger $events, private readonly LoggerInterface $logger) {}

    public function getSubscribedEvents(): array
    {
        return [Events::onFlush, Events::postFlush];
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $unitOfWork = $event->getObjectManager()->getUnitOfWork();
        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            $this->queueSafely($entity, 'created', []);
        }
        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            try {
                $this->queueSafely($entity, 'updated', $unitOfWork->getEntityChangeSet($entity));
            } catch (\Throwable $exception) {
                $this->logQueueFailure($entity, $exception);
            }
        }
        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            $this->queueSafely($entity, 'deleted', []);
        }
    }

    public function postFlush(PostFlushEventArgs $event): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $entry) {
            $this->events->record([
                'code' => 'entity_'.$entry['operation'],
                'category' => 'audit',
                'severity' => 'INFO',
                'title' => $entry['title'],
                'description' => $entry['description'],
                'source' => 'audit',
                'entity_type' => $entry['entity_type'],
                'entity_id' => $this->entityId($entry['entity']),
                'metadata' => [
                    'operation' => $entry['operation'],
                    'changedFields' => $entry['changed_fields'],
                    'changes' => $entry['changes'],
                ],
            ]);
        }
    }

    private function queueSafely(object $entity, string $operation, array $changeSet): void
    {
        try {
            $this->queue($entity, $operation, $changeSet);
        } catch (\Throwable $exception) {
            $this->logQueueFailure($entity, $exception);
        }
    }

    private function logQueueFailure(object $entity, \Throwable $exception): void
    {
        try {
            $this->logger->warning('A business audit entry could not be prepared.', [
                'entity_type' => (new \ReflectionClass($entity))->getShortName(),
                'exception_class' => $exception::class,
            ]);
        } catch (\Throwable) {
            // Audit diagnostics must not abort the entity manager flush.
        }
    }

    private function entityId(object $entity): ?string
    {
        try {
            $id = method_exists($entity, 'getId') ? $entity->getId() : null;

            return is_scalar($id) ? (string) $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function queue(object $entity, string $operation, array $changeSet): void
    {
        $class = $entity instanceof Proxy ? get_parent_class($entity) : $entity::class;
        $short = (new \ReflectionClass($class))->getShortName();
        if (!isset(self::AUDITED_ENTITIES[$short])) {
            return;
        }

        $changed = [];
        $safeChanges = [];
        foreach ($changeSet as $field => [$oldValue, $newValue]) {
            if (preg_match('/password|email|telephone|phone|adresse|address|token|secret|iban|card|cookie/i', $field)) {
                continue;
            }
            $changed[] = $field;
            if (in_array($field, self::SAFE_VALUE_FIELDS, true)) {
                $safeChanges[$field] = [
                    'old' => $this->value($oldValue),
                    'new' => $this->value($newValue),
                ];
            }
        }

        $label = self::AUDITED_ENTITIES[$short];
        $this->pending[] = [
            'operation' => $operation,
            'title' => match ($operation) { 'created' => 'Création : '.$label, 'deleted' => 'Suppression : '.$label, default => 'Modification : '.$label },
            'description' => $operation === 'updated' ? count($changed).' champ(s) modifié(s).' : 'Action métier enregistrée après validation.',
            'entity_type' => $short,
            // Insert identifiers may only be assigned after the flush; resolve them in postFlush.
            'entity' => $entity,
            'changed_fields' => array_slice($changed, 0, 40),
            'changes' => $safeChanges,
        ];
    }

    private function value(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }
        if (is_scalar($value) || $value === null) {
            return $value;
        }
        if (is_array($value)) {
            return array_slice(array_values(array_filter($value, 'is_scalar')), 0, 20);
        }
        if (is_object($value) && method_exists($value, 'getId')) {
            return ['id' => $value->getId()];
        }

        return '[valeur masquée]';
    }
}
