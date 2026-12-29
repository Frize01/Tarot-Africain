<?php

namespace App\Gold;

use App\Models\{GoldTransaction, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pièces d'or : seul point d'entrée qui fait bouger un solde. Chaque mouvement écrit une ligne du
 * registre (gold_transactions) ET met à jour users.gold, dans la même transaction, la ligne du joueur
 * verrouillée : deux parties qui se terminent en même temps ne se marchent pas dessus.
 *
 * Règles (validées) :
 *  - temps de jeu : plafonné à DAILY_CAP pièces par jour (jour de Paris, remis à zéro à minuit) ;
 *  - bonus de la première partie du jour : DAILY_BONUS, une fois par jour, hors plafond ;
 *  - une partie ne crédite qu'une fois chaque raison à un joueur ;
 *  - un solde ne descend jamais sous 0.
 * Le calcul des minutes jouées (taux 1 ou 0,5, absences, pauses…) se fait en amont : ici on reçoit
 * un nombre de pièces.
 */
class GoldWallet
{
    public const DAILY_CAP = 120;
    public const DAILY_BONUS = 10;
    /** durée minimale (minutes jouées) d'une partie pour donner droit au bonus du jour */
    public const BONUS_MIN_MINUTES = 5;
    public const TIMEZONE = 'Europe/Paris';
    /** solde maximal (users.gold et gold_transactions.balance : entiers non signés sur 32 bits) */
    public const MAX_BALANCE = 4_294_967_295;

    /**
     * Gain au temps de jeu pour une partie, borné par ce qui reste du plafond du jour.
     * Retourne les pièces réellement créditées (0 : plafond atteint, rien à créditer, ou partie déjà créditée).
     */
    public function earnPlaytime(User $user, int $coins, string $roomId): int
    {
        if ($coins <= 0) {
            return 0;
        }

        return $this->locked($user, function (User $u) use ($coins, $roomId) {
            if ($this->alreadyCredited($u, $roomId, GoldTransaction::PLAYTIME)) {
                return 0;
            }
            $credit = min($coins, max(0, self::DAILY_CAP - $this->playtimeToday($u)));
            if ($credit > 0) {
                $this->write($u, $credit, GoldTransaction::PLAYTIME, $roomId);
            }

            return $credit;
        });
    }

    /** Bonus de la première partie du jour (hors plafond). false s'il l'a déjà eu aujourd'hui. */
    public function grantDailyBonus(User $user, string $roomId): bool
    {
        return $this->locked($user, function (User $u) use ($roomId) {
            $already = $u->goldTransactions()
                ->where('reason', GoldTransaction::DAILY_BONUS)
                ->where('created_at', '>=', $this->todayStart())
                ->exists();
            if ($already || $this->alreadyCredited($u, $roomId, GoldTransaction::DAILY_BONUS)) {
                return false;
            }
            $this->write($u, self::DAILY_BONUS, GoldTransaction::DAILY_BONUS, $roomId);

            return true;
        });
    }

    /**
     * Crédit (montant positif) ou retrait (négatif) à la main : administration, commande artisan.
     * Refusé s'il ferait passer le solde sous 0.
     */
    public function adjust(User $user, int $amount, ?User $admin = null, ?string $note = null): GoldTransaction
    {
        if ($amount === 0) {
            throw new InvalidArgumentException('Le montant ne peut pas être nul.');
        }

        return $this->locked($user, function (User $u) use ($amount, $admin, $note) {
            if ($u->gold + $amount < 0) {
                throw new InvalidArgumentException("Solde insuffisant : {$u->gold} pièce(s), retrait de " . -$amount . '.');
            }
            if ($u->gold + $amount > self::MAX_BALANCE) {
                throw new InvalidArgumentException('Solde maximal dépassé : ' . number_format(self::MAX_BALANCE, 0, ',', ' ') . ' pièces au plus.');
            }

            return $this->write($u, $amount, GoldTransaction::ADMIN, null, $admin, $note);
        });
    }

    /**
     * Dépense (montant positif) : achat à la boutique. Refusée (InsufficientGold) si le solde ne suffit pas.
     * À appeler dans la transaction de l'achat, pour que la dépense et ce qu'elle paie aillent ensemble.
     */
    public function spend(User $user, int $amount, string $reason, ?string $note = null): GoldTransaction
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Le montant d\'une dépense doit être positif.');
        }

        return $this->locked($user, function (User $u) use ($amount, $reason, $note) {
            if ($u->gold < $amount) {
                throw new InsufficientGold($u->gold, $amount);
            }

            return $this->write($u, -$amount, $reason, null, null, $note);
        });
    }

    /** Pièces gagnées au temps de jeu aujourd'hui (hors bonus et ajustements). */
    public function playtimeToday(User $user): int
    {
        return (int) $user->goldTransactions()
            ->where('reason', GoldTransaction::PLAYTIME)
            ->where('created_at', '>=', $this->todayStart())
            ->sum('amount');
    }

    /** Ce qu'il peut encore gagner au temps de jeu aujourd'hui. */
    public function remainingToday(User $user): int
    {
        return max(0, self::DAILY_CAP - $this->playtimeToday($user));
    }

    /** Minuit (heure de Paris) du jour courant, dans le fuseau de la base. */
    public function todayStart(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone'));
    }

    /** Exécute $fn avec la ligne du joueur verrouillée (solde à jour), puis rafraîchit $user. */
    private function locked(User $user, callable $fn): mixed
    {
        $result = DB::transaction(function () use ($user, $fn) {
            $fresh = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            return $fn($fresh);
        });
        // l'objet du code appelant affiche le nouveau solde (sans être marqué comme modifié)
        $user->gold = (int) User::whereKey($user->getKey())->value('gold');
        $user->syncOriginalAttribute('gold');

        return $result;
    }

    private function alreadyCredited(User $user, string $roomId, string $reason): bool
    {
        return $user->goldTransactions()->where('room_id', $roomId)->where('reason', $reason)->exists();
    }

    private function write(User $user, int $amount, string $reason, ?string $roomId, ?User $admin = null, ?string $note = null): GoldTransaction
    {
        $balance = $user->gold + $amount;
        $user->forceFill(['gold' => $balance])->save();

        return $user->goldTransactions()->create([
            'amount' => $amount,
            'balance' => $balance,
            'reason' => $reason,
            'room_id' => $roomId,
            'admin_id' => $admin?->getKey(),
            'note' => $note,
        ]);
    }
}
