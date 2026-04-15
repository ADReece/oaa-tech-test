<?php

use App\Http\Controllers\PerformanceDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/challenge/dashboard', PerformanceDashboardController::class);
