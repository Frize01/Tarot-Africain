<?php
namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToLobby;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** L'hôte a changé un réglage de la partie dans le lobby (ex. nombre de vies). */
class RoomSettingsUpdated implements ShouldBroadcastNow
{
    use BroadcastsToLobby;

    public function __construct(
        public readonly string $roomId,
        public readonly array  $settings,
    ) {}
}
