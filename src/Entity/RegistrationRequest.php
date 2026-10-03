<?php

namespace App\Entity;

use App\Dto\CompanyProfile;
use App\Repository\RegistrationRequestRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RegistrationRequestRepository::class)]
#[ORM\Index(name: 'IDX_REGISTRATION_EMAIL_STATUS', columns: ['email', 'status'])]
#[ORM\Index(name: 'IDX_REGISTRATION_CREATED_USER', columns: ['created_user_id'])]
#[ORM\UniqueConstraint(name: 'UNIQ_REGISTRATION_TOKEN_HASH', columns: ['token_hash'])]
class RegistrationRequest
{
    public const STATUS_EMAIL_PENDING = 'email_pending';
    public const STATUS_EMAIL_VERIFIED = 'email_verified';
    public const STATUS_COMPANY_VERIFIED = 'company_verified';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_SUPERSEDED = 'superseded';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(length: 14, nullable: true)]
    private ?string $siret = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $companyData = null;

    #[ORM\Column(length: 32)]
    private string $status = self::STATUS_EMAIL_PENDING;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdUser = null;

    public function __construct(string $email, string $tokenHash, \DateTimeImmutable $expiresAt)
    {
        $this->email = mb_strtolower(trim($email));
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function getSiret(): ?string
    {
        return $this->siret;
    }

    /** @return array<string, mixed>|null */
    public function getCompanyData(): ?array
    {
        return $this->companyData;
    }

    public function getCompanyProfile(): ?CompanyProfile
    {
        return $this->companyData === null ? null : CompanyProfile::fromArray($this->companyData);
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getCreatedUser(): ?User
    {
        return $this->createdUser;
    }

    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        return $this->expiresAt <= ($now ?? new \DateTimeImmutable());
    }

    public function isUsable(?\DateTimeImmutable $now = null): bool
    {
        return !$this->isExpired($now)
            && !in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_SUPERSEDED], true);
    }

    public function verifyEmail(string $sessionTokenHash): void
    {
        if ($this->emailVerifiedAt === null) {
            $this->emailVerifiedAt = new \DateTimeImmutable();
        }

        $this->tokenHash = $sessionTokenHash;
        $this->status = self::STATUS_EMAIL_VERIFIED;
        $this->touch();
    }

    public function attachCompany(CompanyProfile $companyProfile): void
    {
        $this->siret = $companyProfile->siret;
        $this->companyData = $companyProfile->toArray();
        $this->status = self::STATUS_COMPANY_VERIFIED;
        $this->touch();
    }

    public function complete(User $user): void
    {
        $this->createdUser = $user;
        $this->status = self::STATUS_COMPLETED;
        $this->completedAt = new \DateTimeImmutable();
        $this->touch();
    }

    public function supersede(): void
    {
        if ($this->status !== self::STATUS_COMPLETED) {
            $this->status = self::STATUS_SUPERSEDED;
            $this->touch();
        }
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
