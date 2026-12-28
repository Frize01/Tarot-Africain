<?php

namespace App\Games\LeTonneau;

/**
 * Bilan de fin de partie du « Tonneau » (écran de fin + player_stats.counters), calculé une fois
 * à partir de l'historique des manches ($state['history']).
 */
class TonneauSummary
{
    public static function build(array $state, array $players, array $rankings, ?string $reason): array
    {
        $history  = $state['history'] ?? [];
        $rankById = collect($rankings)->keyBy(fn ($r) => (string) $r['userId']);

        $out = [];
        foreach ($players as $p) {
            $id         = (string) $p['id'];
            $eliminated = !empty($state['out'][$id]);
            $blasts     = collect($history)->filter(fn ($h) => ($h['targetId'] ?? null) === $id)->count();
            $plusOnes   = collect($history)->sum(fn ($h) => (int) ($h['choices'][$id] ?? 0));
            $rank       = $rankById[$id] ?? null;
            $stats      = [
                'roundsPlayed' => count($history),
                'blasts'       => $blasts,
                'plusOnes'     => $plusOnes,
                'survived'     => $eliminated ? 0 : 1,
            ];

            $out[] = [
                'id'         => $id,
                'name'       => $p['name'],
                'rank'       => $rank['rank'] ?? null,
                'isWinner'   => (bool) ($rank['isWinner'] ?? false),
                'lives'      => (int) ($state['lives'][$id] ?? 0),
                'eliminated' => $eliminated ? (int) ($state['eliminatedRound'][$id] ?? 0) : null,
                'stats'      => $stats,
                'counters'   => array_intersect_key($stats, array_flip(['roundsPlayed', 'blasts', 'plusOnes'])),
            ];
        }
        usort($out, fn ($a, $b) => [$a['rank'] ?? 99, $a['name']] <=> [$b['rank'] ?? 99, $b['name']]);

        return [
            'version'     => 1,
            'reason'      => $reason,
            'rounds'      => count($history),
            'startLives'  => (int) ($state['startLives'] ?? 3),
            'durationSec' => isset($state['startedAt'])
                ? (int) round((now()->getTimestampMs() - $state['startedAt']) / 1000)
                : null,
            'players'     => $out,
            'awards'      => [],
        ];
    }
}
