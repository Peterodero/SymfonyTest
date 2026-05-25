<?php

namespace App\Service;

use App\Entity\RefreshToken;
use App\Entity\User;
use App\Repository\RefreshTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * JwtService — Symfony equivalent of utils/jwt.js and the refresh token
 * DB helpers in authController.js.
 *
 * Uses LexikJwtAuthenticationBundle to generate/verify access tokens,
 * and manages refresh tokens in the database manually.
 *
 * SYMFONY CONCEPT: LexikJwtAuthenticationBundle handles the JWT heavy lifting.
 * We inject JWTTokenManagerInterface (provided by the bundle) as a service.
 */
class JwtService
{
    public function __construct(
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly EntityManagerInterface $em,
        private readonly RefreshTokenRepository $refreshTokenRepository,
    ) {}

    /**
     * Generate a short-lived access token (1 hour).
     * Equivalent to generateAccessToken() in utils/jwt.js.
     */
    public function generateAccessToken(User $user): string
    {
        // LexikJwt uses the User object directly and reads roles via getRoles()
        return $this->jwtManager->create($user);
    }

    /**
     * Generate a long-lived refresh token (random, stored in DB).
     * Equivalent to generateRefreshToken() in utils/jwt.js.
     * Note: We use a random token string stored in DB, not a signed JWT.
     */
    public function generateRefreshToken(User $user, Request $request): RefreshToken
    {
        // Delete all existing refresh tokens for this user (one active token per user)
        // Equivalent to: await RefreshToken.destroy({ where: { user_id: userId } })
        $this->refreshTokenRepository->revokeAllForUser($user);

        $token = new RefreshToken();
        $token->setUser($user);
        $token->setToken(bin2hex(random_bytes(64))); // 128-char hex string
        $token->setExpiresAt(new \DateTime('+30 days'));
        $token->setIpAddress($request->getClientIp());
        $token->setUserAgent($request->headers->get('User-Agent'));

        $this->em->persist($token);
        $this->em->flush();

        return $token;
    }

    /**
     * Rotate refresh token: revoke old, issue new pair.
     * Equivalent to the rotation logic in authController.js refreshToken().
     *
     * @return array{accessToken: string, refreshToken: string}|null
     */
    public function rotateRefreshToken(string $tokenString, Request $request): ?array
    {
        $storedToken = $this->refreshTokenRepository->findValidToken($tokenString);

        if (!$storedToken) {
            return null; // Revoked or expired
        }

        $user = $storedToken->getUser();

        if (!$user->isActive()) {
            return null;
        }

        // Revoke old token
        $this->em->remove($storedToken);
        $this->em->flush();

        // Issue new pair
        $accessToken   = $this->generateAccessToken($user);
        $refreshToken  = $this->generateRefreshToken($user, $request);

        return [
            'accessToken'  => $accessToken,
            'refreshToken' => $refreshToken->getToken(),
            'expiresIn'    => 3600,
        ];
    }

    /**
     * Revoke a specific refresh token (logout).
     */
    public function revokeToken(string $tokenString): void
    {
        $token = $this->refreshTokenRepository->findOneBy(['token' => $tokenString]);
        if ($token) {
            $this->em->remove($token);
            $this->em->flush();
        }
    }
}
