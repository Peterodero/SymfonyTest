<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Order Entity — maps to `orders` table.
 * Full OrderController + PharmacyController implementation in Part 4.
 */
#[ORM\Entity]
#[ORM\Table(name: 'orders')]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $patient;

    #[ORM\Column(name: 'order_number', type: 'string', length: 50, unique: true)]
    private string $orderNumber;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'pending'])]
    private string $status = 'pending';

    #[ORM\Column(name: 'payment_status', type: 'string', length: 20, options: ['default' => 'unpaid'])]
    private string $paymentStatus = 'unpaid';

    #[ORM\Column(name: 'payment_method', type: 'string', length: 20, nullable: true)]
    private ?string $paymentMethod = null;

    #[ORM\Column(name: 'total_amount', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $totalAmount = null;

    #[ORM\Column(name: 'patient_address', type: 'text', nullable: true)]
    private ?string $patientAddress = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->id          = Uuid::v4()->toRfc4122();
        $this->orderNumber = 'ORD-' . strtoupper(substr(Uuid::v4()->toRfc4122(), 0, 8));
        $this->createdAt   = new \DateTime();
        $this->updatedAt   = new \DateTime();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void { $this->updatedAt = new \DateTime(); }

    public function getId(): string { return $this->id; }
    public function getPatient(): User { return $this->patient; }
    public function setPatient(User $patient): self { $this->patient = $patient; return $this; }
    public function getOrderNumber(): string { return $this->orderNumber; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getPaymentStatus(): string { return $this->paymentStatus; }
    public function setPaymentStatus(string $paymentStatus): self { $this->paymentStatus = $paymentStatus; return $this; }
    public function getPaymentMethod(): ?string { return $this->paymentMethod; }
    public function setPaymentMethod(?string $paymentMethod): self { $this->paymentMethod = $paymentMethod; return $this; }
    public function getTotalAmount(): ?string { return $this->totalAmount; }
    public function setTotalAmount(?string $totalAmount): self { $this->totalAmount = $totalAmount; return $this; }
    public function getPatientAddress(): ?string { return $this->patientAddress; }
    public function setPatientAddress(?string $patientAddress): self { $this->patientAddress = $patientAddress; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeInterface { return $this->updatedAt; }
}
