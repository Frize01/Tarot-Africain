<?php

namespace App\Game\Contracts;

use App\Models\PlayerStat;

/**
 * Statistiques propres à un jeu affichées dans « Mon compte › Parties »
 * (déclarées dans config('games.stats'), clé = slug du jeu).
 */
interface GameStats
{
    /**
     * Chiffres clés tirés des cumuls du joueur (player_stats.counters).
     *
     * @return array<int, array{key: string, label: string, value: string, hint?: string|null}>
     */
    public function highlights(PlayerStat $stats): array;
}
