<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ClubController;
use App\Http\Controllers\LoginController;


Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'message' => 'Povezano sa serverom', // Promijeniti kada je potrebna prava poruka od servera
        'time' => now()->toIso8601String(),
    ]);
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('auth')->group(function () {
    Route::post('/login', [LoginController::class, 'Login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [LoginController::class, 'Me']);
        Route::post('/logout', [LoginController::class, 'Logout']);
    });
});

Route::get('/clubs', [ClubController::class, 'index']);
Route::post('/clubs', [ClubController::class, 'store']);
Route::get('/clubs/{club}', [ClubController::class, 'show']);
Route::put('/clubs/{club}', [ClubController::class, 'update']);
Route::delete('/clubs/{club}', [ClubController::class, 'destroy']);