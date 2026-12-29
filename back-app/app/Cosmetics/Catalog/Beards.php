<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Barbes. */
class Beards implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('beard', 'aucune', 'Aucune'),
            Cosmetic::make('beard', 'courte', 'Courte'),
            Cosmetic::make('beard', 'pleine', 'Pleine'),
            Cosmetic::make('beard', 'bouc', 'Bouc'),
            Cosmetic::make('beard', 'favoris', 'Favoris')->price(100), // boutique
        ];
    }
}
