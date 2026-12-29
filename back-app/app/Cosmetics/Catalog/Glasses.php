<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Lunettes. */
class Glasses implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('glasses', 'aucunes', 'Aucunes'),
            Cosmetic::make('glasses', 'rondes', 'Rondes'),
            Cosmetic::make('glasses', 'monocle', 'Monocle')->rarity('silver'),
            Cosmetic::make('glasses', 'soleil', 'Lunettes de soleil')->price(100), // boutique
        ];
    }
}
