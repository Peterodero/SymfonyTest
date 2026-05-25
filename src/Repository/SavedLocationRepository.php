<?php

namespace App\Repository;

use App\Entity\SavedLocation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class SavedLocationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SavedLocation::class);
    }

    public function findForPatient(User $patient): array
    {
        return $this->createQueryBuilder('l')
            ->where('l.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('l.isDefault', 'DESC')
            ->addOrderBy('l.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Clear all default flags for a patient before setting a new default.
     * Equivalent to: SavedLocation.update({ is_default: false }, { where: { patient_id, is_default: true } })
     */
    public function clearDefaults(User $patient): void
    {
        $this->createQueryBuilder('l')
            ->update()
            ->set('l.isDefault', 'false')
            ->where('l.patient = :patient')
            ->andWhere('l.isDefault = true')
            ->setParameter('patient', $patient)
            ->getQuery()
            ->execute();
    }
}
