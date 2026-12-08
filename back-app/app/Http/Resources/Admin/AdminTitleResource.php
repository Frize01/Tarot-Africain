<?php

namespace App\Http\Resources\Admin;

use App\Models\{Achievement, Title};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un titre vu depuis l'administration : nom, effet, succès qui le donnent, nombre de joueurs qui l'ont.
 *
 * @mixin Title
 */
class AdminTitleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'code'         => $this->code,
            'label'        => $this->label,
            'effect'       => $this->effect?->value,
            'achievements' => $this->whenLoaded('achievements', fn () => $this->achievements->map(fn (Achievement $a) => AdminAchievementResource::brief($a))->values()),
            'holders'      => (int) ($this->holders_count ?? 0),
            // chargé avec earnedBy($user) (fiche joueur) : date d'obtention, null s'il ne l'a pas
            'earnedAt'     => $this->when(
                array_key_exists('earned_at', $this->resource->getAttributes()),
                fn () => $this->earned_at?->toIso8601String(),
            ),
        ];
    }
}
