<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * ApiResponseService — Symfony equivalent of the Node app's utils/response.js.
 *
 * Centralizes all JSON response formatting so every endpoint returns
 * a consistent shape: { success, data, message, error }.
 *
 * SYMFONY CONCEPT: Services are reusable PHP classes registered in the
 * dependency injection container. You inject them into controllers via
 * the constructor. No manual `require()` needed — Symfony wires it automatically.
 */
class ApiResponseService
{
    /**
     * Success response — equivalent to successResponse() in Node.
     *
     * Shape: { "success": true, "message": "...", "data": {...} }
     */
    public function success(mixed $data, string $message = 'Success', int $statusCode = 200): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ], $statusCode);
    }

    /**
     * Error response — equivalent to errorResponse() in Node.
     *
     * Shape: { "success": false, "error": { "code": "...", "message": "...", "details": ... } }
     */
    public function error(
        string $message,
        int $statusCode = 400,
        string $code = 'ERROR',
        mixed $details = null
    ): JsonResponse {
        $body = [
            'success' => false,
            'error'   => [
                'code'      => $code,
                'message'   => $message,
                'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            ],
        ];

        if ($details !== null) {
            $body['error']['details'] = $details;
        }

        return new JsonResponse($body, $statusCode);
    }
}
