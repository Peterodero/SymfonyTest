<?php
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'symptom_messages')]
class SymptomMessage
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: SymptomSession::class)]
    #[ORM\JoinColumn(name: 'session_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private SymptomSession $session;

    /** 'patient' or 'ai' */
    #[ORM\Column(type: 'string', length: 10)]
    private string $sender;

    #[ORM\Column(type: 'text')]
    private string $message;

    #[ORM\Column(name: 'suggested_actions', type: 'json', nullable: true)]
    private ?array $suggestedActions = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct() { $this->id = Uuid::v4()->toRfc4122(); $this->createdAt = new \DateTime(); }

    public function getId(): string { return $this->id; }
    public function getSession(): SymptomSession { return $this->session; }
    public function setSession(SymptomSession $session): self { $this->session = $session; return $this; }
    public function getSender(): string { return $this->sender; }
    public function setSender(string $sender): self { $this->sender = $sender; return $this; }
    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): self { $this->message = $message; return $this; }
    public function getSuggestedActions(): ?array { return $this->suggestedActions; }
    public function setSuggestedActions(?array $suggestedActions): self { $this->suggestedActions = $suggestedActions; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
