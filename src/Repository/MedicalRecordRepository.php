<?php

namespace App\Repository;

use App\Entity\MedicalRecord;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MedicalRecordRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MedicalRecord::class);
    }

    /**
     * Paginated records for a patient, optionally filtered by type.
     * Equivalent to MedicalRecord.findAndCountAll() in Node.
     *
     * @return array{records: MedicalRecord[], total: int}
     */
    public function findPaginatedForPatient(User $user, int $page, int $limit, ?string $type): array
    {
        $qb = $this->createQueryBuilder('m')
            ->where('m.user = :user')
            ->setParameter('user', $user)
            ->orderBy('m.recordDate', 'DESC');

        if ($type) {
            $qb->andWhere('m.type = :type')->setParameter('type', $type);
        }

        // Count total before pagination
        $total = (clone $qb)->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();

        // Apply pagination
        $records = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['records' => $records, 'total' => (int) $total];
    }

    /**
     * Get 5 most recent records — used in profile summary.
     */
    public function findRecentForPatient(User $user, int $limit = 5): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.user = :user')
            ->setParameter('user', $user)
            ->orderBy('m.recordDate', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
