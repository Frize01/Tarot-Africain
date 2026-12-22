<?php

// Actions du Tarot Africain (chargé par routes/api.php, déjà sous auth:sanctum).

use App\Games\TarotAfricain\Http\TarotAfricainController;
use Illuminate\Support\Facades\Route;

Route::middleware(['room.game:tarot_africain', 'throttle:game-actions'])->group(function () {
    Route::prefix('/rooms/{room}/tarot-africain')->group(function () {
        Route::post('/deal', [TarotAfricainController::class, 'deal']);
        Route::post('/announce', [TarotAfricainController::class, 'announce']);
        Route::post('/play', [TarotAfricainController::class, 'playCard']);
        Route::post('/next-round', [TarotAfricainController::class, 'nextRound']);
        Route::get('/spectator-hands', [TarotAfricainController::class, 'spectatorHands']);
    });

    // anciennes adresses (front pas encore rechargé après un déploiement) — à retirer
    Route::post('/rooms/{room}/deal', [TarotAfricainController::class, 'deal']);
    Route::post('/rooms/{room}/announce', [TarotAfricainController::class, 'announce']);
    Route::post('/rooms/{room}/play', [TarotAfricainController::class, 'playCard']);
    Route::post('/rooms/{room}/next-round', [TarotAfricainController::class, 'nextRound']);
});
