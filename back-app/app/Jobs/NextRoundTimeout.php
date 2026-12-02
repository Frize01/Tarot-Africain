<?php

// app/Jobs/NextRoundTimeout.php
namespace App\Jobs;

use App\Contracts\GameServiceContract;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Filet de l'écran de fin de manche : si l'host n'a pas cliqué « Manche suivante »
// à temps (parti, onglet fermé), la manche suivante démarre toute seule.
// $round = manche terminée visée : si elle a déjà été relancée, le job ne fait rien.
class NextRoundTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $round,
    ) {}

    public function handle(GameServiceContract $game): void
    {
        $game->nextRound($this->roomId, $this->round, auto: true);
    }
}
