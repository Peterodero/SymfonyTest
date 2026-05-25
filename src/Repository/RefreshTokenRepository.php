<?php

namespace App\Repository;

use App\Entity\RefreshToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class RefreshTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RefreshToken::class);
    }

    /**
     * Find a valid (non-expired) refresh token by its string value.
     * Equivalent to: RefreshToken.findOne({ where: { token, expires_at: { [Op.gt]: new Date() } } })
     */
    public function findValidToken(string $tokenString): ?RefreshToken
    {
        return $this->createQueryBuilder('r')
            ->where('r.token = :token')
            ->andWhere('r.expiresAt > :now')
            ->setParameter('token', $tokenString)
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Delete all refresh tokens for a user (used on logout, password change, reset).
     * Equivalent to: RefreshToken.destroy({ where: { user_id: userId } })
     */
    public function revokeAllForUser(User $user): void
    {
        $this->createQueryBuilder('r')
            ->delete()
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}
