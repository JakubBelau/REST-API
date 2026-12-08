<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'conference-room-reservations',
    'status' => 'ok',
]));
