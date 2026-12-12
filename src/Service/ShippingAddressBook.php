<?php

namespace App\Service;

use App\Entity\{ShippingAddress, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ShippingAddressBook
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    /** @return list<ShippingAddress> */
    public function all(User $owner): array
    {
        return $this->manager->getRepository(ShippingAddress::class)->findBy(['owner' => $owner, 'active' => true], ['isDefault' => 'DESC', 'id' => 'ASC']);
    }

    public function owned(User $owner, int $id): ?ShippingAddress
    {
        return $this->manager->getRepository(ShippingAddress::class)->findOneBy(['id' => $id, 'owner' => $owner, 'active' => true]);
    }

    public function primary(User $owner): ?ShippingAddress { return $this->all($owner)[0] ?? null; }

    public function savePrimary(User $owner, string $text): ?ShippingAddress
    {
        $text = trim($text);
        if (mb_strlen($text) > 1000) throw new \DomainException('L’adresse de livraison doit contenir au maximum 1 000 caractères.');
        return $this->manager->getConnection()->transactional(function () use ($owner, $text): ?ShippingAddress {
            $this->manager->lock($owner, LockMode::PESSIMISTIC_WRITE);
            $address = $this->primary($owner);
            if ($address) $this->manager->refresh($address);
            if ($text === '') { if ($address) $this->archive($owner, $address); return null; }
            $address ??= new ShippingAddress($owner);
            $address->fullAddress = $text; $address->isDefault = true;
            $this->save($owner, $address);
            return $address;
        });
    }

    public function options(User $owner): array
    {
        $options = [];
        $account = $this->account($owner);
        if ($account !== null) $options[] = ['id' => 'account', 'snapshot' => $account, 'default' => false];
        foreach ($this->all($owner) as $address) $options[] = ['id' => (string) $address->getId(), 'snapshot' => $address->snapshot(), 'default' => $address->isDefault];
        return $options;
    }

    public function defaultChoice(array $options): string
    {
        foreach ($options as $option) if ($option['default']) return $option['id'];
        return $options[0]['id'] ?? '';
    }

    public function resolve(User $owner, mixed $choice = null): array
    {
        if ($choice === null || $choice === '') $choice = $this->defaultChoice($this->options($owner));
        if ($choice === 'account' && ($snapshot = $this->account($owner)) !== null) return $snapshot;
        if (is_scalar($choice) && preg_match('/^[1-9][0-9]*$/D', (string) $choice)) {
            $address = $this->owned($owner, (int) $choice);
            if ($address !== null) {
                $this->manager->refresh($address);
                if ($address->isActive()) return $address->snapshot();
            }
        }
        throw new \DomainException('Choisissez une adresse de livraison valide dans votre carnet ou ajoutez-en une.');
    }

    public function save(User $owner, ShippingAddress $address): void
    {
        if ($address->fullAddress !== null) $address->label = mb_substr(preg_replace('/\s+/u', ' ', trim($address->fullAddress)), 0, 80);
        $this->assertOwner($owner, $address);
        $this->manager->wrapInTransaction(function () use ($owner, $address): void {
            $this->manager->lock($owner, LockMode::PESSIMISTIC_WRITE);
            if ($address->getId() !== null && !(bool) $this->manager->getConnection()->fetchOne('SELECT active FROM shipping_address WHERE id = ? AND owner_id = ?', [$address->getId(), $owner->getId()])) throw new \DomainException('Cette adresse a été retirée. Rouvrez votre carnet.');
            if ($address->isDefault) {
                foreach ($this->all($owner) as $other) if ($other->getId() !== $address->getId()) $other->isDefault = false;
            }
            $this->manager->persist($address);
        });
    }

    public function archive(User $owner, ShippingAddress $address): void
    {
        $this->assertOwner($owner, $address);
        $this->manager->wrapInTransaction(function () use ($owner, $address): void {
            $this->manager->lock($owner, LockMode::PESSIMISTIC_WRITE);
            $address->archive();
        });
    }

    private function assertOwner(User $owner, ShippingAddress $address): void
    {
        if ($owner->getId() === null || $address->getOwner()->getId() !== $owner->getId() || !$address->isActive()) throw new \DomainException('Cette adresse de livraison n’est plus disponible.');
    }

    private function account(User $owner): ?array
    {
        if (!trim((string) $owner->getAdresse()) || !trim((string) $owner->getVille()) || !trim((string) $owner->getPays())) return null;
        return ['version' => 1, 'source' => 'account', 'label' => 'Adresse du compte',
            'recipient' => $owner->getNomSociete() ?: $owner->getNomResponsable(), 'addressLine1' => $owner->getAdresse(),
            'addressLine2' => null, 'postalCode' => $owner->getCodePostal(), 'city' => $owner->getVille(),
            'country' => $owner->getPays(), 'phone' => $owner->getTelephoneMobile()];
    }
}
