<?php

namespace App\Game\Support;

use App\Models\{GameSummary, Room};

/**
 * Bilan de fin de partie, commun à tous les jeux : chaque moteur le calcule une seule fois
 * à la fin de la partie, à partir de l'historique de ses manches ; l'écran de fin le relit tel quel.
 */
class GameSummaries
{
    public function record(string $roomId, array $data): void
    {
        $room = Room::withTrashed()->findOrFail($roomId);

        GameSummary::updateOrCreate(
            ['room_id' => $roomId],
            ['game_id' => $room->game_id, 'data' => $data],
        );
    }

    public function get(string $roomId): ?array
    {
        return GameSummary::where('room_id', $roomId)->value('data');
    }
}
