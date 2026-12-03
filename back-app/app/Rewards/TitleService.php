<?php

namespace App\Rewards;

use App\Models\{Title, User};
use DateTimeInterface;
use LogicException;

/**
 * Titres d'un joueur : attribution (fin de partie, administration, titles:grant), retrait,
 * choix du titre affiché à côté du pseudo.
 */
class TitleService
{
    public function __construct(private readonly RewardCatalog $catalog) {}

    /** Attribue un titre ; false s'il l'avait déjà. Réservé aux joueurs inscrits. */
    public function grant(User $user, Title $title, ?string $roomId = null, ?DateTimeInterface $at = null): bool
    {
        if ($user->is_guest) {
            throw new LogicException('Un invité ne peut pas recevoir de titre.');
        }
        if ($user->titles()->whereKey($title->id)->exists()) {
            return false;
        }
        $user->titles()->attach($title->id, ['room_id' => $roomId, 'earned_at' => $at ?? now()]);

        return true;
    }

    /** Retire un titre ; s'il était affiché, le joueur n'a plus de titre. false s'il ne l'avait pas. */
    public function revoke(User $user, Title $title): bool
    {
        if ($user->active_title_id === $title->id) {
            $user->forceFill(['active_title_id' => null])->save();
        }

        return $user->titles()->detach($title->id) > 0;
    }

    public function grantByCode(User $user, string $code): bool
    {
        return $this->grant($user, $this->find($code));
    }

    public function revokeByCode(User $user, string $code): bool
    {
        return $this->revoke($user, $this->find($code));
    }

    /** Choisit le titre affiché (parmi ceux obtenus) ; null = aucun. */
    public function setActive(User $user, ?int $titleId): void
    {
        abort_if(
            $titleId !== null && !$user->titles()->whereKey($titleId)->exists(),
            403,
            "Tu n'as pas encore obtenu ce titre.",
        );
        $user->forceFill(['active_title_id' => $titleId])->save();
    }

    /** Remet le texte d'un titre modifié dans l'administration à celui du code. */
    public function resetText(Title $title): void
    {
        $title->forceFill(['edited_at' => null])->save();
        $this->catalog->sync();
    }

    private function find(string $code): Title
    {
        $this->catalog->ensureSynced();

        return Title::where('code', $code)->first() ?? throw new LogicException("Titre inconnu : {$code}");
    }
}
