<?php

namespace App\Games\LeTonneau\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Tout le monde a choisi : choix révélés, le tonneau avance de `steps` crans et explose devant `targetId`.
class KegExploded implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly array  $reveal,   // cf. LeTonneauEngine::resolve
    ) {}
}
