<?php

namespace App\Repository;

use App\Entity\Consultation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ConsultationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Consultation::class);
    }

    /**
     * Paginated consultations for a patient, optionally filtered by status.
     */
    public function findPaginatedForPatient(User $patient, int $limit, int $offset, ?string $status): array
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('c.createdAt', 'DESC');

        if ($status) {
            $qb->andWhere('c.status = :status')->setParameter('status', $status);
        }

        $total = (clone $qb)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();

        $rows = $qb->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult();

        return ['rows' => $rows, 'count' => (int) $total];
    }

    /**
     * Get upcoming active consultations (start_time in the future).
     */
    public function findUpcomingForPatient(User $patient, int $limit = 5): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.patient = :patient')
            ->andWhere('c.status = :status')
            ->andWhere('c.startTime >= :now')
            ->setParameter('patient', $patient)
            ->setParameter('status', Consultation::STATUS_ACTIVE)
            ->setParameter('now', new \DateTime())
            ->orderBy('c.startTime', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get completed / abandoned consultation history.
     */
    public function findHistoryForPatient(User $patient, int $limit, int $offset): array
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.patient = :patient')
            ->andWhere('c.status IN (:statuses)')
            ->setParameter('patient', $patient)
            ->setParameter('statuses', [Consultation::STATUS_COMPLETED, Consultation::STATUS_ABANDONED])
            ->orderBy('c.endTime', 'DESC');

        $total = (clone $qb)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
        $rows  = $qb->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult();

        return ['rows' => $rows, 'count' => (int) $total];
    }
}
