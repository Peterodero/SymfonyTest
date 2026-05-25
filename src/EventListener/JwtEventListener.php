<?php

namespace App\EventListener;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTExpiredEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTInvalidEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTNotFoundEvent;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * JwtEventListener — formats JWT auth errors to match our API response shape.
 *
 * SYMFONY CONCEPT: Event Listeners hook into Symfony's event system.
 * LexikJwt fires events when authentication fails. We listen to those
 * events and replace the default response with our own format.
 *
 * This is registered automatically via the #[AsEventListener] attribute
 * (or via services.yaml in older Symfony versions).
 *
 * Equivalent to the error handling in the Node app's auth middleware.
 */
class JwtEventListener
{
    private function errorResponse(string $message, string $code, int $status): JsonResponse
    {
        return new JsonResponse([
            'success' => false,
            'error'   => [
                'code'      => $code,
                'message'   => $message,
                'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            ],
        ], $status);
    }

    public function onAuthenticationFailure(AuthenticationFailureEvent $event): void
    {
        $event->setResponse(
            $this->errorResponse('Authentication failed', 'AUTH_ERROR', 401)
        );
    }

    public function onJwtExpired(JWTExpiredEvent $event): void
    {
        $event->setResponse(
            $this->errorResponse('Token expired', 'TOKEN_EXPIRED', 401)
        );
    }

    public function onJwtInvalid(JWTInvalidEvent $event): void
    {
        $event->setResponse(
            $this->errorResponse('Invalid token', 'INVALID_TOKEN', 401)
        );
    }

    public function onJwtNotFound(JWTNotFoundEvent $event): void
    {
        $event->setResponse(
            $this->errorResponse('No token provided', 'UNAUTHORIZED', 401)
        );
    }
}
