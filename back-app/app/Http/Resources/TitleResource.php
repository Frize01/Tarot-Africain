<?php

namespace App\Http\Resources;

use App\Models\Title;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un titre, au même format partout (Mon compte, classement, écran de fin…) : { id, code, label, effect }
 * (effect = effet visuel, App\Rewards\TitleEffect, null = aucun).
 * Chargé avec Title::earnedBy($user), il dit aussi si le joueur l'a : { earned, earnedAt, hint }
 * (hint = comment l'obtenir) ; un titre secret non obtenu reste masqué.
 *
 * @mixin Title
 */
class TitleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $forPlayer = array_key_exists('earned_at', $this->resource->getAttributes());
        $earned    = $forPlayer && $this->earned_at !== null;
        $secret    = $forPlayer && !$earned && $this->hidden;

        return [
            'id'       => $this->id,
            'code'     => $this->code,
            'label'    => $secret ? '???' : $this->label,
            'effect'   => $secret ? null : $this->effect?->value,
            'earned'   => $this->when($forPlayer, $earned),
            'earnedAt' => $this->when($forPlayer, fn () => $this->earned_at?->toIso8601String()),
            'hint'     => $this->when($forPlayer, fn () => match (true) {
                $secret                        => 'Titre secret',
                $this->achievement_id !== null => "Succès « {$this->achievement->label} »",
                default                        => $this->description,
            }),
        ];
    }
}
