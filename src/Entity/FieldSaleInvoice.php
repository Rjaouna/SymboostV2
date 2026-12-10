<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Durable receipt: a lost HTTP response must never produce a second invoice. */
#[ORM\Entity]
class FieldSaleInvoice
{
    #[ORM\Id, ORM\Column(length: 36)]
    private string $id;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $client;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $seller;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Facture $invoice;
    #[ORM\Column(length: 64)]
    private string $requestHash;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $id, User $client, User $seller, Facture $invoice, string $requestHash)
    {
        $this->id = $id;
        $this->client = $client;
        $this->seller = $seller;
        $this->invoice = $invoice;
        $this->requestHash = $requestHash;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): string { return $this->id; }
    public function getClient(): User { return $this->client; }
    public function getSeller(): User { return $this->seller; }
    public function getInvoice(): Facture { return $this->invoice; }
    public function getRequestHash(): string { return $this->requestHash; }
}
