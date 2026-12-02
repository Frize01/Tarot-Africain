<?php

namespace App\Game\Support;

use App\Models\GameState;
use Illuminate\Support\Facades\Cache;

/**
 * État d'une partie (tableau libre, propre à chaque jeu) : en cache pendant le jeu,
 * recopié en base aux moments clés pour survivre à une perte du cache.
 * Les clés 'phase', 'round' et 'lives' ont leur colonne en base, le reste va dans 'state'.
 */
class GameStateStore
{
    private const TTL = 3600;

    private function key(string $roomId): string
    {
        return "game:{$roomId}";
    }

    /** Une partie a-t-elle été initialisée pour cette room ? */
    public function exists(string $roomId): bool
    {
        return Cache::has($this->key($roomId)) || GameState::where('room_id', $roomId)->exists();
    }

    /** État en cache uniquement (sans requête en base), null s'il n'y en a pas. */
    public function cached(string $roomId): ?array
    {
        return Cache::get($this->key($roomId));
    }

    /** État complet : cache, sinon base (404 si aucune partie). */
    public function get(string $roomId): array
    {
        $cached = $this->cached($roomId);
        if ($cached) {
            return $cached;
        }

        // le cache a perdu l'état (redémarrage, etc.) : on repart de la dernière sauvegarde
        $gs = GameState::where('room_id', $roomId)->firstOrFail();

        return array_merge(
            ['phase' => $gs->phase, 'round' => $gs->round, 'lives' => $gs->lives],
            $gs->state
        );
    }

    /** Sauvegarde en cache (à chaque action). */
    public function save(string $roomId, array $state): void
    {
        Cache::put($this->key($roomId), $state, self::TTL);
    }

    /** Sauvegarde en cache ET en base (fin de pli, fin de manche…). */
    public function persist(string $roomId, array $state): void
    {
        $this->save($roomId, $state);

        GameState::updateOrCreate(
            ['room_id' => $roomId],
            [
                'phase' => $state['phase'] ?? 'playing',
                'round' => $state['round'] ?? 1,
                'lives' => $state['lives'] ?? [],
                'state' => collect($state)->except(['lives', 'phase', 'round'])->all(),
            ]
        );
    }

    /** Partie terminée : l'état disparaît (l'historique reste dans les logs). */
    public function forget(string $roomId): void
    {
        GameState::where('room_id', $roomId)->delete();
        Cache::forget($this->key($roomId));
    }
}
