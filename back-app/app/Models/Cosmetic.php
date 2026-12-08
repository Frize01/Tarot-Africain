<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Copie en base d'un élément du catalogue (App\Cosmetics\CosmeticCatalog), pour les déblocages. */
class Cosmetic extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json', 'palettes' => 'array', 'manual' => 'boolean'];
    }

    /** Joueurs à qui il a été attribué à la main (ceux d'un succès : voir le succès). */
    public function holders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_cosmetics')->withPivot('granted_at');
    }
}
