<?php

namespace App\Rewards;

/** Succès communs à tous les jeux (parties jouées, victoires). */
class GeneralRewards implements RewardSet
{
    public function achievements(): array
    {
        return [
            Achievement::make('first_win', 'Baptême du feu')->icon('flame')->tier('bronze')
                ->description('Remporter une partie')
                ->when(Condition::total('wins', 1)),

            Achievement::make('regular', 'Habitué')->icon('tankard')->tier('bronze')
                ->description('Jouer 10 parties')
                ->when(Condition::total('played', 10)),

            Achievement::make('veteran', 'Vétéran')->icon('laurel')->tier('silver')
                ->description('Jouer 50 parties')
                ->when(Condition::total('played', 50)),

            Achievement::make('legend', 'Légende')->icon('crown')->tier('gold')
                ->description('Remporter 25 parties')
                ->when(Condition::total('wins', 25)),
        ];
    }
}
