<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Couvre-chefs. */
class Hats implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('hat', 'aucun', 'Aucun'),
            Cosmetic::make('hat', 'feutre', 'Feutre'),
            Cosmetic::make('hat', 'casquette', 'Casquette'),
            Cosmetic::make('hat', 'beret', 'Béret'),
            Cosmetic::make('hat', 'kufi', 'Kufi'),
            Cosmetic::make('hat', 'toque', 'Toque')->rarity('silver'),
            Cosmetic::make('hat', 'hautdeforme', 'Haut-de-forme')->rarity('gold'),
        ];
    }
}
