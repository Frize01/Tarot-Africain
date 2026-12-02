<?php

namespace App\Games\TarotAfricain;

/**
 * Bilan de fin de partie du Tarot Africain, calculé une seule fois à partir de l'historique des manches
 * ($state['history'], rempli par scoreRound) : courbes des vies, statistiques par joueur, distinctions.
 * Le front l'affiche tel quel (écran de fin de partie).
 */
class TarotSummary
{
    public static function build(array $state, array $players, array $rankings, ?string $reason): array
    {
        $history    = $state['history'] ?? [];
        $startLives = (int) ($state['startLives'] ?? config('tarot_africain.config.' . count($players) . '.lives', 0));
        $rankById   = collect($rankings)->keyBy(fn ($r) => (string) $r['userId']);

        // colonnes du graphique : départ, puis une par manche
        $columns = [['label' => 'Départ', 'cards' => null]];
        foreach ($history as $h) {
            $columns[] = ['label' => 'M' . $h['round'], 'cards' => $h['cards']];
        }

        $out = [];
        foreach ($players as $p) {
            $id    = (string) $p['id'];
            $lives = [$startLives];
            $stats = [
                'roundsPlayed' => 0, 'perfectRounds' => 0, 'accuracy' => 0, 'livesLost' => 0, 'biggestLoss' => 0,
                'bestPerfectStreak' => 0, 'tricksWon' => 0, 'announced' => 0, 'zeroBids' => 0, 'zeroBidsMade' => 0,
            ];
            $streak = 0;
            $last   = $startLives;

            foreach ($history as $h) {
                $r = collect($h['results'])->first(fn ($r) => (string) $r['id'] === $id);
                if ($r !== null) {
                    $last = (int) $r['lives'];
                }
                $lives[] = $last;
                if ($r === null || !empty($r['abandoned'])) {
                    continue; // déjà éliminé, ou abandon (vies retirées d'office) : hors statistiques
                }

                $stats['roundsPlayed']++;
                $stats['livesLost']  += $r['livesLost'];
                $stats['biggestLoss'] = max($stats['biggestLoss'], $r['livesLost']);
                $stats['tricksWon']  += $r['tricksWon'];
                $stats['announced']  += $r['announced'];
                if ($r['livesLost'] === 0) {
                    $stats['perfectRounds']++;
                    $streak++;
                    $stats['bestPerfectStreak'] = max($stats['bestPerfectStreak'], $streak);
                } else {
                    $streak = 0;
                }
                if ($r['announced'] === 0) {
                    $stats['zeroBids']++;
                    if ($r['tricksWon'] === 0) {
                        $stats['zeroBidsMade']++;
                    }
                }
            }
            $stats['accuracy'] = $stats['roundsPlayed']
                ? (int) round($stats['perfectRounds'] * 100 / $stats['roundsPlayed'])
                : 0;

            $rank  = $rankById[$id] ?? null;
            $out[] = [
                'id'       => $id,
                'name'     => $p['name'],
                'rank'     => $rank['rank'] ?? null,
                'isWinner' => (bool) ($rank['isWinner'] ?? false),
                'final'    => (int) ($state['lives'][$id] ?? 0),
                'lives'    => $lives,
                'stats'    => $stats,
                // cumuls ajoutés aux compteurs du joueur (player_stats.counters) : succès sur la durée
                'counters' => array_intersect_key($stats, array_flip(['roundsPlayed', 'perfectRounds', 'tricksWon', 'zeroBidsMade', 'livesLost'])),
            ];
        }

        // vies changées hors manche (abandon entre deux manches, arrêt voté) : colonne « Fin »
        if (collect($out)->contains(fn ($p) => $p['lives'][count($p['lives']) - 1] !== $p['final'])) {
            $columns[] = ['label' => 'Fin', 'cards' => null];
            foreach ($out as &$p) {
                $p['lives'][] = $p['final'];
            }
            unset($p);
        }

        // classement final d'abord
        usort($out, fn ($a, $b) => [$a['rank'] ?? 99, $a['name']] <=> [$b['rank'] ?? 99, $b['name']]);

        return [
            'version'     => 1,
            'reason'      => $reason,
            'rounds'      => count($history),
            'startLives'  => $startLives,
            'durationSec' => isset($state['startedAt'])
                ? (int) round((now()->getTimestampMs() - $state['startedAt']) / 1000)
                : null,
            'columns'     => $columns,
            'players'     => $out,
            'awards'      => self::awards($out),
        ];
    }

    /** Distinctions : le(s) meilleur(s) sur une statistique, à partir d'un seuil pour qu'elle ait du sens. */
    private static function awards(array $players): array
    {
        $defs = [
            ['key' => 'precise', 'icon' => '🎯', 'title' => 'Le plus précis',       'stat' => 'accuracy',          'min' => 1, 'text' => fn ($v) => "{$v} % des manches sans perdre de vie"],
            ['key' => 'streak',  'icon' => '🔥', 'title' => 'Série parfaite',       'stat' => 'bestPerfectStreak', 'min' => 2, 'text' => fn ($v) => "{$v} manches de suite sans perdre de vie"],
            ['key' => 'tricks',  'icon' => '🃏', 'title' => 'Ramasseur de plis',    'stat' => 'tricksWon',         'min' => 1, 'text' => fn ($v) => "{$v} plis remportés"],
            ['key' => 'zero',    'icon' => '0️⃣', 'title' => 'Roi du zéro',          'stat' => 'zeroBidsMade',      'min' => 2, 'text' => fn ($v) => "{$v} annonces de 0 réussies"],
            ['key' => 'fall',    'icon' => '💥', 'title' => 'La plus grosse chute', 'stat' => 'biggestLoss',       'min' => 2, 'text' => fn ($v) => "−{$v} vies en une seule manche"],
        ];

        $awards = [];
        foreach ($defs as $d) {
            $best = max(array_map(fn ($p) => $p['stats'][$d['stat']], $players) ?: [0]);
            if ($best < $d['min']) {
                continue;
            }
            $ids = array_values(array_map(
                fn ($p) => $p['id'],
                array_filter($players, fn ($p) => $p['stats'][$d['stat']] === $best),
            ));
            if (count($players) > 1 && count($ids) === count($players)) {
                continue; // tout le monde à égalité : rien à distinguer
            }
            $awards[] = ['key' => $d['key'], 'icon' => $d['icon'], 'title' => $d['title'], 'text' => ($d['text'])($best), 'playerIds' => $ids];
        }

        return $awards;
    }
}
