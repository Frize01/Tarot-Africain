<?php

namespace App\Game\Support;

use App\Models\PlayerStat;
use DateTimeInterface;

/**
 * Compteurs par joueur et par jeu (table player_stats), commun à tous les jeux :
 * mis à jour une seule fois par partie, à la fin (cf. GameResults::record).
 */
class PlayerStats
{
    /**
     * @param array<string, int> $counters cumuls propres au jeu, ajoutés aux précédents
     *        (fournis par le bilan du jeu : $summary['players'][]['counters'])
     */
    public function apply(int $userId, int $gameId, bool $isWinner, array $counters, DateTimeInterface $at): PlayerStat
    {
        $row = PlayerStat::where('user_id', $userId)->where('game_id', $gameId)->lockForUpdate()->first()
            ?? new PlayerStat(['user_id' => $userId, 'game_id' => $gameId, 'played' => 0, 'wins' => 0, 'current_streak' => 0, 'best_streak' => 0]);

        $row->played++;
        if ($isWinner) {
            $row->wins++;
            $row->current_streak++;
            $row->best_streak = max($row->best_streak, $row->current_streak);
        } else {
            $row->current_streak = 0;
        }

        $sum = $row->counters ?? [];
        foreach ($counters as $key => $value) {
            $sum[$key] = ($sum[$key] ?? 0) + (int) $value;
        }
        $row->counters       = $sum ?: null;
        $row->last_played_at = $at;
        $row->save();

        return $row;
    }
}
