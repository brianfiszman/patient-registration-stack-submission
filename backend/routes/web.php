<?php

declare(strict_types=1);

use App\Http\Controllers\MetricsController;
use Illuminate\Support\Facades\Route;

Route::get('/metrics', MetricsController::class)->name('metrics');
