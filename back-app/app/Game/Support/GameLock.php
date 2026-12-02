<?php

namespace App\Game\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Une seule action à la fois par partie (double clic, joueur + IA au même moment…).
 * Lève LockTimeoutException si le verrou n'est pas libéré dans les 5 s.
 *
 * Attention aux jobs (minuteur) : en file « sync » (tests), un job programmé s'exécute
 * PENDANT l'action qui l'a programmé, donc verrou déjà pris. Un job doit d'abord vérifier
 * ses conditions sans verrou, puis agir sous verrou.
 */
class GameLock
{
    public function run(string $roomId, callable $fn): mixed
    {
        return Cache::lock("game-action:{$roomId}", 10)->block(5, $fn);
    }
}
