<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Transaction Entity — maps to `transactions` table.
 * Full WalletController + TransactionController in Part 3.
 */
#[ORM\Entity]
#[ORM\Table(name: 'transactions')]
class Transaction
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Wallet::class)]
    #[ORM\JoinColumn(name: 'wallet_id', referencedColumnName: 'id')]
    private Wallet $wallet;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id')]
    private User $user;

    #[ORM\Column(type: 'decimal', precision: 15, scale: 2)]
    private string $amount;

    /** 'credit' or 'debit' */
    #[ORM\Column(type: 'string', length: 10)]
    private string $type;

    #[ORM\Column(type: 'string', length: 50, nullable: true)]
    private ?string $category = null;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'pending'])]
    private string $status = 'pending';

    #[ORM\Column(name: 'reference_id', type: 'string', length: 36, nullable: true)]
    private ?string $referenceId = null;

    #[ORM\Column(name: 'reference_type', type: 'string', length: 50, nullable: true)]
    private ?string $referenceType = null;

    #[ORM\Column(name: 'mpesa_ref', type: 'string', length: 50, nullable: true)]
    private ?string $mpesaRef = null;

    #[ORM\Column(name: 'payment_method', type: 'string', length: 30, nullable: true)]
    private ?string $paymentMethod = null;

    #[ORM\Column(name: 'mpesa_ref', type: 'string', length: 50, nullable: true)]
    private ?string $mpesaRef = null;

    #[ORM\Column(name: 'balance_after', type: 'decimal', precision: 15, scale: 2, nullable: true)]
    private ?string $balanceAfter = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'transacted_at', type: 'datetime')]
    private \DateTimeInterface $transactedAt;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct()
    {
        $this->id           = Uuid::v4()->toRfc4122();
        $this->createdAt    = new \DateTime();
        $this->transactedAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function getWallet(): Wallet { return $this->wallet; }
    public function setWallet(Wallet $wallet): self { $this->wallet = $wallet; return $this; }
    public function getUser(): User { return $this->user; }
    public function setUser(User $user): self { $this->user = $user; return $this; }
    public function getAmount(): string { return $this->amount; }
    public function setAmount(string $amount): self { $this->amount = $amount; return $this; }
    public function getType(): string { return $this->type; }
    public function setType(string $type): self { $this->type = $type; return $this; }
    public function getCategory(): ?string { return $this->category; }
    public function setCategory(?string $category): self { $this->category = $category; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getReferenceId(): ?string { return $this->referenceId; }
    public function setReferenceId(?string $referenceId): self { $this->referenceId = $referenceId; return $this; }
    public function getReferenceType(): ?string { return $this->referenceType; }
    public function setReferenceType(?string $referenceType): self { $this->referenceType = $referenceType; return $this; }
    public function getMpesaRef(): ?string { return $this->mpesaRef; }
    public function setMpesaRef(?string $mpesaRef): self { $this->mpesaRef = $mpesaRef; return $this; }
    public function getPaymentMethod(): ?string { return $this->paymentMethod; }
    public function setPaymentMethod(?string $paymentMethod): self { $this->paymentMethod = $paymentMethod; return $this; }
    public function getBalanceAfter(): ?string { return $this->balanceAfter; }
    public function setBalanceAfter(?string $balanceAfter): self { $this->balanceAfter = $balanceAfter; return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }
    public function getTransactedAt(): \DateTimeInterface { return $this->transactedAt; }
    public function setTransactedAt(\DateTimeInterface $transactedAt): self { $this->transactedAt = $transactedAt; return $this; }
    public function getMpesaRef(): ?string { return $this->mpesaRef; }
    public function setMpesaRef(?string $mpesaRef): self { $this->mpesaRef = $mpesaRef; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
