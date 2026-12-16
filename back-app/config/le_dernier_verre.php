<?php

// Règles du « Dernier Verre » (minuteur de tour commun : config/game.php).
return [
    // nombre de joueurs => cartes distribuées à chaque manche.
    // Jeu de 20 cartes (6 As, 6 Dames, 6 Rois, 2 Jokers) : 5 cartes/joueur → 4 joueurs max.
    'config' => [
        2 => ['startCards' => 5],
        3 => ['startCards' => 5],
        4 => ['startCards' => 5],
    ],

    // Verres avant le coma (stades d'ivresse). Au Ne verre, coma certain (proba = drunk / maxDrunk).
    'maxDrunk' => 6,

    // Réglages de la partie modifiables par l'hôte dans le lobby (entiers bornés) — cf. Room::gameSettings.
    'settings' => [
        'maxDrunk' => ['label' => 'Verres avant le coma', 'min' => 3, 'max' => 10, 'default' => 6],
    ],

    // Révélation d'une dénonce : temps d'affichage (coup de poing + plongée + verdict) avant la manche suivante.
    'reveal_display_seconds' => 5,
];
