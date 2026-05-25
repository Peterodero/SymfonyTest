<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * ApiResponseService — Standardized JSON response formatter.
 * All API endpoints use this to ensure consistency.
 */
class ApiResponseService
{
    /**
     * Success response.
     *
     * @param mixed  $data    Response payload
     * @param string $message Success message
     * @param int    $status  HTTP status code (default 200)
     *
     * @return JsonResponse
     */
    public function success(mixed $data = null, string $message = 'Success', int $status = 200): JsonResponse
    {
        return new JsonResponse([
            'status'  => true,
            'message' => $message,
            'data'    => $data,
        ], $status);
    }

    /**
     * Error response.
     *
     * @param string $message Error message
     * @param int    $code    HTTP status code
     * @param string $errorCode Internal error code for frontend
     *
     * @return JsonResponse
     */
    public function error(string $message, int $code = 400, string $errorCode = 'ERROR'): JsonResponse
    {
        return new JsonResponse([
            'status'    => false,
            'message'   => $message,
            'errorCode' => $errorCode,
            'data'      => null,
        ], $code);
    }

    /**
     * Validation error response.
     *
     * @param array $errors Field-level errors
     *
     * @return JsonResponse
     */
    public function validationError(array $errors): JsonResponse
    {
        return new JsonResponse([
            'status'    => false,
            'message'   => 'Validation failed',
            'errorCode' => 'VALIDATION_ERROR',
            'data'      => ['errors' => $errors],
        ], 422);
    }
}
