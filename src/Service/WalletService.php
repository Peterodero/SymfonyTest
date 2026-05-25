<?php

namespace App\Service;

use App\Entity\Transaction;
use App\Entity\User;
use App\Entity\Wallet;
use Doctrine\ORM\EntityManagerInterface;

/**
 * WalletService — Symfony equivalent of the two Node helper functions:
 *   - getOrCreateWallet(userId)
 *   - recordTransaction({ wallet, type, ... }, t)
 *
 * SYMFONY CONCEPT — Extracting shared logic into a Service:
 * Both WalletController and SpecialistController need wallet operations.
 * Instead of duplicating code, we inject this service wherever needed.
 * Symfony's DI container automatically wires it — no manual instantiation.
 */
class WalletService
{
    public function __construct(
        private readonly EntityManagerInterface $em
    ) {}

    /**
     * Get existing wallet or create one if not yet set up.
     * Equivalent to getOrCreateWallet() in walletController.js.
     */
    public function getOrCreate(User $user): Wallet
    {
        $wallet = $this->em->getRepository(Wallet::class)->findOneBy(['user' => $user]);

        if (!$wallet) {
            $wallet = new Wallet();
            $wallet->setUser($user);
            $wallet->setBalance('0.00');
            $wallet->setIsActive(true);
            $this->em->persist($wallet);
            $this->em->flush();
        }

        return $wallet;
    }

    /**
     * Record a transaction and update the wallet balance atomically.
     * Must be called inside an open EntityManager transaction.
     *
     * Equivalent to recordTransaction() in walletController.js.
     *
     * @return array{txn: Transaction, newBalance: float}
     */
    public function recordTransaction(
        Wallet  $wallet,
        string  $type,          // 'credit' | 'debit'
        string  $category,
        float   $amount,
        ?string $referenceId    = null,
        ?string $referenceType  = null,
        ?string $paymentMethod  = null,
        ?string $mpesaRef       = null,
        ?string $description    = null,
    ): array {
        $newBalance = $type === 'credit'
            ? (float) $wallet->getBalance() + $amount
            : (float) $wallet->getBalance() - $amount;

        $wallet->setBalance(number_format($newBalance, 2, '.', ''));

        $txn = new Transaction();
        $txn->setWallet($wallet);
        $txn->setUser($wallet->getUser());
        $txn->setAmount((string) $amount);
        $txn->setType($type);
        $txn->setCategory($category);
        $txn->setStatus('completed');
        $txn->setReferenceId($referenceId);
        $txn->setReferenceType($referenceType);
        $txn->setPaymentMethod($paymentMethod);
        $txn->setMpesaRef($mpesaRef);
        $txn->setBalanceAfter(number_format($newBalance, 2, '.', ''));
        $txn->setDescription($description);
        $txn->setTransactedAt(new \DateTime());

        $this->em->persist($txn);

        return ['txn' => $txn, 'newBalance' => $newBalance];
    }
}
