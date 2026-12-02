<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Titre affiché à côté du pseudo, débloqué par un succès (obtenus : table user_titles). */
class Title extends Model
{
    protected $fillable = ['code', 'game_id', 'label', 'achievement_id', 'sort'];

    protected $casts = ['sort' => 'integer'];

    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class);
    }
}
