<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\PatientMedication;
use App\Entity\Prescription;
use App\Entity\User;
use App\Repository\PatientMedicationRepository;
use App\Repository\PrescriptionRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * MedicationController — Symfony equivalent of controllers/medsController.js.
 *
 * SYMFONY CONCEPT — Private helper methods replace standalone Node functions:
 * Node had: dosesPerDay(), getSlotsForMed(), timeToSlot(), getTodayLocal()
 * Symfony: these become private methods on the controller class.
 *
 * SYMFONY CONCEPT — EAT timezone handling:
 * Node used a manual EAT_OFFSET_MS trick.
 * PHP handles this cleanly with DateTimeZone: new \DateTime('now', new \DateTimeZone('Africa/Nairobi'))
 */
class MedicationController extends AbstractController
{
    private const SLOT_CONFIG = [
        'Morning'   => ['time' => '08:00 AM', 'order' => 0],
        'Afternoon' => ['time' => '01:00 PM', 'order' => 1],
        'Evening'   => ['time' => '06:00 PM', 'order' => 2],
        'Bedtime'   => ['time' => '09:00 PM', 'order' => 3],
    ];

    private const ALL_SLOTS = ['Morning', 'Afternoon', 'Evening', 'Bedtime'];

    public function __construct(
        private readonly EntityManagerInterface      $em,
        private readonly ApiResponseService          $response,
        private readonly PatientMedicationRepository $medRepo,
        private readonly PrescriptionRepository      $prescriptionRepo,
    ) {}

    // ─── Private Helpers (equivalent to top-level functions in Node) ──────────

    /**
     * Get current datetime in EAT (Africa/Nairobi).
     * Replaces the manual EAT_OFFSET_MS trick in Node.
     */
    private function getEATNow(): \DateTime
    {
        return new \DateTime('now', new \DateTimeZone('Africa/Nairobi'));
    }

    private function getTodayLocal(): string
    {
        return $this->getEATNow()->format('Y-m-d');
    }

    private function currentSlot(): string
    {
        $h = (int) $this->getEATNow()->format('H');
        return match(true) {
            $h >= 5  && $h < 12 => 'Morning',
            $h >= 12 && $h < 17 => 'Afternoon',
            $h >= 17 && $h < 21 => 'Evening',
            default              => 'Bedtime',
        };
    }

    private function timeToSlot(?string $timeStr): string
    {
        if (!$timeStr) return 'Morning';
        $h = (int) explode(':', $timeStr)[0];
        return match(true) {
            $h >= 5  && $h < 12 => 'Morning',
            $h >= 12 && $h < 17 => 'Afternoon',
            $h >= 17 && $h < 21 => 'Evening',
            default              => 'Bedtime',
        };
    }

    private function dosesPerDay(PatientMedication $med): int
    {
        if ($med->getTimesPerDay()) return $med->getTimesPerDay();
        if ($timing = $med->getDosageTiming()) return count($timing);

        $f = strtolower($med->getFrequency() ?? '');
        return match(true) {
            str_contains($f, 'twice daily')                             => 2,
            str_contains($f, 'three times') || str_contains($f, 'thrice') => 3,
            str_contains($f, 'four times')  || str_contains($f, 'every 6') => 4,
            str_contains($f, 'every 8')                                 => 3,
            str_contains($f, 'every 12')                                => 2,
            default                                                      => 1,
        };
    }

    private function getSlotsForMed(PatientMedication $med): array
    {
        if ($timing = $med->getDosageTiming()) {
            return array_unique(array_map([$this, 'timeToSlot'], $timing));
        }
        return array_slice(self::ALL_SLOTS, 0, $this->dosesPerDay($med));
    }

    private function recalcAdherence(PatientMedication $med, array $updatedLog): int
    {
        $today     = $this->getTodayLocal();
        $startDate = $med->getStartDate()?->format('Y-m-d') ?? $today;
        $total     = 0;
        $taken     = 0;

        foreach ($updatedLog as $date => $slots) {
            if ($date >= $startDate && $date <= $today) {
                foreach ($slots as $status) {
                    $total++;
                    if ($status === 'taken') $taken++;
                }
            }
        }

        return $total > 0 ? (int) round(($taken / $total) * 100) : 0;
    }

    // ─── GET /api/v1/meds/dashboard ──────────────────────────────────────────

    #[Route('/meds/dashboard', name: 'meds_dashboard', methods: ['GET'])]
    public function getMedsDashboard(): JsonResponse
    {
        /** @var User $user */
        $user     = $this->getUser();
        $today    = $this->getEATNow();
        $todayStr = $this->getTodayLocal();
        $dayNames = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
        $dayOfWeek= $dayNames[(int) $today->format('w')];

        $activeMeds = $this->medRepo->findActiveTodayForPatient($user, $todayStr);

        // ── Ensure today's log slots exist ───────────────────────────────────
        foreach ($activeMeds as $med) {
            $log = $med->getDailyLog() ?? [];
            if (!isset($log[$todayStr])) {
                $log[$todayStr] = [];
                foreach ($this->getSlotsForMed($med) as $slot) {
                    $log[$todayStr][$slot] = 'pending';
                }
                $med->setDailyLog($log);
                $this->em->flush();
            }
        }

        // ── Slot normalization (same-slot meds must share status) ────────────
        $slotNorm = [];
        foreach ($activeMeds as $med) {
            $log = $med->getDailyLog() ?? [];
            foreach ($this->getSlotsForMed($med) as $slot) {
                $key    = "{$todayStr}_{$slot}";
                $status = $log[$todayStr][$slot] ?? 'pending';
                if (!isset($slotNorm[$key])) $slotNorm[$key] = [];
                if ($status === 'taken')   $slotNorm[$key]['hasTaken']   = true;
                if ($status === 'skipped') $slotNorm[$key]['hasSkipped'] = true;
                $slotNorm[$key][$med->getId()] = $status;
            }
        }

        foreach ($activeMeds as $med) {
            $log         = $med->getDailyLog() ?? [];
            $needsUpdate = false;
            foreach ($this->getSlotsForMed($med) as $slot) {
                $key  = "{$todayStr}_{$slot}";
                $data = $slotNorm[$key] ?? [];
                $new  = 'pending';
                if ($data['hasTaken']   ?? false) $new = 'taken';
                elseif ($data['hasSkipped'] ?? false) $new = 'skipped';
                if (($log[$todayStr][$slot] ?? 'pending') !== $new) {
                    $log[$todayStr][$slot] = $new;
                    $needsUpdate = true;
                }
            }
            if ($needsUpdate) { $med->setDailyLog($log); $this->em->flush(); }
        }

        // ── Build slot map ───────────────────────────────────────────────────
        $slotMap = [];
        foreach ($activeMeds as $med) {
            $log    = $med->getDailyLog() ?? [];
            $today_ = $log[$todayStr] ?? [];
            foreach ($this->getSlotsForMed($med) as $slot) {
                if (!isset($slotMap[$slot])) $slotMap[$slot] = ['meds' => [], 'allTaken' => true, 'anySkipped' => false];
                $doseStatus = $today_[$slot] ?? 'pending';
                $slotMap[$slot]['meds'][] = ['med' => $med, 'doseStatus' => $doseStatus];
                if ($doseStatus !== 'taken')   $slotMap[$slot]['allTaken']   = false;
                if ($doseStatus === 'skipped') $slotMap[$slot]['anySkipped'] = true;
            }
        }

        // ── Adherence (dose-level) ───────────────────────────────────────────
        $totalDoses = 0; $takenDoses = 0;
        foreach ($activeMeds as $med) {
            $log       = $med->getDailyLog() ?? [];
            $startDate = $med->getStartDate()?->format('Y-m-d') ?? $todayStr;
            foreach ($log as $date => $slots) {
                if ($date >= $startDate && $date <= $todayStr) {
                    foreach ($slots as $s) { $totalDoses++; if ($s === 'taken') $takenDoses++; }
                }
            }
        }
        $doseAdherencePct = $totalDoses > 0 ? (int) round(($takenDoses / $totalDoses) * 100) : 0;

        // ── Slot-level adherence ─────────────────────────────────────────────
        $slotCompletion = [];
        foreach ($activeMeds as $med) {
            $log       = $med->getDailyLog() ?? [];
            $startDate = $med->getStartDate()?->format('Y-m-d') ?? $todayStr;
            foreach ($log as $date => $daySlots) {
                if ($date >= $startDate && $date <= $todayStr) {
                    foreach ($this->getSlotsForMed($med) as $slot) {
                        $k = "{$date}_{$slot}";
                        if (!isset($slotCompletion[$k])) $slotCompletion[$k] = ['total' => 0, 'taken' => 0];
                        $slotCompletion[$k]['total']++;
                        if (($daySlots[$slot] ?? '') === 'taken') $slotCompletion[$k]['taken']++;
                    }
                }
            }
        }
        $totalSlots = count($slotCompletion);
        $completedSlots = count(array_filter($slotCompletion, fn($s) => $s['taken'] === $s['total']));
        $slotAdherencePct = $totalSlots > 0 ? (int) round(($completedSlots / $totalSlots) * 100) : 0;

        // ── Low-stock alerts ─────────────────────────────────────────────────
        $alerts = [];
        foreach ($activeMeds as $med) {
            $daily     = $this->dosesPerDay($med);
            $remaining = $med->getQuantityRemaining() ?? 0;
            $daysLeft  = $daily > 0 ? (int) floor($remaining / $daily) : null;
            if ($daysLeft !== null && $daysLeft <= 3) {
                $alerts[] = ['type' => 'low_stock', 'name' => $med->getDrugName(), 'days_left' => $daysLeft];
            }
        }

        // ── Days remaining on treatment ──────────────────────────────────────
        $daysRemaining = null; $daysDuration = null;
        $withEnd = array_filter($activeMeds, fn($m) => $m->getEndDate() !== null);
        if ($withEnd) {
            usort($withEnd, fn($a, $b) => $b->getEndDate() <=> $a->getEndDate());
            $furthest      = $withEnd[0];
            $daysRemaining = max(0, (int) ceil(($furthest->getEndDate()->getTimestamp() - $today->getTimestamp()) / 86400));
            $daysDuration  = $furthest->getDurationDays();
        }

        // ── Build time_slots ─────────────────────────────────────────────────
        $nowSlot   = $this->currentSlot();
        $timeSlots = [];

        foreach (array_keys(self::SLOT_CONFIG) as $slotName) {
            if (!isset($slotMap[$slotName])) continue;
            $entry     = $slotMap[$slotName];
            $slotId    = strtolower($slotName) . '_' . str_replace('-', '', $todayStr);
            $slotStatus = 'upcoming';

            if ($entry['allTaken']) {
                $slotStatus = 'taken';
            } elseif ($slotName === $nowSlot) {
                $slotStatus = 'now';
            } elseif (self::SLOT_CONFIG[$slotName]['order'] < self::SLOT_CONFIG[$nowSlot]['order']) {
                $slotStatus = $entry['anySkipped'] ? 'skipped' : 'upcoming';
            }

            $timeSlots[] = [
                'slot_id'        => $slotId,
                'slot_name'      => $slotName,
                'scheduled_time' => self::SLOT_CONFIG[$slotName]['time'],
                'slot_status'    => $slotStatus,
                'medications'    => array_map(fn($item) => [
                    'medication_id' => $item['med']->getId(),
                    'name'          => $item['med']->getDrugName(),
                    'dosage'        => $item['med']->getDosage(),
                    'dosage_form'   => $item['med']->getDosageForm(),
                    'instructions'  => $item['med']->getInstructions(),
                    'dose_status'   => $item['doseStatus'],
                ], $entry['meds']),
            ];
        }

        return $this->response->success([
            'user_metadata' => [
                'user_name'                              => explode(' ', $user->getFullName())[0],
                'today_date'                             => $todayStr,
                'day_of_week'                            => $dayOfWeek,
                'days_remaining_to_take_medication'      => $daysRemaining,
                'days_total_duration_to_take_medication' => $daysDuration,
            ],
            'adherence_summary' => [
                'dose_adherence' => [
                    'percentage'  => $doseAdherencePct,
                    'doses_taken' => $takenDoses,
                    'total_doses' => $totalDoses,
                ],
                'slot_adherence' => [
                    'percentage'       => $slotAdherencePct,
                    'slots_completed'  => $completedSlots,
                    'total_slots'      => $totalSlots,
                ],
            ],
            'alerts'     => $alerts,
            'time_slots' => $timeSlots,
        ]);
    }

    // ─── PATCH /api/v1/meds/schedule/slot-update ─────────────────────────────

    #[Route('/meds/schedule/slot-update', name: 'meds_slot_update', methods: ['PATCH'])]
    public function bulkSlotUpdate(Request $request): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $data   = $request->toArray();
        $slotId = $data['slot_id'] ?? null;
        $status = $data['status'] ?? null;

        if (!$slotId || !$status) {
            return $this->response->error('slot_id and status are required', 400, 'MISSING_FIELDS');
        }

        if (!in_array($status, ['taken', 'skipped', 'snoozed', 'pending'])) {
            return $this->response->error('status must be taken, skipped, snoozed, or pending', 400, 'INVALID_STATUS');
        }

        // Parse slot_id like "morning_20260405"
        if (!preg_match('/^([a-z]+)_(\d{4})(\d{2})(\d{2})$/i', $slotId, $parts)) {
            return $this->response->error('Invalid slot_id. Expected e.g. morning_20260405', 400, 'INVALID_SLOT_ID');
        }

        $slotName      = ucfirst(strtolower($parts[1]));
        $scheduledDate = "{$parts[2]}-{$parts[3]}-{$parts[4]}";
        $actionTs      = new \DateTime();

        $meds      = $this->medRepo->findActiveForPatient($user);
        $medsInSlot = array_filter($meds, fn($m) => in_array($slotName, $this->getSlotsForMed($m)));

        if (!$medsInSlot) {
            return $this->response->error("No medications found for slot {$slotId}", 404, 'SLOT_NOT_FOUND');
        }

        $results = [];
        foreach ($medsInSlot as $med) {
            $log = $med->getDailyLog() ?? [];
            if (!isset($log[$scheduledDate])) $log[$scheduledDate] = [];
            $log[$scheduledDate][$slotName] = $status;

            $updates = ['dailyLog' => $log, 'adherencePercentage' => $this->recalcAdherence($med, $log)];

            if ($status === 'taken') {
                $med->setLastTakenAt($actionTs);
                $med->setQuantityRemaining(max(0, ($med->getQuantityRemaining() ?? 0) - 1));
            }

            $med->setDailyLog($log);
            $med->setAdherencePercentage($updates['adherencePercentage']);
            if ($status === 'taken') { $med->setLastTakenAt($actionTs); }

            $results[] = ['id' => $med->getId(), 'name' => $med->getDrugName(), 'status' => $status];
        }

        $this->em->flush();

        return $this->response->success([
            'slot_id'              => $slotId,
            'updated_status'       => $status,
            'medications_updated'  => count($medsInSlot),
            'update_details'       => $results,
            'last_updated'         => $actionTs->format(\DateTime::ATOM),
        ], "All " . strtolower($slotName) . " medications marked as {$status}");
    }

    // ─── GET /api/v1/meds/inventory ──────────────────────────────────────────

    #[Route('/meds/inventory', name: 'meds_inventory', methods: ['GET'])]
    public function getInventory(): JsonResponse
    {
        /** @var User $user */
        $user    = $this->getUser();
        $todayStr= $this->getTodayLocal();
        $meds    = $this->medRepo->findActiveTodayForPatient($user, $todayStr);

        $inventory = array_map(function (PatientMedication $med) {
            $pillsPerDay = $this->dosesPerDay($med);
            $remaining   = $med->getQuantityRemaining() ?? 0;
            $daysLeft    = $pillsPerDay > 0 ? (int) floor($remaining / $pillsPerDay) : null;
            $refillsLeft = $med->getRefillsAllowed() !== null
                ? $med->getRefillsAllowed() - ($med->getRefillsUsed() ?? 0)
                : null;

            return [
                'medication_id'     => $med->getId(),
                'name'              => $med->getDrugName(),
                'dosage'            => $med->getDosage(),
                'dosage_form'       => $med->getDosageForm(),
                'stock_remaining'   => $remaining,
                'pills_per_day'     => $pillsPerDay,
                'days_left'         => $daysLeft,
                'is_low_stock'      => $daysLeft !== null && $daysLeft <= 3,
                'next_refill_date'  => $med->getNextRefillDate()?->format('Y-m-d'),
                'is_chronic'        => $med->isChronic(),
                'prescription_id'   => $med->getPrescription()?->getId(),
                'refills_remaining' => $refillsLeft,
                'unit'              => 'pills',
            ];
        }, $meds);

        return $this->response->success([
            'inventory' => $inventory,
            'summary'   => [
                'total'        => count($inventory),
                'low_stock'    => count(array_filter($inventory, fn($i) => $i['is_low_stock'])),
                'needs_refill' => count(array_filter($inventory, fn($i) => $i['days_left'] !== null && $i['days_left'] <= 5)),
            ],
        ]);
    }

    // ─── POST /api/v1/meds/inventory/refill ──────────────────────────────────

    #[Route('/meds/inventory/refill', name: 'meds_refill', methods: ['POST'])]
    public function triggerRefill(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();
        $medId= $data['medication_id'] ?? null;

        if (!$medId) return $this->response->error('medication_id is required', 400, 'MISSING_FIELD');

        $med = $this->medRepo->findOneBy(['id' => $medId, 'patient' => $user, 'status' => 'active']);
        if (!$med) return $this->response->error('Medication not found or inactive', 404, 'NOT_FOUND');

        if ($med->getRefillsAllowed() !== null && $med->getRefillsAllowed() > 0
            && ($med->getRefillsUsed() ?? 0) >= $med->getRefillsAllowed()) {
            return $this->response->error('No refills remaining for this medication', 400, 'NO_REFILLS_LEFT');
        }

        if ($prescription = $med->getPrescription()) {
            $order = new Order();
            $order->setPatient($user);
            $order->setOrderNumber('ORD-' . time() . '-' . substr($medId, 0, 4));
            $order->setStatus('pending');
            $order->setPaymentStatus('unpaid');
            $order->setPaymentMethod($data['payment_method'] ?? 'mpesa');
            $this->em->persist($order);

            $newRefillsUsed = ($med->getRefillsUsed() ?? 0) + 1;
            $med->setRefillsUsed($newRefillsUsed);
            $med->setQuantityRemaining($med->getQuantityDispensed() ?? $med->getQuantityRemaining());
            $this->em->flush();

            return $this->response->success([
                'medication_id'    => $medId,
                'drug_name'        => $med->getDrugName(),
                'order_id'         => $order->getId(),
                'order_number'     => $order->getOrderNumber(),
                'status'           => $order->getStatus(),
                'refills_remaining'=> $med->getRefillsAllowed() ? $med->getRefillsAllowed() - $newRefillsUsed : null,
            ], "Refill for {$med->getDrugName()} submitted", 201);
        }

        return $this->response->success([
            'medication_id' => $medId,
            'drug_name'     => $med->getDrugName(),
            'action'        => 'visit_pharmacy',
            'message'       => "{$med->getDrugName()} is over-the-counter. Visit a nearby pharmacy to refill.",
        ]);
    }

    // ─── POST /api/v1/meds/inventory/refill-bulk ─────────────────────────────

    #[Route('/meds/inventory/refill-bulk', name: 'meds_refill_bulk', methods: ['POST'])]
    public function bulkRefill(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();
        $ids  = $data['medication_ids'] ?? [];

        if (!$ids) return $this->response->error('medication_ids array is required', 400, 'MISSING_FIELD');

        $results = []; $errors = [];

        foreach ($ids as $medId) {
            $med = $this->medRepo->findOneBy(['id' => $medId, 'patient' => $user, 'status' => 'active']);

            if (!$med) { $errors[] = ['medication_id' => $medId, 'error' => 'Not found or inactive']; continue; }

            if ($med->getRefillsAllowed() !== null && ($med->getRefillsUsed() ?? 0) >= $med->getRefillsAllowed()) {
                $errors[] = ['medication_id' => $medId, 'drug_name' => $med->getDrugName(), 'error' => 'No refills remaining'];
                continue;
            }

            if ($med->getPrescription()) {
                $order = new Order();
                $order->setPatient($user);
                $order->setOrderNumber('ORD-' . time() . '-' . substr($medId, 0, 4));
                $order->setStatus('pending');
                $order->setPaymentStatus('unpaid');
                $this->em->persist($order);
                $med->setRefillsUsed(($med->getRefillsUsed() ?? 0) + 1);
                $results[] = ['medication_id' => $medId, 'drug_name' => $med->getDrugName(), 'order_number' => $order->getOrderNumber()];
            } else {
                $results[] = ['medication_id' => $medId, 'drug_name' => $med->getDrugName(), 'action' => 'visit_pharmacy'];
            }
        }

        $this->em->flush();

        return $this->response->success([
            'summary'        => ['total_requested' => count($ids), 'successful' => count($results), 'failed' => count($errors)],
            'results'        => $results,
            'errors'         => $errors ?: null,
        ], count($results) . ' of ' . count($ids) . ' medications processed');
    }

    // ─── GET /api/v1/meds/prescriptions ──────────────────────────────────────

    #[Route('/meds/prescriptions', name: 'meds_prescriptions', methods: ['GET'])]
    public function getMyPrescriptions(): JsonResponse
    {
        /** @var User $user */
        $user          = $this->getUser();
        $prescriptions = $this->prescriptionRepo->findForPatient($user);
        $todayStr      = $this->getTodayLocal();

        $formatted = array_map(fn(Prescription $p) => $this->formatPrescription($p, $todayStr), $prescriptions);

        return $this->response->success([
            'prescriptions' => $formatted,
            'summary' => [
                'total'     => count($formatted),
                'pending'   => count(array_filter($formatted, fn($p) => $p['status'] === 'pending')),
                'dispensed' => count(array_filter($formatted, fn($p) => $p['status'] === 'dispensed')),
                'delivered' => count(array_filter($formatted, fn($p) => $p['status'] === 'delivered')),
                'expired'   => count(array_filter($formatted, fn($p) => $p['is_expired'])),
                'refillable'=> count(array_filter($formatted, fn($p) => $p['is_refillable'])),
            ],
        ]);
    }

    // ─── GET /api/v1/meds/prescriptions/latest ───────────────────────────────

    #[Route('/meds/prescriptions/latest', name: 'meds_prescriptions_latest', methods: ['GET'])]
    public function getLatestPrescription(): JsonResponse
    {
        /** @var User $user */
        $user         = $this->getUser();
        $prescription = $this->prescriptionRepo->findLatestForPatient($user);

        if (!$prescription) {
            return $this->response->error('No prescriptions found', 404, 'NO_PRESCRIPTIONS');
        }

        return $this->response->success([
            'prescription' => $this->formatPrescription($prescription, $this->getTodayLocal()),
        ]);
    }

    // ─── GET /api/v1/meds/prescriptions/refillable ───────────────────────────

    #[Route('/meds/prescriptions/refillable', name: 'meds_prescriptions_refillable', methods: ['GET'])]
    public function getRefillablePrescriptions(): JsonResponse
    {
        /** @var User $user */
        $user          = $this->getUser();
        $prescriptions = $this->prescriptionRepo->findRefillable($user);
        $todayStr      = $this->getTodayLocal();

        $formatted = array_map(fn(Prescription $p) => $this->formatPrescription($p, $todayStr), $prescriptions);

        return $this->response->success([
            'prescriptions' => $formatted,
            'summary'       => [
                'total'        => count($formatted),
                'total_amount' => array_sum(array_column($formatted, 'total_amount')),
            ],
        ]);
    }

    // ─── POST /api/v1/meds/order/create ──────────────────────────────────────

    #[Route('/meds/order/create', name: 'meds_order_create', methods: ['POST'])]
    public function createOrderFromPrescription(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();
        $prescriptionId = $data['prescription_id'] ?? null;

        if (!$prescriptionId) return $this->response->error('prescription_id is required', 400, 'MISSING_FIELD');

        $this->em->beginTransaction();
        try {
            $prescription = $this->prescriptionRepo->findOneBy(['id' => $prescriptionId, 'patient' => $user]);
            if (!$prescription) {
                $this->em->rollback();
                return $this->response->error('Prescription not found', 404, 'NOT_FOUND');
            }

            if ($prescription->isExpired()) {
                $this->em->rollback();
                return $this->response->error('Prescription has expired', 400, 'PRESCRIPTION_EXPIRED');
            }

            $items       = $prescription->getItems() ?? [];
            $totalAmount = array_reduce($items, fn($sum, $item) => $sum + (($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)), 0);

            $order = new Order();
            $order->setPatient($user);
            $order->setOrderNumber('ORD-' . time() . '-' . substr($prescriptionId, 0, 4));
            $order->setStatus('pending');
            $order->setPaymentStatus('unpaid');
            $order->setTotalAmount((string) $totalAmount);
            $order->setPaymentMethod($data['payment_method'] ?? 'mpesa');
            $order->setPatientAddress($data['patient_address'] ?? $user->getAddress());
            $this->em->persist($order);

            $prescription->setStatus('pending');
            $this->em->flush();
            $this->em->commit();

            return $this->response->success([
                'order_id'              => $order->getId(),
                'order_number'          => $order->getOrderNumber(),
                'prescription_number'   => $prescription->getPrescriptionNumber(),
                'total_amount'          => $totalAmount,
                'status'                => $order->getStatus(),
                'payment_status'        => $order->getPaymentStatus(),
                'message'               => 'Order created successfully. Proceed to payment.',
            ], 'Order created successfully', 201);

        } catch (\Throwable $e) {
            $this->em->rollback();
            return $this->response->error($e->getMessage(), 500, 'CREATE_ORDER_ERROR');
        }
    }

    // ─── GET /api/v1/meds/search ─────────────────────────────────────────────

    #[Route('/meds/search', name: 'meds_search', methods: ['GET'])]
    public function searchMedicines(Request $request): JsonResponse
    {
        /** @var User $user */
        $user    = $this->getUser();
        $q       = $request->query->get('q');
        $todayStr= $this->getTodayLocal();

        $meds = $this->medRepo->searchActiveForPatient($user, $todayStr, $q);

        return $this->response->success([
            'query'   => $q,
            'results' => array_map(fn(PatientMedication $m) => [
                'medication_id' => $m->getId(),
                'drug_name'     => $m->getDrugName(),
                'dosage'        => $m->getDosage(),
                'dosage_form'   => $m->getDosageForm(),
                'frequency'     => $m->getFrequency(),
                'stock'         => $m->getQuantityRemaining(),
            ], $meds),
        ]);
    }

    // ─── Private helper ───────────────────────────────────────────────────────

    private function formatPrescription(Prescription $p, string $todayStr): array
    {
        return [
            'id'                   => $p->getId(),
            'prescription_number'  => $p->getPrescriptionNumber(),
            'issue_date'           => $p->getIssueDate()->format('Y-m-d'),
            'expiry_date'          => $p->getExpiryDate()?->format('Y-m-d'),
            'diagnosis'            => $p->getDiagnosis(),
            'doctor_name'          => $p->getDoctor()?->getFullName(),
            'doctor_specialization'=> $p->getDoctor()?->getSpecialty(),
            'status'               => $p->getStatus(),
            'items'                => $p->getItems() ?? [],
            'total_amount'         => 0,
            'is_refillable'        => $p->isRefillable(),
            'is_expired'           => $p->isExpired(),
        ];
    }
}
