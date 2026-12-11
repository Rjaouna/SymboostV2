<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Index(name: 'shipping_owner_active', columns: ['owner_id', 'active'])]
class ShippingAddress
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;
    #[ORM\Column(length: 80), Assert\NotBlank, Assert\Length(max: 80)]
    public string $label = '';
    #[ORM\Column(length: 180), Assert\NotBlank, Assert\Length(max: 180)]
    public string $recipient = '';
    #[ORM\Column(length: 255), Assert\NotBlank, Assert\Length(max: 255)]
    public string $addressLine1 = '';
    #[ORM\Column(length: 255, nullable: true), Assert\Length(max: 255)]
    public ?string $addressLine2 = null;
    #[ORM\Column(length: 20), Assert\NotBlank, Assert\Length(max: 20)]
    public string $postalCode = '';
    #[ORM\Column(length: 120), Assert\NotBlank, Assert\Length(max: 120)]
    public string $city = '';
    #[ORM\Column(length: 2), Assert\NotBlank, Assert\Country]
    public string $countryCode = 'FR';
    #[ORM\Column(length: 40, nullable: true), Assert\Length(max: 40)]
    public ?string $phone = null;
    #[ORM\Column(options: ['default' => false])]
    public bool $isDefault = false;
    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(User $owner) { $this->owner = $owner; }
    public function getId(): ?int { return $this->id; }
    public function getOwner(): User { return $this->owner; }
    public function isActive(): bool { return $this->active; }
    public function archive(): void { $this->active = false; $this->isDefault = false; }
    public function snapshot(): array
    {
        return ['version' => 1, 'source' => 'saved', 'label' => $this->label, 'recipient' => $this->recipient,
            'addressLine1' => $this->addressLine1, 'addressLine2' => $this->addressLine2,
            'postalCode' => $this->postalCode, 'city' => $this->city,
            'country' => \Symfony\Component\Intl\Countries::getName($this->countryCode, 'fr'), 'phone' => $this->phone];
    }
}
