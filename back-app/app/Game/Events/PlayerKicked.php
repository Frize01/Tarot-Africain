<?php
namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToLobby;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** L'hôte a expulsé un joueur du lobby : lui quitte le salon, les autres le retirent de la liste. */
class PlayerKicked implements ShouldBroadcastNow
{
    use BroadcastsToLobby;

    public function __construct(
        public readonly string $roomId,
        public readonly int    $userId,
    ) {}
}
