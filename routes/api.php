<?php

use Illuminate\Support\Facades\Route;
use Milepost\Http\Controllers\RunController;
use Milepost\Http\Middleware\EnsureApiEnabled;

Route::prefix((string) config('milepost.api.prefix', 'milepost'))
    ->middleware([...(array) config('milepost.api.middleware', ['api']), EnsureApiEnabled::class])
    ->group(function (): void {
        Route::get('runs/{run}', [RunController::class, 'show'])->name('milepost.runs.show');
        Route::post('runs/{run}/cancel', [RunController::class, 'cancel'])->name('milepost.runs.cancel');
        Route::get('signed/runs/{run}', [RunController::class, 'signed'])
            ->middleware('signed')
            ->name('milepost.runs.signed');
    });
