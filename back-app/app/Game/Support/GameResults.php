<?php

namespace App\Game\Support;

use App\Models\{GameResult, Room};

/**
 * Enregistre le classement final d'une partie, commun à tous les jeux.
 * Chaque moteur l'appelle à la fin de la partie avec son propre classement ;
 * les stats (« Mon compte ») et les classements par jeu se basent sur cette table.
 */
class GameResults
{
    /**
     * @param array<int, array{userId: string, rank: int, isWinner: bool, score?: int|null}> $rankings
     *        un élément par joueur ; même rang = ex aequo
     */
    public function record(string $roomId, array $rankings): void
    {
        $room = Room::withTrashed()->findOrFail($roomId);
        $now  = now();

        $rows = array_map(fn ($r) => [
            'room_id'     => $roomId,
            'game_id'     => $room->game_id,
            'user_id'     => (int) $r['userId'],
            'rank'        => $r['rank'],
            'players'     => count($rankings),
            'is_winner'   => $r['isWinner'],
            'score'       => $r['score'] ?? null,
            'finished_at' => $now,
        ], $rankings);

        // idempotent : une partie n'a qu'un résultat par joueur
        GameResult::upsert($rows, ['room_id', 'user_id'], ['rank', 'players', 'is_winner', 'score', 'finished_at']);
    }

    /**
     * Rang « compétition » à partir d'une clé de tri (plus grand = meilleur) : 1, 1, 3…
     *
     * @param array<string, int|float|array> $keys userId => clé (tableaux comparés élément par élément)
     * @return array<string, int> userId => rang
     */
    public static function ranks(array $keys): array
    {
        $ranks = [];
        foreach ($keys as $id => $key) {
            $better = count(array_filter($keys, fn ($other) => $other > $key));
            $ranks[$id] = 1 + $better;
        }

        return $ranks;
    }
}
