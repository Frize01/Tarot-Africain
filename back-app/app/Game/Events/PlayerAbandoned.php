<?php

namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Un joueur a abandonné la partie (définitif). L'IA joue à sa place jusqu'à son élimination.
 * $eliminated : éliminé tout de suite (entre deux manches) ; sinon à la fin de la manche en cours.
 */
class PlayerAbandoned implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $playerId,
        public readonly bool   $eliminated,
    ) {}
}
