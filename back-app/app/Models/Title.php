<?php

namespace App\Models;

use App\Rewards\TitleEffect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany};

/**
 * Titre affiché à côté du pseudo : déclaré dans le code (App\Rewards\Title, recopié par RewardCatalog)
 * ou créé depuis l'administration (custom). Obtenus : table user_titles.
 * Scope earnedBy($user) : ajoute earned_at / earned_in (partie) du joueur, null s'il ne l'a pas.
 */
class Title extends Model
{
    protected $fillable = ['code', 'game_id', 'label', 'description', 'hidden', 'effect', 'custom', 'achievement_id', 'sort'];

    protected $casts = ['sort' => 'integer', 'hidden' => 'boolean', 'effect' => TitleEffect::class, 'custom' => 'boolean', 'earned_at' => 'datetime'];

    public function holders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_titles')->withPivot('room_id', 'earned_at');
    }

    /** Succès qui débloque ce titre (null pour un titre seul). */
    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class);
    }

    public function scopeEarnedBy(Builder $query, User $user): void
    {
        $query->select('titles.*', 'ut.earned_at', 'ut.room_id as earned_in')
            ->leftJoin('user_titles as ut', fn ($j) => $j->on('ut.title_id', '=', 'titles.id')->where('ut.user_id', $user->id));
    }
}
