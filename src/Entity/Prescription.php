<?php

namespace App\Entity;

use App\Repository\PrescriptionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Prescription Entity — maps to existing `prescriptions` table in TiDB.
 *
 * SYMFONY CONCEPT — JSON column for items:
 * The Node app stored prescription items as a JSON array on the model.
 * Doctrine's 'json' type automatically encodes/decodes this — PHP array ↔ MySQL JSON column.
 */
#[ORM\Entity(repositoryClass: PrescriptionRepository::class)]
#[ORM\Table(name: 'prescriptions')]
#[ORM\HasLifecycleCallbacks]
class Prescription
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $patient;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'doctor_id', referencedColumnName: 'id', nullable: true)]
    private ?User $doctor = null;

    #[ORM\ManyToOne(targetEntity: Pharmacy::class)]
    #[ORM\JoinColumn(name: 'pharmacy_id', referencedColumnName: 'id', nullable: true)]
    private ?Pharmacy $pharmacy = null;

    #[ORM\Column(name: 'prescription_number', type: 'string', length: 50, unique: true)]
    private string $prescriptionNumber;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $items = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $diagnosis = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'pending'])]
    private string $status = 'pending';

    #[ORM\Column(name: 'issue_date', type: 'date')]
    private \DateTimeInterface $issueDate;

    #[ORM\Column(name: 'expiry_date', type: 'date', nullable: true)]
    private ?\DateTimeInterface $expiryDate = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->id                 = Uuid::v4()->toRfc4122();
        $this->prescriptionNumber = 'RX-' . strtoupper(substr(Uuid::v4()->toRfc4122(), 0, 8));
        $this->issueDate          = new \DateTime();
        $this->createdAt          = new \DateTime();
        $this->updatedAt          = new \DateTime();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void { $this->updatedAt = new \DateTime(); }

    public function isExpired(): bool
    {
        return $this->expiryDate !== null && $this->expiryDate < new \DateTime('today');
    }

    public function isRefillable(): bool
    {
        if (!in_array($this->status, ['dispensed', 'delivered'])) return false;
        if ($this->isExpired()) return false;
        foreach ($this->items ?? [] as $item) {
            if (($item['quantity'] ?? 0) > 0) return true;
        }
        return false;
    }

    public function getId(): string { return $this->id; }
    public function getPatient(): User { return $this->patient; }
    public function setPatient(User $patient): self { $this->patient = $patient; return $this; }
    public function getDoctor(): ?User { return $this->doctor; }
    public function setDoctor(?User $doctor): self { $this->doctor = $doctor; return $this; }
    public function getPharmacy(): ?Pharmacy { return $this->pharmacy; }
    public function setPharmacy(?Pharmacy $pharmacy): self { $this->pharmacy = $pharmacy; return $this; }
    public function getPrescriptionNumber(): string { return $this->prescriptionNumber; }
    public function setPrescriptionNumber(string $n): self { $this->prescriptionNumber = $n; return $this; }
    public function getItems(): ?array { return $this->items; }
    public function setItems(?array $items): self { $this->items = $items; return $this; }
    public function getDiagnosis(): ?string { return $this->diagnosis; }
    public function setDiagnosis(?string $d): self { $this->diagnosis = $d; return $this; }
    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $n): self { $this->notes = $n; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getIssueDate(): \DateTimeInterface { return $this->issueDate; }
    public function setIssueDate(\DateTimeInterface $d): self { $this->issueDate = $d; return $this; }
    public function getExpiryDate(): ?\DateTimeInterface { return $this->expiryDate; }
    public function setExpiryDate(?\DateTimeInterface $d): self { $this->expiryDate = $d; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeInterface { return $this->updatedAt; }
}
