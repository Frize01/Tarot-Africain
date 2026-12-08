<?php

namespace App\Models;

use App\Models\Concerns\GivenByAchievements;
use Illuminate\Database\Eloquent\Model;

/**
 * Copie en base d'un élément du catalogue (App\Cosmetics\CosmeticCatalog). Gratuit s'il n'est donné
 * par aucun succès ; sinon un joueur l'a s'il a un des succès qui le donnent (GivenByAchievements).
 */
class Cosmetic extends Model
{
    use GivenByAchievements;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json', 'palettes' => 'array', 'earned_at' => 'datetime', 'holders_count' => 'integer'];
    }

    protected static function achievementLink(): array
    {
        return ['achievement_cosmetic', 'cosmetic_id'];
    }
}
