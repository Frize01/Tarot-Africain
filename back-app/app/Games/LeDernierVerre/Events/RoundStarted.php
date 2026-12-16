<?php

namespace App\Games\LeDernierVerre\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Début d'une manche : rang imposé + joueur qui ouvre. Chaque client demande alors sa main (/deal).
class RoundStarted implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $round,
        public readonly string $tableRank,       // 'as' | 'dame' | 'roi'
        public readonly int    $starterIndex,    // siège qui ouvre la manche
        public readonly array  $playerIds,       // ordre des sièges
    ) {}
}
