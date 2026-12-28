<?php

namespace App\Games\LeTonneau\Http;

use App\Games\LeTonneau\LeTonneauEngine;
use App\Http\Controllers\Controller;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Actions propres au « Tonneau » (routes/games/le_tonneau.php). L'état et l'initialisation sont
 * communs (RoomController) ; le middleware `room.game:le_tonneau` vérifie la room et le joueur.
 */
class LeTonneauController extends Controller
{
    public function __construct(private readonly LeTonneauEngine $game) {}

    /** Choix secret de la manche : 0 ou +1. */
    public function choose(Request $request, Room $room)
    {
        $request->validate(['value' => 'required|integer|in:0,1']);

        try {
            $this->game->choose($room->id, (string) $request->user()->id, (int) $request->input('value'));
        } catch (HttpException $e) {
            Log::warning("choose refusé : room {$room->code}, joueur {$request->user()->id} : {$e->getMessage()}");
            throw $e;
        }

        return response()->json(['message' => 'Choix enregistré']);
    }
}
