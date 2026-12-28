<?php

// Règles du Tarot Africain (minuteur de tour commun : config/game.php).
return [
    // nombre de joueurs => cartes à la 1re manche, vies au départ
    'config' => [
        2 => ['startCards' => 7, 'lives' => 10],
        3 => ['startCards' => 7, 'lives' => 10],
        4 => ['startCards' => 5, 'lives' => 10],
        5 => ['startCards' => 4, 'lives' => 10],
    ],

    // Réglages de la partie modifiables par l'hôte dans le lobby (entiers bornés) — cf. Room::gameSettings.
    // Sans réglage, la valeur par défaut s'applique.
    'settings' => [
        'lives' => ['label' => 'Vies au départ', 'min' => 1, 'max' => 20, 'default' => 10],
        // Mode « cartes simultanées » : au lieu de jouer chacun son tour, tout le monde
        // pose sa carte en même temps (face cachée), puis on révèle d'un coup. cf. isSimultaneousPlay().
        'simultaneous' => [
            'label'   => 'Cartes simultanées',
            'min'     => 0,
            'max'     => 1,
            'default' => 0,
            'type'    => 'toggle',
            'help'    => 'Tout le monde pose sa carte en même temps, à l’aveugle, puis on révèle. Les annonces restent chacun son tour.',
        ],
        // Mode spectateur : un joueur éliminé suit la partie depuis la place d'un autre. Ce réglage
        // l'autorise à voir aussi les cartes en main (à couper entre inconnus : un éliminé pourrait les souffler).
        'spectatorHands' => [
            'label'   => 'Les éliminés voient les mains',
            'min'     => 0,
            'max'     => 1,
            'default' => 1,
            'type'    => 'toggle',
            'help'    => 'Un joueur éliminé suit la partie à la place d’un autre, et voit ses cartes. À couper si tu joues avec des inconnus.',
        ],
    ],

    // Écran de fin de manche : l'host lance la suivante ; sans clic, elle démarre seule après ce délai.
    'round_end_auto_seconds' => 20,
    // Pause d'affichage du pli terminé côté front avant que le gagnant ne rejoue.
    'trick_display_seconds' => 2,
    // Refuser une carte pendant cet affichage (le gagnant ne rejoue pas avant que tous aient vu le
    // pli). Coupé dans les tests, qui enchaînent les plis sans attendre.
    'trick_display_guard' => (bool) env('TAROT_TRICK_DISPLAY_GUARD', true),

    'cards' => [
        ['id' => 0, 'name' => "L'Excuse", 'value' => null, 'image' => '/tarot_card/0.webp'],
        ['id' => 1, 'name' => 'Le Bateleur', 'value' => 1, 'image' => '/tarot_card/1.webp'],
        ['id' => 2, 'name' => 'La Papesse', 'value' => 2, 'image' => '/tarot_card/2.webp'],
        ['id' => 3, 'name' => "L'Impératrice", 'value' => 3, 'image' => '/tarot_card/3.webp'],
        ['id' => 4, 'name' => "L'Empereur", 'value' => 4, 'image' => '/tarot_card/4.webp'],
        ['id' => 5, 'name' => 'Le Pape', 'value' => 5, 'image' => '/tarot_card/5.webp'],
        ['id' => 6, 'name' => "L'Amoureux", 'value' => 6, 'image' => '/tarot_card/6.webp'],
        ['id' => 7, 'name' => 'Le Chariot', 'value' => 7, 'image' => '/tarot_card/7.webp'],
        ['id' => 8, 'name' => 'La Justice', 'value' => 8, 'image' => '/tarot_card/8.webp'],
        ['id' => 9, 'name' => "L'Ermite", 'value' => 9, 'image' => '/tarot_card/9.webp'],
        ['id' => 10, 'name' => 'La Roue de Fortune', 'value' => 10, 'image' => '/tarot_card/10.webp'],
        ['id' => 11, 'name' => 'La Force', 'value' => 11, 'image' => '/tarot_card/11.webp'],
        ['id' => 12, 'name' => 'Le Pendu', 'value' => 12, 'image' => '/tarot_card/12.webp'],
        ['id' => 13, 'name' => 'La Mort', 'value' => 13, 'image' => '/tarot_card/13.webp'],
        ['id' => 14, 'name' => 'La Tempérance', 'value' => 14, 'image' => '/tarot_card/14.webp'],
        ['id' => 15, 'name' => 'Le Diable', 'value' => 15, 'image' => '/tarot_card/15.webp'],
        ['id' => 16, 'name' => 'La Maison Dieu', 'value' => 16, 'image' => '/tarot_card/16.webp'],
        ['id' => 17, 'name' => "L'Étoile", 'value' => 17, 'image' => '/tarot_card/17.webp'],
        ['id' => 18, 'name' => 'La Lune', 'value' => 18, 'image' => '/tarot_card/18.webp'],
        ['id' => 19, 'name' => 'Le Soleil', 'value' => 19, 'image' => '/tarot_card/19.webp'],
        ['id' => 20, 'name' => 'Le Jugement', 'value' => 20, 'image' => '/tarot_card/20.webp'],
        ['id' => 21, 'name' => 'Le Monde', 'value' => 21, 'image' => '/tarot_card/21.webp'],
    ],
];
