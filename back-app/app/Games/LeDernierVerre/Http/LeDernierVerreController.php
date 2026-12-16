<?php

namespace App\Games\LeDernierVerre\Http;

use App\Games\LeDernierVerre\LeDernierVerreEngine;
use App\Http\Controllers\Controller;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Actions propres au « Dernier Verre » (routes/games/le_dernier_verre.php).
 * Le middleware `room.game:le_dernier_verre` garantit que la room est bien une partie de ce jeu
 * et que l'utilisateur en fait partie. L'état (reprise) et l'initialisation sont communs : RoomController.
 */
class LeDernierVerreController extends Controller
{
    public function __construct(private readonly LeDernierVerreEngine $game) {}

    /** Demande sa main : le 1er appel de la manche distribue à tout le monde. */
    public function deal(Request $request, Room $room)
    {
        $hand = $this->game->deal($room->id, (string) $request->user()->id);

        return response()->json(['hand' => $hand]);
    }

    /** Pose 1 à 3 cartes face cachée. */
    public function play(Request $request, Room $room)
    {
        $request->validate([
            'card_ids'   => 'required|array|min:1|max:3',
            'card_ids.*' => 'integer',
        ]);

        try {
            $this->game->play($room->id, (string) $request->user()->id, $request->input('card_ids'));
        } catch (HttpException $e) {
            $this->logRefused($room, $request, 'play', 'cards=' . implode(',', $request->input('card_ids')), $e->getMessage());
            throw $e;
        }

        return response()->json(['message' => 'Cartes posées']);
    }

    /** Dénonce la pose précédente (« Menteur ! »). */
    public function challenge(Request $request, Room $room)
    {
        try {
            $this->game->challenge($room->id, (string) $request->user()->id);
        } catch (HttpException $e) {
            $this->logRefused($room, $request, 'challenge', '', $e->getMessage());
            throw $e;
        }

        return response()->json(['message' => 'Dénonce enregistrée']);
    }

    private function logRefused(Room $room, Request $request, string $action, string $detail, string $reason): void
    {
        Log::warning("{$action} refusé : room {$room->code}, joueur {$request->user()->id}, {$detail} : {$reason}");
    }
}
