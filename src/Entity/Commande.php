<?php

namespace App\Entity;

use App\Repository\CommandeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;



#[ORM\HasLifecycleCallbacks]
#[ORM\Entity(repositoryClass: CommandeRepository::class)]
class Commande
{
    public const CANAL_COMPTOIR = 'comptoir';
    public const CANAL_TERRAIN = 'terrain';
    public const CANAL_CLIENT = 'client';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 14)]
    #[Groups('user_info')]
    private ?string $numero = null;

    #[ORM\Column]
    private ?int $qte = null;

    #[ORM\Column(nullable: true)]
    #[Groups('user_info')]
    private ?int $qtevalidee = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $total = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $status = null;

    #[ORM\Column]
    #[Groups('user_info')]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[Groups('user_info')]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $simType = null;

    #[ORM\ManyToOne(inversedBy: 'commandes')]
    private ?User $user = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $code_client = null;

    #[ORM\Column(nullable: true)]
    private ?bool $modified = null;

    /**
     * @var Collection<int, LignesCommande>
     */
    #[ORM\OneToMany(targetEntity: LignesCommande::class, mappedBy: 'commande')]
    private Collection $lignesCommandes;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $qteBonusUsed = null;

    #[ORM\ManyToOne(inversedBy: 'commandes')]
    #[ORM\JoinColumn(nullable: false)]
    private ?SimType $TypeSim = null;

    #[ORM\Column(nullable: true)]
    private ?bool $factured = null;

    #[ORM\Column]
    private ?float $montantHt = null;

    #[Groups('user_info')]
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $soldBy = null;

    #[ORM\Column(length: 20, options: ['default' => self::CANAL_COMPTOIR])]
    private string $canalVente = self::CANAL_COMPTOIR;

    #[ORM\Column(options: ['default' => false])]
    private bool $gift = false;

    public function isGift(): bool { return $this->gift; }
    public function setGift(bool $gift): static { $this->gift = $gift; return $this; }

    public function __construct()
    {
        $this->lignesCommandes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): ?string
    {
        return $this->numero;
    }

    public function setNumero(string $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function getQte(): ?int
    {
        return $this->qte;
    }

    public function setQte(int $qte): static
    {
        $this->qte = $qte;

        return $this;
    }

    public function getQtevalidee(): ?int
    {
        return $this->qtevalidee;
    }

    public function setQtevalidee(?int $qtevalidee): static
    {
        $this->qtevalidee = $qtevalidee;

        return $this;
    }

    public function getTotal(): ?string
    {
        return $this->total;
    }

    public function setTotal(string $total): static
    {
        $this->total = $total;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }
   

    public function getSimType(): ?string
    {
        return $this->simType;
    }

    public function setSimType(string $simType): static
    {
        $this->simType = $simType;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    #[ORM\PrePersist]
    public function onPrePersist()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
        $this->factured = $this->gift ? ($this->factured ?? false) : false;
    }
    #[ORM\PreUpdate]
    public function onPreUpdate()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCodeClient(): ?string
    {
        return $this->code_client;
    }

    public function setCodeClient(string $code_client): static
    {
        $this->code_client = $code_client;

        return $this;
    }

    public function isModified(): ?bool
    {
        return $this->modified;
    }

    public function setModified(?bool $modified): static
    {
        $this->modified = $modified;

        return $this;
    }

    /**
     * @return Collection<int, LignesCommande>
     */
    public function getLignesCommandes(): Collection
    {
        return $this->lignesCommandes;
    }

    public function addLignesCommande(LignesCommande $lignesCommande): static
    {
        if (!$this->lignesCommandes->contains($lignesCommande)) {
            $this->lignesCommandes->add($lignesCommande);
            $lignesCommande->setCommande($this);
        }

        return $this;
    }

    public function removeLignesCommande(LignesCommande $lignesCommande): static
    {
        if ($this->lignesCommandes->removeElement($lignesCommande)) {
            // set the owning side to null (unless already changed)
            if ($lignesCommande->getCommande() === $this) {
                $lignesCommande->setCommande(null);
            }
        }

        return $this;
    }

    public function getQteBonusUsed(): ?string
    {
        return $this->qteBonusUsed;
    }

    public function setQteBonusUsed(?string $qteBonusUsed): static
    {
        $this->qteBonusUsed = $qteBonusUsed;

        return $this;
    }

    public function getTypeSim(): ?SimType
    {
        return $this->TypeSim;
    }

    public function setTypeSim(?SimType $TypeSim): static
    {
        $this->TypeSim = $TypeSim;

        return $this;
    }

    public function isFactured(): ?bool
    {
        return $this->factured;
    }

    public function setFactured(?bool $factured): static
    {
        $this->factured = $factured;

        return $this;
    }

    public function getMontantHt(): ?float
    {
        return $this->montantHt;
    }

    public function setMontantHt(float $montantHt): static
    {
        $this->montantHt = $montantHt;

        return $this;
    }

    public function getSoldBy(): ?string
    {
        return $this->soldBy;
    }

    public function setSoldBy(?string $soldBy): static
    {
        $this->soldBy = $soldBy;

        return $this;
    }

    public function getCanalVente(): string
    {
        return $this->canalVente;
    }

    public function setCanalVente(string $canalVente): static
    {
        if (!in_array($canalVente, [self::CANAL_COMPTOIR, self::CANAL_TERRAIN, self::CANAL_CLIENT], true)) {
            throw new \InvalidArgumentException('Canal de vente de commande invalide.');
        }

        $this->canalVente = $canalVente;

        return $this;
    }

    public function isVenteTerrain(): bool
    {
        return self::CANAL_TERRAIN === $this->canalVente;
    }

    public function isFacturable(): bool
    {
        return in_array($this->canalVente, [self::CANAL_TERRAIN, self::CANAL_CLIENT], true);
    }
}
