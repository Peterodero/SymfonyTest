<?php

namespace App\Entity;

use App\Repository\VitalRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Vital Entity — maps to `vitals` table.
 *
 * SYMFONY CONCEPT — ManyToOne relationship:
 * A vital record belongs to one patient (User).
 * #[ORM\ManyToOne] + #[ORM\JoinColumn] replaces Sequelize's:
 *   belongsTo(User, { foreignKey: 'patient_id' })
 */
#[ORM\Entity(repositoryClass: VitalRepository::class)]
#[ORM\Table(name: 'vitals')]
class Vital
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    /**
     * The patient this vital belongs to.
     * Doctrine automatically handles the JOIN — no manual patient_id field needed.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $patient;

    #[ORM\Column(name: 'heart_rate', type: 'integer', nullable: true)]
    private ?int $heartRate = null;

    #[ORM\Column(name: 'blood_pressure_systolic', type: 'integer', nullable: true)]
    private ?int $bloodPressureSystolic = null;

    #[ORM\Column(name: 'blood_pressure_diastolic', type: 'integer', nullable: true)]
    private ?int $bloodPressureDiastolic = null;

    #[ORM\Column(name: 'blood_glucose', type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $bloodGlucose = null;

    #[ORM\Column(type: 'decimal', precision: 4, scale: 1, nullable: true)]
    private ?string $temperature = null;

    #[ORM\Column(name: 'oxygen_saturation', type: 'decimal', precision: 4, scale: 1, nullable: true)]
    private ?string $oxygenSaturation = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $weight = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $height = null;

    #[ORM\Column(name: 'recorded_at', type: 'datetime')]
    private \DateTimeInterface $recordedAt;

    public function __construct()
    {
        $this->id = Uuid::v4()->toRfc4122();
        $this->recordedAt = new \DateTime();
    }

    public function toArray(): array
    {
        return [
            'id'                     => $this->id,
            'heartRate'              => $this->heartRate,
            'bloodPressureSystolic'  => $this->bloodPressureSystolic,
            'bloodPressureDiastolic' => $this->bloodPressureDiastolic,
            'bloodGlucose'           => $this->bloodGlucose,
            'temperature'            => $this->temperature,
            'oxygenSaturation'       => $this->oxygenSaturation,
            'weight'                 => $this->weight,
            'height'                 => $this->height,
            'recordedAt'             => $this->recordedAt->format(\DateTime::ATOM),
        ];
    }

    // Getters & Setters
    public function getId(): string { return $this->id; }
    public function getPatient(): User { return $this->patient; }
    public function setPatient(User $patient): self { $this->patient = $patient; return $this; }
    public function getHeartRate(): ?int { return $this->heartRate; }
    public function setHeartRate(?int $heartRate): self { $this->heartRate = $heartRate; return $this; }
    public function getBloodPressureSystolic(): ?int { return $this->bloodPressureSystolic; }
    public function setBloodPressureSystolic(?int $v): self { $this->bloodPressureSystolic = $v; return $this; }
    public function getBloodPressureDiastolic(): ?int { return $this->bloodPressureDiastolic; }
    public function setBloodPressureDiastolic(?int $v): self { $this->bloodPressureDiastolic = $v; return $this; }
    public function getBloodGlucose(): ?string { return $this->bloodGlucose; }
    public function setBloodGlucose(?string $v): self { $this->bloodGlucose = $v; return $this; }
    public function getTemperature(): ?string { return $this->temperature; }
    public function setTemperature(?string $v): self { $this->temperature = $v; return $this; }
    public function getOxygenSaturation(): ?string { return $this->oxygenSaturation; }
    public function setOxygenSaturation(?string $v): self { $this->oxygenSaturation = $v; return $this; }
    public function getWeight(): ?string { return $this->weight; }
    public function setWeight(?string $v): self { $this->weight = $v; return $this; }
    public function getHeight(): ?string { return $this->height; }
    public function setHeight(?string $v): self { $this->height = $v; return $this; }
    public function getRecordedAt(): \DateTimeInterface { return $this->recordedAt; }
    public function setRecordedAt(\DateTimeInterface $v): self { $this->recordedAt = $v; return $this; }
}
