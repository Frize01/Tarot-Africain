<?php
namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Fin de partie (tous les jeux). $winnerIds : plusieurs gagnants en cas d'égalité (ex. partie arrêtée par un vote). */
class GameOver implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string  $roomId,
        public readonly ?string $winnerId,   // 1er gagnant (compatibilité)
        public readonly array   $survivors,  // [playerId, ...]
        public readonly array   $winnerIds = [],
        public readonly ?string $reason = null, // 'stopped' = arrêtée par un vote
    ) {}
}
