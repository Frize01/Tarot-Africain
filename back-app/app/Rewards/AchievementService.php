<?php

namespace App\Rewards;

use App\Models\{Achievement, User};
use LogicException;

/**
 * Attribution / retrait d'un succès à la main (administration, achievements:grant) ; le joueur a
 * dès lors (ou n'a plus) ce que le succès donne. Un succès du code retiré peut être réobtenu en
 * fin de partie si le joueur en remplit toujours la condition.
 */
class AchievementService
{
    public function __construct(private readonly TitleService $titles, private readonly RewardCatalog $catalog) {}

    /** false s'il l'avait déjà. Réservé aux joueurs inscrits. */
    public function grant(User $user, Achievement $achievement): bool
    {
        if ($user->is_guest) {
            throw new LogicException('Un invité ne peut pas recevoir de succès.');
        }
        if ($user->achievements()->whereKey($achievement->id)->exists()) {
            return false;
        }
        $user->achievements()->attach($achievement->id, ['room_id' => null, 'earned_at' => now()]);

        return true;
    }

    /** false s'il ne l'avait pas. Son titre affiché est retiré s'il venait de ce succès. */
    public function revoke(User $user, Achievement $achievement): bool
    {
        $removed = $user->achievements()->detach($achievement->id) > 0;
        $this->titles->forgetUnowned();

        return $removed;
    }

    /** Succès par son code (ceux du code, ou spéciaux), pour les commandes artisan. */
    public function find(string $code): Achievement
    {
        $this->catalog->ensureSynced();

        return Achievement::where('code', $code)->first() ?? throw new LogicException("Succès inconnu : {$code}");
    }
}
