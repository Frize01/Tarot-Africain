<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Copie en base d'un élément du catalogue (App\Cosmetics\CosmeticCatalog), pour les déblocages. */
class Cosmetic extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json', 'palettes' => 'array', 'manual' => 'boolean'];
    }
}
