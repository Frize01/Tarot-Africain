<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Humeurs (expression du visage au repos). */
class Moods implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('mood', 'neutral', 'Calme'),
            Cosmetic::make('mood', 'smile', 'Souriant'),
            Cosmetic::make('mood', 'grumpy', 'Grognon'),
        ];
    }
}
