<?php

namespace App\Http\Resources\Admin;

use App\Models\{Achievement, Cosmetic, Title};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un succès vu depuis l'administration : texte, jeu, objectif, ce qu'il donne (titres, cosmétiques),
 * nombre de détenteurs. custom = succès spécial créé ici (texte modifiable, sans condition).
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
            'tier'        => $this->tier,
            'hidden'      => $this->hidden,
            'custom'      => $this->custom,
            'goal'        => $this->goal,
            'game'        => $this->whenLoaded('game', fn () => $this->game ? ['slug' => $this->game->slug, 'name' => $this->game->name] : null),
            'titles'      => $this->whenLoaded('titles', fn () => $this->titles->map(fn (Title $t) => ['id' => $t->id, 'label' => $t->label])->values()),
            'cosmetics'   => $this->whenLoaded('cosmetics', fn () => $this->cosmetics->map(fn (Cosmetic $c) => [
                'id' => $c->id, 'code' => $c->code, 'category' => $c->category, 'label' => $c->label,
                'hex' => $c->category === 'color' ? $c->value : null,
            ])->values()),
            'holders'     => (int) ($this->holders_count ?? 0),
            // chargé avec earnedBy($user) (fiche joueur) : date d'obtention, null s'il ne l'a pas
            'earnedAt'    => $this->when(
                array_key_exists('earned_at', $this->resource->getAttributes()),
                fn () => $this->earned_at?->toIso8601String(),
            ),
        ];
    }

    /** Résumé d'un succès cité ailleurs (titre, cosmétique) : { id, label, icon, tier, custom, hidden }. */
    public static function brief(Achievement $a): array
    {
        return ['id' => $a->id, 'label' => $a->label, 'icon' => $a->icon, 'tier' => $a->tier, 'custom' => (bool) $a->custom, 'hidden' => (bool) $a->hidden];
    }
}
