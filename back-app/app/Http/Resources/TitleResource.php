<?php

namespace App\Http\Resources;

use App\Models\{Achievement, Title};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un titre, au même format partout (Mon compte, classement, écran de fin…) : { id, code, label, effect }
 * (effect = effet visuel, App\Rewards\TitleEffect, null = aucun).
 * Chargé avec Title::earnedBy($user) et ses succès (achievements), il dit aussi si le joueur l'a :
 * { earned, earnedAt, hint } (hint = comment l'obtenir) ; un titre que seuls des succès secrets donnent
 * reste masqué tant qu'il n'est pas obtenu.
 *
 * @mixin Title
 */
class TitleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $forPlayer = array_key_exists('earned_at', $this->resource->getAttributes());
        $earned    = $forPlayer && $this->earned_at !== null;
        // succès qui le donne, à indiquer au joueur : un succès du code de préférence, jamais un secret
        $via    = $this->relationLoaded('achievements')
            ? $this->achievements->reject(fn (Achievement $a) => $a->hidden)->sortBy('custom')->first()
            : null;
        $secret = $forPlayer && !$earned && $this->relationLoaded('achievements') && !$via;

        return [
            'id'       => $this->id,
            'code'     => $this->code,
            'label'    => $secret ? '???' : $this->label,
            'effect'   => $secret ? null : $this->effect?->value,
            'earned'   => $this->when($forPlayer, $earned),
            'earnedAt' => $this->when($forPlayer, fn () => $this->earned_at?->toIso8601String()),
            'hint'     => $this->when($forPlayer, fn () => match (true) {
                $secret      => 'Titre secret',
                !$via        => null,
                $via->custom => $via->description ?: 'Récompense spéciale',
                default      => "Succès « {$via->label} »",
            }),
        ];
    }
}
