<?php

namespace App\Games\LeDernierVerre\Jobs;

use App\Games\LeDernierVerre\LeDernierVerreEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Fin de l'affichage d'une dénonce (coup de poing + plongée + verdict) : on enchaîne sur la manche
// suivante (ou la fin de partie). $revealSeq identifie la révélation visée : une révélation déjà
// enchaînée ne relance rien.
class RevealTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $revealSeq,
    ) {}

    public function handle(LeDernierVerreEngine $game): void
    {
        $game->continueAfterReveal($this->roomId, $this->revealSeq, auto: true);
    }
}
