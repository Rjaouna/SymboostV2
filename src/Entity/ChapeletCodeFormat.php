<?php

namespace App\Entity;

use App\Repository\ChapeletCodeFormatRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: ChapeletCodeFormatRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['prefixe'], message: 'Ce préfixe est déjà utilisé par un autre format.')]
class ChapeletCodeFormat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private ?string $nom = null;

    #[ORM\Column(length: 12, unique: true)]
    private ?string $prefixe = null;

    #[ORM\Column]
    private ?int $nombreChiffres = null;

    #[ORM\Column]
    private bool $actif = true;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = trim($nom);

        return $this;
    }

    public function getPrefixe(): ?string
    {
        return $this->prefixe;
    }

    public function setPrefixe(string $prefixe): static
    {
        $this->prefixe = strtoupper(trim($prefixe));

        return $this;
    }

    public function getNombreChiffres(): ?int
    {
        return $this->nombreChiffres;
    }

    public function setNombreChiffres(int $nombreChiffres): static
    {
        $this->nombreChiffres = $nombreChiffres;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getTotalLength(): int
    {
        return strlen((string) $this->prefixe) + (int) $this->nombreChiffres;
    }

    public function getExample(): string
    {
        return (string) $this->prefixe . str_repeat('0', (int) $this->nombreChiffres);
    }

    public function getExpectedFormatLabel(): string
    {
        return sprintf('%s suivi de %d chiffre%s', $this->prefixe, $this->nombreChiffres, $this->nombreChiffres > 1 ? 's' : '');
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $now = new \DateTimeImmutable();
        $this->createdAt ??= $now;
        $this->updatedAt ??= $now;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
