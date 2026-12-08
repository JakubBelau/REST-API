<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class CancellationTooLateException extends RuntimeException
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'error' => 'cancellation_window_passed',
            'message' => 'A reservation can be cancelled no later than 24 hours before it starts.',
        ], 422);
    }
}
