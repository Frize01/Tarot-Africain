<?php

namespace App\Game\Support;

use App\Enums\RoomStatus;
use App\Models\Room;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Chronomètre de jeu de chaque joueur dans une partie, commun à tous les jeux (colonnes play_* de
 * room_player) : base du gain de pièces d'or en fin de partie (cf. App\Gold\PlayGold).
 *
 * Il ne tourne que quand le joueur joue vraiment :
 *  - démarre au lancement de la partie (joueurs présents), redémarre à son retour ou quand il rejoue ;
 *  - s'arrête quand il quitte l'écran, pendant une pause, à son élimination et en fin de partie ;
 *  - au 2e tour d'affilée joué par l'IA à sa place (navigateur planté, parti sans fermer l'onglet),
 *    il s'arrête rétroactivement au début du 1er de ces tours.
 */
class PlayTime
{
    /** tours d'affilée joués par l'IA avant de considérer le joueur parti */
    public const AUTO_TURNS_AWAY = 2;

    /** Lancement de la partie : démarre le chronomètre des joueurs présents. */
    public function startGame(string $roomId, array $presentIds): void
    {
        foreach ($presentIds as $id) {
            $this->start($roomId, (string) $id);
        }
    }

    /** Le joueur est de retour (écran de jeu, ou il rejoue) : redémarre, si la partie tourne. */
    public function resumePlayer(string $roomId, string $userId): void
    {
        $room = Room::find($roomId);
        if ($room === null || $room->status !== RoomStatus::Starting || $room->paused_at !== null) {
            return;
        }
        $this->start($roomId, $userId);
    }

    /** Le joueur a joué lui-même : il est bien là. */
    public function humanAction(string $roomId, string $userId): void
    {
        $this->rows($roomId, $userId)->update(['play_auto_turns' => 0, 'play_auto_since' => null]);
        $this->resumePlayer($roomId, $userId);
    }

    /**
     * L'IA vient de jouer le tour du joueur, commencé à $turnStartedAt. Au 2e tour d'affilée,
     * le chronomètre s'arrête au début du 1er (ce temps-là n'était pas joué).
     */
    public function autoTurn(string $roomId, string $userId, ?CarbonInterface $turnStartedAt = null): void
    {
        $row = $this->rows($roomId, $userId)->first();
        if ($row === null || $row->play_started_at === null) {
            return; // déjà arrêté (absent signalé, pause, éliminé)
        }
        $turns = $row->play_auto_turns + 1;
        $since = $row->play_auto_since ?? ($turnStartedAt ?? now());
        $this->rows($roomId, $userId)->update(['play_auto_turns' => min(255, $turns), 'play_auto_since' => $since]);

        if ($turns >= self::AUTO_TURNS_AWAY) {
            $this->stop($roomId, $userId, Carbon::parse($since));
        }
    }

    /** Il quitte l'écran : arrêt (reprendra à son retour). */
    public function stop(string $roomId, string $userId, ?CarbonInterface $at = null): void
    {
        $row = $this->rows($roomId, $userId)->first();
        if ($row === null || $row->play_started_at === null) {
            return;
        }
        $at      = $at ?? now();
        $started = Carbon::parse($row->play_started_at);
        $this->rows($roomId, $userId)->update([
            'play_seconds'    => $row->play_seconds + max(0, (int) $started->diffInSeconds($at, false)),
            'play_started_at' => null,
        ]);
    }

    /** Pause de la partie : tous les chronomètres s'arrêtent. */
    public function stopAll(string $roomId): void
    {
        foreach ($this->runningIds($roomId) as $id) {
            $this->stop($roomId, $id);
        }
    }

    /** Reprise : redémarre ceux des joueurs qui ne sont pas absents. */
    public function resumeAll(string $roomId, array $awayIds): void
    {
        $away = array_map('strval', $awayIds);
        $ids  = DB::table('room_player')->where('room_id', $roomId)->pluck('user_id')->map(fn ($id) => (string) $id);
        foreach ($ids->diff($away) as $id) {
            $this->start($roomId, $id);
        }
    }

    /** Éliminé : arrêt définitif. */
    public function close(string $roomId, string $userId): void
    {
        $this->stop($roomId, $userId);
        $this->rows($roomId, $userId)->whereNull('play_closed_at')->update(['play_closed_at' => now()]);
    }

    /** Fin de partie : tout s'arrête ; secondes jouées par joueur. @return array<string, int> */
    public function finish(string $roomId): array
    {
        foreach ($this->runningIds($roomId) as $id) {
            $this->stop($roomId, $id);
        }
        DB::table('room_player')->where('room_id', $roomId)->whereNull('play_closed_at')->update(['play_closed_at' => now()]);

        return $this->seconds($roomId);
    }

    /** @return array<string, int> secondes jouées par joueur (chronomètres en marche non compris) */
    public function seconds(string $roomId): array
    {
        return DB::table('room_player')->where('room_id', $roomId)->pluck('play_seconds', 'user_id')
            ->mapWithKeys(fn ($s, $id) => [(string) $id => (int) $s])->all();
    }

    private function start(string $roomId, string $userId): void
    {
        $this->rows($roomId, $userId)
            ->whereNull('play_started_at')
            ->whereNull('play_closed_at')
            ->whereNull('abandoned_at')
            ->update(['play_started_at' => now()]);
    }

    private function runningIds(string $roomId): array
    {
        return DB::table('room_player')->where('room_id', $roomId)->whereNotNull('play_started_at')
            ->pluck('user_id')->map(fn ($id) => (string) $id)->all();
    }

    private function rows(string $roomId, string $userId)
    {
        return DB::table('room_player')->where('room_id', $roomId)->where('user_id', $userId);
    }
}
