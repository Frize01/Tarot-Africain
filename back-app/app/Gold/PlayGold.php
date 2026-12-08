<?php

namespace App\Gold;

use App\Game\Support\PlayTime;
use App\Models\User;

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
            $withHuman = collect($seconds)->except($id)->contains(fn ($other) => $other >= 60);
            $earned    = $withHuman ? $minutes : intdiv($minutes, 2);

            $out[$id] = [
                'minutes' => $minutes,
                'coins'   => $this->wallet->earnPlaytime($user, $earned, $roomId),
                'bonus'   => $minutes >= GoldWallet::BONUS_MIN_MINUTES && $this->wallet->grantDailyBonus($user, $roomId),
            ];
        }

        return $out;
    }
}
