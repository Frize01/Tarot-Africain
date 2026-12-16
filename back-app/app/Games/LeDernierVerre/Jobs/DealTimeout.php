<?php

namespace App\Games\LeDernierVerre\Jobs;

use App\Games\LeDernierVerre\LeDernierVerreEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Filet de distribution : normalement le 1er client qui demande sa main (à RoundStarted) distribue
// à tous. Si personne ne le fait (messages perdus), le serveur distribue lui-même. $round = manche visée.
class DealTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $round,
    ) {}

    public function handle(LeDernierVerreEngine $game): void
    {
        $game->autoDeal($this->roomId, $this->round);
    }
}
