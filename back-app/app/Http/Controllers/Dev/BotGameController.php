<?php

namespace App\Http\Controllers\Dev;

use App\Game\Support\Bots;
use App\Http\Controllers\Controller;
use App\Models\{Game, Room};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * DEV UNIQUEMENT (route déclarée seulement en environnement local) : ouvre une partie
 * « joueur connecté + bots » pour tester rapidement la table (2D / 3D) sans autres joueurs.
 * Les bots sont les mêmes IA que celles ajoutées dans un lobby (App\Game\Support\Bots).
 */
class BotGameController extends Controller
{
    public function __invoke(Request $request, Bots $bots)
    {
        $data = $request->validate([
            'game' => 'sometimes|string|exists:games,slug',
            'bots' => 'sometimes|integer|min:1|max:4',
        ]);
        $game = Game::where('slug', $data['game'] ?? 'tarot_africain')->firstOrFail();
        $user = $request->user();

        // la partie est directement « en cours de lancement » : l'hôte l'initialise en arrivant sur la table
        $room = Room::create([
            'code'      => strtoupper(Str::random(6)),
            'status'    => 'starting',
            'game_id'   => $game->id,
            'is_public' => false,
        ]);
        $room->players()->attach($user->id, ['position' => 0, 'is_ready' => true, 'is_host' => true]);

        for ($i = 0; $i < ($data['bots'] ?? 3); $i++) {
            $bots->addTo($room);
        }
        $bots->seat($room);

        return response()->json(['code' => $room->code, 'game' => $game->slug], 201);
    }
}
