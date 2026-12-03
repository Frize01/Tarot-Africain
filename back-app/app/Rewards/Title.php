<?php

namespace App\Rewards;

/**
 * Titre déclaré dans le code, affiché à côté du pseudo une fois obtenu. Trois façons de l'obtenir :
 *  - avec un succès : Achievement::make(…)->unlocks(Title::make('code', 'Libellé')) ;
 *  - par sa propre condition : Title::make(…)->when(Condition::…) ;
 *  - à la main (administration, titles:grant) : Title::make(…)->manual().
 * Les titres créés depuis l'administration n'existent qu'en base.
 */
class Title extends Reward
{
    /** Code du succès qui le débloque (null pour un titre seul). */
    public function unlockedBy(): ?string
    {
        return $this->condition->unlockingAchievement();
    }
}
