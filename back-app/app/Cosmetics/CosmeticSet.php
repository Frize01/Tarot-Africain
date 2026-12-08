<?php

namespace App\Cosmetics;

/** Une catégorie du catalogue (un fichier dans App\Cosmetics\Catalog). */
interface CosmeticSet
{
    /** @return Cosmetic[] dans l'ordre d'affichage */
    public function items(): array;
}
