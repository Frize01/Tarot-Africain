<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Titre affiché à côté du pseudo : débloqué par un succès, ou titre seul (condition propre / attribué à la main). */
class Title extends Model
{
    protected $fillable = ['code', 'game_id', 'label', 'description', 'hidden', 'achievement_id', 'sort'];

    protected $casts = ['sort' => 'integer', 'hidden' => 'boolean'];

    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class);
    }
}
