<?php

declare(strict_types=1);

use App\Http\Controllers\EmissionFactorController;
use App\Http\Controllers\EmissionsReportController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\PartnerController;
use Illuminate\Support\Facades\Route;

Route::controller(PartnerController::class)
    ->prefix('partners')
    ->name('partners.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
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

Route::get('emission-factors', [EmissionFactorController::class, 'index'])->name('emission-factors.index');

Route::get('reports/emissions', EmissionsReportController::class)->name('reports.emissions');
