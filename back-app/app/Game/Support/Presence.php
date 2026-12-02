<?php

namespace App\Game\Support;

use Illuminate\Support\Facades\{Broadcast, Cache};

/**
 * Présence des joueurs à table, commune à tous les jeux.
 * Un joueur est absent s'il a quitté l'écran de jeu (signalé par le front, cf. RoomController::setPresence)
 * ou s'il n'est plus abonné au canal de présence `table.{roomId}` (onglet fermé, réseau coupé).
 */
class Presence
{
    private function key(string $roomId): string
    {
        return "room:{$roomId}:away";
    }

    /** Ids des joueurs qui ont signalé avoir quitté l'écran. */
    public function awayIds(string $roomId): array
    {
        return Cache::get($this->key($roomId), []);
    }

    /** Enregistre l'absence / le retour d'un joueur ; renvoie la liste des absents. */
    public function setAway(string $roomId, string $userId, bool $away): array
    {
        $set = array_values(array_filter($this->awayIds($roomId), fn ($id) => $id !== $userId));
        if ($away) {
            $set[] = $userId;
        }
        Cache::put($this->key($roomId), $set, now()->addHours(6));

        return $set;
    }

    /** En cas de doute (Reverb injoignable), on considère le joueur présent. */
    public function isAway(string $roomId, string $playerId): bool
    {
        if (in_array($playerId, $this->awayIds($roomId), true)) {
            return true;
        }

        if (config('broadcasting.default') !== 'reverb') {
            return false;
        }

        try {
            $users = Broadcast::connection('reverb')->getPusher()
                ->getPresenceUsers("presence-table.{$roomId}")->users ?? [];
            $connected = array_map(fn ($u) => (string) $u->id, $users);

            return !in_array($playerId, $connected, true);
        } catch (\Throwable) {
            return false;
        }
    }
}
