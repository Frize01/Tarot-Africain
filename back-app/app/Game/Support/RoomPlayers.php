<?php

namespace App\Game\Support;

use App\Models\Room;
use Illuminate\Support\Facades\DB;

/**
 * Joueurs d'une room, toujours triés par position : les index de siège (currentPlayerIndex,
 * dealerIndex…) utilisés par les jeux et par le front se basent sur cet ordre.
 */
class RoomPlayers
{
    /** @return array<int, array{id: string, name: string, color: string, position: int, isHost: bool}> */
    public static function ordered(Room $room): array
    {
        return $room->players->map(fn ($u) => [
            'id'       => (string) $u->id,
            'name'     => $u->firstname,
            'color'    => $u->pivot->color ?? '#ffffff',
            'position' => $u->pivot->position,
            'isHost'   => (bool) $u->pivot->is_host,
        ])->sortBy('position')->values()->all();
    }

    /** Id du joueur assis à l'index $index (null si aucun). */
    public static function idAt(string $roomId, int $index): ?string
    {
        $id = DB::table('room_player')->where('room_id', $roomId)
            ->orderBy('position')->pluck('user_id')
            ->get($index);

        return $id === null ? null : (string) $id;
    }

    public static function hostId(string $roomId): ?string
    {
        $id = DB::table('room_player')->where('room_id', $roomId)->where('is_host', true)->value('user_id');

        return $id === null ? null : (string) $id;
    }
}
