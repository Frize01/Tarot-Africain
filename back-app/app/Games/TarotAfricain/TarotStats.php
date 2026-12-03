<?php

namespace App\Games\TarotAfricain;

use App\Game\Contracts\GameStats;
use App\Models\PlayerStat;

/** Chiffres clés du Tarot Africain (cumuls alimentés par TarotSummary). */
class TarotStats implements GameStats
{
    public function highlights(PlayerStat $stats): array
    {
        $rounds  = $stats->counter('roundsPlayed');
        $perfect = $stats->counter('perfectRounds');

        return [
            [
                'key' => 'accuracy', 'label' => 'Annonces justes',
                'value' => $rounds ? round($perfect * 100 / $rounds) . ' %' : '–',
                'hint' => "{$perfect} manche" . ($perfect > 1 ? 's' : '') . " parfaite" . ($perfect > 1 ? 's' : '') . " sur {$rounds}",
            ],
            ['key' => 'tricks', 'label' => 'Plis remportés', 'value' => (string) $stats->counter('tricksWon')],
            ['key' => 'zero', 'label' => 'Zéros réussis', 'value' => (string) $stats->counter('zeroBidsMade')],
            [
                'key' => 'lives', 'label' => 'Vies perdues / partie',
                'value' => $stats->played ? number_format($stats->counter('livesLost') / $stats->played, 1, ',', '') : '–',
            ],
        ];
    }
}
