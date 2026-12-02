<?php

namespace App\Game\Contracts;

/**
 * Moteur d'un jeu : ce que la partie commune (salons, présence, minuteur, reprise) attend de chaque jeu.
 * Un jeu = une classe qui implémente cette interface, déclarée dans config/games.php (clé = slug du jeu).
 * Les actions propres au jeu (annoncer, jouer une carte…) restent dans son propre contrôleur.
 */
interface GameEngine
{
    /** Initialise la partie quand l'host arrive sur la table (409 si elle est déjà en cours). */
    public function start(string $roomId): void;

    /** État de la partie vu par un joueur (reprise après refresh). null = pas encore initialisée. */
    public function playerView(string $roomId, string $playerId): ?array;

    /** Fin du minuteur du tour $turnSeq (cf. TurnTimer) : l'IA joue à la place du joueur. */
    public function autoPlay(string $roomId, int $turnSeq): void;

    /** Un joueur vient de quitter l'écran (cf. Presence) : raccourcir son tour, etc. */
    public function onPlayerAway(string $roomId, string $playerId): void;
}
