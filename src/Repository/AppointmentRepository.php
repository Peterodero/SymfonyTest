<?php

namespace App\Repository;

use App\Entity\Appointment;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class AppointmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Appointment::class);
    }

    /**
     * Find the next upcoming confirmed appointment for dashboard widget.
     * Equivalent to: Appointment.findOne({ where: { patient_id, status:'confirmed', date: {[Op.gte]: new Date()} } })
     */
    public function findNextUpcoming(User $patient): ?Appointment
    {
        return $this->createQueryBuilder('a')
            ->where('a.patient = :patient')
            ->andWhere('a.status = :status')
            ->andWhere('a.date >= :today')
            ->setParameter('patient', $patient)
            ->setParameter('status', Appointment::STATUS_CONFIRMED)
            ->setParameter('today', new \DateTime('today'))
            ->orderBy('a.date', 'ASC')
            ->addOrderBy('a.time', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Paginated list of a patient's appointments, optionally filtered by status.
     *
     * @return array{appointments: Appointment[], total: int}
     */
    public function findPaginatedForPatient(User $patient, int $page, int $limit, ?string $status): array
    {
        $qb = $this->createQueryBuilder('a')
            ->where('a.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('a.date', 'DESC')
            ->addOrderBy('a.time', 'DESC');

        if ($status) {
            $qb->andWhere('a.status = :status')->setParameter('status', $status);
        }

        $total = (clone $qb)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();

        $appointments = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['appointments' => $appointments, 'total' => (int) $total];
    }

    /**
     * Check for duplicate booking at the same date + time for a patient.
     */
    public function findDuplicate(User $patient, string $date, string $time): ?Appointment
    {
        return $this->createQueryBuilder('a')
            ->where('a.patient = :patient')
            ->andWhere('a.date = :date')
            ->andWhere('a.time = :time')
            ->andWhere('a.status != :cancelled')
            ->setParameter('patient', $patient)
            ->setParameter('date', new \DateTime($date))
            ->setParameter('time', new \DateTime($time))
            ->setParameter('cancelled', Appointment::STATUS_CANCELLED)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
