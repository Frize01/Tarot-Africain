<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RewardTextRequest;
use App\Http\Resources\Admin\AdminAchievementResource;
use App\Models\Achievement;
use App\Rewards\RewardCatalog;

/**
 * Administration des succès : modifier leur texte (nom, description, icône, secret).
 * Les conditions restent dans le code ; une fois modifié ici, le texte n'est plus repris du code (edited_at).
 */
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

    public function update(RewardTextRequest $request, Achievement $achievement)
    {
        $text = $request->text();
        $achievement->update([
            'label'       => $text['label'],
            'description' => (string) $text['description'],
            'hidden'      => $text['hidden'],
            'icon'        => $request->icon(),
            'edited_at'   => now(),
        ]);

        return $this->present($achievement);
    }

    /** Revient au texte défini dans le code. */
    public function reset(Achievement $achievement)
    {
        $this->catalog->resetText($achievement);

        return $this->present($achievement->fresh());
    }

    private function present(Achievement $achievement): AdminAchievementResource
    {
        return AdminAchievementResource::make(
            $achievement->load('game:id,slug,name', 'title:id,achievement_id,label')->loadCount('holders'),
        );
    }
}
