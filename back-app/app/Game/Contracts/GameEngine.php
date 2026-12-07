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

    /**
     * Abandon définitif (≠ quitter l'écran) : le joueur est éliminé — à la fin de la manche en cours
     * s'il en joue une (l'IA la termine à sa place), sinon tout de suite — et la partie se termine
     * s'il ne reste qu'un joueur.
     */
    public function abandon(string $roomId, string $playerId): void;

    /**
     * Arrêt voté par les joueurs : la manche en cours (s'il y en a une) est menée à son terme,
     * puis la partie s'arrête — classement sur la situation à ce moment, ex aequo en tête = gagnants.
     * Un arrêt programmé se signale par $state['stopRequested'] = true (cf. Votes).
     */
    public function stop(string $roomId): void;

    /**
     * Pause décidée par l'hôte : tout s'arrête aussitôt (minuteur gelé, IA comprise) jusqu'à resume().
     * La pause se signale par $state['paused'] ; le contrôleur tient à jour rooms.paused_at.
     */
    public function pause(string $roomId): void;

    /** Reprise par l'hôte : le joueur dont c'est le tour retrouve le temps qu'il lui restait. */
    public function resume(string $roomId): void;
}
