<?php

namespace App\Games\TarotAfricain\Jobs;

use App\Games\TarotAfricain\TarotAfricainEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Filet de la distribution : normalement, le 1er client qui demande sa main (à la réception
// de DealerSet) distribue à tout le monde. Si aucun client ne le fait (messages temps réel
// perdus, joueurs déconnectés), la manche resterait bloquée en phase « dealing » : le serveur
// distribue alors lui-même. $round = manche visée : si elle est déjà distribuée, le job ne fait rien.
class DealTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $round,
    ) {}

    public function handle(TarotAfricainEngine $game): void
    {
        $game->autoDeal($this->roomId, $this->round);
    }
}
