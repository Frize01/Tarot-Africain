<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TarotAfricainController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    // Utilisateur de la session courante : le front s'en sert pour vérifier que la session est encore valide
    Route::get('/user', [AuthController::class, 'me']);

    // Profil / sécurité
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/password', [ProfileController::class, 'updatePassword']);

    Route::post('/rooms', [RoomController::class, 'create']);
    Route::post('/rooms/{room}/open-room', [RoomController::class, 'makeRoomPublic']);
    Route::delete('/rooms/{room}', [RoomController::class, 'destroy']);

    Route::post('/rooms/{room:code}/join', [RoomController::class, 'join']);
    Route::post('/rooms/{room}/start', [RoomController::class, 'start']);

    // Présence générique (réutilisable par tous les jeux) : away / retour
    Route::get('/rooms/{room}/presence', [RoomController::class, 'getPresence']);
    Route::post('/rooms/{room}/presence', [RoomController::class, 'setPresence']);
    
    Route::get('/rooms/{room:code}/state', [TarotAfricainController::class, 'state']);
    Route::post('/rooms/{room}/dealer', [TarotAfricainController::class, 'setDealer']);
    Route::post('/rooms/{room}/deal', [TarotAfricainController::class, 'deal']);
    Route::post('/rooms/{room}/announce', [TarotAfricainController::class, 'announce']);
    Route::post('/rooms/{room}/play', [TarotAfricainController::class, 'playCard']);
    Route::post('/rooms/{room}/next-round', [TarotAfricainController::class, 'nextRound']);
});




Route::get('/games', [GameController::class, 'getAllGames']);
Route::get('/games/{id}', [GameController::class, 'getGameDetails']);

// Route::get('/rooms/tarot_africain/available', [GameController::class, 'getAvailableAfricanTarotRooms']);
Route::get('/rooms/{game}/available-rooms/{room:id?}', [RoomController::class, 'getAvailableRooms']);

// Limites par IP : contre le test de mots de passe en boucle et la création de comptes / invités en masse
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/guest', [AuthController::class, 'guest'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout']);
