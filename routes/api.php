<?php

use App\Http\Controllers\ReservationController;
use App\Http\Controllers\RoomAvailabilityController;
use Illuminate\Support\Facades\Route;

Route::post('/reservations', [ReservationController::class, 'store']);
Route::delete('/reservations/{reservation}', [ReservationController::class, 'destroy']);

Route::get('/rooms/{room}/availability', [RoomAvailabilityController::class, 'show']);
