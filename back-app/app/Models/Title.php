<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Titre affiché à côté du pseudo : débloqué par un succès, ou titre seul (condition propre / attribué à la main). */
class Title extends Model
{
    protected $fillable = ['code', 'game_id', 'label', 'description', 'hidden', 'custom', 'edited_at', 'achievement_id', 'sort'];

    protected $casts = ['sort' => 'integer', 'hidden' => 'boolean', 'custom' => 'boolean', 'edited_at' => 'datetime'];

    public function holders(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_titles')->withPivot('earned_at');
    }

    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class);
    }
}
