<?php

namespace App\Models\Concerns;

use App\Models\{Achievement, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Récompense donnée par des succès (titre, cosmétique) : un joueur l'a s'il a au moins un des
 * succès qui la donnent (table de liens achievement_title / achievement_cosmetic, réglée dans
 * l'administration). Date d'obtention = celle du premier de ces succès.
 */
trait GivenByAchievements
{
    /** Table de liens et sa colonne vers ce modèle. */
    abstract protected static function achievementLink(): array;

    /** Succès qui la donnent. */
    public function achievements(): BelongsToMany
    {
        return $this->belongsToMany(Achievement::class, static::achievementLink()[0]);
    }

    /** Joueurs qui l'ont, avec earned_at (date du premier succès qui la donne). */
    public function holders(): Builder
    {
        $id = $this->getKey();

        return User::query()->select('users.*')
            ->selectSub(fn (QueryBuilder $q) => $this->earnedQuery($q)->where('l.' . static::achievementLink()[1], $id)
                ->whereColumn('ua.user_id', 'users.id')->selectRaw('min(ua.earned_at)'), 'earned_at')
            ->whereExists(fn (QueryBuilder $q) => $this->earnedQuery($q)->where('l.' . static::achievementLink()[1], $id)
                ->whereColumn('ua.user_id', 'users.id'));
    }

    /** Ajoute earned_at (null si le joueur ne l'a pas). */
    public function scopeEarnedBy(Builder $query, User $user): void
    {
        $table = $this->getTable();
        $query->select("{$table}.*")
            ->selectSub(fn (QueryBuilder $q) => $this->earnedQuery($q)->whereColumn('l.' . static::achievementLink()[1], "{$table}.id")
                ->where('ua.user_id', $user->id)->selectRaw('min(ua.earned_at)'), 'earned_at');
    }

    /** Seulement celles que le joueur a. */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $table = $this->getTable();
        $query->whereExists(fn (QueryBuilder $q) => $this->earnedQuery($q)->whereColumn('l.' . static::achievementLink()[1], "{$table}.id")
            ->where('ua.user_id', $user->id));
    }

    /** Ajoute holders_count (nombre de joueurs qui l'ont). */
    public function scopeWithHoldersCount(Builder $query): void
    {
        $table = $this->getTable();
        if (!$query->getQuery()->columns) {
            $query->select("{$table}.*");
        }
        $query->selectSub(fn (QueryBuilder $q) => $this->earnedQuery($q)->whereColumn('l.' . static::achievementLink()[1], "{$table}.id")
            ->selectRaw('count(distinct ua.user_id)'), 'holders_count');
    }

    private function earnedQuery(QueryBuilder $q): QueryBuilder
    {
        return $q->from('user_achievements as ua')
            ->join(static::achievementLink()[0] . ' as l', 'l.achievement_id', '=', 'ua.achievement_id');
    }
}
