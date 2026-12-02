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

    public function getGameDetails(Game $game) {
        return response()->json($game->load('tags'), 200);
    }
}
