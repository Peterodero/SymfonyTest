<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\Vital;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class VitalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vital::class);
    }

    /**
     * Get the latest vital for a patient.
     * Equivalent to: Vital.findOne({ where: { patient_id }, order: [['recorded_at','DESC']] })
     */
    public function findLatestForPatient(User $patient): ?Vital
    {
        return $this->createQueryBuilder('v')
            ->where('v.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('v.recordedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Get last N vitals for a patient — for trend charts.
     */
    public function findRecentForPatient(User $patient, int $limit = 10): array
    {
        return $this->createQueryBuilder('v')
            ->where('v.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('v.recordedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
