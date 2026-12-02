<?php

namespace App\Game\Jobs;

use App\Game\GameRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Fin du minuteur d'un tour (cf. TurnTimer) : si le joueur n'a toujours pas agi, l'IA du jeu joue à sa place.
// $turnSeq identifie le tour visé : si le joueur a joué entre-temps, le tour a changé et le job ne fait rien.
class TurnTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $turnSeq,
    ) {}

    public function handle(GameRegistry $games): void
    {
        // room supprimée entre-temps (plus personne de connecté) : rien à faire
        $games->forRoomId($this->roomId)?->autoPlay($this->roomId, $this->turnSeq);
    }
}
