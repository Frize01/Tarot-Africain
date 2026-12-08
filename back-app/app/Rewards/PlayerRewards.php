<?php

namespace App\Rewards;

use App\Http\Resources\{AchievementResource, TitleResource};
use App\Models\Achievement as AchievementRecord;
use App\Models\Title as TitleRecord;
use App\Models\User;

/**
 * Lecture des succès et titres d'un joueur (« Mon compte », écran de fin), au format des Resources.
 * Succès listés : ceux du code, et les succès spéciaux qu'il a obtenus. Titres listés : ceux qu'il a,
 * et ceux qu'un succès donne (avec le moyen de l'obtenir).
 */
class PlayerRewards
{
    public function __construct(private readonly RewardCatalog $catalog) {}

    /** @return array{achievements: mixed, titles: mixed, activeTitleId: ?int} */
    public function forUser(User $user): array
    {
        $this->catalog->ensureSynced();
        $stats = PlayerStatsView::forUser($user->id);

        $achievements = AchievementRecord::earnedBy($user)->with('game:id,slug,name')->orderBy('custom')->orderBy('sort')->orderBy('achievements.id')->get()
            ->filter(fn (AchievementRecord $a) => $a->earned_at || $this->catalog->achievement($a->code) !== null)
            // progression d'un objectif chiffré pas encore atteint
            ->each(fn (AchievementRecord $a) => $a->setAttribute('progress', $a->earned_at ? null : $this->progress($a, $stats)));

        $titles = TitleRecord::earnedBy($user)->with('achievements:id,code,label,description,hidden,custom')
            ->orderBy('sort')->orderBy('titles.id')->get()
            ->filter(fn (TitleRecord $t) => $t->earned_at || $t->achievements->isNotEmpty());

        return [
            'achievements'  => AchievementResource::collection($achievements->values()),
            'titles'        => TitleResource::collection($titles->values()),
            'activeTitleId' => $user->active_title_id,
        ];
    }

    /**
     * Succès obtenus par un joueur pendant une partie (écran de fin), avec ce qu'ils donnent.
     *
     * @return array{achievements: mixed}
     */
    public function unlockedIn(string $roomId, User $user): array
    {
        return [
            'achievements' => AchievementResource::collection(
                AchievementRecord::earnedBy($user)->with('titles', 'cosmetics')->where('ua.room_id', $roomId)->orderBy('sort')->get(),
            ),
        ];
    }

    /** @return array{current: int, goal: int}|null */
    private function progress(AchievementRecord $a, PlayerStatsView $stats): ?array
    {
        $condition = $this->catalog->achievement($a->code)?->getCondition();
        $current   = $condition?->progressFor($stats);

        return $current === null ? null : ['current' => $current, 'goal' => $condition->goal()];
    }
}
