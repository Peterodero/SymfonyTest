<?php
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'symptom_sessions')]
#[ORM\HasLifecycleCallbacks]
class SymptomSession
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'active'])]
    private string $status = 'active';

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(name: 'disclaimer_accepted', type: 'boolean', options: ['default' => false])]
    private bool $disclaimerAccepted = false;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct() { $this->id = Uuid::v4()->toRfc4122(); $this->createdAt = new \DateTime(); }

    public function getId(): string { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function setUser(User $user): self { $this->user = $user; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getTitle(): ?string { return $this->title; }
    public function setTitle(?string $title): self { $this->title = $title; return $this; }
    public function isDisclaimerAccepted(): bool { return $this->disclaimerAccepted; }
    public function setDisclaimerAccepted(bool $disclaimerAccepted): self { $this->disclaimerAccepted = $disclaimerAccepted; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
