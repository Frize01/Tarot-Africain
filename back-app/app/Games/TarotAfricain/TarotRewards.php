<?php

namespace App\Games\TarotAfricain;

use App\Rewards\{Achievement, Condition, FinishedGame, RewardSet, Title};

/**
 * Succès et titres du Tarot Africain. Les cumuls viennent de player_stats.counters (alimentés par
 * TarotSummary : 'counters'), les conditions sur une partie de son bilan (FinishedGame).
 */
class TarotRewards implements RewardSet
{
    /** « Intouchable » : vies minimum au départ (l'hôte peut en mettre moins dans le lobby). */
    private const UNTOUCHABLE_MIN_LIVES = 5;

    private const GAME = 'tarot_africain';

    public function achievements(): array
    {
        return [
            Achievement::make('ta_metronome', 'Métronome')->icon('🎯')
                ->description('Réussir 50 manches sans perdre de vie')
                ->when(Condition::counter(self::GAME, 'perfectRounds', 50))
                ->unlocks(Title::make('ta_metronome', 'Le Métronome')),

            Achievement::make('ta_zero', 'Roi du néant')->icon('🕳️')
                ->description('Réussir 10 annonces de 0 pli')
                ->when(Condition::counter(self::GAME, 'zeroBidsMade', 10))
                ->unlocks(Title::make('ta_zero', 'Amateur de zéros')),

            Achievement::make('ta_tricks', 'Ramasseur')->icon('🧺')
                ->description('Remporter 200 plis')
                ->when(Condition::counter(self::GAME, 'tricksWon', 200)),

            Achievement::make('ta_grace', 'État de grâce')->icon('🔥')
                ->description('Enchaîner 5 manches sans perdre de vie dans une même partie')
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->stat('bestPerfectStreak') >= 5)),

            Achievement::make('ta_thread', 'Sur le fil')->icon('🪢')
                ->description('Gagner une partie avec une seule vie restante')
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->isWinner && ($g->me['final'] ?? null) === 1))
                ->unlocks(Title::make('ta_thread', 'Miraculé')),

            Achievement::make('ta_phoenix', 'Phénix')->icon('🦅')
                ->description('Gagner une partie après avoir été seul dernier')
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->isWinner && self::wasAloneLast($g)))
                ->unlocks(Title::make('ta_phoenix', 'Le Phénix')),

            Achievement::make('ta_full_table', 'Table pleine')->icon('🎪')
                ->description('Gagner une partie à 5 joueurs')
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->isWinner && $g->players >= 5)),

            Achievement::make('ta_untouchable', 'Intouchable')->icon('🛡️')->hidden()
                ->description('Gagner une partie sans perdre une seule vie')
                // au moins 5 vies au départ : avec moins (réglage de l'hôte), ce serait trop facile
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->isWinner && $g->stat('roundsPlayed') >= 3 && $g->stat('livesLost') === 0
                    && ($g->summary['startLives'] ?? 10) >= self::UNTOUCHABLE_MIN_LIVES))
                ->unlocks(Title::make('ta_untouchable', "L'Intouchable")),
        ];
    }

    public function titles(): array
    {
        return [];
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
}
