<?php

namespace App\Http\Resources\Admin;

use App\Models\Title;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un titre vu depuis l'administration : texte modifiable, origine, nombre de détenteurs.
 * source : 'achievement' (débloqué par un succès), 'code' (titre seul du code), 'custom' (créé dans l'administration).
 *
 * @mixin Title
 */
class AdminTitleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'code'        => $this->code,
            'label'       => $this->label,
            'description' => $this->description,
            'hidden'      => $this->hidden,
            'source'      => $this->custom ? 'custom' : ($this->achievement_id ? 'achievement' : 'code'),
            'achievement' => $this->achievement ? ['label' => $this->achievement->label, 'description' => $this->achievement->description] : null,
            // texte modifié ici : le code ne l'écrase plus (« Texte d'origine » pour revenir à celui du code)
            'edited'      => !$this->custom && $this->edited_at !== null,
            'holders'     => (int) ($this->holders_count ?? 0),
            // chargé avec earnedBy($user) (fiche joueur) : date d'obtention, null s'il ne l'a pas
            'earnedAt'    => $this->when(
                array_key_exists('earned_at', $this->resource->getAttributes()),
                fn () => $this->earned_at?->toIso8601String(),
            ),
        ];
    }
}
