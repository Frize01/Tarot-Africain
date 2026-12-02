<?php
// app/Events/BlindRevealed.php
namespace App\Events;

use App\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Manche à 1 carte : toutes les cartes sont retournées au centre d'un coup.
 * Rediffusé quand le propriétaire de l'Excuse a choisi sa valeur (excuseValue renseigné).
 * $excusePlayerIndex : joueur qui doit encore choisir la valeur de l'Excuse (null sinon).
 */
class BlindRevealed implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly array  $trick,
        public readonly ?int   $excusePlayerIndex,
    ) {}
}
