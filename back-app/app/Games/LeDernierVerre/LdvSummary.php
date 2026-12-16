<?php

namespace App\Games\LeDernierVerre;

/**
 * Bilan de fin de partie du « Dernier Verre », calculé une seule fois à partir de l'historique des
 * manches ($state['history']). Alimente player_stats (counters) et l'écran de fin (facultatif côté front).
 */
class LdvSummary
{
    public static function build(array $state, array $players, array $rankings, ?string $reason): array
    {
        $history  = $state['history'] ?? [];
        $maxDrunk = (int) ($state['maxDrunk'] ?? config('le_dernier_verre.maxDrunk', 6));
        $rankById = collect($rankings)->keyBy(fn ($r) => (string) $r['userId']);

        $out = [];
        foreach ($players as $p) {
            $id       = (string) $p['id'];
            $drunk    = (int) ($state['drunk'][$id] ?? 0);
            $eliminated = !empty($state['out'][$id]);
            // manche où il est tombé dans le coma (null s'il est encore conscient) : affichée au bilan
            $comaRound  = $eliminated ? (int) ($state['eliminatedRound'][$id] ?? 0) : null;
            // manches où il a bu (il figure comme perdant dans une révélation)
            $drinks = collect($history)->filter(fn ($h) => ($h['reveal']['loserId'] ?? null) === $id)->count();
            // dénonces réussies (il accuse et l'autre boit)
            $busts  = collect($history)->filter(
                fn ($h) => ($h['reveal']['challengerId'] ?? null) === $id && empty($h['reveal']['truthful'])
            )->count();

            $rank  = $rankById[$id] ?? null;
            $stats = [
                'roundsPlayed' => count($history),
                'drinksTaken'  => $drinks,
                'busts'        => $busts,
                'survived'     => $eliminated ? 0 : 1,
            ];

            $out[] = [
                'id'        => $id,
                'name'      => $p['name'],
                'rank'      => $rank['rank'] ?? null,
                'isWinner'  => (bool) ($rank['isWinner'] ?? false),
                'drunk'     => $drunk,
                'sobriety'  => max(0, $maxDrunk - $drunk),
                'eliminated' => $comaRound,
                'stats'     => $stats,
                // cumuls ajoutés aux compteurs du joueur (player_stats.counters)
                'counters'  => array_intersect_key($stats, array_flip(['roundsPlayed', 'drinksTaken', 'busts'])),
            ];
        }

        usort($out, fn ($a, $b) => [$a['rank'] ?? 99, $a['name']] <=> [$b['rank'] ?? 99, $b['name']]);

        return [
            'version'     => 1,
            'reason'      => $reason,
            'rounds'      => count($history),
            'maxDrunk'    => $maxDrunk,
            'durationSec' => isset($state['startedAt'])
                ? (int) round((now()->getTimestampMs() - $state['startedAt']) / 1000)
                : null,
            'players'     => $out,
            'awards'      => [],
        ];
    }
}
