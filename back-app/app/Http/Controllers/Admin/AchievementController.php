<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminAchievementResource;
use App\Models\Achievement;
use App\Rewards\RewardCatalog;

/** Administration des succès : jeu, objectif, titre, détenteurs (attribution : AchievementHolderController). Ils se définissent dans le code. */
class AchievementController extends Controller
{
    public function __construct(private readonly RewardCatalog $catalog) {}

    public function index()
    {
        $this->catalog->ensureSynced();

        $achievements = Achievement::with('game:id,slug,name', 'title:id,achievement_id,label')->withCount('holders')
            ->orderBy('sort')->get()
            ->filter(fn (Achievement $a) => $this->catalog->declares($a)); // retiré du code : plus affiché

        return AdminAchievementResource::collection($achievements->values());
    }

    public function show(Achievement $achievement)
    {
        abort_if(!$this->catalog->declares($achievement), 404);

        return AdminAchievementResource::make($achievement->load('game:id,slug,name', 'title:id,achievement_id,label')->loadCount('holders'));
    }
}
