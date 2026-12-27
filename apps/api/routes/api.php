<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ClubController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\RefereeController;
use App\Http\Controllers\CoachController;
use App\Http\Controllers\ClubTeamController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\HallController;
use App\Http\Controllers\RosterController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MatchStateController;
use App\Http\Controllers\MatchFinishController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\MatchEventController;
use App\Http\Controllers\LeagueSeasonController;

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

// Dobne kategorije (KOSH-48) – x-roles: [admin]
// TODO login: grupi dodati ->middleware(['auth:sanctum', 'role:admin'])
Route::group([], function () {
    Route::apiResource('categories', CategoryController::class);
});
Route::get('/players', [PlayerController::class, 'index']);
Route::post('/players', [PlayerController::class, 'store']);
Route::get('/players/{player}', [PlayerController::class, 'show']);
Route::put('/players/{player}', [PlayerController::class, 'update']);
Route::delete('/players/{player}', [PlayerController::class, 'destroy']);

Route::get('/coaches', [CoachController::class, 'index']);
Route::post('/coaches', [CoachController::class, 'store']);
Route::get('/coaches/{coach}', [CoachController::class, 'show']);
Route::put('/coaches/{coach}', [CoachController::class, 'update']);
Route::delete('/coaches/{coach}', [CoachController::class, 'destroy']);

Route::get('/referees', [RefereeController::class, 'index']);
Route::post('/referees', [RefereeController::class, 'store']);
Route::get('/referees/{referee}', [RefereeController::class, 'show']);
Route::put('/referees/{referee}', [RefereeController::class, 'update']);
Route::delete('/referees/{referee}', [RefereeController::class, 'destroy']);

Route::get('/halls', [HallController::class, 'index']);
Route::post('/halls', [HallController::class, 'store']);
Route::get('/halls/{hall}', [HallController::class, 'show']);
Route::put('/halls/{hall}', [HallController::class, 'update']);
Route::delete('/halls/{hall}', [HallController::class, 'destroy']);

Route::get('/club-teams', [ClubTeamController::class, 'index']);
Route::post('/club-teams', [ClubTeamController::class, 'store']);
Route::get('/club-teams/{club_team}', [ClubTeamController::class, 'show']);
Route::put('/club-teams/{club_team}', [ClubTeamController::class, 'update']);
Route::delete('/club-teams/{club_team}', [ClubTeamController::class, 'destroy']);

Route::get('/club-teams/{club_team}/rosters/{season}/players', [RosterController::class, 'index']);
Route::post('/club-teams/{club_team}/rosters/{season}/players', [RosterController::class, 'store']);
Route::delete('/club-teams/{club_team}/rosters/{season}/players/{player}', [RosterController::class, 'destroy']);

Route::get('/users', [UserController::class, 'index']);
Route::post('/users', [UserController::class, 'store']);
Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user');
Route::get('/users/roles/{user}', [UserController::class, 'getByRole']);
Route::put('/users/{user}', [UserController::class, 'update']);
Route::delete('/users/{user}', [UserController::class, 'destroy']);

Route::get('/matches', [MatchController::class, 'index']);
Route::post('/matches', [MatchController::class, 'store']);
Route::get('/matches/{match}', [MatchController::class, 'show'])->whereNumber('match');
Route::put('/matches/{match}', [MatchController::class, 'update'])->whereNumber('match');
Route::delete('/matches/{match}', [MatchController::class, 'destroy'])->whereNumber('match');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/matches/played', [MatchController::class, 'getPlayedMatches']);
    Route::get('/matches/upcoming', [MatchController::class, 'getUpcomingMatches']);
});

Route::get('/leagueSeason', [LeagueSeasonController::class, 'index']);

Route::middleware('auth:sanctum')->get('/matches/{match}/state', [MatchStateController::class, 'show']);

Route::middleware('auth:sanctum')->post('/matches/{match}/finish', [MatchFinishController::class, 'store']);

Route::middleware('auth:sanctum')->post('/matches/{match}/events', [MatchEventController::class, 'store']);

Route::middleware('auth:sanctum')->post('/matches/{match}/events/{event}/undo', [MatchEventController::class, 'undo']);
