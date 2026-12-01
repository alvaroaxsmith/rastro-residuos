<?php

declare(strict_types=1);

use App\Http\Controllers\EmissionsReportController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\PartnerController;
use Illuminate\Support\Facades\Route;

Route::get('partners', [PartnerController::class, 'index']);
Route::post('partners', [PartnerController::class, 'store']);
Route::get('partners/{id}', [PartnerController::class, 'show']);

Route::post('manifests', [ManifestController::class, 'store']);
Route::get('manifests/{id}', [ManifestController::class, 'show']);
Route::post('manifests/{id}/dispatch', [ManifestController::class, 'dispatch']);
Route::post('manifests/{id}/receive', [ManifestController::class, 'receive']);
Route::post('manifests/{id}/cancel', [ManifestController::class, 'cancel']);
Route::get('manifests/{id}/history', [ManifestController::class, 'history']);

Route::get('reports/emissions', EmissionsReportController::class);
