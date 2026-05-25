<?php

namespace App\Controller;

use App\Entity\MedicalRecord;
use App\Entity\Vital;
use App\Repository\AppointmentRepository;
use App\Repository\MedicalRecordRepository;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use App\Repository\VitalRepository;
use App\Service\ApiResponseService;
use App\Service\CloudinaryService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use App\Entity\User;

/**
 * PatientController — Symfony equivalent of controllers/patientController.js
 *
 * SYMFONY CONCEPT — $this->getUser():
 * In authenticated routes, Symfony's security system already loaded the User
 * from the database using the JWT. $this->getUser() returns it directly —
 * equivalent to req.user in the Node app (set by the auth middleware).
 *
 * SYMFONY CONCEPT — No manual $em->persist() for updates:
 * When you fetch an entity from Doctrine and change its properties, calling
 * $em->flush() is enough to persist the changes. No need to re-persist.
 * (Doctrine tracks all "managed" entities automatically — this is called
 * the Unit of Work pattern.)
 */
#[Route('/patient', name: 'patient_')]
class PatientController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface  $em,
        private readonly ApiResponseService      $response,
        private readonly VitalRepository         $vitalRepo,
        private readonly MedicalRecordRepository $medicalRecordRepo,
        private readonly AppointmentRepository   $appointmentRepo,
        private readonly ?CloudinaryService      $cloudinary = null,
    ) {}

    // ─── GET /api/v1/patient/dashboard ───────────────────────────────────────

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function getDashboard(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $hour     = (int) (new \DateTime())->format('H');
        $greeting = match(true) {
            $hour < 12  => 'Good Morning',
            $hour < 17  => 'Good Afternoon',
            default     => 'Good Evening',
        };

        // Unread notifications count
        $unreadCount = $this->em->getRepository(\App\Entity\Notification::class)
            ->count(['user' => $user, 'isRead' => false]);

        // Next upcoming appointment
        $upcoming        = $this->appointmentRepo->findNextUpcoming($user);
        $appointmentData = null;

        if ($upcoming) {
            $tomorrow  = new \DateTime('tomorrow');
            $apptDate  = $upcoming->getDate();
            $dateLabel = $apptDate->format('Y-m-d') === $tomorrow->format('Y-m-d')
                ? 'TOMORROW'
                : $apptDate->format('d M Y');

            $appointmentData = [
                'id'     => $upcoming->getId(),
                'date'   => $dateLabel,
                'time'   => $upcoming->getTimeString(),
                'type'   => $upcoming->getType(),
                'doctor' => [
                    'name'     => $upcoming->getDoctor()->getFullName(),
                    'hospital' => $upcoming->getDoctor()->getAddress(), // hospital field from doctor profile
                ],
            ];
        }

        // Age calculation
        $age = null;
        if ($dob = $user->getDateOfBirth()) {
            $age = (int) $dob->diff(new \DateTime())->y;
        }

        return $this->response->success([
            'patient' => [
                'firstName'           => explode(' ', $user->getFullName())[0],
                'email'               => $user->getEmail(),
                'id'                  => $user->getId(),
                'age'                 => $age,
                'greeting'            => $greeting,
                'profileImage'        => $user->getProfileImageUrl(),
                'unreadNotifications' => $unreadCount,
            ],
            'emergency' => [
                'enabled'         => true,
                'message'         => 'Tap for immediate assistance',
                'emergencyNumber' => '999',
            ],
            'upcomingAppointment' => $appointmentData,
            'quickActions' => [
                ['id' => 'schedule', 'title' => 'Schedule Appointment', 'icon' => 'calendar',   'color' => '#30A4DA'],
                ['id' => 'refill',   'title' => 'Request Refill',       'icon' => 'medication', 'color' => '#000000'],
                ['id' => 'doctor',   'title' => 'Find a Doctor',        'icon' => 'doctor',     'color' => '#673AB7'],
                ['id' => 'records',  'title' => 'My Records',           'icon' => 'records',    'color' => '#E67E22'],
            ],
        ]);
    }

    // ─── GET /api/v1/patient/profile/summary ─────────────────────────────────

    #[Route('/profile/summary', name: 'profile_summary', methods: ['GET'])]
    public function getProfileSummary(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $age = null;
        if ($dob = $user->getDateOfBirth()) {
            $age = (int) $dob->diff(new \DateTime())->y;
        }

        $recentRecords = $this->medicalRecordRepo->findRecentForPatient($user, 5);

        return $this->response->success([
            'patient' => [
                'name'         => $user->getFullName(),
                'profileImage' => $user->getProfileImageUrl(),
                'bloodType'    => $user->getBloodType(),
                'age'          => $age,
            ],
            // allergies and conditions are stored as JSON columns on the User entity
            'allergies'         => $user->getAllergies() ?? [],
            'ongoingConditions' => array_map(fn($c) => [
                'name'          => $c['name'] ?? null,
                'diagnosedDate' => $c['diagnosedDate'] ?? null,
                'status'        => $c['status'] ?? null,
            ], $user->getConditions() ?? []),
            'recentHistory' => array_map(fn(MedicalRecord $r) => [
                'id'        => $r->getId(),
                'type'      => $r->getType(),
                'title'     => $r->getTitle(),
                'diagnosis' => $r->getDiagnosis(),
                'date'      => $r->getRecordDate()->format('Y-m-d'),
            ], $recentRecords),
        ]);
    }

    // ─── GET /api/v1/patient/profile/personal ────────────────────────────────

    #[Route('/profile/personal', name: 'profile_personal_get', methods: ['GET'])]
    public function getPersonalInfo(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->response->success([
            'profileImage' => $user->getProfileImageUrl(),
            'fullName'     => $user->getFullName(),
            'dateOfBirth'  => $user->getDateOfBirth()?->format('Y-m-d'),
            'gender'       => $user->getGender(),
            'email'        => $user->getEmail(),
            'id'           => $user->getId(),
            'phoneNumber'  => $user->getPhoneNumber(),
            'bio'          => $user->getBio(),
        ]);
    }

    // ─── PUT /api/v1/patient/profile/personal ────────────────────────────────

    #[Route('/profile/personal', name: 'profile_personal_update', methods: ['PUT'])]
    public function updatePersonalInfo(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        if (!empty($data['fullName']))   $user->setFullName($data['fullName']);
        if (!empty($data['gender']))     $user->setGender($data['gender']);
        if (!empty($data['dateOfBirth'])) {
            $user->setDateOfBirth(new \DateTime($data['dateOfBirth']));
        }

        // $em->flush() is enough — Doctrine detects the changes automatically
        $this->em->flush();

        return $this->response->success(null, 'Profile updated successfully');
    }

    // ─── PUT /api/v1/patient/profile/contact ─────────────────────────────────

    #[Route('/profile/contact', name: 'profile_contact', methods: ['PUT'])]
    public function updateContactInfo(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $newEmail = $data['email'] ?? null;
        if ($newEmail && $newEmail !== $user->getEmail()) {
            $exists = $this->em->getRepository(User::class)->findOneBy(['email' => $newEmail]);
            if ($exists) {
                return $this->response->error('Email already in use', 409, 'EMAIL_EXISTS');
            }
            $user->setEmail($newEmail);
        }

        if (!empty($data['phoneNumber'])) $user->setPhoneNumber($data['phoneNumber']);

        $this->em->flush();

        return $this->response->success(null, 'Contact information updated');
    }

    // ─── PUT /api/v1/patient/profile/bio ─────────────────────────────────────

    #[Route('/profile/bio', name: 'profile_bio', methods: ['PUT'])]
    public function updateBio(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $user->setBio($request->toArray()['bio'] ?? null);
        $this->em->flush();

        return $this->response->success(null, 'Bio updated successfully');
    }

    // ─── GET /api/v1/patient/clinical-profile ────────────────────────────────

    #[Route('/clinical-profile', name: 'clinical_profile', methods: ['GET'])]
    public function getClinicalProfile(): JsonResponse
    {
        /** @var User $user */
        $user        = $this->getUser();
        $latestVital = $this->vitalRepo->findLatestForPatient($user);

        $age = null;
        if ($dob = $user->getDateOfBirth()) {
            $age = (int) $dob->diff(new \DateTime())->y;
        }

        return $this->response->success([
            'patient' => [
                'name'         => $user->getFullName(),
                'age'          => $age,
                'patientId'    => $user->getId(),
                'profileImage' => $user->getProfileImageUrl(),
            ],
            'vitals' => $latestVital ? [
                'heartRate'     => ['value' => $latestVital->getHeartRate(),              'unit' => 'bpm',    'status' => 'normal'],
                'bloodPressure' => ['value' => $latestVital->getBloodPressureSystolic() . '/' . $latestVital->getBloodPressureDiastolic(), 'unit' => 'mmHg', 'status' => 'normal'],
                'bloodGlucose'  => ['value' => $latestVital->getBloodGlucose(),           'unit' => 'mmol/L', 'status' => 'normal'],
                'temperature'   => ['value' => $latestVital->getTemperature(),            'unit' => '°C',     'status' => 'normal'],
                'oxygenSat'     => ['value' => $latestVital->getOxygenSaturation(),       'unit' => '%',      'status' => 'normal'],
            ] : null,
            'medicalAlerts' => [
                'allergies'  => ['count' => count($user->getAllergies() ?? []),  'items' => $user->getAllergies() ?? []],
                'conditions' => ['count' => count($user->getConditions() ?? []), 'items' => $user->getConditions() ?? []],
            ],
        ]);
    }

    // ─── ALLERGIES ────────────────────────────────────────────────────────────

    #[Route('/records/allergies', name: 'allergies_list', methods: ['GET'])]
    public function getAllergies(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        return $this->response->success(['allergies' => $user->getAllergies() ?? []]);
    }

    #[Route('/records/allergies', name: 'allergies_add', methods: ['POST'])]
    public function addAllergy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $newAllergy = [
            'id'           => 'ALG-' . time(),
            'allergen'     => $data['allergen'] ?? '',
            'reaction'     => $data['reaction'] ?? '',
            'severity'     => $data['severity'] ?? 'mild',
            'diagnosedDate'=> $data['diagnosedDate'] ?? (new \DateTime())->format('Y-m-d'),
        ];

        // Merge into the JSON column and flush
        // SYMFONY TIP: JSON columns in Doctrine are deserialized to PHP arrays.
        // Just mutate the array and flush — Doctrine detects the change.
        $allergies   = $user->getAllergies() ?? [];
        $allergies[] = $newAllergy;
        $user->setAllergies($allergies);
        $this->em->flush();

        return $this->response->success([
            'id'       => $newAllergy['id'],
            'allergen' => $newAllergy['allergen'],
            'reaction' => $newAllergy['reaction'],
            'severity' => $newAllergy['severity'],
        ], 'Allergy added successfully', 201);
    }

    #[Route('/records/allergies/{id}', name: 'allergies_update', methods: ['PUT'])]
    public function updateAllergy(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user      = $this->getUser();
        $data      = $request->toArray();
        $allergies = $user->getAllergies() ?? [];

        $idx = array_search($id, array_column($allergies, 'id'));
        if ($idx === false) {
            return $this->response->error('Allergy not found', 404, 'NOT_FOUND');
        }

        $allergies[$idx] = array_merge($allergies[$idx], array_filter([
            'allergen'     => $data['allergen'] ?? null,
            'reaction'     => $data['reaction'] ?? null,
            'severity'     => $data['severity'] ?? null,
            'diagnosedDate'=> $data['diagnosedDate'] ?? null,
        ]));

        $user->setAllergies($allergies);
        $this->em->flush();

        return $this->response->success(['allergy' => $allergies[$idx]], 'Allergy updated successfully');
    }

    #[Route('/records/allergies/{id}', name: 'allergies_delete', methods: ['DELETE'])]
    public function deleteAllergy(string $id): JsonResponse
    {
        /** @var User $user */
        $user      = $this->getUser();
        $allergies = $user->getAllergies() ?? [];
        $filtered  = array_values(array_filter($allergies, fn($a) => $a['id'] !== $id));

        if (count($filtered) === count($allergies)) {
            return $this->response->error('Allergy not found', 404, 'NOT_FOUND');
        }

        $user->setAllergies($filtered);
        $this->em->flush();

        return $this->response->success(null, 'Allergy deleted successfully');
    }

    // ─── CONDITIONS ───────────────────────────────────────────────────────────

    #[Route('/records/conditions', name: 'conditions_list', methods: ['GET'])]
    public function getConditions(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        return $this->response->success(['conditions' => $user->getConditions() ?? []]);
    }

    #[Route('/records/conditions', name: 'conditions_add', methods: ['POST'])]
    public function addCondition(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $newCondition = [
            'id'           => 'CON-' . time(),
            'name'         => $data['condition'] ?? '',
            'diagnosedDate'=> $data['since'] ?? null,
            'status'       => $data['status'] ?? 'active',
        ];

        $conditions   = $user->getConditions() ?? [];
        $conditions[] = $newCondition;
        $user->setConditions($conditions);
        $this->em->flush();

        return $this->response->success(['condition' => $newCondition], 'Condition added successfully', 201);
    }

    #[Route('/records/conditions/{id}', name: 'conditions_update', methods: ['PUT'])]
    public function updateCondition(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user       = $this->getUser();
        $data       = $request->toArray();
        $conditions = $user->getConditions() ?? [];

        $idx = array_search($id, array_column($conditions, 'id'));
        if ($idx === false) {
            return $this->response->error('Condition not found', 404, 'NOT_FOUND');
        }

        $conditions[$idx] = array_merge($conditions[$idx], array_filter([
            'name'          => $data['condition'] ?? null,
            'diagnosedDate' => $data['since'] ?? null,
            'status'        => $data['status'] ?? null,
        ]));

        $user->setConditions($conditions);
        $this->em->flush();

        return $this->response->success(['condition' => $conditions[$idx]], 'Condition updated successfully');
    }

    #[Route('/records/conditions/{id}', name: 'conditions_delete', methods: ['DELETE'])]
    public function deleteCondition(string $id): JsonResponse
    {
        /** @var User $user */
        $user       = $this->getUser();
        $conditions = array_values(array_filter($user->getConditions() ?? [], fn($c) => $c['id'] !== $id));
        $user->setConditions($conditions);
        $this->em->flush();

        return $this->response->success(null, 'Condition deleted successfully');
    }

    // ─── VITALS ───────────────────────────────────────────────────────────────

    #[Route('/records/vitals', name: 'vitals_list', methods: ['GET'])]
    public function getVitals(): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $vitals = $this->vitalRepo->findRecentForPatient($user, 10);

        return $this->response->success([
            'vitals' => array_map(fn(Vital $v) => $v->toArray(), $vitals),
        ]);
    }

    #[Route('/records/vitals', name: 'vitals_add', methods: ['POST'])]
    public function addVital(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $vital = new Vital();
        $vital->setPatient($user);
        if (isset($data['heartRate']))              $vital->setHeartRate((int) $data['heartRate']);
        if (isset($data['bloodPressureSystolic']))  $vital->setBloodPressureSystolic((int) $data['bloodPressureSystolic']);
        if (isset($data['bloodPressureDiastolic'])) $vital->setBloodPressureDiastolic((int) $data['bloodPressureDiastolic']);
        if (isset($data['bloodGlucose']))           $vital->setBloodGlucose((string) $data['bloodGlucose']);
        if (isset($data['temperature']))            $vital->setTemperature((string) $data['temperature']);
        if (isset($data['oxygenSaturation']))       $vital->setOxygenSaturation((string) $data['oxygenSaturation']);
        if (isset($data['weight']))                 $vital->setWeight((string) $data['weight']);
        if (isset($data['height']))                 $vital->setHeight((string) $data['height']);

        $this->em->persist($vital);
        $this->em->flush();

        return $this->response->success(['vital' => $vital->toArray()], 'Vitals recorded successfully', 201);
    }

    // ─── MEDICAL RECORDS ──────────────────────────────────────────────────────

    #[Route('/records/medical', name: 'medical_records_list', methods: ['GET'])]
    public function getMedicalRecords(Request $request): JsonResponse
    {
        /** @var User $user */
        $user  = $this->getUser();
        $page  = (int) ($request->query->get('page', 1));
        $limit = (int) ($request->query->get('limit', 10));
        $type  = $request->query->get('type');

        ['records' => $records, 'total' => $total] = $this->medicalRecordRepo
            ->findPaginatedForPatient($user, $page, $limit, $type ?: null);

        return $this->response->success([
            'records'    => array_map(fn(MedicalRecord $r) => $r->toArray(), $records),
            'pagination' => [
                'total'      => $total,
                'page'       => $page,
                'limit'      => $limit,
                'totalPages' => (int) ceil($total / $limit),
            ],
        ]);
    }

    #[Route('/records/medical', name: 'medical_records_add', methods: ['POST'])]
    public function addMedicalRecord(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $record = new MedicalRecord();
        $record->setUser($user);
        $record->setType($data['type'] ?? 'other');
        $record->setTitle($data['title'] ?? '');
        $record->setFacility($data['facility'] ?? null);
        $record->setDoctorName($data['doctorName'] ?? null);
        $record->setDiagnosis($data['diagnosis'] ?? null);
        $record->setNotes($data['notes'] ?? null);
        $record->setFileUrl($data['fileUrl'] ?? null);
        $record->setRecordDate(new \DateTime($data['recordDate'] ?? 'today'));
        $record->setIsPrivate((bool) ($data['isPrivate'] ?? false));

        $this->em->persist($record);
        $this->em->flush();

        return $this->response->success([
            'id'         => $record->getId(),
            'type'       => $record->getType(),
            'title'      => $record->getTitle(),
            'recordDate' => $record->getRecordDate()->format('Y-m-d'),
        ], 'Medical record added successfully', 201);
    }

    #[Route('/records/medical/{id}', name: 'medical_records_delete', methods: ['DELETE'])]
    public function deleteMedicalRecord(string $id): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $record = $this->medicalRecordRepo->findOneBy(['id' => $id, 'user' => $user]);

        if (!$record) {
            return $this->response->error('Record not found', 404, 'NOT_FOUND');
        }

        $this->em->remove($record);
        $this->em->flush();

        return $this->response->success(null, 'Medical record deleted successfully');
    }

    // ─── EMERGENCY CONTACT ────────────────────────────────────────────────────
    // Node app stored emergency contacts as JSON array on User. We keep that approach.

    #[Route('/emergency-contact', name: 'emergency_contact_get', methods: ['GET'])]
    public function getEmergencyContact(): JsonResponse
    {
        /** @var User $user */
        $user     = $this->getUser();
        $contacts = $user->getEmergencyContacts() ?? [];

        return $this->response->success(['contact' => $contacts[0] ?? null]);
    }

    #[Route('/emergency-contact', name: 'emergency_contact_add', methods: ['POST'])]
    public function addEmergencyContact(Request $request): JsonResponse
    {
        /** @var User $user */
        $user     = $this->getUser();
        $data     = $request->toArray();
        $contacts = $user->getEmergencyContacts() ?? [];

        if (count($contacts) > 0) {
            return $this->response->error(
                'Emergency contact already exists. Use update instead.',
                409,
                'ALREADY_EXISTS'
            );
        }

        $contact = [
            'id'           => 'EC-' . time(),
            'name'         => $data['name'] ?? '',
            'relationship' => $data['relationship'] ?? '',
            'phone'        => $data['phone'] ?? '',
        ];

        $user->setEmergencyContacts([$contact]);
        $this->em->flush();

        return $this->response->success(['contact' => $contact], 'Emergency contact added successfully', 201);
    }

    #[Route('/emergency-contact', name: 'emergency_contact_update', methods: ['PUT'])]
    public function updateEmergencyContact(Request $request): JsonResponse
    {
        /** @var User $user */
        $user     = $this->getUser();
        $data     = $request->toArray();
        $contacts = $user->getEmergencyContacts() ?? [];

        if (count($contacts) === 0) {
            return $this->response->error('Emergency contact not found. Add one first.', 404, 'NOT_FOUND');
        }

        $contacts[0] = array_merge($contacts[0], [
            'name'         => $data['name'] ?? $contacts[0]['name'],
            'relationship' => $data['relationship'] ?? $contacts[0]['relationship'],
            'phone'        => $data['phone'] ?? $contacts[0]['phone'],
        ]);

        $user->setEmergencyContacts($contacts);
        $this->em->flush();

        return $this->response->success(['contact' => $contacts[0]], 'Emergency contact updated successfully');
    }

    // ─── SECURITY SETTINGS ────────────────────────────────────────────────────

    #[Route('/security/settings', name: 'security_settings', methods: ['GET'])]
    public function getSecuritySettings(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->response->success([
            'accountSecurity' => [
                'twoFactorAuth'     => ['enabled' => $user->isTwoFaEnabled(), 'method' => 'sms'],
                'lastPasswordChange'=> $user->getLastPasswordChange()?->format(\DateTime::ATOM),
                'lastLogin'         => $user->getLastLogin()?->format(\DateTime::ATOM),
            ],
            'privacy' => [
                'providerSharing' => ['enabled' => $user->isDataSharingEnabled(), 'description' => 'Share data with your healthcare providers'],
                'researchOptIn'   => ['enabled' => false, 'description' => 'Help improve healthcare through research'],
            ],
        ]);
    }

    #[Route('/security/2fa/toggle', name: 'toggle_2fa', methods: ['POST'])]
    public function toggle2FA(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $enabled = (bool) ($data['enabled'] ?? false);
        $user->setTwoFaEnabled($enabled);
        $this->em->flush();

        return $this->response->success(null, 'Two-factor authentication ' . ($enabled ? 'enabled' : 'disabled'));
    }

    #[Route('/security/data-sharing', name: 'data_sharing', methods: ['PUT'])]
    public function updateDataSharing(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $user->setDataSharingEnabled((bool) ($data['providerSharing'] ?? $user->isDataSharingEnabled()));
        $this->em->flush();

        return $this->response->success(null, 'Preferences updated');
    }

    #[Route('/security/request-data', name: 'request_data_export', methods: ['POST'])]
    public function requestDataExport(): JsonResponse
    {
        return $this->response->success([
            'requestId'           => 'EXP-' . time(),
            'estimatedCompletion' => '15 minutes',
            'status'              => 'pending',
        ], 'Data export requested');
    }
}
