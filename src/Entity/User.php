<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * User Entity — maps to the existing `users` table in TiDB.
 *
 * SYMFONY CONCEPT: The name: '...' parameter in #[ORM\Column] lets you map
 * any PHP property to any existing DB column name — they don't need to match.
 * This is how we match your existing Node.js column names without changing the DB.
 *
 * Columns mapped to existing TiDB names:
 *   profile_image        → $profileImageUrl
 *   status_reason        → $profileImagePublicId
 *   two_factor_phone     → $emergencyContactPhone
 *   two_factor_enabled   → removed (using two_fa_enabled added via schema update)
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\HasLifecycleCallbacks]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'full_name', type: 'string', length: 255)]
    private string $fullName;

    #[ORM\Column(name: 'phone_number', type: 'string', length: 20, unique: true, nullable: true)]
    private ?string $phoneNumber = null;

    #[ORM\Column(type: 'string', length: 255, unique: true, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(name: 'password_hash', type: 'string', length: 255)]
    private string $password;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'patient'])]
    private string $role = 'patient';

    #[ORM\Column(name: 'account_status', type: 'string', length: 20, options: ['default' => 'active'])]
    private string $accountStatus = 'active';

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(name: 'is_verified', type: 'boolean', options: ['default' => false])]
    private bool $isVerified = false;

    #[ORM\Column(name: 'date_of_birth', type: 'date', nullable: true)]
    private ?\DateTimeInterface $dateOfBirth = null;

    /**
     * DB column is `profile_image` (Node.js name).
     * We keep the PHP property name as $profileImageUrl for clarity.
     * The name: 'profile_image' tells Doctrine to use the existing column.
     */
    #[ORM\Column(name: 'profile_image', type: 'string', length: 500, nullable: true)]
    private ?string $profileImageUrl = null;

    /**
     * DB column is `status_reason` (repurposed from old Node schema).
     */
    #[ORM\Column(name: 'status_reason', type: 'string', length: 255, nullable: true)]
    private ?string $profileImagePublicId = null;

    #[ORM\Column(name: 'gps_lat', type: 'decimal', precision: 10, scale: 8, nullable: true)]
    private ?string $gpsLat = null;

    #[ORM\Column(name: 'gps_lng', type: 'decimal', precision: 11, scale: 8, nullable: true)]
    private ?string $gpsLng = null;

    #[ORM\Column(name: 'gender', type: 'string', length: 10, nullable: true)]
    private ?string $gender = null;

    #[ORM\Column(name: 'address', type: 'text', nullable: true)]
    private ?string $address = null;

    #[ORM\Column(name: 'blood_type', type: 'string', length: 5, nullable: true)]
    private ?string $bloodType = null;

    #[ORM\Column(name: 'bio', type: 'text', nullable: true)]
    private ?string $bio = null;

    // 2FA / Security — these columns need to be added via schema update
    // (they exist in our entity but not yet in the DB — safe to add, no data lost)
    #[ORM\Column(name: 'two_fa_enabled', type: 'boolean', options: ['default' => false])]
    private bool $twoFaEnabled = false;

    #[ORM\Column(name: 'data_sharing_enabled', type: 'boolean', options: ['default' => true])]
    private bool $dataSharingEnabled = true;

    // Emergency contact fields
    #[ORM\Column(name: 'emergency_contact_name', type: 'string', length: 255, nullable: true)]
    private ?string $emergencyContactName = null;

    /**
     * DB column is `two_factor_phone` (old Node.js name, repurposed).
     */
    #[ORM\Column(name: 'two_factor_phone', type: 'string', length: 20, nullable: true)]
    private ?string $emergencyContactPhone = null;

    #[ORM\Column(name: 'emergency_contact_relationship', type: 'string', length: 50, nullable: true)]
    private ?string $emergencyContactRelationship = null;

    // JSON columns — these need to be added if not present
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $allergies = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $conditions = null;

    #[ORM\Column(name: 'emergency_contacts', type: 'json', nullable: true)]
    private ?array $emergencyContacts = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $surgeries = null;

    // Doctor-specific fields
    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $specialty = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $hospital = null;

    #[ORM\Column(name: 'consultation_fee', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $consultationFee = null;

    #[ORM\Column(type: 'decimal', precision: 3, scale: 2, nullable: true)]
    private ?string $rating = null;

    #[ORM\Column(name: 'total_reviews', type: 'integer', options: ['default' => 0])]
    private int $totalReviews = 0;

    #[ORM\Column(name: 'slot_duration', type: 'integer', options: ['default' => 30])]
    private int $slotDuration = 30;

    #[ORM\Column(name: 'allow_video_consultations', type: 'boolean', options: ['default' => false])]
    private bool $allowVideoConsultations = false;

    #[ORM\Column(name: 'allow_in_person_consultations', type: 'boolean', options: ['default' => true])]
    private bool $allowInPersonConsultations = true;

    #[ORM\Column(name: 'last_login', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastLogin = null;

    #[ORM\Column(name: 'last_password_change', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastPasswordChange = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    // ─── Constructor ──────────────────────────────────────────────────────────

    public function __construct()
    {
        $this->id        = Uuid::v4()->toRfc4122();
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTime();
    }

    // ─── UserInterface (required by Symfony security) ─────────────────────────

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * Derives Symfony roles from the existing `role` column.
     * No extra DB column needed.
     */
    public function getRoles(): array
    {
        return array_unique([
            match($this->role) {
                'admin'    => 'ROLE_ADMIN',
                'patient'  => 'ROLE_PATIENT',
                'doctor'   => 'ROLE_DOCTOR',
                'pharmacy' => 'ROLE_PHARMACY',
                default    => 'ROLE_USER',
            },
            'ROLE_USER',
        ]);
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function eraseCredentials(): void {}

    // ─── Safe API Response ────────────────────────────────────────────────────

    public function toApiResponse(): array
    {
        return [
            'id'             => $this->id,
            'full_name'      => $this->fullName,
            'email'          => $this->email,
            'phone_number'   => $this->phoneNumber,
            'role'           => $this->role,
            'date_of_birth'  => $this->dateOfBirth?->format('Y-m-d'),
            'profile_image'  => $this->profileImageUrl,
            'is_verified'    => $this->isVerified,
            'account_status' => $this->accountStatus,
            'gps_lat'        => $this->gpsLat,
            'gps_lng'        => $this->gpsLng,
        ];
    }

    // ─── Getters & Setters ────────────────────────────────────────────────────

    public function getId(): string { return $this->id; }
    public function getFullName(): string { return $this->fullName; }
    public function setFullName(string $fullName): self { $this->fullName = $fullName; return $this; }
    public function getPhoneNumber(): ?string { return $this->phoneNumber; }
    public function setPhoneNumber(?string $phoneNumber): self { $this->phoneNumber = $phoneNumber; return $this; }
    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $email): self { $this->email = $email; return $this; }
    public function setPassword(string $password): self { $this->password = $password; return $this; }
    public function getRole(): string { return $this->role; }
    public function setRole(string $role): self { $this->role = $role; return $this; }
    public function getAccountStatus(): string { return $this->accountStatus; }
    public function setAccountStatus(string $accountStatus): self { $this->accountStatus = $accountStatus; return $this; }
    public function isActive(): bool { return $this->isActive; }
    public function setIsActive(bool $isActive): self { $this->isActive = $isActive; return $this; }
    public function isVerified(): bool { return $this->isVerified; }
    public function setIsVerified(bool $isVerified): self { $this->isVerified = $isVerified; return $this; }
    public function getDateOfBirth(): ?\DateTimeInterface { return $this->dateOfBirth; }
    public function setDateOfBirth(?\DateTimeInterface $dateOfBirth): self { $this->dateOfBirth = $dateOfBirth; return $this; }
    public function getProfileImageUrl(): ?string { return $this->profileImageUrl; }
    public function setProfileImageUrl(?string $url): self { $this->profileImageUrl = $url; return $this; }
    public function getProfileImagePublicId(): ?string { return $this->profileImagePublicId; }
    public function setProfileImagePublicId(?string $id): self { $this->profileImagePublicId = $id; return $this; }
    public function getGpsLat(): ?string { return $this->gpsLat; }
    public function setGpsLat(?string $gpsLat): self { $this->gpsLat = $gpsLat; return $this; }
    public function getGpsLng(): ?string { return $this->gpsLng; }
    public function setGpsLng(?string $gpsLng): self { $this->gpsLng = $gpsLng; return $this; }
    public function getGender(): ?string { return $this->gender; }
    public function setGender(?string $gender): self { $this->gender = $gender; return $this; }
    public function getAddress(): ?string { return $this->address; }
    public function setAddress(?string $address): self { $this->address = $address; return $this; }
    public function getBloodType(): ?string { return $this->bloodType; }
    public function setBloodType(?string $bloodType): self { $this->bloodType = $bloodType; return $this; }
    public function getBio(): ?string { return $this->bio; }
    public function setBio(?string $bio): self { $this->bio = $bio; return $this; }
    public function isTwoFaEnabled(): bool { return $this->twoFaEnabled; }
    public function setTwoFaEnabled(bool $twoFaEnabled): self { $this->twoFaEnabled = $twoFaEnabled; return $this; }
    public function isDataSharingEnabled(): bool { return $this->dataSharingEnabled; }
    public function setDataSharingEnabled(bool $enabled): self { $this->dataSharingEnabled = $enabled; return $this; }
    public function getEmergencyContactName(): ?string { return $this->emergencyContactName; }
    public function setEmergencyContactName(?string $name): self { $this->emergencyContactName = $name; return $this; }
    public function getEmergencyContactPhone(): ?string { return $this->emergencyContactPhone; }
    public function setEmergencyContactPhone(?string $phone): self { $this->emergencyContactPhone = $phone; return $this; }
    public function getEmergencyContactRelationship(): ?string { return $this->emergencyContactRelationship; }
    public function setEmergencyContactRelationship(?string $rel): self { $this->emergencyContactRelationship = $rel; return $this; }
    public function getLastLogin(): ?\DateTimeInterface { return $this->lastLogin; }
    public function setLastLogin(?\DateTimeInterface $lastLogin): self { $this->lastLogin = $lastLogin; return $this; }
    public function getLastPasswordChange(): ?\DateTimeInterface { return $this->lastPasswordChange; }
    public function setLastPasswordChange(?\DateTimeInterface $dt): self { $this->lastPasswordChange = $dt; return $this; }
    public function getAllergies(): ?array { return $this->allergies; }
    public function setAllergies(?array $allergies): self { $this->allergies = $allergies; return $this; }
    public function getConditions(): ?array { return $this->conditions; }
    public function setConditions(?array $conditions): self { $this->conditions = $conditions; return $this; }
    public function getEmergencyContacts(): ?array { return $this->emergencyContacts; }
    public function setEmergencyContacts(?array $contacts): self { $this->emergencyContacts = $contacts; return $this; }
    public function getSurgeries(): ?array { return $this->surgeries; }
    public function setSurgeries(?array $surgeries): self { $this->surgeries = $surgeries; return $this; }
    public function getSpecialty(): ?string { return $this->specialty; }
    public function setSpecialty(?string $specialty): self { $this->specialty = $specialty; return $this; }
    public function getHospital(): ?string { return $this->hospital; }
    public function setHospital(?string $hospital): self { $this->hospital = $hospital; return $this; }
    public function getConsultationFee(): ?string { return $this->consultationFee; }
    public function setConsultationFee(?string $fee): self { $this->consultationFee = $fee; return $this; }
    public function getRating(): ?string { return $this->rating; }
    public function setRating(?string $rating): self { $this->rating = $rating; return $this; }
    public function getTotalReviews(): int { return $this->totalReviews; }
    public function setTotalReviews(int $totalReviews): self { $this->totalReviews = $totalReviews; return $this; }
    public function getSlotDuration(): int { return $this->slotDuration; }
    public function setSlotDuration(int $slotDuration): self { $this->slotDuration = $slotDuration; return $this; }
    public function isAllowVideoConsultations(): bool { return $this->allowVideoConsultations; }
    public function setAllowVideoConsultations(bool $allow): self { $this->allowVideoConsultations = $allow; return $this; }
    public function isAllowInPersonConsultations(): bool { return $this->allowInPersonConsultations; }
    public function setAllowInPersonConsultations(bool $allow): self { $this->allowInPersonConsultations = $allow; return $this; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeInterface { return $this->updatedAt; }
}
