<?php

namespace App\Cosmetics;

use App\Models\User;
use App\Rewards\RewardCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ce qu'un joueur peut porter : les éléments gratuits (qu'aucun succès ne donne) et ceux que
 * donnent ses succès (achievement_cosmetic, réglé dans l'administration).
 */
class PlayerCosmetics
{
    public function __construct(private readonly CosmeticCatalog $catalog, private readonly RewardCatalog $rewards) {}

    /** @return array<string, true> codes possédés (null : visiteur sans session → seulement les gratuits) */
    public function owned(?User $user): array
    {
        $this->catalog->ensureSynced();
        $givers = $this->givers();
        $earned = $user ? $user->achievements()->pluck('achievements.id')->flip() : collect();

        $owned = [];
        foreach ($this->catalog->all() as $c) {
            $by = $givers->get($c->code);
            if (!$by || $by->contains(fn ($a) => isset($earned[$a->id]))) {
                $owned[$c->code] = true;
            }
        }

        return $owned;
    }

    /** Catalogue pour le miroir : chaque élément, verrouillé ou non pour ce joueur. */
    public function forPlayer(?User $user): array
    {
        $this->rewards->ensureSynced(); // textes des succès pour les indices
        $owned  = $this->owned($user);
        $givers = $this->givers();

        return $this->catalog->all()->values()->map(fn (Cosmetic $c) => array_filter([
            'code'     => $c->code,
            'category' => $c->category,
            'value'    => $c->getValue(),
            'label'    => $c->getLabel(),
            'palettes' => $c->getPalettes() ?: null,
            'locked'   => !isset($owned[$c->code]),
            'hint'     => isset($owned[$c->code]) ? null : $this->hint($givers->get($c->code)),
        ], fn ($v) => $v !== null))->all();
    }

    /** Comment débloquer un élément (texte affiché sous le cadenas) : un succès du code de préférence. */
    private function hint(Collection $givers): string
    {
        $via = $givers->reject(fn ($a) => $a->hidden)->sortBy('custom')->first();

        return match (true) {
            !$via               => 'Se débloque avec un succès secret',
            (bool) $via->custom => $via->description ?: 'Récompense spéciale',
            default             => "Succès « {$via->label} » : " . lcfirst($via->description),
        };
    }

    /** @return Collection<string, Collection> code de l'élément => succès qui le donnent */
    private function givers(): Collection
    {
        return DB::table('achievement_cosmetic as ac')
            ->join('cosmetics as c', 'c.id', '=', 'ac.cosmetic_id')
            ->join('achievements as a', 'a.id', '=', 'ac.achievement_id')
            ->get(['c.code', 'a.id', 'a.label', 'a.description', 'a.hidden', 'a.custom'])
            ->groupBy('code');
    }
}
