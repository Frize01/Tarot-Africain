<?php

// Jeux disponibles : slug (colonne games.slug) => moteur (App\Game\Contracts\GameEngine).
// Ajouter un jeu = créer son dossier app/Games/<Jeu>/ puis l'ajouter ici.
return [
    'engines' => [
        'tarot_africain' => App\Games\TarotAfricain\TarotAfricainEngine::class,
    ],
];
