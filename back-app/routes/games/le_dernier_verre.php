<?php

// Actions du « Dernier Verre » (chargé par routes/api.php, déjà sous auth:sanctum).

use App\Games\LeDernierVerre\Http\LeDernierVerreController;
use Illuminate\Support\Facades\Route;

Route::middleware(['room.game:le_dernier_verre', 'throttle:game-actions'])->group(function () {
    Route::prefix('/rooms/{room}/le-dernier-verre')->group(function () {
        Route::post('/deal', [LeDernierVerreController::class, 'deal']);
        Route::post('/play', [LeDernierVerreController::class, 'play']);
        Route::post('/challenge', [LeDernierVerreController::class, 'challenge']);
    });
});
