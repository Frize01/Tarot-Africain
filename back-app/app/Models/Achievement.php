<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasOne};

/**
 * Succès, recopié du code (App\Rewards\RewardCatalog) ; obtenus : table user_achievements.
 * Scope earnedBy($user) : ajoute earned_at / earned_in (partie) du joueur, null s'il ne l'a pas.
 */
class Achievement extends Model
{
    protected $fillable = ['code', 'game_id', 'label', 'description', 'icon', 'hidden', 'goal', 'sort', 'edited_at'];

    protected $casts = ['hidden' => 'boolean', 'goal' => 'integer', 'sort' => 'integer', 'edited_at' => 'datetime', 'earned_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** Joueurs qui l'ont obtenu. */
    public function holders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_achievements')->withPivot('room_id', 'earned_at');
    }

    /** Titre débloqué avec ce succès. */
    public function title(): HasOne
    {
        return $this->hasOne(Title::class);
    }

    public function scopeEarnedBy(Builder $query, User $user): void
    {
        $query->select('achievements.*', 'ua.earned_at', 'ua.room_id as earned_in')
            ->leftJoin('user_achievements as ua', fn ($j) => $j->on('ua.achievement_id', '=', 'achievements.id')->where('ua.user_id', $user->id));
    }
}
