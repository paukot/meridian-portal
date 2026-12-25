<?php

declare(strict_types=1);

use App\Http\Controllers\Testing\TestControlController;
use Illuminate\Support\Facades\Route;

// Loaded by bootstrap/app.php only when APP_ENV is "testing" (ADR-008).

Route::post('/reset', [TestControlController::class, 'reset'])->name('reset');
Route::post('/seed-scenario', [TestControlController::class, 'seedScenario'])->name('seed-scenario');
Route::post('/expire-reservations', [TestControlController::class, 'expireReservations'])->name('expire-reservations');
Route::post('/expire-quotes', [TestControlController::class, 'expireQuotes'])->name('expire-quotes');
