<?php
namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToLobby;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** L'hôte a ajouté ou retiré une IA dans le lobby : liste à jour des IA du salon. */
class LobbyBotsChanged implements ShouldBroadcastNow
{
    use BroadcastsToLobby;

    /** @param array<int, array{id: int, firstname: string}> $bots */
    public function __construct(
        public readonly string $roomId,
        public readonly array  $bots,
    ) {}
}
