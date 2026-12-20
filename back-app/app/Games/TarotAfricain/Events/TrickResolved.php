<?php
namespace App\Games\TarotAfricain\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class TrickResolved implements ShouldBroadcastNow
// class TrickResolved implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly string $winnerId,
        public readonly array  $trick,    // cartes nues [card, ...] (tas des plis gagnés côté front)
        public readonly array  $entries = [], // pli complet [{playerId, card, excuseValue}, ...] : révélation simultanée
    ) {}
}
