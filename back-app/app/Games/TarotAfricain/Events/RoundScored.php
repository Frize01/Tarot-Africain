<?php
namespace App\Games\TarotAfricain\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class RoundScored implements ShouldBroadcastNow
// class RoundScored implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly array  $results,
        // [{ id, announced, tricksWon, livesLost, livesRemaining }, ...]
    ) {}
}
