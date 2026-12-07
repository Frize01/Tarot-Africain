<?php

namespace App\Http\Controllers\Dev;

use App\Game\Support\Presence;
use App\Http\Controllers\Controller;
use App\Models\{Game, Room, User};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * DEV UNIQUEMENT (route déclarée seulement en environnement local) : ouvre une partie
 * « joueur connecté + bots » pour tester rapidement la table (2D / 3D) sans autres joueurs.
 * Les bots sont des comptes invités réutilisés, jamais connectés : passés en IA (« autoplay »),
 * c'est l'IA du serveur (TarotBot) qui joue leurs tours.
 */
class BotGameController extends Controller
{
    private const BOT_NAMES = ['Awa', 'Kofi', 'Nala', 'Issa'];

    public function __invoke(Request $request, Presence $presence)
    {
        $data = $request->validate([
            'game' => 'sometimes|string|exists:games,slug',
            'bots' => 'sometimes|integer|min:1|max:4',
        ]);
        $game = Game::where('slug', $data['game'] ?? 'tarot_africain')->firstOrFail();
        $bots = $data['bots'] ?? 3;
        $user = $request->user();

        // la partie est directement « en cours de lancement » : l'hôte l'initialise en arrivant sur la table
        $room = Room::create([
            'code'      => strtoupper(Str::random(6)),
            'status'    => 'starting',
            'game_id'   => $game->id,
            'is_public' => false,
        ]);
        $room->players()->attach($user->id, ['position' => 0, 'is_ready' => true, 'is_host' => true]);

        foreach (array_slice(self::BOT_NAMES, 0, $bots) as $i => $name) {
            $bot = User::firstOrCreate(
                ['firstname' => $name, 'lastname' => '(bot)', 'is_guest' => true],
                ['email' => null, 'password' => null],
            );
            $room->players()->attach($bot->id, ['position' => $i + 1, 'is_ready' => true, 'is_host' => false]);
            $presence->setAway($room->id, (string) $bot->id, true);
            $presence->setAutoplay($room->id, (string) $bot->id, true);
        }

        return response()->json(['code' => $room->code, 'game' => $game->slug], 201);
    }
}
