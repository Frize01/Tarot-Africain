<?php

namespace App\Games\LeTonneau\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Nouvelle manche : le tonneau est devant un joueur (au hasard à la 1re, puis là où il a explosé) ; tous choisissent 0 ou +1.
class KegRoundStarted implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $round,
        public readonly string $kegPlayerId,   // joueur devant qui le tonneau apparaît
        public readonly array  $playerIds,     // ordre des sièges
    ) {}
}
