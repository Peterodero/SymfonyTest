<?php

namespace App\Entity;

use App\Repository\AppointmentSlotRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * AppointmentSlot Entity — maps to `appointment_slots` table.
 * Represents a doctor's available time blocks.
 */
#[ORM\Entity(repositoryClass: AppointmentSlotRepository::class)]
#[ORM\Table(name: 'appointment_slots')]
class AppointmentSlot
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'doctor_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $doctor;

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $date;

    #[ORM\Column(type: 'time')]
    private \DateTimeInterface $time;

    #[ORM\Column(name: 'slot_duration', type: 'integer', options: ['default' => 30])]
    private int $slotDuration = 30;

    #[ORM\Column(name: 'is_available', type: 'boolean', options: ['default' => true])]
    private bool $isAvailable = true;

    public function __construct()
    {
        $this->id = Uuid::v4()->toRfc4122();
    }

    public function getTimeString(): string { return $this->time->format('H:i:s'); }

    // Getters & Setters
    public function getId(): string { return $this->id; }
    public function getDoctor(): User { return $this->doctor; }
    public function setDoctor(User $doctor): self { $this->doctor = $doctor; return $this; }
    public function getDate(): \DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $date): self { $this->date = $date; return $this; }
    public function getTime(): \DateTimeInterface { return $this->time; }
    public function setTime(\DateTimeInterface $time): self { $this->time = $time; return $this; }
    public function getSlotDuration(): int { return $this->slotDuration; }
    public function setSlotDuration(int $slotDuration): self { $this->slotDuration = $slotDuration; return $this; }
    public function isAvailable(): bool { return $this->isAvailable; }
    public function setIsAvailable(bool $isAvailable): self { $this->isAvailable = $isAvailable; return $this; }
}
