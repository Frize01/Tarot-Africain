<?php

namespace App\Achievements;

use App\Models\PlayerStat;
use Illuminate\Support\Collection;

/** Compteurs d'un joueur (player_stats), tous jeux confondus ou pour un jeu. */
class PlayerStatsView
{
    /** @param Collection<string, PlayerStat> $byGame slug du jeu => compteurs */
    public function __construct(private readonly Collection $byGame) {}

    public static function forUser(int $userId): self
    {
        return new self(
            PlayerStat::with('game:id,slug')->where('user_id', $userId)->get()
                ->keyBy(fn (PlayerStat $s) => $s->game->slug),
        );
    }

    /** Somme d'une colonne (played, wins…) sur tous les jeux. */
    public function total(string $field): int
    {
        return (int) $this->byGame->sum($field);
    }

    /** Maximum d'une colonne (best_streak…) sur tous les jeux. */
    public function best(string $field): int
    {
        return (int) $this->byGame->max($field);
    }

    /** Colonne d'un jeu. */
    public function game(string $slug, string $field): int
    {
        // get() : pas encore de partie sur ce jeu → 0 (l'accès [$slug] lèverait une erreur)
        return (int) ($this->byGame->get($slug)?->{$field} ?? 0);
    }

    /** Cumul propre à un jeu (counters). */
    public function counter(string $slug, string $key): int
    {
        return $this->byGame->get($slug)?->counter($key) ?? 0;
    }
}
