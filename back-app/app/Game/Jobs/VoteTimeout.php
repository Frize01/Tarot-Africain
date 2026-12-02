<?php

namespace App\Game\Jobs;

use App\Game\Support\Votes;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Fin du temps d'un vote (cf. Votes) : s'il est encore ouvert, il échoue (pas de réponse = « non »).
class VoteTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $roomId,
        public readonly string $voteId,
    ) {}

    public function handle(Votes $votes): void
    {
        $votes->expire($this->roomId, $this->voteId);
    }
}
