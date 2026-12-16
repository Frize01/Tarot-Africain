<?php

namespace App\Games\LeDernierVerre\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

// Dénonce (« Menteur ! ») : on révèle la dernière pose, le perdant boit (et parfois sombre dans le coma).
// La manche suivante démarre après le temps d'affichage (RevealTimeout).
class Denounced implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $challengerId,    // l'accusateur (il tape du poing)
        public readonly string $accusedId,       // celui qui avait posé
        public readonly string $loserId,         // celui qui boit
        public readonly bool   $truthful,        // l'annonce était-elle vraie ?
        public readonly array  $revealedCards,   // les cartes de la dernière pose, retournées
        public readonly int    $drunkTo,         // stade d'ivresse atteint par le perdant
        public readonly bool   $coma,            // le perdant sombre-t-il dans le coma (éliminé) ?
    ) {}
}
