<?php

namespace App\Entity;

use App\Repository\MedicalRecordRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * MedicalRecord Entity — maps to `medical_records` table.
 */
#[ORM\Entity(repositoryClass: MedicalRecordRepository::class)]
#[ORM\Table(name: 'medical_records')]
#[ORM\HasLifecycleCallbacks]
class MedicalRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    /**
     * Record type: 'lab_result', 'prescription', 'diagnosis', 'imaging', 'surgery', 'vaccination', 'other'
     */
    #[ORM\Column(type: 'string', length: 50)]
    private string $type;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $facility = null;

    #[ORM\Column(name: 'doctor_name', type: 'string', length: 255, nullable: true)]
    private ?string $doctorName = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $diagnosis = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(name: 'file_url', type: 'string', length: 500, nullable: true)]
    private ?string $fileUrl = null;

    #[ORM\Column(name: 'record_date', type: 'date')]
    private \DateTimeInterface $recordDate;

    #[ORM\Column(name: 'is_private', type: 'boolean', options: ['default' => false])]
    private bool $isPrivate = false;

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

    public function toArray(): array
    {
        return [
            'id'         => $this->id,
            'type'       => $this->type,
            'title'      => $this->title,
            'facility'   => $this->facility,
            'doctorName' => $this->doctorName,
            'diagnosis'  => $this->diagnosis,
            'notes'      => $this->notes,
            'fileUrl'    => $this->fileUrl,
            'recordDate' => $this->recordDate->format('Y-m-d'),
            'isPrivate'  => $this->isPrivate,
        ];
    }

    // Getters & Setters
    public function getId(): string { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function setUser(User $user): self { $this->user = $user; return $this; }
    public function getType(): string { return $this->type; }
    public function setType(string $type): self { $this->type = $type; return $this; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = $title; return $this; }
    public function getFacility(): ?string { return $this->facility; }
    public function setFacility(?string $facility): self { $this->facility = $facility; return $this; }
    public function getDoctorName(): ?string { return $this->doctorName; }
    public function setDoctorName(?string $doctorName): self { $this->doctorName = $doctorName; return $this; }
    public function getDiagnosis(): ?string { return $this->diagnosis; }
    public function setDiagnosis(?string $diagnosis): self { $this->diagnosis = $diagnosis; return $this; }
    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): self { $this->notes = $notes; return $this; }
    public function getFileUrl(): ?string { return $this->fileUrl; }
    public function setFileUrl(?string $fileUrl): self { $this->fileUrl = $fileUrl; return $this; }
    public function getRecordDate(): \DateTimeInterface { return $this->recordDate; }
    public function setRecordDate(\DateTimeInterface $recordDate): self { $this->recordDate = $recordDate; return $this; }
    public function isPrivate(): bool { return $this->isPrivate; }
    public function setIsPrivate(bool $isPrivate): self { $this->isPrivate = $isPrivate; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
