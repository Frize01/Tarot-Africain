<?php

namespace App\Rewards;

use App\Http\Resources\{AchievementResource, TitleResource};
use App\Models\Achievement as AchievementRecord;
use App\Models\Title as TitleRecord;
use App\Models\User;

/**
 * Lecture des succès et titres d'un joueur (« Mon compte », écran de fin), au format des Resources.
 * Seuls les succès et titres encore déclarés dans le code (ou créés dans l'administration) sont listés ;
 * un titre retiré du code reste affiché à ceux qui l'ont obtenu.
 */
class PlayerRewards
{
    public function __construct(private readonly RewardCatalog $catalog) {}

    /** @return array{achievements: mixed, titles: mixed, activeTitleId: ?int} */
    public function forUser(User $user): array
    {
        $this->catalog->ensureSynced();
        $stats = PlayerStatsView::forUser($user->id);

        $achievements = AchievementRecord::earnedBy($user)->with('game:id,slug,name')->orderBy('sort')->get()
            ->filter(fn (AchievementRecord $a) => $this->catalog->achievement($a->code) !== null)
            // progression d'un objectif chiffré pas encore atteint
            ->each(fn (AchievementRecord $a) => $a->setAttribute('progress', $a->earned_at ? null : $this->progress($a, $stats)));

        $titles = TitleRecord::earnedBy($user)->with('achievement:id,label')->orderBy('sort')->orderBy('titles.id')->get()
            ->filter(fn (TitleRecord $t) => $t->earned_at || $t->custom || $this->catalog->title($t->code) !== null);

        return [
            'achievements'  => AchievementResource::collection($achievements->values()),
            'titles'        => TitleResource::collection($titles->values()),
            'activeTitleId' => $user->active_title_id,
        ];
    }

    /**
     * Obtenus par un joueur pendant une partie (écran de fin) :
     * les succès (avec le titre qu'ils débloquent) et les titres seuls.
     *
     * @return array{achievements: mixed, titles: mixed}
     */
    public function unlockedIn(string $roomId, User $user): array
    {
        return [
            'achievements' => AchievementResource::collection(
                AchievementRecord::earnedBy($user)->with('title')->where('ua.room_id', $roomId)->orderBy('sort')->get(),
            ),
            'titles' => TitleResource::collection(
                TitleRecord::earnedBy($user)->whereNull('achievement_id')->where('ut.room_id', $roomId)->orderBy('sort')->get(),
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
