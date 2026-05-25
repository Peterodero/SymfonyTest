<?php

namespace App\Entity;

use App\Repository\OtpVerificationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * OtpVerification Entity — maps to `otp_verifications` table.
 * Equivalent to the OTPVerification Sequelize model.
 */
#[ORM\Entity(repositoryClass: OtpVerificationRepository::class)]
#[ORM\Table(name: 'otp_verifications')]
class OtpVerification
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(name: 'otp_code', type: 'string', length: 6)]
    private string $otpCode;

    /**
     * Purpose distinguishes between different OTP flows.
     * Values: 'registration', 'password_reset', 'login'
     */
    #[ORM\Column(type: 'string', length: 30)]
    private string $purpose;

    #[ORM\Column(name: 'is_used', type: 'boolean', options: ['default' => false])]
    private bool $isUsed = false;

    #[ORM\Column(name: 'expires_at', type: 'datetime')]
    private \DateTimeInterface $expiresAt;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct()
    {
        $this->id = Uuid::v4()->toRfc4122();
        $this->createdAt = new \DateTime();
        // Default expiry: 5 minutes from now (same as Node app)
        $this->expiresAt = new \DateTime('+5 minutes');
    }

    public function isExpired(): bool
    {
        return $this->expiresAt < new \DateTime();
    }

    public function isValid(string $code): bool
    {
        return !$this->isUsed && !$this->isExpired() && $this->otpCode === $code;
    }

    // Getters & Setters
    public function getId(): string { return $this->id; }

    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $phone): self { $this->phone = $phone; return $this; }

    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $email): self { $this->email = $email; return $this; }

    public function getOtpCode(): string { return $this->otpCode; }
    public function setOtpCode(string $otpCode): self { $this->otpCode = $otpCode; return $this; }

    public function getPurpose(): string { return $this->purpose; }
    public function setPurpose(string $purpose): self { $this->purpose = $purpose; return $this; }

    public function isUsed(): bool { return $this->isUsed; }
    public function setIsUsed(bool $isUsed): self { $this->isUsed = $isUsed; return $this; }

    public function getExpiresAt(): \DateTimeInterface { return $this->expiresAt; }
    public function setExpiresAt(\DateTimeInterface $expiresAt): self { $this->expiresAt = $expiresAt; return $this; }

    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
