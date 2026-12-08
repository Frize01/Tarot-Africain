<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Un joueur vu depuis l'administration (recherche, détenteurs d'un succès, d'un titre, d'un cosmétique).
 * Dans une liste de détenteurs : { earnedAt } ; pour un titre, { active } (affiché sous son pseudo).
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'firstname' => $this->firstname,
            'lastname'  => $this->lastname,
            'email'     => $this->email,
            'isAdmin'   => (bool) $this->is_admin,
            'createdAt' => $this->created_at?->toIso8601String(),
            // date d'obtention (succès : pivot ; titre / cosmétique : premier succès qui le donne)
            'earnedAt'  => $this->when(
                (bool) ($this->pivot?->earned_at ?? $this->resource->getAttributes()['earned_at'] ?? null),
                fn () => Carbon::parse($this->pivot?->earned_at ?? $this->resource->getAttributes()['earned_at'])->toIso8601String(),
            ),
            'active'    => $this->when(
                array_key_exists('title_active', $this->resource->getAttributes()),
                fn () => (bool) $this->resource->getAttributes()['title_active'],
            ),
        ];
    }
}
