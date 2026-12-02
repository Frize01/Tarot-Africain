<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Succès (catalogue : App\Achievements\AchievementCatalog ; obtenus : table user_achievements). */
class Achievement extends Model
{
    protected $fillable = ['code', 'game_id', 'label', 'description', 'icon', 'hidden', 'goal', 'sort'];

    protected $casts = ['hidden' => 'boolean', 'goal' => 'integer', 'sort' => 'integer'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
