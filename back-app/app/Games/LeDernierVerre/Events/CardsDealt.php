<?php

namespace App\Games\LeDernierVerre\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Cartes distribuées : chacun reçoit sa main (via /deal) ; ici on diffuse juste le nombre de cartes par joueur.
class CardsDealt implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $tableRank,
        public readonly array  $handCounts,   // [playerId => nb de cartes]
    ) {}
}
