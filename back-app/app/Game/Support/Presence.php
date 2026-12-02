<?php

namespace App\Game\Support;

use Illuminate\Support\Facades\{Broadcast, Cache};

/**
 * Présence des joueurs à table, commune à tous les jeux.
 * Un joueur est absent s'il a quitté l'écran de jeu (signalé par le front, cf. RoomController::setPresence),
 * s'il n'est plus abonné au canal de présence `table.{roomId}` (onglet fermé, réseau coupé)
 * ou s'il a abandonné la partie.
 *
 * « Autoplay » : un absent passé en IA par un vote des autres joueurs (cf. Votes) ; l'IA joue
 * ses tours sans attendre, jusqu'à ce qu'il revienne.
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
        } else {
            $this->setAutoplay($roomId, $userId, false); // il reprend la main
        }
        Cache::put($this->key($roomId), $set, now()->addHours(6));

        return $set;
    }

    private function autoplayKey(string $roomId): string
    {
        return "room:{$roomId}:autoplay";
    }

    /** Absents passés en IA par un vote : l'IA joue leurs tours sans attendre. */
    public function autoplayIds(string $roomId): array
    {
        return Cache::get($this->autoplayKey($roomId), []);
    }

    public function isAutoplay(string $roomId, string $userId): bool
    {
        return in_array($userId, $this->autoplayIds($roomId), true);
    }

    public function setAutoplay(string $roomId, string $userId, bool $on): void
    {
        $set = array_values(array_filter($this->autoplayIds($roomId), fn ($id) => $id !== $userId));
        if ($on) {
            $set[] = $userId;
        }
        Cache::put($this->autoplayKey($roomId), $set, now()->addHours(6));
    }

    /** En cas de doute (Reverb injoignable), on considère le joueur présent. */
    public function isAway(string $roomId, string $playerId): bool
    {
        if (in_array($playerId, $this->awayIds($roomId), true) || RoomPlayers::isAbandoned($roomId, $playerId)) {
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
