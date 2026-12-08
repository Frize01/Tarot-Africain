<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Teints. Toujours gratuits : on ne verrouille jamais la façon de se représenter. */
class Skins implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('skin', 'clair', 'Clair'),
            Cosmetic::make('skin', 'mat', 'Mat'),
            Cosmetic::make('skin', 'fonce', 'Foncé'),
        ];
    }
}
