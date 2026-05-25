<?php

namespace App\Entity;

use App\Repository\AppointmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Appointment Entity — maps to `appointments` table.
 *
 * SYMFONY CONCEPT — Multiple ManyToOne on one entity:
 * An appointment has BOTH a patient and a doctor (both are Users).
 * We use different field names and join column names to distinguish them.
 */
#[ORM\Entity(repositoryClass: AppointmentRepository::class)]
#[ORM\Table(name: 'appointments')]
#[ORM\HasLifecycleCallbacks]
class Appointment
{
    // Status constants — replaces magic strings scattered in the Node app
    public const STATUS_PENDING   = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const TYPE_IN_PERSON = 'in_person';
    public const TYPE_VIDEO     = 'video';
    public const TYPE_PHONE     = 'phone';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    /**
     * The doctor for this appointment.
     * Both patient and doctor are User entities — we distinguish them via property names.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'doctor_id', referencedColumnName: 'id')]
    private User $doctor;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $patient;

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $date;

    #[ORM\Column(type: 'time')]
    private \DateTimeInterface $time;

    /**
     * Duration in minutes (default: 30).
     */
    #[ORM\Column(type: 'integer', options: ['default' => 30])]
    private int $duration = 30;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'in_person'])]
    private string $type = self::TYPE_IN_PERSON;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'normal'])]
    private string $priority = 'normal';

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'pending'])]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $charges = null;

    #[ORM\Column(name: 'meeting_url', type: 'string', length: 500, nullable: true)]
    private ?string $meetingUrl = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v4()->toRfc4122();
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void { $this->updatedAt = new \DateTime(); }

    // Getters & Setters
    public function getId(): string { return $this->id; }

    public function getDoctor(): User { return $this->doctor; }
    public function setDoctor(User $doctor): self { $this->doctor = $doctor; return $this; }

    public function getPatient(): User { return $this->patient; }
    public function setPatient(User $patient): self { $this->patient = $patient; return $this; }

    public function getDate(): \DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $date): self { $this->date = $date; return $this; }

    public function getTime(): \DateTimeInterface { return $this->time; }
    public function setTime(\DateTimeInterface $time): self { $this->time = $time; return $this; }

    /**
     * Get time as HH:MM:SS string for comparisons / responses.
     */
    public function getTimeString(): string { return $this->time->format('H:i:s'); }

    public function getDuration(): int { return $this->duration; }
    public function setDuration(int $duration): self { $this->duration = $duration; return $this; }

    public function getType(): string { return $this->type; }
    public function setType(string $type): self { $this->type = $type; return $this; }

    public function getReason(): ?string { return $this->reason; }
    public function setReason(?string $reason): self { $this->reason = $reason; return $this; }

    public function getPriority(): string { return $this->priority; }
    public function setPriority(string $priority): self { $this->priority = $priority; return $this; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }

    public function getCharges(): ?string { return $this->charges; }
    public function setCharges(?string $charges): self { $this->charges = $charges; return $this; }

    public function getMeetingUrl(): ?string { return $this->meetingUrl; }
    public function setMeetingUrl(?string $meetingUrl): self { $this->meetingUrl = $meetingUrl; return $this; }

    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeInterface { return $this->updatedAt; }
}
