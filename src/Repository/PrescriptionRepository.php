<?php

namespace App\Repository;

use App\Entity\Prescription;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class PrescriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Prescription::class);
    }

    public function findForPatient(User $patient): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findRefillable(User $patient): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.patient = :patient')
            ->andWhere('p.status IN (:statuses)')
            ->andWhere('p.expiryDate >= :today OR p.expiryDate IS NULL')
            ->setParameter('patient', $patient)
            ->setParameter('statuses', ['dispensed', 'delivered'])
            ->setParameter('today', new \DateTime('today'))
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findLatestForPatient(User $patient): ?Prescription
    {
        return $this->createQueryBuilder('p')
            ->where('p.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
