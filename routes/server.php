<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use SevenDays\ModsController;
use SevenDays\OverviewController;
use SevenDays\PlanController;
use SevenDays\PlayersController;
use SevenDays\SettingsController;
use SevenDays\WorldsController;

// /api/client/servers/{server}/extensions/sevendays. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [OverviewController::class, 'here']);
Route::get('/overview', [OverviewController::class, 'overview'])->middleware('throttle:60,1,sevendays-overview');
Route::get('/now', [OverviewController::class, 'now']);
Route::get('/settings', [SettingsController::class, 'index']);
Route::get('/players', [PlayersController::class, 'index'])->middleware('throttle:40,1,sevendays-people');
Route::get('/players/offers', [PlayersController::class, 'offers'])->middleware('throttle:20,1,sevendays-offers');
Route::get('/worlds', [WorldsController::class, 'index'])->middleware('throttle:40,1,sevendays-list');
Route::get('/worlds/link', [WorldsController::class, 'link'])->middleware('throttle:20,1,sevendays-link');
Route::get('/mods', [ModsController::class, 'index']);
Route::get('/plan', [PlanController::class, 'index']);

// The panel counts a limit without a name of its own for all extensions together: used up here, it would shut the pages of others. So each kind has its own.
Route::middleware('throttle:30,1,sevendays-server')->group(function (): void {
    Route::post('/say', [OverviewController::class, 'say']);
    Route::post('/save', [OverviewController::class, 'save']);
    Route::post('/restart', [OverviewController::class, 'restart']);
    Route::delete('/jobs/{job}', [OverviewController::class, 'cancel'])->whereNumber('job');
    Route::put('/plan/restart', [PlanController::class, 'restart']);
    Route::put('/plan/tell', [PlanController::class, 'tell']);
});
Route::middleware('throttle:30,1,sevendays-settings')->group(function (): void {
    Route::post('/settings', [SettingsController::class, 'save']);
    Route::post('/settings/back', [SettingsController::class, 'back']);
});
Route::middleware('throttle:30,1,sevendays-players')->group(function (): void {
    Route::post('/players', [PlayersController::class, 'act']);
    Route::post('/players/undo', [PlayersController::class, 'undo']);
});
Route::middleware('throttle:30,1,sevendays-worlds')->group(function (): void {
    Route::post('/worlds/copy', [WorldsController::class, 'copy']);
    Route::post('/worlds/back', [WorldsController::class, 'back']);
    Route::post('/worlds/choose', [WorldsController::class, 'choose']);
    Route::post('/worlds/fresh', [WorldsController::class, 'fresh']);
    Route::post('/worlds/drop', [WorldsController::class, 'drop']);
    Route::post('/worlds/forget', [WorldsController::class, 'forget']);
});
Route::middleware('throttle:30,1,sevendays-mods')->group(function (): void {
    Route::put('/mods', [ModsController::class, 'turn']);
    Route::post('/mods/upload', [ModsController::class, 'upload']);
    Route::post('/mods/take', [ModsController::class, 'take']);
    Route::post('/mods/fetch', [ModsController::class, 'fetch']);
    Route::post('/mods/drop', [ModsController::class, 'drop']);
    Route::post('/mods/gone', [ModsController::class, 'gone']);
});
