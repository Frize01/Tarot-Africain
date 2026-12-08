<?php

namespace App\Cosmetics;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ce qu'un joueur peut porter : les éléments gratuits, ceux dont il a obtenu le succès,
 * et ceux qui lui ont été attribués à la main (table user_cosmetics).
 */
class PlayerCosmetics
{
    public function __construct(private readonly CosmeticCatalog $catalog) {}

    /** @return array<string, true> codes possédés (null : visiteur sans session → seulement les gratuits) */
    public function owned(?User $user): array
    {
        $achievements = $user ? $user->achievements()->pluck('achievements.code')->flip() : collect();
        $granted      = $user ? DB::table('user_cosmetics')->join('cosmetics', 'cosmetics.id', '=', 'user_cosmetics.cosmetic_id')
            ->where('user_cosmetics.user_id', $user->id)->pluck('cosmetics.code')->flip() : collect();

        $owned = [];
        foreach ($this->catalog->all() as $c) {
            if ($c->isFree() || isset($granted[$c->code]) || ($c->getAchievement() && isset($achievements[$c->getAchievement()]))) {
                $owned[$c->code] = true;
            }
        }

        return $owned;
    }

    /** Comment débloquer un élément (texte affiché sous le cadenas). */
    public function hint(Cosmetic $c): ?string
    {
        if ($c->isFree()) {
            return null;
        }
        if ($code = $c->getAchievement()) {
            $a = DB::table('achievements')->where('code', $code)->first(['label', 'description', 'hidden']);
            if ($a && !$a->hidden) {
                return "Succès « {$a->label} » : " . lcfirst($a->description);
            }

            return 'Se débloque avec un succès secret';
        }

        return 'Récompense spéciale';
    }

    /** Catalogue pour le miroir : chaque élément, verrouillé ou non pour ce joueur. */
    public function forPlayer(?User $user): array
    {
        $this->catalog->ensureSynced();
        app(\App\Rewards\RewardCatalog::class)->ensureSynced(); // textes des succès pour les indices
        $owned = $this->owned($user);

        return $this->catalog->all()->values()->map(fn (Cosmetic $c) => array_filter([
            'code'     => $c->code,
            'category' => $c->category,
            'value'    => $c->getValue(),
            'label'    => $c->getLabel(),
            'palettes' => $c->getPalettes() ?: null,
            'locked'   => !isset($owned[$c->code]),
            'hint'     => isset($owned[$c->code]) ? null : $this->hint($c),
        ], fn ($v) => $v !== null))->all();
    }
}
