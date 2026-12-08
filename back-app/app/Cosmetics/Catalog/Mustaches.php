<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Moustache (avec ou sans). */
class Mustaches implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('mustache', 'sans', 'Sans')->value(false),
            Cosmetic::make('mustache', 'avec', 'Avec')->value(true),
        ];
    }
}
