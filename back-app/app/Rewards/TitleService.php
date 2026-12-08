<?php

namespace App\Rewards;

use App\Models\{Title, User};
use Illuminate\Database\Query\Builder;

/**
 * Titre affiché à côté du pseudo : choisi par le joueur parmi ceux que ses succès lui donnent,
 * et remis à « aucun » quand il ne l'a plus (succès retiré, lien supprimé dans l'administration).
 */
class TitleService
{
    /** Choisit le titre affiché (parmi ceux obtenus) ; null = aucun. */
    public function setActive(User $user, ?int $titleId): void
    {
        abort_if(
            $titleId !== null && !Title::whereKey($titleId)->ownedBy($user)->exists(),
            403,
            "Tu n'as pas encore obtenu ce titre.",
        );
        $user->forceFill(['active_title_id' => $titleId])->save();
    }

    /** Retire le titre affiché aux joueurs qui ne l'ont plus. */
    public function forgetUnowned(): void
    {
        User::whereNotNull('active_title_id')
            ->whereNotExists(fn (Builder $q) => $q->from('achievement_title as l')
                ->join('user_achievements as ua', 'ua.achievement_id', '=', 'l.achievement_id')
                ->whereColumn('l.title_id', 'users.active_title_id')
                ->whereColumn('ua.user_id', 'users.id'))
            ->update(['active_title_id' => null]);
    }
}
