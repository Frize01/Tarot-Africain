<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Un joueur vu depuis l'administration (recherche, détenteurs d'un titre).
 * Chargé via $title->holders() : { earnedAt, active } pour ce titre.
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
            // date d'obtention : titre, succès ou cosmétique attribué (selon la liste de détenteurs chargée)
            'earnedAt'  => $this->when(
                $this->pivot && ($this->pivot->earned_at ?? $this->pivot->granted_at ?? null),
                fn () => Carbon::parse($this->pivot->earned_at ?? $this->pivot->granted_at)->toIso8601String(),
            ),
            'active'    => $this->whenPivotLoaded('user_titles', fn () => $this->active_title_id === $this->pivot->title_id),
        ];
    }
}
