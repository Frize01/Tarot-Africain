<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\GameHistoryController;
use App\Http\Controllers\Admin;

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
    // Stats du joueur (tous les jeux)
    Route::get('/me/stats', [StatsController::class, 'me']);
    // Historique des parties (« Mon compte › Parties »)
    Route::get('/me/games', [GameHistoryController::class, 'index']);
    Route::get('/me/games/overview', [GameHistoryController::class, 'overview']);
    // Succès et titres (tous les jeux)
    Route::get('/me/achievements', [StatsController::class, 'achievements']);
    Route::put('/me/title', [StatsController::class, 'setTitle']);
    // apparence du personnage 3D (miroir de la crypte)
    Route::put('/me/look', [\App\Http\Controllers\LookController::class, 'update']);
    // boutique : acheter un élément de personnalisation
    Route::post('/shop/purchases', [\App\Http\Controllers\ShopController::class, 'buy'])->middleware('throttle:game-actions');

    Route::post('/rooms', [RoomController::class, 'create']);
    Route::post('/rooms/{room}/open-room', [RoomController::class, 'makeRoomPublic']);
    Route::delete('/rooms/{room}', [RoomController::class, 'destroy']);

    Route::post('/rooms/{room:code}/join', [RoomController::class, 'join']);
    Route::post('/rooms/{room}/start', [RoomController::class, 'start']);
    Route::put('/rooms/{room}/settings', [RoomController::class, 'updateSettings']);
    // IA ajoutées / retirées par l'hôte dans le lobby
    Route::post('/rooms/{room}/bots', [RoomController::class, 'addBot'])->middleware('throttle:game-actions');
    Route::delete('/rooms/{room}/bots/{bot}', [RoomController::class, 'removeBot'])->middleware('throttle:game-actions');
    // (hôte, lobby) expulser un joueur humain
    Route::delete('/rooms/{room}/players/{player}', [RoomController::class, 'kick'])->middleware('throttle:game-actions');

    // Présence (tous les jeux) : away / retour
    Route::get('/rooms/{room}/presence', [RoomController::class, 'getPresence']);
    Route::post('/rooms/{room}/presence', [RoomController::class, 'setPresence'])->middleware('throttle:presence');

    // Réconciliation (tous les jeux) : où ce joueur doit-il être ? (lobby / jeu / salon fermé)
    // Source de vérité serveur du routage lobby↔table, indépendante des events WebSocket.
    Route::get('/rooms/{code}/location', [RoomController::class, 'location']);

    // Partie en cours (tous les jeux) : reprise après refresh, initialisation par l'host
    Route::get('/rooms/{room:code}/state', [RoomController::class, 'state']);
    Route::post('/rooms/{room}/game/init', [RoomController::class, 'initGame']);
    // Abandon définitif et votes des joueurs (arrêter la partie, passer un absent en IA)
    Route::post('/rooms/{room}/abandon', [RoomController::class, 'abandon'])->middleware('throttle:game-actions');
    Route::post('/rooms/{room}/votes', [RoomController::class, 'startVote'])->middleware('throttle:game-actions');
    Route::post('/rooms/{room}/votes/current', [RoomController::class, 'castVote'])->middleware('throttle:game-actions');
    // Pause / reprise par l'hôte, et parties en cours du joueur (fiche du jeu)
    Route::post('/rooms/{room}/pause', [RoomController::class, 'pause'])->middleware('throttle:game-actions');
    Route::post('/rooms/{room}/resume', [RoomController::class, 'resume'])->middleware('throttle:game-actions');
    // revanche (« Rejouer ») : où elle en est, et la créer / la rejoindre
    Route::get('/rooms/{room}/rematch', [RoomController::class, 'rematchStatus']);
    Route::post('/rooms/{room}/rematch', [RoomController::class, 'rematch'])->middleware('throttle:game-actions');
    Route::get('/me/games/{game:slug}/running', [RoomController::class, 'myRunningGames']);
    // Bilan de fin de partie (tous les jeux)
    // DEV UNIQUEMENT : partie « moi + bots » pour tester la table (cf. Dev\BotGameController)
    if (app()->isLocal()) {
        Route::post('/dev/bot-game', \App\Http\Controllers\Dev\BotGameController::class);
    }

    Route::get('/rooms/{room}/summary', [RoomController::class, 'summary']);
    // ancienne adresse (front pas encore rechargé après un déploiement) — à retirer
    Route::post('/rooms/{room}/dealer', [RoomController::class, 'initGame']);

    // Administration (utilisateurs admin uniquement : Gate « admin ») : succès, titres, cosmétiques, joueurs
    Route::prefix('admin')->name('admin.')->middleware('can:admin')->group(function () {
        Route::get('/title-effects', [Admin\TitleController::class, 'effects']);
        Route::apiResource('titles', Admin\TitleController::class);
        Route::get('/titles/{title}/holders', [Admin\TitleController::class, 'holders']);

        Route::apiResource('achievements', Admin\AchievementController::class);
        Route::put('/achievements/{achievement}/rewards', [Admin\AchievementController::class, 'rewards']);
        Route::get('/achievements/{achievement}/holders', [Admin\AchievementHolderController::class, 'index']);
        Route::post('/achievements/{achievement}/holders', [Admin\AchievementHolderController::class, 'store']);
        Route::delete('/achievements/{achievement}/holders/{user}', [Admin\AchievementHolderController::class, 'destroy']);

        Route::get('/cosmetics', [Admin\CosmeticController::class, 'index']);
        Route::get('/cosmetics/{cosmetic}', [Admin\CosmeticController::class, 'show']);
        Route::get('/cosmetics/{cosmetic}/holders', [Admin\CosmeticController::class, 'holders']);
        Route::put('/cosmetics/{cosmetic}/price', [Admin\CosmeticController::class, 'price']);

        Route::get('/players', [Admin\PlayerController::class, 'index']);
        Route::get('/players/{player}', [Admin\PlayerController::class, 'show']);
        Route::patch('/players/{player}', [Admin\PlayerController::class, 'update']);
        Route::post('/players/{player}/reset-password', [Admin\PlayerController::class, 'resetPassword']);
        Route::post('/players/{player}/gold', [Admin\PlayerController::class, 'adjustGold']);
    });

    // Actions propres à chaque jeu : un fichier par jeu
    foreach (glob(__DIR__ . '/games/*.php') as $gameRoutes) {
        require $gameRoutes;
    }
});




// Catalogue : un jeu est désigné par son slug (ex. tarot_africain), comme dans les URL du front
Route::get('/games', [GameController::class, 'getAllGames']);
// éléments de personnalisation (miroir de la crypte) ; verrouillés selon le joueur s'il est connecté
Route::get('/cosmetics', [\App\Http\Controllers\LookController::class, 'cosmetics']);
Route::get('/games/{game:slug}/rooms/{room:id?}', [RoomController::class, 'getAvailableRooms']);
Route::get('/games/{game:slug}/leaderboard', [StatsController::class, 'leaderboard']);
// anciennes adresses par id (front pas encore rechargé après un déploiement) — à retirer
Route::get('/games/{game:id}', [GameController::class, 'getGameDetails'])->whereNumber('game');
Route::get('/rooms/{game:id}/available-rooms/{room:id?}', [RoomController::class, 'getAvailableRooms']);
Route::get('/games/{game:slug}', [GameController::class, 'getGameDetails']);

// Télémétrie : erreurs JS du front (public — les invités plantent aussi — mais throttlé et borné)
Route::post('/client-error', [\App\Http\Controllers\ClientErrorController::class, 'store'])->middleware('throttle:30,1');

// Limites par IP : contre le test de mots de passe en boucle et la création de comptes / invités en masse
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/guest', [AuthController::class, 'guest'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout']);
