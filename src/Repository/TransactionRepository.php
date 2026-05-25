<?php

namespace App\Repository;

use App\Entity\Transaction;
use App\Entity\Wallet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transaction::class);
    }

    public function sumByType(Wallet $wallet, string $type): float
    {
        $result = $this->createQueryBuilder('t')
            ->select('SUM(t.amount)')
            ->where('t.wallet = :wallet')
            ->andWhere('t.type = :type')
            ->andWhere('t.status = :status')
            ->setParameter('wallet', $wallet)
            ->setParameter('type', $type)
            ->setParameter('status', 'completed')
            ->getQuery()
            ->getSingleScalarResult();

        return (float) ($result ?? 0);
    }

    public function findPaginatedForWallet(
        Wallet $wallet, int $page, int $limit,
        ?string $type, ?string $category, ?string $status
    ): array {
        $qb = $this->createQueryBuilder('t')
            ->where('t.wallet = :wallet')
            ->setParameter('wallet', $wallet)
            ->orderBy('t.transactedAt', 'DESC');

        if ($type)     $qb->andWhere('t.type = :type')->setParameter('type', $type);
        if ($category) $qb->andWhere('t.category = :category')->setParameter('category', $category);
        if ($status)   $qb->andWhere('t.status = :status')->setParameter('status', $status);

        $total        = (clone $qb)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
        $transactions = $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();

        return ['transactions' => $transactions, 'total' => (int) $total];
    }
}
