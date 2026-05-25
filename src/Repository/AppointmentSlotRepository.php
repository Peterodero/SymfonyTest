<?php

namespace App\Repository;

use App\Entity\AppointmentSlot;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class AppointmentSlotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AppointmentSlot::class);
    }

    /**
     * Find available slots for a doctor on a given date.
     */
    public function findAvailableSlots(User $doctor, string $date): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.doctor = :doctor')
            ->andWhere('s.date = :date')
            ->andWhere('s.isAvailable = true')
            ->setParameter('doctor', $doctor)
            ->setParameter('date', new \DateTime($date))
            ->orderBy('s.time', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find ALL slots for a doctor on a date (available + booked) for display.
     */
    public function findAllSlotsForDoctor(User $doctor, string $date): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.doctor = :doctor')
            ->andWhere('s.date = :date')
            ->setParameter('doctor', $doctor)
            ->setParameter('date', new \DateTime($date))
            ->orderBy('s.time', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find a specific slot by doctor + date + time string (HH:MM:SS).
     * Used during booking to mark a slot unavailable.
     */
    public function findSlotByTime(User $doctor, string $date, string $timeStr): ?AppointmentSlot
    {
        // Fetch all slots for this doctor/date and match by normalized time string
        // (avoids time format mismatches between DB and PHP)
        $slots = $this->findAllSlotsForDoctor($doctor, $date);
        foreach ($slots as $slot) {
            if ($slot->getTimeString() === $timeStr) {
                return $slot;
            }
        }
        return null;
    }
}
