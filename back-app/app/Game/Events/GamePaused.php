<?php
namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Pause / reprise de la partie par l'hôte (tous les jeux). À la reprise, le minuteur du tour
 * repart par un TurnStarted habituel.
 */
class GamePaused implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly bool   $paused,
        public readonly ?int   $pausedAt = null, // ms, horloge serveur
    ) {}
}
