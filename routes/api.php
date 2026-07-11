<?php

use App\Http\Controllers\FlightsController;
use Illuminate\Support\Facades\Route;

Route::get('/flights', FlightsController::class);
