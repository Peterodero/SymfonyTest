<?php

namespace App\Controller;

use App\Entity\Appointment;
use App\Entity\AppointmentSlot;
use App\Entity\Transaction;
use App\Entity\User;
use App\Repository\AppointmentRepository;
use App\Repository\AppointmentSlotRepository;
use App\Repository\UserRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * SpecialistController — Symfony equivalent of controllers/specialistController.js.
 * Handles both /doctors and /appointments routes.
 *
 * SYMFONY CONCEPT — Transactions:
 * Doctrine uses EntityManager for transactions.
 * $em->wrapInTransaction(fn() => ...) is the clean way.
 * For manual control: $em->beginTransaction() / commit() / rollback()
 * — exactly like sequelize.transaction() in the Node app.
 *
 * SYMFONY CONCEPT — QueryBuilder LIKE search:
 * $qb->where('u.fullName LIKE :q')->setParameter('q', '%'.$q.'%')
 * replaces Sequelize's: { [Op.like]: `%${q}%` }
 */
class SpecialistController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface   $em,
        private readonly ApiResponseService       $response,
        private readonly UserRepository           $userRepo,
        private readonly AppointmentRepository    $appointmentRepo,
        private readonly AppointmentSlotRepository $slotRepo,
    ) {}

    // ─── Helper: normalize time to HH:MM:SS ──────────────────────────────────
    // Mirrors normalizeTime() in the Node app.

    private function normalizeTime(string $raw): string
    {
        $cleaned = str_replace('.', ':', $raw);
        $parts   = explode(':', $cleaned);
        $h = str_pad($parts[0] ?? '0', 2, '0', STR_PAD_LEFT);
        $m = str_pad($parts[1] ?? '00', 2, '0', STR_PAD_LEFT);
        $s = str_pad($parts[2] ?? '00', 2, '0', STR_PAD_LEFT);
        return "{$h}:{$m}:{$s}";
    }

    // ─── GET /api/v1/doctors ─────────────────────────────────────────────────

    #[Route('/doctors', name: 'specialists_list', methods: ['GET'])]
    public function getSpecialists(Request $request): JsonResponse
    {
        $specialty = $request->query->get('specialty');
        $page      = (int) $request->query->get('page', 1);
        $limit     = (int) $request->query->get('limit', 20);

        $qb = $this->userRepo->createQueryBuilder('u')
            ->where('u.role = :role')
            ->andWhere('u.isActive = true')
            ->andWhere('u.accountStatus = :status')
            ->setParameter('role', 'doctor')
            ->setParameter('status', 'active');

        if ($specialty) {
            // LIKE search — equivalent to { [Op.like]: `%${specialty}%` }
            $qb->andWhere('u.specialty LIKE :specialty')
               ->setParameter('specialty', '%' . $specialty . '%');
        }

        $total = (clone $qb)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();

        $doctors = $qb
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $this->response->success([
            'specialists' => array_map(fn(User $d) => $this->doctorSummary($d), $doctors),
            'filters'     => ['specialties' => ['Cardiology', 'Dentist', 'General', 'Neurologist', 'Optician']],
            'pagination'  => ['total' => (int) $total, 'page' => $page, 'limit' => $limit, 'totalPages' => (int) ceil($total / $limit)],
        ]);
    }

    // ─── GET /api/v1/doctors/recommended ─────────────────────────────────────

    #[Route('/doctors/recommended', name: 'specialists_recommended', methods: ['GET'])]
    public function getRecommendedSpecialists(): JsonResponse
    {
        $doctors = $this->userRepo->createQueryBuilder('u')
            ->where('u.role = :role')
            ->andWhere('u.isActive = true')
            ->setParameter('role', 'doctor')
            ->orderBy('u.rating', 'DESC')
            ->setMaxResults(5)
            ->getQuery()
            ->getResult();

        return $this->response->success([
            'recommendations' => array_map(fn(User $d) => array_merge(
                $this->doctorSummary($d),
                ['matchReason' => 'Highly rated specialist']
            ), $doctors),
        ]);
    }

    // ─── GET /api/v1/doctors/search?q=... ────────────────────────────────────

    #[Route('/doctors/search', name: 'specialists_search', methods: ['GET'])]
    public function searchSpecialists(Request $request): JsonResponse
    {
        $q = $request->query->get('q');
        if (!$q) {
            return $this->response->error('Search query required', 400, 'MISSING_QUERY');
        }

        // Multi-field LIKE search — equivalent to Sequelize's [Op.or]
        $doctors = $this->userRepo->createQueryBuilder('u')
            ->where('u.role = :role')
            ->andWhere('u.isActive = true')
            ->andWhere('u.fullName LIKE :q OR u.specialty LIKE :q OR u.address LIKE :q')
            ->setParameter('role', 'doctor')
            ->setParameter('q', '%' . $q . '%')
            ->setMaxResults(20)
            ->getQuery()
            ->getResult();

        return $this->response->success([
            'results' => array_map(fn(User $d) => $this->doctorSummary($d), $doctors),
        ]);
    }

    // ─── GET /api/v1/doctors/:id ──────────────────────────────────────────────

    #[Route('/doctors/{id}', name: 'specialist_by_id', methods: ['GET'])]
    public function getSpecialistById(string $id): JsonResponse
    {
        $doctor = $this->userRepo->findOneBy(['id' => $id, 'role' => 'doctor']);
        if (!$doctor) {
            return $this->response->error('Doctor not found', 404, 'NOT_FOUND');
        }

        $today    = (new \DateTime('today'))->format('Y-m-d');
        $tomorrow = (new \DateTime('tomorrow'))->format('Y-m-d');

        $todaySlots    = $this->slotRepo->findAvailableSlots($doctor, $today);
        $tomorrowSlots = $this->slotRepo->findAvailableSlots($doctor, $tomorrow);

        return $this->response->success([
            'id'              => $doctor->getId(),
            'name'            => $doctor->getFullName(),
            'specialty'       => $doctor->getSpecialty(),
            'hospital'        => $doctor->getHospital(),
            'bio'             => $doctor->getBio(),
            'consultationFee' => $doctor->getConsultationFee(),
            'allowVideo'      => $doctor->isAllowVideoConsultations(),
            'allowInPerson'   => $doctor->isAllowInPersonConsultations(),
            'rating'          => $doctor->getRating(),
            'totalReviews'    => $doctor->getTotalReviews(),
            'availableSlots'  => [
                'today'    => array_map(fn(AppointmentSlot $s) => ['id' => $s->getId(), 'time' => $s->getTimeString()], $todaySlots),
                'tomorrow' => array_map(fn(AppointmentSlot $s) => ['id' => $s->getId(), 'time' => $s->getTimeString()], $tomorrowSlots),
            ],
        ]);
    }

    // ─── GET /api/v1/doctors/:doctorId/slots?date=YYYY-MM-DD ─────────────────

    #[Route('/doctors/{doctorId}/slots', name: 'specialist_slots', methods: ['GET'])]
    public function getAvailableSlots(string $doctorId, Request $request): JsonResponse
    {
        $date   = $request->query->get('date') ?? (new \DateTime('today'))->format('Y-m-d');
        $doctor = $this->userRepo->findOneBy(['id' => $doctorId, 'role' => 'doctor']);

        if (!$doctor) {
            return $this->response->error('Doctor not found', 404, 'NOT_FOUND');
        }

        $slots     = $this->slotRepo->findAllSlotsForDoctor($doctor, $date);
        $dateLabel = (new \DateTime($date))->format('l, M j');  // e.g. "Monday, Jun 3"

        return $this->response->success([
            'doctorId' => $doctorId,
            'date'     => $dateLabel,
            'slots'    => array_map(fn(AppointmentSlot $s) => [
                'id'        => $s->getId(),
                'time'      => $s->getTimeString(),
                'available' => $s->isAvailable(),
            ], $slots),
        ]);
    }

    // ─── POST /api/v1/appointments/book ──────────────────────────────────────

    /**
     * Book an appointment with wallet payment.
     *
     * SYMFONY CONCEPT — Manual transaction:
     * $this->em->beginTransaction() starts a DB transaction.
     * $this->em->commit() / rollback() control it.
     * This is equivalent to const t = await sequelize.transaction().
     */
    #[Route('/appointments/book', name: 'appointment_book', methods: ['POST'])]
    public function bookAppointment(Request $request): JsonResponse
    {
        /** @var User $patient */
        $patient = $this->getUser();
        $data    = $request->toArray();

        $doctorId     = $data['doctorId'] ?? null;
        $dateStr      = $data['date'] ?? null;
        $timeRaw      = $data['time'] ?? null;
        $paymentMethod= $data['paymentMethod'] ?? 'wallet';

        if (!$doctorId || !$dateStr || !$timeRaw) {
            return $this->response->error('doctorId, date, and time are required', 400, 'MISSING_FIELDS');
        }

        $normalizedTime = $this->normalizeTime($timeRaw);
        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $normalizedTime)) {
            return $this->response->error("Invalid time format: \"{$timeRaw}\". Use HH:MM e.g. \"09:30\"", 400, 'INVALID_TIME');
        }

        $this->em->beginTransaction();

        try {
            // 1. Verify doctor
            $doctor = $this->userRepo->findOneBy(['id' => $doctorId, 'role' => 'doctor', 'isActive' => true]);
            if (!$doctor) {
                $this->em->rollback();
                return $this->response->error('Doctor not found or unavailable', 404, 'DOCTOR_NOT_FOUND');
            }

            // 2. Check slot availability
            $slot = $this->slotRepo->findSlotByTime($doctor, $dateStr, $normalizedTime);
            if ($slot && !$slot->isAvailable()) {
                $this->em->rollback();
                return $this->response->error('This slot has already been booked. Please choose another time.', 409, 'SLOT_UNAVAILABLE');
            }

            // 3. Check for duplicate booking
            $duplicate = $this->appointmentRepo->findDuplicate($patient, $dateStr, $normalizedTime);
            if ($duplicate) {
                $this->em->rollback();
                return $this->response->error('You already have an appointment at this date and time.', 409, 'DUPLICATE_BOOKING');
            }

            $fee = (float) ($doctor->getConsultationFee() ?? 0);

            // 4. Wallet payment
            $walletTxn = null;
            if ($paymentMethod === 'wallet' && $fee > 0) {
                $wallet = $this->em->getRepository(\App\Entity\Wallet::class)
                    ->findOneBy(['user' => $patient]);

                if (!$wallet || !$wallet->isActive()) {
                    $this->em->rollback();
                    return $this->response->error('Wallet not found. Please set up your wallet first.', 404, 'WALLET_NOT_FOUND');
                }

                if ((float) $wallet->getBalance() < $fee) {
                    $this->em->rollback();
                    $shortfall = number_format($fee - (float) $wallet->getBalance(), 2);
                    return $this->response->error(
                        "Insufficient wallet balance. You need KES {$shortfall} more. Please top up your wallet.",
                        400, 'INSUFFICIENT_BALANCE'
                    );
                }

                $newBalance = (float) $wallet->getBalance() - $fee;
                $wallet->setBalance((string) $newBalance);

                $walletTxn = new Transaction();
                $walletTxn->setWallet($wallet);
                $walletTxn->setUser($patient);
                $walletTxn->setAmount((string) $fee);
                $walletTxn->setType('debit');
                $walletTxn->setCategory('consultation_fee');
                $walletTxn->setStatus('completed');
                $walletTxn->setReferenceType('Appointment');
                $walletTxn->setPaymentMethod('wallet');
                $walletTxn->setBalanceAfter((string) $newBalance);
                $walletTxn->setDescription('Consultation fee — Dr. ' . $doctor->getFullName());
                $this->em->persist($walletTxn);
            }

            // 5. Create appointment
            $appointment = new Appointment();
            $appointment->setDoctor($doctor);
            $appointment->setPatient($patient);
            $appointment->setDate(new \DateTime($dateStr));
            $appointment->setTime(new \DateTime($normalizedTime));
            $appointment->setDuration($doctor->getSlotDuration() ?? 30);
            $appointment->setType($data['type'] ?? Appointment::TYPE_IN_PERSON);
            $appointment->setReason($data['reason'] ?? null);
            $appointment->setPriority($data['priority'] ?? 'normal');
            $appointment->setStatus(Appointment::STATUS_PENDING);
            $appointment->setCharges($fee > 0 ? (string) $fee : null);

            $this->em->persist($appointment);
            $this->em->flush(); // flush to get appointment ID

            // Link transaction to appointment
            if ($walletTxn) {
                $walletTxn->setReferenceId($appointment->getId());
            }

            // 6. Mark / create slot as unavailable
            if ($slot) {
                $slot->setIsAvailable(false);
            } else {
                $newSlot = new AppointmentSlot();
                $newSlot->setDoctor($doctor);
                $newSlot->setDate(new \DateTime($dateStr));
                $newSlot->setTime(new \DateTime($normalizedTime));
                $newSlot->setSlotDuration($doctor->getSlotDuration() ?? 30);
                $newSlot->setIsAvailable(false);
                $this->em->persist($newSlot);
            }

            $this->em->flush();
            $this->em->commit();

            return $this->response->success([
                'appointmentId'     => $appointment->getId(),
                'doctor'            => [
                    'id'       => $doctor->getId(),
                    'name'     => $doctor->getFullName(),
                    'specialty'=> $doctor->getSpecialty(),
                    'hospital' => $doctor->getHospital(),
                ],
                'date'              => $dateStr,
                'time'              => $normalizedTime,
                'type'              => $appointment->getType(),
                'status'            => $appointment->getStatus(),
                'fee'               => $fee,
                'paymentMethod'     => $fee > 0 ? $paymentMethod : 'free',
                'walletTransactionId' => $walletTxn?->getId(),
                'message'           => "Appointment booked with Dr. {$doctor->getFullName()} on {$dateStr} at {$normalizedTime}.",
            ], 'Appointment booked successfully', 201);

        } catch (\Throwable $e) {
            $this->em->rollback();
            return $this->response->error($e->getMessage(), 500, 'BOOK_APPOINTMENT_ERROR');
        }
    }

    // ─── GET /api/v1/appointments ─────────────────────────────────────────────

    #[Route('/appointments', name: 'appointments_list', methods: ['GET'])]
    public function getMyAppointments(Request $request): JsonResponse
    {
        /** @var User $patient */
        $patient = $this->getUser();
        $page    = (int) $request->query->get('page', 1);
        $limit   = (int) $request->query->get('limit', 20);
        $status  = $request->query->get('status');

        ['appointments' => $appointments, 'total' => $total] =
            $this->appointmentRepo->findPaginatedForPatient($patient, $page, $limit, $status ?: null);

        return $this->response->success([
            'appointments' => array_map(fn(Appointment $a) => [
                'id'       => $a->getId(),
                'date'     => $a->getDate()->format('Y-m-d'),
                'time'     => $a->getTimeString(),
                'type'     => $a->getType(),
                'status'   => $a->getStatus(),
                'reason'   => $a->getReason(),
                'priority' => $a->getPriority(),
                'charges'  => $a->getCharges(),
                'doctor'   => [
                    'id'           => $a->getDoctor()->getId(),
                    'name'         => $a->getDoctor()->getFullName(),
                    'specialty'    => $a->getDoctor()->getSpecialty(),
                    'hospital'     => $a->getDoctor()->getHospital(),
                    'profileImage' => $a->getDoctor()->getProfileImageUrl(),
                ],
            ], $appointments),
            'pagination' => [
                'total'      => $total,
                'page'       => $page,
                'limit'      => $limit,
                'totalPages' => (int) ceil($total / $limit),
            ],
        ]);
    }

    // ─── GET /api/v1/appointments/:appointmentId ──────────────────────────────

    #[Route('/appointments/{appointmentId}', name: 'appointment_by_id', methods: ['GET'])]
    public function getAppointmentById(string $appointmentId): JsonResponse
    {
        /** @var User $patient */
        $patient     = $this->getUser();
        $appointment = $this->appointmentRepo->findOneBy(['id' => $appointmentId, 'patient' => $patient]);

        if (!$appointment) {
            return $this->response->error('Appointment not found', 404, 'NOT_FOUND');
        }

        $doc = $appointment->getDoctor();

        return $this->response->success([
            'id'       => $appointment->getId(),
            'date'     => $appointment->getDate()->format('Y-m-d'),
            'time'     => $appointment->getTimeString(),
            'duration' => $appointment->getDuration(),
            'type'     => $appointment->getType(),
            'status'   => $appointment->getStatus(),
            'reason'   => $appointment->getReason(),
            'priority' => $appointment->getPriority(),
            'charges'  => $appointment->getCharges(),
            'doctor'   => [
                'id'           => $doc->getId(),
                'name'         => $doc->getFullName(),
                'specialty'    => $doc->getSpecialty(),
                'hospital'     => $doc->getHospital(),
                'profileImage' => $doc->getProfileImageUrl(),
                'phone'        => $doc->getPhoneNumber(),
            ],
        ]);
    }

    // ─── DELETE /api/v1/appointments/:appointmentId/cancel ───────────────────

    #[Route('/appointments/{appointmentId}/cancel', name: 'appointment_cancel', methods: ['DELETE'])]
    public function cancelAppointment(string $appointmentId): JsonResponse
    {
        /** @var User $patient */
        $patient = $this->getUser();

        $this->em->beginTransaction();

        try {
            $appointment = $this->appointmentRepo->findOneBy(['id' => $appointmentId, 'patient' => $patient]);

            if (!$appointment) {
                $this->em->rollback();
                return $this->response->error('Appointment not found', 404, 'NOT_FOUND');
            }

            if (in_array($appointment->getStatus(), [Appointment::STATUS_COMPLETED, Appointment::STATUS_CANCELLED])) {
                $this->em->rollback();
                return $this->response->error(
                    "Cannot cancel an appointment that is already {$appointment->getStatus()}",
                    400, 'INVALID_STATUS'
                );
            }

            $appointment->setStatus(Appointment::STATUS_CANCELLED);

            // Reopen the slot
            $slot = $this->slotRepo->findSlotByTime(
                $appointment->getDoctor(),
                $appointment->getDate()->format('Y-m-d'),
                $appointment->getTimeString()
            );
            if ($slot) {
                $slot->setIsAvailable(true);
            }

            // Refund wallet if fee was paid
            $refunded = false;
            $charges  = (float) ($appointment->getCharges() ?? 0);

            if ($charges > 0) {
                $wallet = $this->em->getRepository(\App\Entity\Wallet::class)
                    ->findOneBy(['user' => $patient]);

                if ($wallet) {
                    $newBalance = (float) $wallet->getBalance() + $charges;
                    $wallet->setBalance((string) $newBalance);

                    $refundTxn = new Transaction();
                    $refundTxn->setWallet($wallet);
                    $refundTxn->setUser($patient);
                    $refundTxn->setAmount((string) $charges);
                    $refundTxn->setType('credit');
                    $refundTxn->setCategory('refund');
                    $refundTxn->setStatus('completed');
                    $refundTxn->setReferenceId($appointment->getId());
                    $refundTxn->setReferenceType('Appointment');
                    $refundTxn->setPaymentMethod('wallet');
                    $refundTxn->setBalanceAfter((string) $newBalance);
                    $refundTxn->setDescription('Refund — cancelled appointment');
                    $this->em->persist($refundTxn);

                    $refunded = true;
                }
            }

            $this->em->flush();
            $this->em->commit();

            return $this->response->success([
                'appointmentId' => $appointment->getId(),
                'status'        => 'cancelled',
                'refunded'      => $refunded,
                'refundAmount'  => $charges,
            ], 'Appointment cancelled successfully');

        } catch (\Throwable $e) {
            $this->em->rollback();
            return $this->response->error($e->getMessage(), 500, 'CANCEL_APPOINTMENT_ERROR');
        }
    }

    // ─── Private helper ───────────────────────────────────────────────────────

    private function doctorSummary(User $d): array
    {
        return [
            'id'              => $d->getId(),
            'name'            => $d->getFullName(),
            'specialty'       => $d->getSpecialty(),
            'hospital'        => $d->getHospital(),
            'rating'          => $d->getRating(),
            'consultationFee' => $d->getConsultationFee(),
            'allowVideo'      => $d->isAllowVideoConsultations(),
            'allowInPerson'   => $d->isAllowInPersonConsultations(),
        ];
    }
}
