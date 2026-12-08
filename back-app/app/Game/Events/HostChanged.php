<?php

namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** L'hôte a abandonné : un autre joueur devient hôte (pause, reprise…). */
class HostChanged implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $hostId,
    ) {}
}
