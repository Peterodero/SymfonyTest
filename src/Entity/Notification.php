<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Notification Entity — maps to `notifications` table.
 * Full implementation comes in Part 3 (NotificationController).
 */
#[ORM\Entity]
#[ORM\Table(name: 'notifications')]
#[ORM\HasLifecycleCallbacks]
class Notification
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title;

    #[ORM\Column(type: 'text')]
    private string $message;

    #[ORM\Column(name: 'notification_type', type: 'string', length: 50, options: ['default' => 'system'])]
    private string $notificationType = 'system';

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'in_app'])]
    private string $channel = 'in_app';

    #[ORM\Column(name: 'is_read', type: 'boolean', options: ['default' => false])]
    private bool $isRead = false;

    #[ORM\Column(name: 'read_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $readAt = null;

    #[ORM\Column(name: 'reference_id', type: 'string', length: 36, nullable: true)]
    private ?string $referenceId = null;

    #[ORM\Column(name: 'reference_type', type: 'string', length: 50, nullable: true)]
    private ?string $referenceType = null;

    /** sent_at is the display timestamp (same as created_at by default) */
    #[ORM\Column(name: 'sent_at', type: 'datetime')]
    private \DateTimeInterface $sentAt;

    #[ORM\Column(name: 'reference_id', type: 'string', length: 36, nullable: true)]
    private ?string $referenceId = null;

    #[ORM\Column(name: 'reference_type', type: 'string', length: 50, nullable: true)]
    private ?string $referenceType = null;

    #[ORM\Column(name: 'read_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $readAt = null;

    #[ORM\Column(name: 'sent_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $sentAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct()
    {
        $this->id        = Uuid::v4()->toRfc4122();
        $this->createdAt = new \DateTime();
        $this->sentAt    = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function setUser(User $user): self { $this->user = $user; return $this; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = $title; return $this; }
    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): self { $this->message = $message; return $this; }
    public function getNotificationType(): string { return $this->notificationType; }
    public function setNotificationType(string $type): self { $this->notificationType = $type; return $this; }
    public function getChannel(): string { return $this->channel; }
    public function setChannel(string $channel): self { $this->channel = $channel; return $this; }
    public function isRead(): bool { return $this->isRead; }
    public function setIsRead(bool $isRead): self { $this->isRead = $isRead; return $this; }
    public function getReadAt(): ?\DateTimeInterface { return $this->readAt; }
    public function setReadAt(?\DateTimeInterface $readAt): self { $this->readAt = $readAt; return $this; }
    public function getReferenceId(): ?string { return $this->referenceId; }
    public function setReferenceId(?string $referenceId): self { $this->referenceId = $referenceId; return $this; }
    public function getReferenceType(): ?string { return $this->referenceType; }
    public function setReferenceType(?string $referenceType): self { $this->referenceType = $referenceType; return $this; }
    public function getSentAt(): \DateTimeInterface { return $this->sentAt; }
    public function setSentAt(\DateTimeInterface $sentAt): self { $this->sentAt = $sentAt; return $this; }
    public function getReferenceId(): ?string { return $this->referenceId; }
    public function setReferenceId(?string $referenceId): self { $this->referenceId = $referenceId; return $this; }
    public function getReferenceType(): ?string { return $this->referenceType; }
    public function setReferenceType(?string $referenceType): self { $this->referenceType = $referenceType; return $this; }
    public function getReadAt(): ?\DateTimeInterface { return $this->readAt; }
    public function setReadAt(?\DateTimeInterface $readAt): self { $this->readAt = $readAt; return $this; }
    public function getSentAt(): ?\DateTimeInterface { return $this->sentAt; }
    public function setSentAt(?\DateTimeInterface $sentAt): self { $this->sentAt = $sentAt; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
// NOTE: append these fields before closing brace manually — done via sed below
