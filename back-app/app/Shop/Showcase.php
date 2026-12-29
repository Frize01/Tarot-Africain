<?php

namespace App\Shop;

use App\Cosmetics\PlayerCosmetics;
use Carbon\CarbonImmutable;

/**
 * Vitrine « À la une » de la boutique : quelques articles en vente, renouvelés chaque lundi à minuit
 * (heure de Paris). Le tirage est déterministe (la semaine sert de graine) : le même pour tous les
 * joueurs, sans table à tenir, et il ne change pas d'une requête à l'autre.
 */
class Showcase
{
    public const SIZE = 4;
    public const TIMEZONE = 'Europe/Paris';

    public function __construct(private readonly PlayerCosmetics $player) {}

    /** @return array{featured: string[], renews_at: string} codes à la une et date du prochain renouvellement */
    public function current(?CarbonImmutable $now = null): array
    {
        $now    = ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE);
        $monday = $now->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $seed   = $monday->format('Y-m-d');

        $codes = array_keys($this->player->prices());
        usort($codes, fn ($a, $b) => crc32("{$seed}|{$a}") <=> crc32("{$seed}|{$b}") ?: strcmp($a, $b));

        return [
            'featured'  => array_slice($codes, 0, self::SIZE),
            'renews_at' => $monday->addWeek()->toIso8601String(),
        ];
    }
}
