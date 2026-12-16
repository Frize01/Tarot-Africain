<?php

namespace App\Games\LeDernierVerre\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Un joueur pose 1 à 3 cartes FACE CACHÉE au centre (on ne révèle pas lesquelles : c'est le bluff).
// On diffuse seulement combien, la taille du tas, et à qui de jouer.
class CardsPosed implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $playerId,
        public readonly int    $count,            // nb de cartes posées
        public readonly int    $pileCount,        // total de cartes au centre pour la manche
        public readonly int    $nextPlayerIndex,
    ) {}
}
