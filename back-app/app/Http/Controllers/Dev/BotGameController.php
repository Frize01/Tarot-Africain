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
            // siège du joueur (0 = premier) : tester la pièce vue depuis une autre place
            'place' => 'sometimes|integer|min:0|max:4',
            // pièce 3D (cf. config('game.rooms'))
            'room'  => 'sometimes|string|in:' . implode(',', array_keys(config('game.rooms', []))),
        ]);
        $game = Game::where('slug', $data['game'] ?? 'tarot_africain')->firstOrFail();
        $user = $request->user();

        // la partie est directement « en cours de lancement » : l'hôte l'initialise en arrivant sur la table
        $room = Room::create([
            'code'      => strtoupper(Str::random(6)),
            'status'    => 'starting',
            'game_id'   => $game->id,
            'is_public' => false,
            'settings'  => isset($data['room']) ? ['room' => $data['room']] : null,
        ]);
        $room->players()->attach($user->id, ['position' => 0, 'is_ready' => true, 'is_host' => true]);

        $count = $data['bots'] ?? 3;
        for ($i = 0; $i < $count; $i++) {
            $bots->addTo($room);
        }
        // le joueur passe au siège demandé, les bots gardent leur ordre autour de lui
        $order = $room->players()->where('users.id', '!=', $user->id)->orderBy('room_player.position')->pluck('users.id')->all();
        array_splice($order, min($data['place'] ?? 0, $count), 0, [$user->id]);
        foreach ($order as $position => $id) {
            $room->players()->updateExistingPivot($id, ['position' => $position]);
        }
        $bots->seat($room);

        return response()->json(['code' => $room->code, 'game' => $game->slug], 201);
    }
}
