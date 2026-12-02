<?php

namespace App\Http\Controllers;

use App\Models\Game;

/** Catalogue des jeux (fiche, tags). */
class GameController extends Controller
{
    public function getAllGames() {
        $games = Game::with('tags')->get();
        return response()->json($games, 200);
    }

    public function getGameDetails($id) {
        $game = Game::with('tags')->find($id);
        if (!$game) {
            return response()->json(['message' => 'Jeu non trouvé'], 404);
        }
        return response()->json($game, 200);
    }
}
