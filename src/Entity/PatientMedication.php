<?php

namespace App\Entity;

use App\Repository\PatientMedicationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * PatientMedication Entity — maps to `patient_medications` table.
 *
 * SYMFONY CONCEPT — JSON column for complex data:
 * daily_log and dosage_timing are stored as JSON (like Sequelize's JSON type).
 * Doctrine automatically encodes/decodes them as PHP arrays.
 * No manual JSON.parse() / JSON.stringify() needed.
 */
#[ORM\Entity(repositoryClass: PatientMedicationRepository::class)]
#[ORM\Table(name: 'patient_medications')]
#[ORM\HasLifecycleCallbacks]
class PatientMedication
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $patient;

    #[ORM\ManyToOne(targetEntity: Prescription::class)]
    #[ORM\JoinColumn(name: 'prescription_id', referencedColumnName: 'id', nullable: true)]
    private ?Prescription $prescription = null;

    #[ORM\Column(name: 'drug_name', type: 'string', length: 255)]
    private string $drugName;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $dosage = null;

    #[ORM\Column(name: 'dosage_form', type: 'string', length: 50, nullable: true)]
    private ?string $dosageForm = null;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $frequency = null;

    #[ORM\Column(name: 'times_per_day', type: 'integer', nullable: true)]
    private ?int $timesPerDay = null;

    /**
     * Array of time strings e.g. ["08:00","14:00"].
     * Stored as JSON — equivalent to Sequelize's { type: DataTypes.JSON }.
     */
    #[ORM\Column(name: 'dosage_timing', type: 'json', nullable: true)]
    private ?array $dosageTiming = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $instructions = null;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'active'])]
    private string $status = 'active';

    #[ORM\Column(name: 'start_date', type: 'date', nullable: true)]
    private ?\DateTimeInterface $startDate = null;

    #[ORM\Column(name: 'end_date', type: 'date', nullable: true)]
    private ?\DateTimeInterface $endDate = null;

    #[ORM\Column(name: 'duration_days', type: 'integer', nullable: true)]
    private ?int $durationDays = null;

    #[ORM\Column(name: 'quantity_remaining', type: 'integer', nullable: true)]
    private ?int $quantityRemaining = null;

    #[ORM\Column(name: 'quantity_dispensed', type: 'integer', nullable: true)]
    private ?int $quantityDispensed = null;

    #[ORM\Column(name: 'refills_allowed', type: 'integer', nullable: true)]
    private ?int $refillsAllowed = null;

    #[ORM\Column(name: 'refills_used', type: 'integer', options: ['default' => 0])]
    private int $refillsUsed = 0;

    #[ORM\Column(name: 'next_refill_date', type: 'date', nullable: true)]
    private ?\DateTimeInterface $nextRefillDate = null;

    #[ORM\Column(name: 'is_chronic', type: 'boolean', options: ['default' => false])]
    private bool $isChronic = false;

    #[ORM\Column(name: 'is_otc', type: 'boolean', options: ['default' => false])]
    private bool $isOtc = false;

    /**
     * daily_log JSON: { "2026-05-24": { "Morning": "taken", "Evening": "pending" }, ... }
     * This is the core of the medication tracking system.
     */
    #[ORM\Column(name: 'daily_log', type: 'json', nullable: true)]
    private ?array $dailyLog = null;

    #[ORM\Column(name: 'adherence_percentage', type: 'integer', options: ['default' => 0])]
    private int $adherencePercentage = 0;

    #[ORM\Column(name: 'last_taken_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastTakenAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->id        = Uuid::v4()->toRfc4122();
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void { $this->updatedAt = new \DateTime(); }

    public function getId(): string { return $this->id; }
    public function getPatient(): User { return $this->patient; }
    public function setPatient(User $patient): self { $this->patient = $patient; return $this; }
    public function getPrescription(): ?Prescription { return $this->prescription; }
    public function setPrescription(?Prescription $prescription): self { $this->prescription = $prescription; return $this; }
    public function getDrugName(): string { return $this->drugName; }
    public function setDrugName(string $drugName): self { $this->drugName = $drugName; return $this; }
    public function getDosage(): ?string { return $this->dosage; }
    public function setDosage(?string $dosage): self { $this->dosage = $dosage; return $this; }
    public function getDosageForm(): ?string { return $this->dosageForm; }
    public function setDosageForm(?string $dosageForm): self { $this->dosageForm = $dosageForm; return $this; }
    public function getFrequency(): ?string { return $this->frequency; }
    public function setFrequency(?string $frequency): self { $this->frequency = $frequency; return $this; }
    public function getTimesPerDay(): ?int { return $this->timesPerDay; }
    public function setTimesPerDay(?int $timesPerDay): self { $this->timesPerDay = $timesPerDay; return $this; }
    public function getDosageTiming(): ?array { return $this->dosageTiming; }
    public function setDosageTiming(?array $dosageTiming): self { $this->dosageTiming = $dosageTiming; return $this; }
    public function getInstructions(): ?string { return $this->instructions; }
    public function setInstructions(?string $instructions): self { $this->instructions = $instructions; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getStartDate(): ?\DateTimeInterface { return $this->startDate; }
    public function setStartDate(?\DateTimeInterface $startDate): self { $this->startDate = $startDate; return $this; }
    public function getEndDate(): ?\DateTimeInterface { return $this->endDate; }
    public function setEndDate(?\DateTimeInterface $endDate): self { $this->endDate = $endDate; return $this; }
    public function getDurationDays(): ?int { return $this->durationDays; }
    public function setDurationDays(?int $durationDays): self { $this->durationDays = $durationDays; return $this; }
    public function getQuantityRemaining(): ?int { return $this->quantityRemaining; }
    public function setQuantityRemaining(?int $quantityRemaining): self { $this->quantityRemaining = $quantityRemaining; return $this; }
    public function getQuantityDispensed(): ?int { return $this->quantityDispensed; }
    public function setQuantityDispensed(?int $quantityDispensed): self { $this->quantityDispensed = $quantityDispensed; return $this; }
    public function getRefillsAllowed(): ?int { return $this->refillsAllowed; }
    public function setRefillsAllowed(?int $refillsAllowed): self { $this->refillsAllowed = $refillsAllowed; return $this; }
    public function getRefillsUsed(): int { return $this->refillsUsed; }
    public function setRefillsUsed(int $refillsUsed): self { $this->refillsUsed = $refillsUsed; return $this; }
    public function getNextRefillDate(): ?\DateTimeInterface { return $this->nextRefillDate; }
    public function setNextRefillDate(?\DateTimeInterface $nextRefillDate): self { $this->nextRefillDate = $nextRefillDate; return $this; }
    public function isChronic(): bool { return $this->isChronic; }
    public function setIsChronic(bool $isChronic): self { $this->isChronic = $isChronic; return $this; }
    public function isOtc(): bool { return $this->isOtc; }
    public function setIsOtc(bool $isOtc): self { $this->isOtc = $isOtc; return $this; }
    public function getDailyLog(): ?array { return $this->dailyLog; }
    public function setDailyLog(?array $dailyLog): self { $this->dailyLog = $dailyLog; return $this; }
    public function getAdherencePercentage(): int { return $this->adherencePercentage; }
    public function setAdherencePercentage(int $adherencePercentage): self { $this->adherencePercentage = $adherencePercentage; return $this; }
    public function getLastTakenAt(): ?\DateTimeInterface { return $this->lastTakenAt; }
    public function setLastTakenAt(?\DateTimeInterface $lastTakenAt): self { $this->lastTakenAt = $lastTakenAt; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeInterface { return $this->updatedAt; }
}
