<?php

namespace App\Service;

use App\Entity\OtpVerification;
use App\Repository\OtpVerificationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * OtpService — Symfony equivalent of the saveOTP / verifyOTP helpers in authController.js.
 *
 * Handles generating, persisting, and verifying 6-digit OTP codes.
 *
 * SYMFONY CONCEPT: Business logic that would be mixed into Node controllers
 * gets extracted into dedicated Services. This makes the logic reusable,
 * testable, and keeps controllers thin.
 */
class OtpService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OtpVerificationRepository $otpRepository,
        private readonly ?TwilioService $twilioService = null,
    ) {}

    /**
     * Generate and save a new OTP for a given target (phone or email).
     * Invalidates any previous unused OTPs for the same target + purpose.
     *
     * Equivalent to saveOTP() in authController.js.
     */
    public function generate(string $target, string $purpose): string
    {
        // Invalidate all previous unused OTPs for this target + purpose
        $this->otpRepository->invalidateExisting($target, $purpose);

        // Generate a 6-digit code
        $code = (string) random_int(100000, 999999);

        $isEmail = str_contains($target, '@');

        $otp = new OtpVerification();
        $otp->setOtpCode($code);
        $otp->setPurpose($purpose);
        $otp->setExpiresAt(new \DateTime('+5 minutes'));

        if ($isEmail) {
            $otp->setEmail($target);
        } else {
            $otp->setPhone($target);
        }

        $this->em->persist($otp);
        $this->em->flush();

        return $code;
    }

    /**
     * Verify an OTP code for a target + purpose.
     * Marks the OTP as used on success.
     *
     * Equivalent to verifyOTP() in authController.js.
     *
     * @return array{valid: bool, reason?: string}
     */
    public function verify(string $target, string $code, string $purpose): array
    {
        $isEmail = str_contains($target, '@');

        $otp = $this->otpRepository->findValidOtp($target, $code, $purpose, $isEmail);

        if (!$otp) {
            return ['valid' => false, 'reason' => 'Invalid or expired OTP'];
        }

        // Mark as used — cannot be reused
        $otp->setIsUsed(true);
        $this->em->flush();

        return ['valid' => true];
    }

    /**
     * Send OTP via SMS using Twilio (TODO: wire up TwilioService).
     * Equivalent to the sendSMS TODO comments in authController.js.
     */
    public function sendViaSms(string $phoneNumber, string $code): void
    {
        if ($this->twilioService) {
            $this->twilioService->sendSms(
                $phoneNumber,
                "Your AfyaBridge verification code is {$code}. Expires in 5 minutes."
            );
        } else {
            // Development: just log it
            error_log("AfyaBridge OTP for {$phoneNumber}: {$code}");
        }
    }
}
