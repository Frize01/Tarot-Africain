<?php

namespace Tests\Fixtures;

use App\Models\{Achievement as AchievementRecord, Title};
use App\Rewards\{Achievement, Condition, FinishedGame, RewardCatalog, RewardSet};

/**
 * Succès d'un jeu pour les tests (le Tarot n'en a plus pour l'instant) : cumul du jeu,
 * condition sur une partie, succès secret. À brancher avec
 * config(['games.rewards.tarot_africain' => GameRewardsForTest::class]).
 */
class GameRewardsForTest implements RewardSet
{
    public function achievements(): array
    {
        return [
            Achievement::make('ta_metronome', 'Métronome')->icon('🎯')
                ->description('Réussir 50 manches sans perdre de vie')
                ->when(Condition::counter('tarot_africain', 'perfectRounds', 50)),

            Achievement::make('ta_zero', 'Roi du néant')->icon('🕳️')
                ->description('Réussir 10 annonces de 0 pli')
                ->when(Condition::counter('tarot_africain', 'zeroBidsMade', 10)),

            Achievement::make('ta_thread', 'Sur le fil')->icon('🪢')
                ->description('Gagner une partie avec une seule vie restante')
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->isWinner && ($g->me['final'] ?? null) === 1)),

            Achievement::make('ta_untouchable', 'Intouchable')->icon('🛡️')->hidden()
                ->description('Gagner une partie sans perdre une seule vie')
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->isWinner && $g->stat('roundsPlayed') >= 3 && $g->stat('livesLost') === 0)),
        ];
    }

    /** Crée un titre donné par un succès (comme dans l'administration) ; renvoie son id. */
    public static function title(string $achievementCode, string $label): int
    {
        app(RewardCatalog::class)->ensureSynced();
        $title = Title::create(['code' => $achievementCode, 'label' => $label]);
        AchievementRecord::where('code', $achievementCode)->firstOrFail()->titles()->attach($title->id);

        return $title->id;
    }
}
