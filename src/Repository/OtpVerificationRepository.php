<?php

namespace App\Repository;

use App\Entity\OtpVerification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class OtpVerificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OtpVerification::class);
    }

    /**
     * Invalidate all existing unused OTPs for a target + purpose.
     * Equivalent to: OTPVerification.update({ is_used: true }, { where: { ... } })
     */
    public function invalidateExisting(string $target, string $purpose): void
    {
        $isEmail = str_contains($target, '@');
        $field   = $isEmail ? 'o.email' : 'o.phone';

        $this->createQueryBuilder('o')
            ->update()
            ->set('o.isUsed', 'true')
            ->where("{$field} = :target")
            ->andWhere('o.purpose = :purpose')
            ->andWhere('o.isUsed = false')
            ->setParameter('target', $target)
            ->setParameter('purpose', $purpose)
            ->getQuery()
            ->execute();
    }

    /**
     * Find a valid (unused, unexpired) OTP for target + code + purpose.
     */
    public function findValidOtp(string $target, string $code, string $purpose, bool $isEmail): ?OtpVerification
    {
        $field = $isEmail ? 'o.email' : 'o.phone';

        return $this->createQueryBuilder('o')
            ->where("{$field} = :target")
            ->andWhere('o.otpCode = :code')
            ->andWhere('o.purpose = :purpose')
            ->andWhere('o.isUsed = false')
            ->andWhere('o.expiresAt > :now')
            ->setParameter('target', $target)
            ->setParameter('code', $code)
            ->setParameter('purpose', $purpose)
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->getOneOrNullResult();
    }
}
