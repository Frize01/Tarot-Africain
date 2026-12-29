<?php

namespace App\Cosmetics;

use App\Models\User;
use App\Rewards\RewardCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ce qu'un joueur peut porter :
 *  - les éléments gratuits (aucun succès ne les donne et ils ne sont pas en vente) ;
 *  - ceux que donnent ses succès (achievement_cosmetic, réglé dans l'administration) ;
 *  - ceux qu'il a achetés à la boutique (cosmetic_purchases).
 * Un élément peut se gagner par un succès ET s'acheter.
 */
class PlayerCosmetics
{
    public function __construct(private readonly CosmeticCatalog $catalog, private readonly RewardCatalog $rewards) {}

    /** @return array<string, true> codes possédés (null : visiteur sans session → seulement les gratuits) */
    public function owned(?User $user): array
    {
        $this->catalog->ensureSynced();
        $givers    = $this->givers();
        $prices    = $this->prices();
        $earned    = $user ? $user->achievements()->pluck('achievements.id')->flip() : collect();
        $purchased = $user ? $this->purchased($user) : [];

        $owned = [];
        foreach ($this->catalog->all() as $c) {
            $by   = $givers->get($c->code);
            $free = !$by && !isset($prices[$c->code]);
            if ($free || isset($purchased[$c->code]) || ($by && $by->contains(fn ($a) => isset($earned[$a->id])))) {
                $owned[$c->code] = true;
            }
        }

        return $owned;
    }

    /** Catalogue pour le miroir et la boutique : chaque élément, verrouillé ou non pour ce joueur, et son prix s'il est en vente. */
    public function forPlayer(?User $user): array
    {
        $this->rewards->ensureSynced(); // textes des succès pour les indices
        $owned  = $this->owned($user);
        $givers = $this->givers();
        $prices = $this->prices();

        return $this->catalog->all()->values()->map(fn (Cosmetic $c) => array_filter([
            'code'     => $c->code,
            'category' => $c->category,
            'value'    => $c->getValue(),
            'label'    => $c->getLabel(),
            'palettes' => $c->getPalettes() ?: null,
            'rarity'   => $c->getRarity(),
            'price'    => $prices[$c->code] ?? null,
            'locked'   => !isset($owned[$c->code]),
            'hint'     => isset($owned[$c->code]) ? null : $this->hint($givers->get($c->code)),
        ], fn ($v) => $v !== null))->all();
    }

    /** @return array<string, int> code => prix, des éléments en vente */
    public function prices(): array
    {
        return DB::table('cosmetics')->whereNotNull('price')->pluck('price', 'code')->map(fn ($p) => (int) $p)->all();
    }

    /** @return array<string, true> codes achetés par ce joueur */
    public function purchased(User $user): array
    {
        return DB::table('cosmetic_purchases as p')->join('cosmetics as c', 'c.id', '=', 'p.cosmetic_id')
            ->where('p.user_id', $user->getKey())->pluck('c.code')->flip()->map(fn () => true)->all();
    }

    /**
     * Comment débloquer un élément (texte affiché sous le cadenas) : un succès du code de préférence.
     * Élément seulement en vente (aucun succès ne le donne) : la boutique (le prix est envoyé à part).
     */
    private function hint(?Collection $givers): string
    {
        if (!$givers || $givers->isEmpty()) {
            return 'En vente à la boutique';
        }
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
