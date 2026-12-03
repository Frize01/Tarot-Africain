<?php

// Jeux disponibles : slug (colonne games.slug) => moteur (App\Game\Contracts\GameEngine).
// Ajouter un jeu = créer son dossier app/Games/<Jeu>/ puis l'ajouter ici.
return [
    'engines' => [
        'tarot_africain' => App\Games\TarotAfricain\TarotAfricainEngine::class,
    ],

    // Succès propres à chaque jeu (App\Achievements\AchievementSet) ; les succès communs : App\Achievements\GeneralAchievements
    'achievements' => [
        'tarot_africain' => App\Games\TarotAfricain\TarotAchievements::class,
    ],

    // Chiffres clés propres à chaque jeu dans « Mon compte › Parties » (App\Game\Contracts\GameStats)
    'stats' => [
        'tarot_africain' => App\Games\TarotAfricain\TarotStats::class,
    ],
];
