<?php

// Actions du « Tonneau » (chargé par routes/api.php, déjà sous auth:sanctum).

use App\Games\LeTonneau\Http\LeTonneauController;
use Illuminate\Support\Facades\Route;

Route::middleware(['room.game:le_tonneau', 'throttle:game-actions'])->group(function () {
    Route::prefix('/rooms/{room}/le-tonneau')->group(function () {
        Route::post('/choose', [LeTonneauController::class, 'choose']);
    });
});
