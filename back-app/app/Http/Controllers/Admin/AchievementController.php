<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminAchievementResource;
use App\Models\Achievement;
use App\Rewards\RewardCatalog;

/** Administration des succès : consultation (jeu, objectif, titre, détenteurs). Ils se définissent dans le code. */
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
}
