<?php

namespace App\Entity;

use App\Repository\SurpriseWinRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SurpriseWinRepository::class)]
#[ORM\Index(columns: ['campaign_id', 'reseller_id'], name: 'surprise_win_reseller')]
class SurpriseWin
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SurpriseCampaign $campaign;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $reseller;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SurpriseAppearance $appearance;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Commande $commande;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Facture $invoice;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Facture $creditNote;
    #[ORM\Column]
    private int $quantity;
    #[ORM\Column(options: ['default' => 5])]
    private int $cardsPerBundle = 5;
    #[ORM\Column(length: 255)]
    private string $giftName;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(SurpriseAppearance $appearance, Commande $commande, Facture $invoice, Facture $creditNote, \DateTimeImmutable $now)
    {
        $this->appearance = $appearance;
        $this->campaign = $appearance->getCampaign();
        $this->reseller = $appearance->getReseller();
        $this->commande = $commande;
        $this->invoice = $invoice;
        $this->creditNote = $creditNote;
        $this->quantity = (int) $commande->getQte();
        $this->cardsPerBundle = $appearance->getCampaign()->getCardsPerBundle();
        $this->giftName = (string) $commande->getSimType();
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getCampaign(): SurpriseCampaign { return $this->campaign; }
    public function getReseller(): User { return $this->reseller; }
    public function getAppearance(): SurpriseAppearance { return $this->appearance; }
    public function getCommande(): Commande { return $this->commande; }
    public function getInvoice(): Facture { return $this->invoice; }
    public function getCreditNote(): Facture { return $this->creditNote; }
    public function getQuantity(): int { return $this->quantity; }
    public function getCardsPerBundle(): int { return $this->cardsPerBundle; }
    public function getChapelets(): int { return intdiv($this->quantity, $this->cardsPerBundle); }
    public function getGiftName(): string { return $this->giftName; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
