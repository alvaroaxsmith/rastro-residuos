<?php

declare(strict_types=1);

use App\Http\Controllers\AuthTokenController;
use App\Http\Controllers\EmissionFactorController;
use App\Http\Controllers\EmissionsReportController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('emission-factors', [EmissionFactorController::class, 'index'])->name('emission-factors.index');
Route::post('auth/tokens', [AuthTokenController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('auth.tokens.store');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::delete('auth/tokens/current', [AuthTokenController::class, 'destroy'])->name('auth.tokens.destroy');

    Route::controller(MeController::class)
        ->prefix('me')
        ->name('me.')
        ->group(function (): void {
            Route::get('/', 'show')->name('show');
            Route::put('password', 'updatePassword')->name('password.update');
        });

    Route::controller(PartnerController::class)
        ->prefix('partners')
        ->name('partners.')
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{id}', 'show')->name('show');
        });

    Route::controller(ManifestController::class)
        ->prefix('manifests')
        ->name('manifests.')
        ->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::get('{id}', 'show')->name('show');
            Route::post('{id}/dispatch', 'dispatch')->name('dispatch');
            Route::post('{id}/receive', 'receive')->name('receive');
            Route::post('{id}/cancel', 'cancel')->name('cancel');
            Route::get('{id}/history', 'history')->name('history');
        });

    Route::controller(VehicleController::class)
        ->prefix('vehicles')
        ->name('vehicles.')
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::delete('{id}', 'destroy')->name('destroy');
        });

    Route::get('reports/emissions', EmissionsReportController::class)->name('reports.emissions');
});
