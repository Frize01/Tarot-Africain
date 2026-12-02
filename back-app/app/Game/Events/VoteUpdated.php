<?php

namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Vote en cours lancé, voix reçue, ou vote terminé (status passed / failed). Cf. App\Game\Support\Votes. */
class VoteUpdated implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly array  $vote,
    ) {}
}
