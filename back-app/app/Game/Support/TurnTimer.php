<?php

namespace App\Game\Support;

use App\Game\Events\TurnStarted;
use App\Game\Jobs\TurnTimeout;

/**
 * Minuteur de tour, commun à tous les jeux : à l'échéance, TurnTimeout appelle
 * GameEngine::autoPlay() et l'IA joue à la place du joueur.
 *
 * L'état de la partie porte 3 clés gérées ici : turnSeq (numéro du tour, pour ignorer
 * un job périmé), turnStartsAt et turnDeadline (ms, horloge serveur, envoyées au front).
 */
class TurnTimer
{
    public function __construct(
        private readonly GameStateStore $store,
        private readonly Presence $presence,
    ) {}

    /**
     * Démarre le tour du joueur $playerId (index de siège : $state['currentPlayerIndex']).
     * $delaySeconds décale le départ (ex. affichage du pli terminé côté front).
     * Joueur absent : l'IA joue vite (aussitôt s'il a été passé en IA par un vote) ;
     * joueur présent : il garde son temps de réflexion.
     * $maxMs plafonne la durée (reprise après une pause : on rend le temps qu'il restait).
     * Renvoie l'état mis à jour (déjà sauvegardé).
     */
    public function start(string $roomId, array $state, ?string $playerId, int $delaySeconds = 0, ?int $maxMs = null): array
    {
        $now      = now()->getTimestampMs();
        $startsAt = $now + $delaySeconds * 1000;
        $seconds  = match (true) {
            $playerId === null                               => config('game.turn_seconds', 20),
            $this->presence->isAutoplay($roomId, $playerId)  => config('game.autoplay_turn_seconds', 1),
            $this->presence->isAway($roomId, $playerId)      => config('game.away_turn_seconds', 5),
            default                                          => config('game.turn_seconds', 20),
        };
        $deadline = $startsAt + ($maxMs === null ? $seconds * 1000 : min($seconds * 1000, $maxMs));

        $state['turnSeq']      = ($state['turnSeq'] ?? 0) + 1;
        $state['turnStartsAt'] = $startsAt;
        $state['turnDeadline'] = $deadline;
        $this->store->save($roomId, $state);

        broadcast(new TurnStarted($roomId, $state['currentPlayerIndex'], $startsAt, $deadline, $now));

        // +1 s de marge : le job ne doit pas passer avant l'échéance (sinon il ne fait rien)
        TurnTimeout::dispatch($roomId, $state['turnSeq'])
            ->delay(now()->addMilliseconds($deadline - $now + 1000));

        return $state;
    }

    /**
     * Gèle le tour en cours (pause) : renvoie l'état sans échéance, avec un nouveau turnSeq
     * (le TurnTimeout déjà programmé ne fera rien), et le temps qu'il restait (ms).
     *
     * @return array{0: array, 1: int}
     */
    public function freeze(array $state): array
    {
        $remaining = max(0, ($state['turnDeadline'] ?? 0) - now()->getTimestampMs());

        $state['turnSeq']      = ($state['turnSeq'] ?? 0) + 1;
        $state['turnDeadline'] = null;

        return [$state, $remaining];
    }

    /** Le tour $turnSeq est-il toujours en cours (dans l'une des $phases) et son délai dépassé ? */
    public function isExpired(string $roomId, int $turnSeq, array $phases): bool
    {
        $state = $this->store->cached($roomId);

        return $state !== null
            && ($state['turnSeq'] ?? null) === $turnSeq
            && in_array($state['phase'] ?? null, $phases, true)
            && now()->getTimestampMs() >= ($state['turnDeadline'] ?? PHP_INT_MAX);
    }
}
