<?php

// Jeux disponibles : slug (colonne games.slug) => moteur (App\Game\Contracts\GameEngine).
// Ajouter un jeu = créer son dossier app/Games/<Jeu>/ puis l'ajouter ici.
return [
    'engines' => [
        'tarot_africain'   => App\Games\TarotAfricain\TarotAfricainEngine::class,
        'le_dernier_verre' => App\Games\LeDernierVerre\LeDernierVerreEngine::class,
        'le_tonneau'       => App\Games\LeTonneau\LeTonneauEngine::class,
    ],

    // Succès et titres propres à chaque jeu (App\Rewards\RewardSet) ; ceux communs à tous : App\Rewards\GeneralRewards
    'rewards' => [
        'tarot_africain' => App\Games\TarotAfricain\TarotRewards::class,
    ],

    // Chiffres clés propres à chaque jeu dans « Mon compte › Parties » (App\Game\Contracts\GameStats)
    'stats' => [
        'tarot_africain' => App\Games\TarotAfricain\TarotStats::class,
    ],
];
