<?php

namespace App\Http\Resources\Admin;

use App\Models\Achievement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un succès vu depuis l'administration : texte modifiable, jeu, objectif, titre débloqué, nombre de détenteurs.
 *
 * @mixin Achievement
 */
class AdminAchievementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'code'        => $this->code,
            'label'       => $this->label,
            'description' => $this->description,
            'icon'        => $this->icon,
            'hidden'      => $this->hidden,
            'goal'        => $this->goal,
            'game'        => $this->whenLoaded('game', fn () => ['slug' => $this->game->slug, 'name' => $this->game->name]),
            'title'       => $this->whenLoaded('title', fn () => $this->title ? ['id' => $this->title->id, 'label' => $this->title->label] : null),
            // texte modifié ici : le code ne l'écrase plus (« Texte d'origine » pour revenir à celui du code)
            'edited'      => $this->edited_at !== null,
            'holders'     => (int) ($this->holders_count ?? 0),
            // chargé avec earnedBy($user) (fiche joueur) : date d'obtention, null s'il ne l'a pas
            'earnedAt'    => $this->when(
                array_key_exists('earned_at', $this->resource->getAttributes()),
                fn () => $this->earned_at?->toIso8601String(),
            ),
        ];
    }
}
