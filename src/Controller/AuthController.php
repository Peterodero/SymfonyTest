<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\ApiResponseService;
use App\Service\JwtService;
use App\Service\OtpService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * AuthController — Symfony equivalent of controllers/authController.js.
 *
 * SYMFONY CONCEPTS:
 *
 * 1. AbstractController: base class giving access to helpers like $this->getUser().
 *
 * 2. #[Route] attribute: replaces Express router.post('/auth/login', ...).
 *    The route path here is relative; the /api/v1 prefix is added by config/routes.yaml.
 *
 * 3. Dependency Injection: services like EntityManagerInterface are injected
 *    automatically via the constructor. No manual require() or instantiation.
 *
 * 4. Request object: Symfony's Request wraps the HTTP request.
 *    $request->toArray() is equivalent to req.body in Express.
 *
 * 5. UserPasswordHasherInterface: replaces bcrypt.hash() / bcrypt.compare().
 *    Symfony handles the hashing algorithm (bcrypt by default).
 */
#[Route('/auth', name: 'auth_')]
class AuthController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface   $em,
        private readonly UserRepository           $userRepository,
        private readonly ApiResponseService       $response,
        private readonly OtpService               $otpService,
        private readonly JwtService               $jwtService,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {}

    // ─── POST /api/v1/auth/register ───────────────────────────────────────────

    /**
     * Register a new patient account.
     * Equivalent to register() in authController.js.
     */
    #[Route('/register', name: 'register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $data = $request->toArray();

        // Validate required fields (Symfony Validator could also be used here)
        if (empty($data['termsAccepted'])) {
            return $this->response->error('You must accept terms and conditions', 400, 'TERMS_NOT_ACCEPTED');
        }
        foreach (['fullName', 'phoneNumber', 'email', 'password'] as $field) {
            if (empty($data[$field])) {
                $label = match($field) {
                    'fullName'    => 'Full name',
                    'phoneNumber' => 'Phone number',
                    'email'       => 'Email',
                    'password'    => 'Password',
                };
                return $this->response->error("{$label} is required", 400, strtoupper($field) . '_REQUIRED');
            }
        }

        // Check for duplicate phone / email
        if ($this->userRepository->findOneBy(['phoneNumber' => $data['phoneNumber'], 'role' => 'patient'])) {
            return $this->response->error('Phone number already registered', 409, 'PHONE_EXISTS');
        }
        if ($this->userRepository->findOneBy(['email' => $data['email']])) {
            return $this->response->error('Email already registered', 409, 'EMAIL_EXISTS');
        }

        // Build the User entity
        $user = new User();
        $user->setFullName($data['fullName']);
        $user->setPhoneNumber($data['phoneNumber']);
        $user->setEmail($data['email']);
        $user->setRole('patient');

        // Hash the password using Symfony's password hasher (replaces bcrypt.hash())
        $hashedPassword = $this->passwordHasher->hashPassword($user, $data['password']);
        $user->setPassword($hashedPassword);

        if (!empty($data['dateOfBirth'])) {
            $user->setDateOfBirth(new \DateTime($data['dateOfBirth']));
        }
        if (!empty($data['latitude']) && !empty($data['longitude'])) {
            $user->setGpsLat((string) $data['latitude']);
            $user->setGpsLng((string) $data['longitude']);
        }

        // Persist to DB — equivalent to User.create() in Sequelize
        $this->em->persist($user);
        $this->em->flush();

        return $this->response->success([
            'user'    => $user->toApiResponse(),
            'message' => 'Registration successful. Please verify your account.',
        ], 'User registered successfully', 201);
    }

    // ─── POST /api/v1/auth/verify ─────────────────────────────────────────────

    /**
     * Verify phone with OTP after registration.
     * Equivalent to verifyPhone() in authController.js.
     */
    #[Route('/verify', name: 'verify_phone', methods: ['POST'])]
    public function verifyPhone(Request $request): JsonResponse
    {
        $data = $request->toArray();
        $phoneNumber = $data['phoneNumber'] ?? '';
        $otpCode     = $data['otpCode'] ?? '';

        $result = $this->otpService->verify($phoneNumber, $otpCode, 'registration');

        if (!$result['valid']) {
            return $this->response->error($result['reason'], 400, 'INVALID_OTP');
        }

        // Mark user as verified
        $user = $this->userRepository->findOneBy(['phoneNumber' => $phoneNumber, 'role' => 'patient']);
        if ($user) {
            $user->setIsVerified(true);
            $this->em->flush();
        }

        return $this->response->success(
            ['verified' => true, 'nextStep' => 'complete_profile'],
            'Phone verified successfully'
        );
    }

    // ─── POST /api/v1/auth/resend-otp ────────────────────────────────────────

    #[Route('/resend-otp', name: 'resend_otp', methods: ['POST'])]
    public function resendOtp(Request $request): JsonResponse
    {
        $data        = $request->toArray();
        $phoneNumber = $data['phoneNumber'] ?? '';

        $user = $this->userRepository->findOneBy(['phoneNumber' => $phoneNumber, 'role' => 'patient']);
        if (!$user) {
            return $this->response->error('Phone number not registered', 404, 'NOT_FOUND');
        }

        $code = $this->otpService->generate($phoneNumber, 'registration');
        $this->otpService->sendViaSms($phoneNumber, $code);

        return $this->response->success(['expiresIn' => 300], 'OTP resent successfully');
    }

    // ─── POST /api/v1/auth/login ──────────────────────────────────────────────

    /**
     * Login with phone/email + password.
     * Equivalent to login() in authController.js.
     */
    #[Route('/login', name: 'login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data       = $request->toArray();
        $identifier = $data['identifier'] ?? '';
        $password   = $data['password'] ?? '';

        if (empty($identifier) || empty($password)) {
            return $this->response->error('Identifier and password are required', 400, 'MISSING_CREDENTIALS');
        }

        // Support login by email OR phone (same as Node app)
        $isEmail = str_contains($identifier, '@');
        $user = $isEmail
            ? $this->userRepository->findOneBy(['email' => $identifier, 'role' => 'patient'])
            : $this->userRepository->findOneBy(['phoneNumber' => $identifier, 'role' => 'patient']);

        if (!$user) {
            return $this->response->error('Invalid credentials', 401, 'INVALID_CREDENTIALS');
        }

        // Verify password — replaces bcrypt.compare() in Node
        if (!$this->passwordHasher->isPasswordValid($user, $password)) {
            return $this->response->error('Invalid credentials', 401, 'INVALID_CREDENTIALS');
        }

        // Check if phone is verified
        if (!$user->isVerified()) {
            // Re-send OTP to phone
            $code = $this->otpService->generate($user->getPhoneNumber(), 'registration');
            $this->otpService->sendViaSms($user->getPhoneNumber(), $code);

            return $this->response->error('Phone not verified.', 403, 'NOT_VERIFIED', [
                'email'  => $user->getEmail(),
                'phone'  => $user->getPhoneNumber(),
                'userId' => $user->getId(),
            ]);
        }

        // Check account status
        if (!$user->isActive() || $user->getAccountStatus() !== 'active') {
            return $this->response->error('Account has been disabled', 403, 'ACCOUNT_DISABLED');
        }

        // Issue tokens
        $accessToken  = $this->jwtService->generateAccessToken($user);
        $refreshToken = $this->jwtService->generateRefreshToken($user, $request);

        // Update last login
        $user->setLastLogin(new \DateTime());
        $this->em->flush();

        $nameParts = explode(' ', $user->getFullName(), 2);

        return $this->response->success([
            'accessToken'  => $accessToken,
            'refreshToken' => $refreshToken->getToken(),
            'expiresIn'    => 3600,
            'patient' => [
                'id'          => $user->getId(),
                'role'        => $user->getRole(),
                'phoneNumber' => $user->getPhoneNumber(),
                'firstName'   => $nameParts[0],
                'lastName'    => $nameParts[1] ?? '',
            ],
        ], 'Login successful');
    }

    // ─── POST /api/v1/auth/forgot-password ───────────────────────────────────

    #[Route('/forgot-password', name: 'forgot_password', methods: ['POST'])]
    public function forgotPassword(Request $request): JsonResponse
    {
        $data       = $request->toArray();
        $identifier = $data['identifier'] ?? '';

        $user = $this->userRepository->findOneBy(['phoneNumber' => $identifier, 'role' => 'patient']);
        if (!$user) {
            return $this->response->error('Phone number not found', 404, 'NOT_FOUND');
        }

        $code = $this->otpService->generate($identifier, 'password_reset');
        $this->otpService->sendViaSms($identifier, $code);

        // Mask phone: +2547*****23
        $masked = substr($identifier, 0, 5) . '******' . substr($identifier, -3);

        return $this->response->success([
            'resetToken' => 'reset_' . Uuid::v4()->toRfc4122(),
            'expiresIn'  => 300,
            'hint'       => "Code sent to {$masked}",
        ], 'Reset code sent');
    }

    // ─── POST /api/v1/auth/verify-reset-code ─────────────────────────────────

    #[Route('/verify-reset-code', name: 'verify_reset_code', methods: ['POST'])]
    public function verifyResetCode(Request $request): JsonResponse
    {
        $data        = $request->toArray();
        $phoneNumber = $data['phoneNumber'] ?? '';
        $code        = $data['code'] ?? '';

        $result = $this->otpService->verify($phoneNumber, $code, 'password_reset');

        if (!$result['valid']) {
            return $this->response->error($result['reason'], 400, 'INVALID_CODE');
        }

        return $this->response->success([
            'verified'   => true,
            'resetToken' => 'verified_' . Uuid::v4()->toRfc4122(),
        ], 'Code verified');
    }

    // ─── POST /api/v1/auth/reset-password ────────────────────────────────────

    #[Route('/reset-password', name: 'reset_password', methods: ['POST'])]
    public function resetPassword(Request $request): JsonResponse
    {
        $data        = $request->toArray();
        $phoneNumber = $data['phoneNumber'] ?? '';
        $newPassword = $data['newPassword'] ?? '';
        $resetToken  = $data['resetToken'] ?? '';

        if (!str_starts_with($resetToken, 'verified_')) {
            return $this->response->error('Invalid or expired reset token', 400, 'INVALID_TOKEN');
        }

        $user = $this->userRepository->findOneBy(['phoneNumber' => $phoneNumber, 'role' => 'patient']);
        if (!$user) {
            return $this->response->error('User not found', 404, 'NOT_FOUND');
        }

        // Hash and save new password
        $hashed = $this->passwordHasher->hashPassword($user, $newPassword);
        $user->setPassword($hashed);
        $user->setLastPasswordChange(new \DateTime());

        // Revoke all refresh tokens for security (same as Node app)
        $this->em->getRepository(RefreshToken::class)->revokeAllForUser($user);
        $this->em->flush();

        return $this->response->success(['redirectTo' => '/login'], 'Password reset successful');
    }

    // ─── POST /api/v1/auth/logout ─────────────────────────────────────────────

    #[Route('/logout', name: 'logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $data  = $request->toArray();
        $token = $data['refreshToken'] ?? '';

        if ($token) {
            $this->jwtService->revokeToken($token);
        }

        return $this->response->success(null, 'Signed out successfully');
    }

    // ─── POST /api/v1/auth/refresh-token ─────────────────────────────────────

    /**
     * Rotate refresh token: revoke old, issue new access + refresh pair.
     * Equivalent to refreshToken() in authController.js.
     */
    #[Route('/refresh-token', name: 'refresh_token', methods: ['POST'])]
    public function refreshToken(Request $request): JsonResponse
    {
        $data  = $request->toArray();
        $token = $data['refreshToken'] ?? '';

        if (empty($token)) {
            return $this->response->error('Refresh token required', 400, 'MISSING_TOKEN');
        }

        $result = $this->jwtService->rotateRefreshToken($token, $request);

        if (!$result) {
            return $this->response->error(
                'Refresh token revoked or not found. Please login again.',
                401,
                'REFRESH_TOKEN_REVOKED'
            );
        }

        return $this->response->success($result, 'Token refreshed successfully');
    }

    // ─── POST /api/v1/auth/change-password ───────────────────────────────────

    /**
     * Change password for authenticated user.
     * This route IS behind the JWT firewall — $this->getUser() works here.
     */
    #[Route('/change-password', name: 'change_password', methods: ['POST'])]
    public function changePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $currentPassword = $data['currentPassword'] ?? '';
        $newPassword     = $data['newPassword'] ?? '';

        if (!$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            return $this->response->error('Current password is incorrect', 400, 'INVALID_PASSWORD');
        }

        if ($currentPassword === $newPassword) {
            return $this->response->error('New password must be different', 400, 'SAME_PASSWORD');
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $newPassword));
        $user->setLastPasswordChange(new \DateTime());

        // Revoke all refresh tokens on password change
        $this->em->getRepository(RefreshToken::class)->revokeAllForUser($user);
        $this->em->flush();

        return $this->response->success(null, 'Password changed successfully');
    }
}
