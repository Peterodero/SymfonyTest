<?php

namespace App\Repository;

use App\Entity\PatientMedication;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class PatientMedicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PatientMedication::class);
    }

    /**
     * Active meds where start_date <= today AND (end_date IS NULL OR end_date >= today).
     * Equivalent to the PatientMedication.findAll() with Op.lte / Op.gte in Node.
     */
    public function findActiveTodayForPatient(User $patient, string $todayStr): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.patient = :patient')
            ->andWhere('m.status = :status')
            ->andWhere('m.startDate <= :today OR m.startDate IS NULL')
            ->andWhere('m.endDate IS NULL OR m.endDate >= :today')
            ->setParameter('patient', $patient)
            ->setParameter('status', 'active')
            ->setParameter('today', new \DateTime($todayStr))
            ->getQuery()
            ->getResult();
    }

    public function findActiveForPatient(User $patient): array
    {
        return $this->findBy(['patient' => $patient, 'status' => 'active']);
    }

    public function searchActiveForPatient(User $patient, string $todayStr, ?string $q): array
    {
        $qb = $this->createQueryBuilder('m')
            ->where('m.patient = :patient')
            ->andWhere('m.status = :status')
            ->andWhere('m.startDate <= :today OR m.startDate IS NULL')
            ->andWhere('m.endDate IS NULL OR m.endDate >= :today')
            ->setParameter('patient', $patient)
            ->setParameter('status', 'active')
            ->setParameter('today', new \DateTime($todayStr))
            ->setMaxResults(10);

        if ($q) {
            $qb->andWhere('m.drugName LIKE :q')->setParameter('q', '%' . $q . '%');
        }

        return $qb->getQuery()->getResult();
    }
}
