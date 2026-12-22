<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany};

/**
 * Succès : recopié du code (App\Rewards\RewardCatalog), ou succès spécial créé dans l'administration
 * (custom : sans condition, attribué à la main). Obtenus : table user_achievements.
 * Ce qu'il donne : titles / cosmetics (réglés dans l'administration).
 * Scope earnedBy($user) : ajoute earned_at / earned_in (partie) du joueur, null s'il ne l'a pas.
 */
class Achievement extends Model
{
    protected $fillable = ['code', 'game_id', 'label', 'description', 'icon', 'tier', 'hidden', 'goal', 'sort', 'custom'];

    protected $casts = ['hidden' => 'boolean', 'custom' => 'boolean', 'goal' => 'integer', 'sort' => 'integer', 'earned_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** Joueurs qui l'ont obtenu. */
    public function holders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_achievements')->withPivot('room_id', 'earned_at');
    }

    /** Titres qu'il donne. */
    public function titles(): BelongsToMany
    {
        return $this->belongsToMany(Title::class, 'achievement_title')->orderBy('titles.sort')->orderBy('titles.id');
    }

    /** Cosmétiques qu'il donne. */
    public function cosmetics(): BelongsToMany
    {
        return $this->belongsToMany(Cosmetic::class, 'achievement_cosmetic')->orderBy('cosmetics.sort');
    }

    public function scopeEarnedBy(Builder $query, User $user): void
    {
        $query->select('achievements.*', 'ua.earned_at', 'ua.room_id as earned_in')
            ->leftJoin('user_achievements as ua', fn ($j) => $j->on('ua.achievement_id', '=', 'achievements.id')->where('ua.user_id', $user->id));
    }
}
