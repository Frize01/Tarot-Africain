<?php

namespace App\Rewards;

use App\Models\{Achievement, User};
use LogicException;

/**
 * Attribution / retrait d'un succès à la main (administration). Le titre du succès suit :
 * donné avec lui, retiré avec lui. Un succès retiré peut être réobtenu en fin de partie si le
 * joueur en remplit toujours la condition.
 */
class AchievementService
{
    public function __construct(private readonly TitleService $titles) {}

    /** false s'il l'avait déjà. Réservé aux joueurs inscrits. */
    public function grant(User $user, Achievement $achievement): bool
    {
        if ($user->is_guest) {
            throw new LogicException('Un invité ne peut pas recevoir de succès.');
        }
        $added = !$user->achievements()->whereKey($achievement->id)->exists();
        if ($added) {
            $user->achievements()->attach($achievement->id, ['room_id' => null, 'earned_at' => now()]);
        }
        if ($title = $achievement->title) {
            $this->titles->grant($user, $title);
        }

        return $added;
    }

    /** false s'il ne l'avait pas. */
    public function revoke(User $user, Achievement $achievement): bool
    {
        if ($title = $achievement->title) {
            $this->titles->revoke($user, $title);
        }

        return $user->achievements()->detach($achievement->id) > 0;
    }
}
