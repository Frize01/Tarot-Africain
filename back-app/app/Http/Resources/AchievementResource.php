<?php

namespace App\Http\Resources;

use App\Models\Achievement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un succès (blason), au même format partout : { code, label, description, icon, hidden, game }.
 * Chargé avec Achievement::earnedBy($user) : { earnedAt, progress } (progress = objectif chiffré pas
 * encore atteint, posé par PlayerRewards) ; un succès secret non obtenu reste masqué.
 * Avec la relation title chargée : { title } = le titre qu'il débloque.
 *
 * @mixin Achievement
 */
class AchievementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $forPlayer = array_key_exists('earned_at', $this->resource->getAttributes());
        $secret    = $forPlayer && $this->earned_at === null && $this->hidden;

        return [
            'code'        => $this->code,
            'label'       => $secret ? 'Succès secret' : $this->label,
            'description' => $secret ? 'À toi de le découvrir…' : $this->description,
            'icon'        => $secret ? '❔' : $this->icon,
            'hidden'      => $this->hidden,
            'game'        => $this->whenLoaded('game', fn () => ['slug' => $this->game->slug, 'name' => $this->game->name]),
            'earnedAt'    => $this->when($forPlayer, fn () => $this->earned_at?->toIso8601String()),
            'progress'    => $this->when($forPlayer, fn () => $this->resource->getAttributes()['progress'] ?? null),
            'title'       => $this->when(!$secret && $this->relationLoaded('title'), fn () => $this->title ? TitleResource::make($this->title) : null),
        ];
    }
}
