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
 */
interface AchievementSet
{
    /** @return array<int, array<string, mixed>> */
    public function definitions(): array;
}
