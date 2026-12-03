<?php

namespace App\Rewards;

/** Succès et titres communs à tous les jeux (parties jouées, victoires, séries). */
class GeneralRewards implements RewardSet
{
    public function achievements(): array
    {
        return [
            Achievement::make('first_game', 'Première partie')->icon('🃏')
                ->description('Terminer ta première partie')
                ->when(Condition::total('played', 1)),

            Achievement::make('first_win', 'Baptême du feu')->icon('🏆')
                ->description('Remporter une partie')
                ->when(Condition::total('wins', 1)),

            Achievement::make('regular', 'Habitué')->icon('🎴')
                ->description('Jouer 10 parties')
                ->when(Condition::total('played', 10))
                ->unlocks(Title::make('regular', 'Habitué de la table')),

            Achievement::make('invincible', 'Invincible')->icon('⚔️')
                ->description("Gagner 3 parties d'affilée")
                ->when(Condition::bestStreak(3))
                ->unlocks(Title::make('invincible', 'En veine')),

            Achievement::make('veteran', 'Vétéran')->icon('🥇')
                ->description('Jouer 50 parties')
                ->when(Condition::total('played', 50))
                ->unlocks(Title::make('veteran', 'Vétéran')),

            Achievement::make('legend', 'Légende')->icon('👑')
                ->description('Remporter 25 parties')
                ->when(Condition::total('wins', 25))
                ->unlocks(Title::make('legend', 'Légende vivante')),
        ];
    }

    public function titles(): array
    {
        // listes effets: [Flame, Shimmer] (voir TitleEffect)
        return [
            // attribué à la main aux bêta-testeurs (administration ou titles:grant)
            Title::make('beta_tester', "L'Immortel")->description('Réservé aux bêta-testeurs')->manual()
                ->effect(TitleEffect::Flame),
        ];
    }
}
