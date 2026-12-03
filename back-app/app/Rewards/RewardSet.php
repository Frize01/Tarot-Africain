<?php

namespace App\Rewards;

/**
 * Liste de succès et de titres : communs à tous les jeux (GeneralRewards) ou propres à un jeu
 * (déclarée dans config('games.rewards'), clé = slug du jeu). Voir le README pour en ajouter.
 */
interface RewardSet
{
    /** @return Achievement[] succès, dans l'ordre d'affichage (avec les titres qu'ils débloquent) */
    public function achievements(): array;

    /** @return Title[] titres seuls, sans succès */
    public function titles(): array;
}
