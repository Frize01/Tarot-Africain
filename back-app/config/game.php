<?php

// Réglages communs à tous les jeux (chaque jeu a en plus son propre fichier, ex. config/tarot_africain.php).
return [
    // Minuteur de tour : au-delà, l'IA du jeu joue à la place du joueur.
    'turn_seconds' => 20,
    // Joueur absent (écran quitté, onglet fermé) : l'IA joue à sa place au bout de ce délai.
    'away_turn_seconds' => 5,
    // Absent passé en IA par un vote des autres joueurs : l'IA joue presque aussitôt.
    'autoplay_turn_seconds' => 1,
    // Durée d'un vote (arrêter la partie, passer un absent en IA) ; pas de réponse = « non ».
    'vote_seconds' => 30,
    // Pause décidée par l'hôte : la partie est gardée tant de jours, même si tout le monde est parti.
    'pause_max_days' => 7,
    // À la reprise, le joueur dont c'est le tour a au moins ce temps (le temps restant du tour est rendu).
    'resume_min_seconds' => 5,
];
