<?php
namespace App\Games\TarotAfricain\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Mode « cartes simultanées » : un joueur a posé sa carte face cachée. On ne révèle PAS
 * la carte (ce serait tricher) — seulement qui a posé et combien de joueurs ont posé.
 * La révélation se fait d'un coup via TrickResolved quand le pli est complet.
 */
class CardCommitted implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $playerId,
        public readonly int    $committed,   // nombre de cartes déjà posées pour ce pli
        public readonly int    $aliveCount,  // nombre de joueurs qui doivent poser
    ) {}
}
