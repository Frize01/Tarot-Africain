<?php

namespace App\Games\TarotAfricain;

use App\Achievements\{AchievementSet, FinishedGame, PlayerStatsView};

/**
 * Succès du Tarot Africain. Les cumuls viennent de player_stats.counters (alimentés par
 * TarotSummary : 'counters'), les conditions « check » du bilan de la partie.
 */
class TarotAchievements implements AchievementSet
{
    private const SLUG = 'tarot_africain';

    public function definitions(): array
    {
        $counter = fn (string $key) => fn (PlayerStatsView $s) => $s->counter(self::SLUG, $key);

        return [
            [
                'code' => 'ta_metronome', 'icon' => '🎯', 'label' => 'Métronome',
                'description' => 'Réussir 50 manches sans perdre de vie',
                'goal' => 50, 'progress' => $counter('perfectRounds'),
                'title' => 'Le Métronome',
            ],
            [
                'code' => 'ta_zero', 'icon' => '🕳️', 'label' => 'Roi du néant',
                'description' => 'Réussir 10 annonces de 0 pli',
                'goal' => 10, 'progress' => $counter('zeroBidsMade'),
                'title' => 'Amateur de zéros',
            ],
            [
                'code' => 'ta_tricks', 'icon' => '🧺', 'label' => 'Ramasseur',
                'description' => 'Remporter 200 plis',
                'goal' => 200, 'progress' => $counter('tricksWon'),
            ],
            [
                'code' => 'ta_grace', 'icon' => '🔥', 'label' => 'État de grâce',
                'description' => 'Enchaîner 5 manches sans perdre de vie dans une même partie',
                'check' => fn (FinishedGame $g) => $g->stat('bestPerfectStreak') >= 5,
            ],
            [
                'code' => 'ta_thread', 'icon' => '🪢', 'label' => 'Sur le fil',
                'description' => 'Gagner une partie avec une seule vie restante',
                'check' => fn (FinishedGame $g) => $g->isWinner && ($g->me['final'] ?? null) === 1,
                'title' => 'Miraculé',
            ],
            [
                'code' => 'ta_phoenix', 'icon' => '🦅', 'label' => 'Phénix',
                'description' => 'Gagner une partie après avoir été seul dernier',
                'check' => fn (FinishedGame $g) => $g->isWinner && self::wasAloneLast($g),
                'title' => 'Le Phénix',
            ],
            [
                'code' => 'ta_full_table', 'icon' => '🎪', 'label' => 'Table pleine',
                'description' => 'Gagner une partie à 5 joueurs',
                'check' => fn (FinishedGame $g) => $g->isWinner && $g->players >= 5,
            ],
            [
                'code' => 'ta_untouchable', 'icon' => '🛡️', 'label' => 'Intouchable', 'hidden' => true,
                'description' => 'Gagner une partie sans perdre une seule vie',
                'check' => fn (FinishedGame $g) => $g->isWinner && $g->stat('roundsPlayed') >= 3 && $g->stat('livesLost') === 0,
                'title' => "L'Intouchable",
            ],
        ];
    }

    /** Au moins une manche après laquelle le joueur avait strictement moins de vies que tous les autres joueurs encore en vie. */
    private static function wasAloneLast(FinishedGame $g): bool
    {
        $players = $g->summary['players'] ?? [];
        $mine    = $g->me['lives'] ?? [];
        if (count($players) < 3) {
            return false;
        }
        for ($i = 1; $i < count($mine); $i++) {
            $others = array_filter(
                array_map(fn ($p) => $p['lives'][$i] ?? 0, array_filter($players, fn ($p) => $p['id'] !== $g->me['id'])),
                fn ($l) => $l > 0,
            );
            if (count($others) >= 2 && $mine[$i] > 0 && $mine[$i] < min($others)) {
                return true;
            }
        }

        return false;
    }

    /** Titres seuls (sans succès) : voir AchievementSet. */
    public function titles(): array
    {
        return [];
    }
}
