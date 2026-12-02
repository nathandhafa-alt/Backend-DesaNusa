<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RegionAndVillageController;
use App\Http\Controllers\Api\VillagePotentialController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'DESANUSA API is running',
    ]);
});

// Auth
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Public Wilayah, Profil Desa & Potensi Desa
Route::get('/provinces', [RegionAndVillageController::class, 'provinces']);
Route::get('/regencies', [RegionAndVillageController::class, 'regencies']);
Route::get('/districts', [RegionAndVillageController::class, 'districts']);
Route::get('/villages', [RegionAndVillageController::class, 'villages']);
Route::get('/villages/{villageId}/profile', [RegionAndVillageController::class, 'showVillageProfile']);

Route::get('/potentials', [VillagePotentialController::class, 'index']);
Route::get('/potentials/{id}', [VillagePotentialController::class, 'show']);

// Protected Endpoints
Route::middleware('auth:sanctum')->group(function () {
    Route::put('/villages/{villageId}/profile', [RegionAndVillageController::class, 'upsertVillageProfile'])
        ->middleware('permission:villages.manage');

    Route::post('/potentials', [VillagePotentialController::class, 'store'])
        ->middleware('permission:potentials.manage');
    Route::put('/potentials/{id}', [VillagePotentialController::class, 'update'])
        ->middleware('permission:potentials.manage');
    Route::delete('/potentials/{id}', [VillagePotentialController::class, 'archive'])
        ->middleware('permission:potentials.manage');
});