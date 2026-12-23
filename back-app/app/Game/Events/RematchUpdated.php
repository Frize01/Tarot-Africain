<?php
namespace App\Game\Events;

use App\Game\Events\Concerns\BroadcastsToGame;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Revanche d'une partie terminée (canal de cette partie) : un joueur a cliqué sur « Rejouer », ou la
 * revanche n'est plus ouverte (lancée, salon fermé : $rematch null, le bouton redevient « Rejouer »).
 *
 * @param array{code: string, joined: int, total: int}|null $rematch
 */
class RematchUpdated implements ShouldBroadcastNow
{
    use BroadcastsToGame;

    public function __construct(
        public readonly string $roomId,
        public readonly ?array $rematch,
    ) {}
}
