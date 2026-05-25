<?php

namespace App\Entity;

use App\Repository\PharmacyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: PharmacyRepository::class)]
#[ORM\Table(name: 'pharmacies')]
class Pharmacy
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name;

    #[ORM\Column(name: 'address_line1', type: 'string', length: 255, nullable: true)]
    private ?string $addressLine1 = null;

    #[ORM\Column(name: 'address_line2', type: 'string', length: 255, nullable: true)]
    private ?string $addressLine2 = null;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $county = null;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(name: 'gps_lat', type: 'decimal', precision: 10, scale: 8, nullable: true)]
    private ?string $gpsLat = null;

    #[ORM\Column(name: 'gps_lng', type: 'decimal', precision: 11, scale: 8, nullable: true)]
    private ?string $gpsLng = null;

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(name: 'is_24hr', type: 'boolean', options: ['default' => false])]
    private bool $is24hr = false;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    public function __construct()
    {
        $this->id        = Uuid::v4()->toRfc4122();
        $this->createdAt = new \DateTime();
    }

    /**
     * Haversine distance formula in km.
     * Equivalent to getDistance() helper in pharmacyController.js.
     * SYMFONY CONCEPT: Pure PHP math method on the entity itself — no utility file needed.
     */
    public function distanceTo(float $lat, float $lng): float
    {
        if (!$this->gpsLat || !$this->gpsLng) return 999.0;
        $R    = 6371;
        $dLat = deg2rad((float) $this->gpsLat - $lat);
        $dLng = deg2rad((float) $this->gpsLng - $lng);
        $a    = sin($dLat / 2) ** 2
              + cos(deg2rad($lat)) * cos(deg2rad((float) $this->gpsLat)) * sin($dLng / 2) ** 2;
        return round($R * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
    }

    public function getFormattedAddress(): string
    {
        return implode(', ', array_filter([$this->addressLine1, $this->addressLine2, $this->county]));
    }

    public function toApiArray(?float $distanceKm = null): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'latitude'  => $this->gpsLat ? (float) $this->gpsLat : null,
            'longitude' => $this->gpsLng ? (float) $this->gpsLng : null,
            'address'   => $this->getFormattedAddress(),
            'phone'     => $this->phone,
            'distance'  => $distanceKm !== null ? "{$distanceKm} km" : null,
            'is24hr'    => $this->is24hr,
            'selected'  => false,
        ];
    }

    public function getId(): string { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = $name; return $this; }
    public function getAddressLine1(): ?string { return $this->addressLine1; }
    public function setAddressLine1(?string $v): self { $this->addressLine1 = $v; return $this; }
    public function getAddressLine2(): ?string { return $this->addressLine2; }
    public function setAddressLine2(?string $v): self { $this->addressLine2 = $v; return $this; }
    public function getCounty(): ?string { return $this->county; }
    public function setCounty(?string $v): self { $this->county = $v; return $this; }
    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $v): self { $this->phone = $v; return $this; }
    public function getGpsLat(): ?string { return $this->gpsLat; }
    public function setGpsLat(?string $v): self { $this->gpsLat = $v; return $this; }
    public function getGpsLng(): ?string { return $this->gpsLng; }
    public function setGpsLng(?string $v): self { $this->gpsLng = $v; return $this; }
    public function isActive(): bool { return $this->isActive; }
    public function setIsActive(bool $v): self { $this->isActive = $v; return $this; }
    public function is24hr(): bool { return $this->is24hr; }
    public function setIs24hr(bool $v): self { $this->is24hr = $v; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
