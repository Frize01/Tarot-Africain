<?php

namespace App\Achievements;

/** Succès communs à tous les jeux (parties jouées, victoires, séries). */
class GeneralAchievements implements AchievementSet
{
    public function definitions(): array
    {
        return [
            [
                'code' => 'first_game', 'icon' => '🃏', 'label' => 'Première partie',
                'description' => 'Terminer ta première partie',
                'goal' => 1, 'progress' => fn (PlayerStatsView $s) => $s->total('played'),
            ],
            [
                'code' => 'first_win', 'icon' => '🏆', 'label' => 'Baptême du feu',
                'description' => 'Remporter une partie',
                'goal' => 1, 'progress' => fn (PlayerStatsView $s) => $s->total('wins'),
            ],
            [
                'code' => 'regular', 'icon' => '🎴', 'label' => 'Habitué',
                'description' => 'Jouer 10 parties',
                'goal' => 10, 'progress' => fn (PlayerStatsView $s) => $s->total('played'),
                'title' => 'Habitué de la table',
            ],
            [
                'code' => 'invincible', 'icon' => '⚔️', 'label' => 'Invincible',
                'description' => "Gagner 3 parties d'affilée",
                'goal' => 3, 'progress' => fn (PlayerStatsView $s) => $s->best('best_streak'),
                'title' => 'En veine',
            ],
            [
                'code' => 'veteran', 'icon' => '🥇', 'label' => 'Vétéran',
                'description' => 'Jouer 50 parties',
                'goal' => 50, 'progress' => fn (PlayerStatsView $s) => $s->total('played'),
                'title' => 'Vétéran',
            ],
            [
                'code' => 'legend', 'icon' => '👑', 'label' => 'Légende',
                'description' => 'Remporter 25 parties',
                'goal' => 25, 'progress' => fn (PlayerStatsView $s) => $s->total('wins'),
                'title' => 'Légende vivante',
            ],
        ];
    }

    /** Titres seuls (sans succès) : voir AchievementSet. */
    public function titles(): array
    {
        return [
            // attribué à la main aux bêta-testeurs (titles:grant ou SQL, voir README)
            ['code' => 'beta_tester', 'label' => "L'Immortel", 'description' => 'Réservé aux bêta-testeurs'],
        ];
    }
}
