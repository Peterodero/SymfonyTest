<?php
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'messages')]
class Message
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'sender_id', type: 'string', length: 36)]
    private string $senderId;

    #[ORM\Column(name: 'receiver_id', type: 'string', length: 36)]
    private string $receiverId;

    #[ORM\Column(name: 'patient_id', type: 'string', length: 36)]
    private string $patientId;

    #[ORM\Column(name: 'doctor_id', type: 'string', length: 36)]
    private string $doctorId;

    #[ORM\Column(name: 'consultation_id', type: 'string', length: 36, nullable: true)]
    private ?string $consultationId = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $content = null;

    #[ORM\Column(name: 'message_type', type: 'string', length: 20, options: ['default' => 'text'])]
    private string $messageType = 'text';

    #[ORM\Column(name: 'file_url', type: 'string', length: 500, nullable: true)]
    private ?string $fileUrl = null;

    #[ORM\Column(name: 'is_read', type: 'boolean', options: ['default' => false])]
    private bool $isRead = false;

    #[ORM\Column(name: 'read_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $readAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct() { $this->id = Uuid::v4()->toRfc4122(); $this->createdAt = new \DateTime(); }

    public function getId(): string { return $this->id; }
    public function getSenderId(): string { return $this->senderId; }
    public function setSenderId(string $senderId): self { $this->senderId = $senderId; return $this; }
    public function getReceiverId(): string { return $this->receiverId; }
    public function setReceiverId(string $receiverId): self { $this->receiverId = $receiverId; return $this; }
    public function getPatientId(): string { return $this->patientId; }
    public function setPatientId(string $patientId): self { $this->patientId = $patientId; return $this; }
    public function getDoctorId(): string { return $this->doctorId; }
    public function setDoctorId(string $doctorId): self { $this->doctorId = $doctorId; return $this; }
    public function getConsultationId(): ?string { return $this->consultationId; }
    public function setConsultationId(?string $consultationId): self { $this->consultationId = $consultationId; return $this; }
    public function getContent(): ?string { return $this->content; }
    public function setContent(?string $content): self { $this->content = $content; return $this; }
    public function getMessageType(): string { return $this->messageType; }
    public function setMessageType(string $messageType): self { $this->messageType = $messageType; return $this; }
    public function getFileUrl(): ?string { return $this->fileUrl; }
    public function setFileUrl(?string $fileUrl): self { $this->fileUrl = $fileUrl; return $this; }
    public function isRead(): bool { return $this->isRead; }
    public function setIsRead(bool $isRead): self { $this->isRead = $isRead; return $this; }
    public function getReadAt(): ?\DateTimeInterface { return $this->readAt; }
    public function setReadAt(?\DateTimeInterface $readAt): self { $this->readAt = $readAt; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
