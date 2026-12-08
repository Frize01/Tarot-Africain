<?php

namespace App\Gold;

use App\Game\Support\PlayTime;
use App\Models\{GoldTransaction, User};
use Illuminate\Support\Facades\DB;

/**
 * Pièces gagnées au temps de jeu, en fin de partie (appelé par GameResults, commun à tous les jeux) :
 *  - minutes jouées = chronomètre du joueur (PlayTime), à la minute inférieure ;
 *  - 1 pièce / minute s'il y avait au moins un autre humain (un autre joueur qui a joué au moins une
 *    minute), sinon 0,5 (seul contre les IA), à l'entier inférieur sur la partie ;
 *  - plafond du jour et bonus de la 1re partie du jour (≥ BONUS_MIN_MINUTES) : GoldWallet.
 * Ceux qui sont partis en cours de route gagnent pour le temps joué.
 */
class PlayGold
{
    public function __construct(private readonly PlayTime $playTime, private readonly GoldWallet $wallet) {}

    /** @return array<string, array{minutes: int, coins: int, bonus: bool}> par joueur */
    public function award(string $roomId): array
    {
        $seconds = $this->playTime->finish($roomId);
        $users   = User::whereIn('id', array_keys($seconds))->get()->keyBy(fn ($u) => (string) $u->id);
        $out     = [];

        foreach ($seconds as $id => $s) {
            $minutes = intdiv($s, 60);
            $user    = $users[$id] ?? null;
            if ($minutes === 0 || $user === null) {
                continue;
            }
            $out[$id] = [
                'minutes' => $minutes,
                'coins'   => $this->wallet->earnPlaytime($user, $this->coinsFor($id, $seconds), $roomId),
                'bonus'   => $minutes >= GoldWallet::BONUS_MIN_MINUTES && $this->wallet->grantDailyBonus($user, $roomId),
            ];
        }

        return $out;
    }

    /**
     * Ce que la partie m'a rapporté (bilan de fin de partie), relu dans le registre.
     * null si je n'ai pas joué une minute.
     *
     * @return array{minutes: int, coins: int, bonus: int, capped: bool, balance: int}|null
     */
    public function summaryFor(string $roomId, User $user): ?array
    {
        $seconds = DB::table('room_player')->where('room_id', $roomId)->pluck('play_seconds', 'user_id')
            ->mapWithKeys(fn ($s, $id) => [(string) $id => (int) $s])->all();
        $minutes = intdiv($seconds[(string) $user->id] ?? 0, 60);
        if ($minutes === 0) {
            return null;
        }
        $credited = GoldTransaction::where('room_id', $roomId)->where('user_id', $user->id)
            ->pluck('amount', 'reason');
        $coins = (int) ($credited[GoldTransaction::PLAYTIME] ?? 0);

        return [
            'minutes' => $minutes,
            'coins'   => $coins,
            'bonus'   => (int) ($credited[GoldTransaction::DAILY_BONUS] ?? 0),
            // le plafond du jour a rogné le gain de cette partie
            'capped'  => $coins < $this->coinsFor((string) $user->id, $seconds),
            'balance' => (int) $user->fresh()->gold,
        ];
    }

    /** Pièces dues pour le temps joué : 1/min avec un autre humain (≥ 1 min jouée), sinon 0,5. */
    private function coinsFor(string $id, array $seconds): int
    {
        $minutes   = intdiv($seconds[$id] ?? 0, 60);
        $withHuman = collect($seconds)->except($id)->contains(fn ($other) => $other >= 60);

        return $withHuman ? $minutes : intdiv($minutes, 2);
    }
}
