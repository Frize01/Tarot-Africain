<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Carrures (largeur du corps). */
class Builds implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('build', 'fine', 'Fine')->value(0.92),
            Cosmetic::make('build', 'normale', 'Normale')->value(1.0),
            Cosmetic::make('build', 'large', 'Large')->value(1.12),
        ];
    }
}
