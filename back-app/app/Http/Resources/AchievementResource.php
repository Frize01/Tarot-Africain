<?php

namespace App\Http\Resources;

use App\Models\Achievement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un succès (blason), au même format partout : { code, label, description, icon, tier, hidden, game }.
 * Chargé avec Achievement::earnedBy($user) : { earnedAt, progress } (progress = objectif chiffré pas
 * encore atteint, posé par PlayerRewards) ; un succès secret non obtenu reste masqué.
 * Avec les relations titles / cosmetics chargées : ce qu'il donne (masqué tant qu'un succès secret n'est pas obtenu).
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
            'icon'        => $secret ? 'secret' : $this->icon,
            'tier'        => $secret ? null : $this->tier,
            'hidden'      => $this->hidden,
            'game'        => $this->whenLoaded('game', fn () => ['slug' => $this->game->slug, 'name' => $this->game->name]),
            'earnedAt'    => $this->when($forPlayer, fn () => $this->earned_at?->toIso8601String()),
            'progress'    => $this->when($forPlayer, fn () => $this->resource->getAttributes()['progress'] ?? null),
            'titles'      => $this->when(!$secret && $this->relationLoaded('titles'), fn () => TitleResource::collection($this->titles)),
            'cosmetics'   => $this->when(!$secret && $this->relationLoaded('cosmetics'), fn () => $this->cosmetics->map(fn ($c) => [
                'code' => $c->code, 'category' => $c->category, 'label' => $c->label,
            ])->values()),
        ];
    }
}
