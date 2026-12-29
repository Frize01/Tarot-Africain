<?php

namespace App\Models;

use App\Models\Concerns\GivenByAchievements;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Copie en base d'un élément du catalogue (App\Cosmetics\CosmeticCatalog). Gratuit s'il n'est donné
 * par aucun succès et n'a pas de prix ; sinon un joueur l'a s'il a un des succès qui le donnent
 * (GivenByAchievements) ou s'il l'a acheté (cosmetic_purchases).
 */
class Cosmetic extends Model
{
    use GivenByAchievements;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json', 'palettes' => 'array', 'earned_at' => 'datetime', 'holders_count' => 'integer', 'price' => 'integer'];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(CosmeticPurchase::class);
    }

    protected static function achievementLink(): array
    {
        return ['achievement_cosmetic', 'cosmetic_id'];
    }
}
