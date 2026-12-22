<?php

namespace App\Games\TarotAfricain\Http;

use App\Games\TarotAfricain\TarotAfricainEngine;
use App\Http\Controllers\Controller;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Actions propres au Tarot Africain (routes/games/tarot_africain.php).
 * Le middleware `room.game:tarot_africain` garantit que la room est une partie de Tarot
 * et que l'utilisateur en fait partie. L'état (reprise) et l'initialisation sont communs : RoomController.
 */
class TarotAfricainController extends Controller
{
    public function __construct(private readonly TarotAfricainEngine $game) {}

    public function deal(Request $request, Room $room) {
        // Distribue les cartes et retourne la main du joueur qui a cliqué
        $userId = (string) $request->user()->id;
        $hand   = $this->game->deal($room->id, $userId);

        // manche à 1 carte : main vide (on ne voit pas sa carte), mais les cartes des autres
        return response()->json([
            'hand'       => $hand,
            'blindCards' => (object) $this->game->blindCards($room->id, $userId),
        ]);
    }

    /** Mode spectateur : mains des autres joueurs, pour un joueur éliminé si l'hôte l'autorise. */
    public function spectatorHands(Request $request, Room $room) {
        $hands = $this->game->spectatorHands($room, (string) $request->user()->id);
        if ($hands === null) {
            return response()->json(['message' => 'Mains non visibles.'], 403);
        }

        return response()->json(['hands' => (object) $hands]);
    }

    public function announce(Request $request, Room $room) {
        $request->validate(['count' => 'required|integer|min:0']);

        $success = $this->game->announce(
            $room->id,
            (string) $request->user()->id,
            $request->input('count')
        );

        if (!$success) {
            $this->logRefused($room, $request, 'announce', "count={$request->input('count')}", 'annonce invalide');
            return response()->json(['message' => 'Annonce invalide (Règle du dernier ou pas votre tour)'], 400);
        }

        return response()->json(['message' => 'Annonce enregistrée']);
    }

    public function playCard(Request $request, Room $room) {
        $request->validate([
            'card_id' => 'required|integer',
            'excuse_value' => 'nullable|integer'
        ]);

        try {
            $this->game->playCard(
                $room->id,
                (string) $request->user()->id,
                $request->input('card_id'),
                $request->input('excuse_value')
            );
        } catch (HttpException $e) {
            $this->logRefused($room, $request, 'play', "card={$request->input('card_id')}", $e->getMessage());
            throw $e;
        }

        return response()->json(['message' => 'Carte jouée']);
    }

    /**
     * Trace une action refusée : des refus en rafale signalent un écran qui n'est plus à jour
     * (messages temps réel perdus). Cf. incident prod du 6 déc. 2026.
     */
    private function logRefused(Room $room, Request $request, string $action, string $detail, string $reason): void
    {
        Log::warning("{$action} refusé : room {$room->code}, joueur {$request->user()->id}, {$detail} : {$reason}");
    }

    // Écran de fin de manche : seul l'host lance la manche suivante.
    public function nextRound(Request $request, Room $room) {
        if (!$room->isHost($request->user()->id)) {
            return response()->json(['message' => "Seul l'host peut lancer la manche suivante."], 403);
        }
        $request->validate(['round' => 'required|integer|min:1']);

        $this->game->nextRound($room->id, (int) $request->input('round'));
        return response()->json(['message' => 'Manche suivante lancée']);
    }
}
