<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ReservationController extends Controller
{
    public function store(StoreReservationRequest $request, ReservationService $service): JsonResponse
    {
        $reservation = $service->create($request->validated());

        return ReservationResource::make($reservation->load('room.office'))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function destroy(Reservation $reservation, ReservationService $service): Response
    {
        $service->cancel($reservation);

        return response()->noContent();
    }
}
