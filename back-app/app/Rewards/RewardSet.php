<?php

namespace App\Rewards;

/**
 * Liste de succès : communs à tous les jeux (GeneralRewards) ou propres à un jeu
 * (déclarée dans config('games.rewards'), clé = slug du jeu). Voir le README pour en ajouter.
 */
interface RewardSet
{
    /** @return Achievement[] succès, dans l'ordre d'affichage */
    public function achievements(): array;
}
