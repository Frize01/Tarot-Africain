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
    /**
     * (salon d'attente uniquement) Retire un joueur ; les places suivantes remontent
     * (positions 0..n-1 sans trou : un nouvel arrivant prend la place « nombre de joueurs »).
     */
    public static function removeFromLobby(Room $room, int $userId): void
    {
        DB::transaction(function () use ($room, $userId) {
            $room->players()->detach($userId);
            $room->players()->orderBy('room_player.position')->get()
                ->each(fn ($p, int $i) => $room->players()->updateExistingPivot($p->id, ['position' => $i]));
        });
    }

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

    /** Ids des joueurs qui ont abandonné la partie (définitivement, ≠ quitter l'écran). */
    public static function abandonedIds(string $roomId): array
    {
        return DB::table('room_player')->where('room_id', $roomId)->whereNotNull('abandoned_at')
            ->pluck('user_id')->map(fn ($id) => (string) $id)->all();
    }

    public static function isAbandoned(string $roomId, string $userId): bool
    {
        return DB::table('room_player')->where('room_id', $roomId)->where('user_id', $userId)
            ->whereNotNull('abandoned_at')->exists();
    }

    public static function markAbandoned(string $roomId, string $userId): void
    {
        DB::table('room_player')->where('room_id', $roomId)->where('user_id', $userId)
            ->update(['abandoned_at' => now()]);
    }

    /**
     * L'hôte s'en va (abandon) : l'hôte passe au joueur à sa gauche, c'est-à-dire le suivant dans
     * l'ordre de jeu (sens horaire), en sautant les IA et ceux qui ont abandonné.
     * Renvoie l'id du nouvel hôte, null s'il n'y a personne pour reprendre (rien ne change).
     */
    public static function passHost(string $roomId, string $fromId): ?string
    {
        $seats = DB::table('room_player')->join('users', 'users.id', '=', 'room_player.user_id')
            ->where('room_id', $roomId)->orderBy('position')
            ->get(['user_id', 'abandoned_at', 'users.is_bot'])->values();
        $from = $seats->search(fn ($s) => (string) $s->user_id === $fromId);
        if ($from === false) {
            return null;
        }

        for ($k = 1; $k < $seats->count(); $k++) {
            $next = $seats[($from + $k) % $seats->count()];
            if (!$next->is_bot && $next->abandoned_at === null) {
                DB::transaction(function () use ($roomId, $next) {
                    DB::table('room_player')->where('room_id', $roomId)->update(['is_host' => false]);
                    DB::table('room_player')->where('room_id', $roomId)->where('user_id', $next->user_id)->update(['is_host' => true]);
                });

                return (string) $next->user_id;
            }
        }

        return null;
    }

    public static function hostId(string $roomId): ?string
    {
        $id = DB::table('room_player')->where('room_id', $roomId)->where('is_host', true)->value('user_id');

        return $id === null ? null : (string) $id;
    }
}
