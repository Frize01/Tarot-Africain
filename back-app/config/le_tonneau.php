<?php

// Règles du « Tonneau » (minuteur commun : config/game.php).
return [
    // Vies au départ (réglable par l'hôte dans le lobby, cf. Room::gameSettings).
    'lives' => 3,

    'settings' => [
        'lives' => ['label' => 'Vies au départ', 'min' => 1, 'max' => 10, 'default' => 3],
    ],

    // Temps pour choisir 0 ou +1 (tous en même temps).
    'choice_seconds' => 13,
    // 1re manche : attente en plus, le temps que tout le monde arrive à la table (choix déjà possibles).
    // S'ajoute au délai de grâce commun du 1er tour (game.first_turn_grace_seconds).
    'first_round_extra_seconds' => 7,

    // Révélation : le calcul s'affiche (le choix de chaque joueur l'un après l'autre, puis le total),
    // le tonneau avance place par place, puis explose. Durées envoyées aux clients avec la révélation.
    'reveal_calc_base_seconds'       => 1.6,
    'reveal_calc_per_player_seconds' => 0.4,
    'reveal_step_seconds'            => 0.9,
    'reveal_boom_seconds'            => 2.5,
];
