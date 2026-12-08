<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ReservationOverlapException extends RuntimeException
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'error' => 'reservation_overlap',
            'message' => 'The room is already reserved for the selected time range.',
        ], 409);
    }
}
