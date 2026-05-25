<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\Transaction;
use App\Entity\User;
use App\Entity\Wallet;
use App\Repository\TransactionRepository;
use App\Repository\WalletRepository;
use App\Service\ApiResponseService;
use App\Service\WalletService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * WalletController — Symfony equivalent of controllers/walletController.js.
 *
 * SYMFONY CONCEPT — Route naming with name prefix:
 * #[Route('/wallet', name: 'wallet_')] applies a prefix to all child routes.
 * So #[Route('/deposit/mpesa', name: 'deposit')] becomes route name 'wallet_deposit'.
 * This helps with route generation (e.g. $this->generateUrl('wallet_deposit')).
 *
 * SYMFONY CONCEPT — Public routes inside a protected controller:
 * The mpesaDepositCallback route must be PUBLIC (Safaricom calls it with no JWT).
 * We handle this in security.yaml's firewall, NOT in the controller itself.
 * The controller method looks identical to any other — the firewall is the gate.
 */
#[Route('/wallet', name: 'wallet_')]
class WalletController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ApiResponseService     $response,
        private readonly WalletService          $walletService,
        private readonly WalletRepository       $walletRepo,
        private readonly TransactionRepository  $transactionRepo,
    ) {}

    // ─── GET /api/v1/wallet ───────────────────────────────────────────────────

    #[Route('', name: 'get', methods: ['GET'])]
    public function getWallet(): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $wallet = $this->walletService->getOrCreate($user);

        $totalDeposited = $this->transactionRepo->sumByType($wallet, 'credit');
        $totalSpent     = $this->transactionRepo->sumByType($wallet, 'debit');

        return $this->response->success([
            'walletId'     => $wallet->getId(),
            'balance'      => (float) $wallet->getBalance(),
            'currency'     => 'KES',
            'isActive'     => $wallet->isActive(),
            'payoutMethod' => $wallet->getPayoutMethod(),
            'payoutAccount'=> $wallet->getPayoutAccount(),
            'stats' => [
                'totalDeposited' => $totalDeposited,
                'totalSpent'     => $totalSpent,
            ],
        ]);
    }

    // ─── POST /api/v1/wallet/deposit/mpesa ───────────────────────────────────

    /**
     * Initiate M-Pesa STK push deposit.
     * Creates a pending transaction; the callback completes it.
     */
    #[Route('/deposit/mpesa', name: 'deposit_mpesa', methods: ['POST'])]
    public function depositViaMpesa(Request $request): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $data   = $request->toArray();
        $amount = (float) ($data['amount'] ?? 0);

        if ($amount <= 0) {
            return $this->response->error('Invalid deposit amount', 400, 'INVALID_AMOUNT');
        }
        if ($amount < 10) {
            return $this->response->error('Minimum deposit amount is KES 10', 400, 'BELOW_MINIMUM');
        }
        if ($amount > 150000) {
            return $this->response->error('Maximum deposit amount is KES 150,000', 400, 'ABOVE_MAXIMUM');
        }

        $wallet = $this->walletService->getOrCreate($user);
        $phone  = $data['phoneNumber'] ?? $user->getPhoneNumber();

        // TODO: Trigger real Daraja STK push here via MpesaService
        // The callback URL is POST /api/v1/wallet/deposit/mpesa/callback

        // Create a pending transaction to track this deposit
        $pendingTxn = new Transaction();
        $pendingTxn->setWallet($wallet);
        $pendingTxn->setUser($user);
        $pendingTxn->setAmount((string) $amount);
        $pendingTxn->setType('credit');
        $pendingTxn->setCategory('top_up');
        $pendingTxn->setStatus('pending');
        $pendingTxn->setPaymentMethod('mpesa');
        $pendingTxn->setDescription('Wallet top-up via M-Pesa');
        $pendingTxn->setTransactedAt(new \DateTime());

        $this->em->persist($pendingTxn);
        $this->em->flush();

        return $this->response->success([
            'transactionId' => $pendingTxn->getId(),
            'status'        => 'pending',
            'message'       => "An M-Pesa prompt has been sent to {$phone}. Enter your PIN to complete the deposit.",
            'amount'        => $amount,
            'currency'      => 'KES',
            'checkStatusAt' => "/wallet/deposit/{$pendingTxn->getId()}/status",
        ], 'M-Pesa prompt initiated');
    }

    // ─── POST /api/v1/wallet/deposit/mpesa/callback ───────────────────────────

    /**
     * Safaricom STK push callback — PUBLIC route (no JWT).
     * Configured as public in security.yaml firewall (mpesa_callback).
     *
     * SYMFONY CONCEPT — Always return HTTP 200 to Safaricom regardless of our outcome.
     * If we return 4xx/5xx, Safaricom will keep retrying. We use Response::HTTP_OK.
     */
    #[Route('/deposit/mpesa/callback', name: 'mpesa_callback', methods: ['POST'])]
    public function mpesaDepositCallback(Request $request): Response
    {
        $this->em->beginTransaction();

        try {
            $body = $request->toArray();
            $stk  = $body['Body']['stkCallback'] ?? null;

            // Payment failed or cancelled
            if (!$stk || ($stk['ResultCode'] ?? -1) !== 0) {
                $this->em->commit();
                return new Response(json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']), 200, ['Content-Type' => 'application/json']);
            }

            // Extract M-Pesa metadata
            $metadata = $stk['CallbackMetadata']['Item'] ?? [];
            $get      = fn(string $name) => collect($metadata)->firstWhere('Name', $name)['Value'] ?? null;

            $amount   = (float) ($this->extractMeta($metadata, 'Amount') ?? 0);
            $mpesaRef = $this->extractMeta($metadata, 'MpesaReceiptNumber');
            $phone    = (string) ($this->extractMeta($metadata, 'PhoneNumber') ?? '');

            // Find the patient by phone
            $user = $this->em->getRepository(User::class)->findOneBy(['phoneNumber' => $phone, 'role' => 'patient']);
            if (!$user) {
                $this->em->rollback();
                return new Response(json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']), 200, ['Content-Type' => 'application/json']);
            }

            $wallet = $this->walletService->getOrCreate($user);

            // Fail any pending top_up without an mpesa_ref (the one we created above)
            $this->em->createQuery(
                'UPDATE App\Entity\Transaction t SET t.status = :failed
                 WHERE t.wallet = :wallet AND t.category = :cat AND t.status = :pending AND t.mpesaRef IS NULL'
            )->setParameters([
                'failed'  => 'failed',
                'wallet'  => $wallet,
                'cat'     => 'top_up',
                'pending' => 'pending',
            ])->execute();

            // Credit wallet
            $this->walletService->recordTransaction(
                wallet:        $wallet,
                type:          'credit',
                category:      'top_up',
                amount:        $amount,
                paymentMethod: 'mpesa',
                mpesaRef:      $mpesaRef,
                description:   "M-Pesa deposit — {$mpesaRef}",
            );

            $this->em->flush();
            $this->em->commit();

        } catch (\Throwable) {
            $this->em->rollback();
        }

        // Always 200 to Safaricom
        return new Response(json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']), 200, ['Content-Type' => 'application/json']);
    }

    // ─── GET /api/v1/wallet/deposit/:transactionId/status ────────────────────

    #[Route('/deposit/{transactionId}/status', name: 'deposit_status', methods: ['GET'])]
    public function getDepositStatus(string $transactionId): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $wallet = $this->walletRepo->findForUser($user);

        if (!$wallet) {
            return $this->response->error('Transaction not found', 404, 'NOT_FOUND');
        }

        $txn = $this->transactionRepo->findOneBy([
            'id'       => $transactionId,
            'wallet'   => $wallet,
            'category' => 'top_up',
        ]);

        if (!$txn) {
            return $this->response->error('Transaction not found', 404, 'NOT_FOUND');
        }

        return $this->response->success([
            'transactionId' => $txn->getId(),
            'status'        => $txn->getStatus(),
            'amount'        => (float) $txn->getAmount(),
            'mpesaRef'      => $txn->getMpesaRef(),
            'walletBalance' => (float) $wallet->getBalance(),
        ]);
    }

    // ─── POST /api/v1/wallet/pay ──────────────────────────────────────────────

    /**
     * Pay for an Order directly from wallet balance.
     * Uses a DB transaction to ensure atomicity — balance deducted and order
     * marked paid in the same commit.
     */
    #[Route('/pay', name: 'pay', methods: ['POST'])]
    public function payFromWallet(Request $request): JsonResponse
    {
        /** @var User $user */
        $user    = $this->getUser();
        $data    = $request->toArray();
        $orderId = $data['orderId'] ?? null;

        if (!$orderId) {
            return $this->response->error('orderId is required', 400, 'MISSING_ORDER_ID');
        }

        $this->em->beginTransaction();

        try {
            $order = $this->em->getRepository(Order::class)->findOneBy(['id' => $orderId, 'patient' => $user]);
            if (!$order) {
                $this->em->rollback();
                return $this->response->error('Order not found', 404, 'NOT_FOUND');
            }

            if ($order->getPaymentStatus() === 'paid') {
                $this->em->rollback();
                return $this->response->error('This order has already been paid', 400, 'ALREADY_PAID');
            }

            $totalAmount = (float) ($order->getTotalAmount() ?? 0);
            if ($totalAmount <= 0) {
                $this->em->rollback();
                return $this->response->error(
                    'Order amount is not set. Please wait for the pharmacy to confirm pricing.',
                    400, 'AMOUNT_NOT_SET'
                );
            }

            $wallet = $this->walletRepo->findForUser($user);
            if (!$wallet || !$wallet->isActive()) {
                $this->em->rollback();
                return $this->response->error('Wallet not found or inactive', 404, 'WALLET_NOT_FOUND');
            }

            if ((float) $wallet->getBalance() < $totalAmount) {
                $this->em->rollback();
                return $this->response->error(
                    "Insufficient wallet balance. You need KES {$totalAmount} but your balance is KES {$wallet->getBalance()}.",
                    400, 'INSUFFICIENT_BALANCE'
                );
            }

            ['txn' => $txn, 'newBalance' => $newBalance] = $this->walletService->recordTransaction(
                wallet:        $wallet,
                type:          'debit',
                category:      'order_payment',
                amount:        $totalAmount,
                referenceId:   $order->getId(),
                referenceType: 'Order',
                paymentMethod: 'wallet',
                description:   "Payment for order #{$order->getOrderNumber()}",
            );

            $order->setPaymentStatus('paid');
            $order->setPaymentMethod('wallet');

            $this->em->flush();
            $this->em->commit();

            return $this->response->success([
                'transactionId'    => $txn->getId(),
                'orderId'          => $order->getId(),
                'orderNumber'      => $order->getOrderNumber(),
                'amountPaid'       => $totalAmount,
                'walletBalanceAfter' => $newBalance,
                'paymentStatus'    => 'paid',
                'paymentMethod'    => 'wallet',
                'message'          => "KES {$totalAmount} paid successfully from your AfyaBridge wallet.",
            ], 'Payment successful');

        } catch (\Throwable $e) {
            $this->em->rollback();
            return $this->response->error($e->getMessage(), 500, 'PAY_FROM_WALLET_ERROR');
        }
    }

    // ─── GET /api/v1/wallet/transactions ──────────────────────────────────────

    #[Route('/transactions', name: 'transactions', methods: ['GET'])]
    public function getTransactionHistory(Request $request): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $wallet = $this->walletRepo->findForUser($user);

        if (!$wallet) {
            return $this->response->success([
                'transactions' => [],
                'pagination'   => ['total' => 0],
            ]);
        }

        $page     = (int) $request->query->get('page', 1);
        $limit    = (int) $request->query->get('limit', 20);
        $type     = $request->query->get('type');
        $category = $request->query->get('category');
        $status   = $request->query->get('status');

        ['transactions' => $transactions, 'total' => $total] =
            $this->transactionRepo->findPaginatedForWallet(
                $wallet, $page, $limit,
                $type ?: null, $category ?: null, $status ?: null
            );

        return $this->response->success([
            'walletBalance' => (float) $wallet->getBalance(),
            'transactions'  => array_map(fn(Transaction $t) => [
                'id'            => $t->getId(),
                'type'          => $t->getType(),
                'category'      => $t->getCategory(),
                'amount'        => (float) $t->getAmount(),
                'status'        => $t->getStatus(),
                'paymentMethod' => $t->getPaymentMethod(),
                'mpesaRef'      => $t->getMpesaRef(),
                'referenceId'   => $t->getReferenceId(),
                'referenceType' => $t->getReferenceType(),
                'balanceAfter'  => (float) $t->getBalanceAfter(),
                'description'   => $t->getDescription(),
                'transactedAt'  => $t->getTransactedAt()->format(\DateTime::ATOM),
            ], $transactions),
            'pagination' => [
                'total'      => $total,
                'page'       => $page,
                'limit'      => $limit,
                'totalPages' => (int) ceil($total / $limit),
            ],
        ]);
    }

    // ─── GET /api/v1/wallet/transactions/:transactionId ──────────────────────

    #[Route('/transactions/{transactionId}', name: 'transaction_detail', methods: ['GET'])]
    public function getTransactionDetail(string $transactionId): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $wallet = $this->walletRepo->findForUser($user);

        if (!$wallet) {
            return $this->response->error('Wallet not found', 404, 'NOT_FOUND');
        }

        $txn = $this->transactionRepo->findOneBy(['id' => $transactionId, 'wallet' => $wallet]);
        if (!$txn) {
            return $this->response->error('Transaction not found', 404, 'NOT_FOUND');
        }

        // Attach order info if applicable
        $orderInfo = null;
        if ($txn->getReferenceType() === 'Order' && $txn->getReferenceId()) {
            $order = $this->em->getRepository(Order::class)->find($txn->getReferenceId());
            if ($order) {
                $orderInfo = [
                    'orderId'     => $order->getId(),
                    'orderNumber' => $order->getOrderNumber(),
                    'status'      => $order->getStatus(),
                ];
            }
        }

        return $this->response->success([
            'id'            => $txn->getId(),
            'type'          => $txn->getType(),
            'category'      => $txn->getCategory(),
            'amount'        => (float) $txn->getAmount(),
            'status'        => $txn->getStatus(),
            'paymentMethod' => $txn->getPaymentMethod(),
            'mpesaRef'      => $txn->getMpesaRef(),
            'balanceAfter'  => (float) $txn->getBalanceAfter(),
            'description'   => $txn->getDescription(),
            'transactedAt'  => $txn->getTransactedAt()->format(\DateTime::ATOM),
            'order'         => $orderInfo,
        ]);
    }

    // ─── PUT /api/v1/wallet/payout-method ────────────────────────────────────

    #[Route('/payout-method', name: 'payout_method', methods: ['PUT'])]
    public function setPayoutMethod(Request $request): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $data   = $request->toArray();
        $method = $data['payoutMethod'] ?? '';

        if (!in_array($method, ['mpesa', 'bank'])) {
            return $this->response->error('Invalid payout method. Use mpesa or bank.', 400, 'INVALID_PAYOUT_METHOD');
        }

        $wallet = $this->walletService->getOrCreate($user);
        $wallet->setPayoutMethod($method);
        $wallet->setPayoutAccount($data['payoutAccount'] ?? null);
        $this->em->flush();

        return $this->response->success([
            'payoutMethod'  => $wallet->getPayoutMethod(),
            'payoutAccount' => $wallet->getPayoutAccount(),
        ], 'Payout method updated');
    }

    // ─── Private helper ───────────────────────────────────────────────────────

    private function extractMeta(array $items, string $name): mixed
    {
        foreach ($items as $item) {
            if (($item['Name'] ?? '') === $name) {
                return $item['Value'] ?? null;
            }
        }
        return null;
    }
}
