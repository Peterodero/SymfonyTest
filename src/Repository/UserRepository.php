<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * UserRepository — Symfony equivalent of Sequelize's User.findOne(), User.findByPk() etc.
 *
 * SYMFONY CONCEPT: Repositories live between controllers and the database.
 * ServiceEntityRepository gives you built-in methods like:
 *   - find($id)              → User.findByPk(id)
 *   - findOneBy(['email'=>$e])→ User.findOne({ where: { email } })
 *   - findBy([...], [...])   → User.findAll({ where: ..., order: ... })
 *
 * Custom queries go here as named methods, keeping controllers clean.
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Find an active patient by email or phone number.
     * Used for login to support both identifiers.
     */
    public function findPatientByIdentifier(string $identifier): ?User
    {
        $isEmail = str_contains($identifier, '@');

        return $this->createQueryBuilder('u')
            ->where($isEmail ? 'u.email = :id' : 'u.phoneNumber = :id')
            ->andWhere('u.role = :role')
            ->setParameter('id', $identifier)
            ->setParameter('role', 'patient')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find all active patients (for admin).
     */
    public function findActivePatients(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.role = :role')
            ->andWhere('u.isActive = true')
            ->setParameter('role', 'patient')
            ->orderBy('u.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
