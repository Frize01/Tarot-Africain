<?php

// Réglages communs à tous les jeux (chaque jeu a en plus son propre fichier, ex. config/tarot_africain.php).
return [
    // Minuteur de tour : au-delà, l'IA du jeu joue à la place du joueur.
    'turn_seconds' => 20,
    // Joueur absent (écran quitté, onglet fermé) : l'IA joue à sa place au bout de ce délai.
    'away_turn_seconds' => 5,
    // IA (ajoutée dans le lobby, ou absent passé en IA par un vote) : temps de « réflexion »
    // tiré au hasard à chaque tour entre ces deux bornes (secondes), comme un joueur humain.
    'ai_think_seconds' => [2, 7],
    // IA ajoutée dans le lobby : part de ses décisions prises « de travers » (0 = jeu parfait de l'IA),
    // pour rester battable. Un absent passé en IA joue, lui, sans erreur volontaire.
    'bot_mistake_rate' => 0.15,
    // Durée d'un vote (arrêter la partie, passer un absent en IA) ; pas de réponse = « non ».
    'vote_seconds' => 30,
    // Pause décidée par l'hôte : la partie est gardée tant de jours, même si tout le monde est parti.
    'pause_max_days' => 7,
    // À la reprise, le joueur dont c'est le tour a au moins ce temps (le temps restant du tour est rendu).
    'resume_min_seconds' => 5,
    // Toute première action de la partie : chacun revient du salon et charge encore la scène 3D
    // (hydratation, précompilation des shaders). On rallonge une seule fois le tour d'ouverture de ce
    // sursis pour que le joueur qui ouvre ne voie pas son temps déjà entamé en arrivant à la table.
    'first_turn_grace_seconds' => 8,

    // Pièce 3D où se joue la partie, choisie par l'hôte dans le lobby (réglage commun à tous les jeux,
    // cf. Room::settingsSchema). Identifiant => nom affiché ; chaque pièce a son dossier côté front
    // (front-app/src/core/three/building/<id>). Un jeu peut changer la pièce par défaut : clé 'room'
    // de son fichier de config.
    'rooms' => [
        'salon' => 'Le salon',
        'belvedere' => 'Le belvédère',
    ],
    'room_default' => 'salon',
];
