<?php

namespace App\Service;

use App\Entity\PatientMedication;

/**
 * MedicationHelperService — Symfony equivalent of the helper functions
 * at the top of medsController.js (timeToSlot, dosesPerDay, getSlotsForMed,
 * recalcAdherence, getEATDate, etc.)
 *
 * SYMFONY CONCEPT — Extracting pure logic into a Service:
 * In Node, these were plain functions in the controller file.
 * In Symfony we extract them into a dedicated service so they can be
 * reused across multiple controllers (MedicationController uses them all).
 * No DB dependency — just pure calculation logic.
 */
class MedicationHelperService
{
    public const SLOT_CONFIG = [
        'Morning'   => ['time' => '08:00 AM', 'order' => 0],
        'Afternoon' => ['time' => '01:00 PM', 'order' => 1],
        'Evening'   => ['time' => '06:00 PM', 'order' => 2],
        'Bedtime'   => ['time' => '09:00 PM', 'order' => 3],
    ];

    public const ALL_SLOTS = ['Morning', 'Afternoon', 'Evening', 'Bedtime'];

    /**
     * Get current date as YYYY-MM-DD in East Africa Time (UTC+3).
     * Equivalent to getTodayLocal() in medsController.js.
     */
    public function getTodayEat(): string
    {
        return (new \DateTime('now', new \DateTimeZone('Africa/Nairobi')))->format('Y-m-d');
    }

    /**
     * Get current slot name based on EAT hour.
     * Equivalent to currentSlot() in medsController.js.
     */
    public function getCurrentSlot(): string
    {
        $hour = (int) (new \DateTime('now', new \DateTimeZone('Africa/Nairobi')))->format('H');
        return match(true) {
            $hour >= 5  && $hour < 12 => 'Morning',
            $hour >= 12 && $hour < 17 => 'Afternoon',
            $hour >= 17 && $hour < 21 => 'Evening',
            default                    => 'Bedtime',
        };
    }

    /**
     * Map a time string to a slot name.
     * Equivalent to timeToSlot() in medsController.js.
     */
    public function timeToSlot(string $timeStr): string
    {
        $h = (int) explode(':', $timeStr)[0];
        return match(true) {
            $h >= 5  && $h < 12 => 'Morning',
            $h >= 12 && $h < 17 => 'Afternoon',
            $h >= 17 && $h < 21 => 'Evening',
            default              => 'Bedtime',
        };
    }

    /**
     * Determine how many doses per day a medication requires.
     * Equivalent to dosesPerDay() in medsController.js.
     */
    public function dosesPerDay(PatientMedication $med): int
    {
        if ($med->getTimesPerDay()) {
            return $med->getTimesPerDay();
        }
        if ($timing = $med->getDosageTiming()) {
            return count($timing);
        }
        $f = strtolower($med->getFrequency() ?? '');
        return match(true) {
            str_contains($f, 'twice daily')                         => 2,
            str_contains($f, 'three times') || str_contains($f, 'thrice') => 3,
            str_contains($f, 'four times')                          => 4,
            str_contains($f, 'every 6')                             => 4,
            str_contains($f, 'every 8')                             => 3,
            str_contains($f, 'every 12')                            => 2,
            default                                                  => 1,
        };
    }

    /**
     * Get slot names for a medication based on dosage_timing or dosesPerDay.
     * Equivalent to getSlotsForMed() in medsController.js.
     *
     * @return string[]
     */
    public function getSlotsForMed(PatientMedication $med): array
    {
        if ($timing = $med->getDosageTiming()) {
            return array_values(array_unique(array_map([$this, 'timeToSlot'], $timing)));
        }
        return array_slice(self::ALL_SLOTS, 0, $this->dosesPerDay($med));
    }

    /**
     * Recalculate adherence percentage from daily_log.
     * Equivalent to recalcAdherence() in medsController.js.
     */
    public function recalcAdherence(PatientMedication $med, array $updatedLog): int
    {
        $today     = $this->getTodayEat();
        $startDate = $med->getStartDate()?->format('Y-m-d') ?? $today;

        $totalExpected = 0;
        $totalTaken    = 0;

        foreach ($updatedLog as $date => $slots) {
            if ($date >= $startDate && $date <= $today) {
                foreach ($slots as $slotStatus) {
                    $totalExpected++;
                    if ($slotStatus === 'taken') $totalTaken++;
                }
            }
        }

        return $totalExpected > 0 ? (int) round(($totalTaken / $totalExpected) * 100) : 0;
    }

    /**
     * Parse slot_id string into slot name + date.
     * e.g. "morning_20260524" → ['Morning', '2026-05-24']
     *
     * @return array{slotName: string, date: string}|null
     */
    public function parseSlotId(string $slotId): ?array
    {
        if (!preg_match('/^([a-z]+)_(\d{4})(\d{2})(\d{2})$/i', $slotId, $parts)) {
            return null;
        }
        return [
            'slotName' => ucfirst(strtolower($parts[1])),
            'date'     => "{$parts[2]}-{$parts[3]}-{$parts[4]}",
        ];
    }
}
