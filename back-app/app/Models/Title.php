<?php

namespace App\Models;

use App\Models\Concerns\GivenByAchievements;
use App\Rewards\TitleEffect;
use Illuminate\Database\Eloquent\Model;

/**
 * Titre affiché à côté du pseudo. Créé et modifié dans l'administration ; un joueur l'a s'il a un
 * des succès qui le donnent (GivenByAchievements). Le code ne décrit que ses effets (TitleEffect).
 */
class Title extends Model
{
    use GivenByAchievements;

    protected $fillable = ['code', 'label', 'effect', 'sort'];

    protected $casts = ['sort' => 'integer', 'effect' => TitleEffect::class, 'earned_at' => 'datetime', 'holders_count' => 'integer'];

    protected static function achievementLink(): array
    {
        return ['achievement_title', 'title_id'];
    }
}
