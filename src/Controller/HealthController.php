<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Health check — equivalent to app.get('/health', ...) in app.js.
 * Note: This route is excluded from the /api/v1 prefix via its absolute path.
 */
class HealthController extends AbstractController
{
    #[Route('/health', name: 'health_check', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return new JsonResponse([
            'status'    => 'OK',
            'version'   => $_ENV['API_VERSION'] ?? 'v1',
            'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
        ]);
    }
}
