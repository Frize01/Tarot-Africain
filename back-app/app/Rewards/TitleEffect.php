<?php

namespace App\Rewards;

/**
 * Effets visuels d'un titre (un titre en a un ou aucun) : la liste de ceux qui existent.
 * Le rendu de chaque effet est côté front, un fichier par effet nommé d'après sa clé :
 * front-app/src/rewards/effects/<clé>.css (ex. shimmer.css).
 *
 * Ajouter un effet : un cas ici (+ son libellé), puis son fichier dans le front.
 */
enum TitleEffect: string
{
    /** liste des effets disponibles, avec leur clé et leur libellé */
    case Shimmer = 'shimmer';
    case Flame = 'flame';

    /** nom affiché dans l'administration */
    public function label(): string
    {
        return match ($this) {
            self::Shimmer => 'Reflet doré',
            self::Flame => 'Flamme',
        };
    }

    /** @return array<int, array{key: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $e) => ['key' => $e->value, 'label' => $e->label()], self::cases());
    }
}
