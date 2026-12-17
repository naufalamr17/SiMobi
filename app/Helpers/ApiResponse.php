<?php

namespace App\Helpers;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ApiResponse
{
    public static function success(array $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    public static function error(Response $response, Throwable $exception): JsonResponse
    {
        $status = $response->getStatusCode();
        $data = $exception instanceof ValidationException ? ['errors' => $exception->errors()] : null;

        return response()->json(['success' => false, 'message' => Response::$statusTexts[$status] ?? 'Request failed', 'data' => $data], $status);
    }
}
