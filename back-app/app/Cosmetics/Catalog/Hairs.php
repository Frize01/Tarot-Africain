<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/** Coiffures. Toujours gratuites, comme les teints. */
class Hairs implements CosmeticSet
{
    public function items(): array
    {
        return [
            Cosmetic::make('hair', 'court', 'Courts'),
            Cosmetic::make('hair', 'plaque', 'Plaqués'),
            Cosmetic::make('hair', 'chignon', 'Chignon'),
            Cosmetic::make('hair', 'macarons', 'Macarons'),
            Cosmetic::make('hair', 'afro', 'Afro'),
            Cosmetic::make('hair', 'long', 'Longs'),
            Cosmetic::make('hair', 'chauve', 'Dégarni'),
            Cosmetic::make('hair', 'tresses', 'Tresses')->rarity('silver')->price(220), // boutique
        ];
    }
}
