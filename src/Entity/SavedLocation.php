<?php

namespace App\Entity;

use App\Repository\SavedLocationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * SavedLocation Entity — maps to `saved_locations` table.
 * Stores a patient's saved delivery addresses.
 */
#[ORM\Entity(repositoryClass: SavedLocationRepository::class)]
#[ORM\Table(name: 'saved_locations')]
#[ORM\HasLifecycleCallbacks]
class SavedLocation
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $patient;

    #[ORM\Column(type: 'string', length: 50, options: ['default' => 'Home'])]
    private string $label = 'Home';

    #[ORM\Column(type: 'text')]
    private string $address;

    #[ORM\Column(name: 'gps_lat', type: 'decimal', precision: 10, scale: 8, nullable: true)]
    private ?string $gpsLat = null;

    #[ORM\Column(name: 'gps_lng', type: 'decimal', precision: 11, scale: 8, nullable: true)]
    private ?string $gpsLng = null;

    #[ORM\Column(name: 'is_default', type: 'boolean', options: ['default' => false])]
    private bool $isDefault = false;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $instructions = null;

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

    public function toArray(): array
    {
        return [
            'id'           => $this->id,
            'label'        => $this->label,
            'address'      => $this->address,
            'coordinates'  => $this->gpsLat ? ['lat' => (float) $this->gpsLat, 'lng' => (float) $this->gpsLng] : null,
            'isDefault'    => $this->isDefault,
            'instructions' => $this->instructions,
        ];
    }

    public function getId(): string { return $this->id; }
    public function getPatient(): User { return $this->patient; }
    public function setPatient(User $patient): self { $this->patient = $patient; return $this; }
    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): self { $this->label = $label; return $this; }
    public function getAddress(): string { return $this->address; }
    public function setAddress(string $address): self { $this->address = $address; return $this; }
    public function getGpsLat(): ?string { return $this->gpsLat; }
    public function setGpsLat(?string $gpsLat): self { $this->gpsLat = $gpsLat; return $this; }
    public function getGpsLng(): ?string { return $this->gpsLng; }
    public function setGpsLng(?string $gpsLng): self { $this->gpsLng = $gpsLng; return $this; }
    public function isDefault(): bool { return $this->isDefault; }
    public function setIsDefault(bool $isDefault): self { $this->isDefault = $isDefault; return $this; }
    public function getInstructions(): ?string { return $this->instructions; }
    public function setInstructions(?string $instructions): self { $this->instructions = $instructions; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
