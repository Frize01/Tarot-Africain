<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Ce qui se porte au cou. */
class Necks implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('neck', 'rien', 'Rien'),
            Cosmetic::make('neck', 'cravate', 'Cravate'),
            Cosmetic::make('neck', 'noeud', 'Nœud pap'),
            Cosmetic::make('neck', 'foulard', 'Foulard'),
            Cosmetic::make('neck', 'collier', 'Collier'),
            // boutique
            Cosmetic::make('neck', 'jabot', 'Jabot')->rarity('silver')->price(220),
            Cosmetic::make('neck', 'medaille', 'Médaille d’or')->rarity('mythic')->price(550),
        ];
    }
}
