<?php

namespace App\Achievements;

/**
 * Liste de succès : les succès communs (GeneralAchievements) ou ceux d'un jeu
 * (déclarés dans config('games.achievements'), clé = slug du jeu).
 *
 * Chaque succès est un tableau :
 *  - code        string   identifiant stable (lien entre la base et la condition)
 *  - label       string   nom affiché
 *  - description string   comment l'obtenir
 *  - icon        string   emoji
 *  - hidden      bool     secret : décrit seulement une fois obtenu (défaut : false)
 *  - goal + progress      objectif chiffré : fn (PlayerStatsView $s): int, obtenu quand progress >= goal
 *  - check                condition sur une partie terminée : fn (FinishedGame $g): bool
 *  - title       ?string  titre débloqué avec ce succès
 *
 * Titres seuls (sans succès), dans titles() :
 *  - code, label           comme un succès (code distinct de ceux des succès qui ont un titre)
 *  - description ?string   comment l'obtenir (affiché tant qu'il n'est pas obtenu)
 *  - hidden      bool      secret
 *  - goal + progress / check : condition, comme un succès ; sans condition, il est attribué à la main
 *    (php artisan titles:grant <email> <code>)
 */
interface AchievementSet
{
    /** @return array<int, array<string, mixed>> */
    public function definitions(): array;

    /** @return array<int, array<string, mixed>> */
    public function titles(): array;
}
