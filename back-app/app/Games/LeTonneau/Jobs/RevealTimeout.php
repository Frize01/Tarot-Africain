<?php

namespace App\Games\LeTonneau\Jobs;

use App\Games\LeTonneau\LeTonneauEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Fin de l'animation (choix révélés, tonneau qui avance, explosion) : manche suivante ou fin de partie.
class RevealTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $revealSeq,
    ) {}

    public function handle(LeTonneauEngine $game): void
    {
        $game->continueAfterReveal($this->roomId, $this->revealSeq);
    }
}
