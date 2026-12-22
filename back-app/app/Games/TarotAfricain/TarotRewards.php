<?php

namespace App\Games\TarotAfricain;

use App\Rewards\RewardSet;

/**
 * Succès du Tarot Africain : aucun pour l'instant (retirés le 22/12/2026, voir l'historique git).
 * Les cumuls de player_stats.counters (TarotSummary : 'counters') restent alimentés, pour de futurs
 * succès (Condition::counter, Condition::onGame).
 */
class TarotRewards implements RewardSet
{
    public function achievements(): array
    {
        return [];
    }
}
