<?php

namespace App\Games\LeTonneau\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Un joueur a fait son choix (secret : seulement QUI, pas sa valeur).
class PlayerChose implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $playerId,
    ) {}
}
